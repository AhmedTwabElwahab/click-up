<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use App\Shared\Jobs\RecordActivityJob;
use App\Shared\Models\ActivityLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapWorkspace(string $slug = 'act-ws'): array
    {
        $admin = User::factory()->create(['name' => 'Maya Admin']);
        $member = User::factory()->create(['name' => 'Leo Member']);
        $guest = User::factory()->create(['name' => 'Gina Guest']);

        $workspace = Workspace::create([
            'name' => "Workspace {$slug}",
            'slug' => $slug,
            'owner_id' => $admin->id,
        ]);
        $workspace->users()->attach([
            $admin->id => ['role' => 'admin'],
            $member->id => ['role' => 'member'],
            $guest->id => ['role' => 'guest'],
        ]);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Product',
            'color' => '#5B5CE6',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Launch');
        session()->forget('current_workspace_id');

        return [$workspace, $admin, $member, $guest, $space, $list];
    }

    public function test_activity_recording_dispatches_non_blocking_queued_job(): void
    {
        $this->assertTrue(is_subclass_of(RecordActivityJob::class, ShouldQueue::class));

        [$workspace, $admin, , , , $list] = $this->bootstrapWorkspace('queued-job');

        Queue::fake([RecordActivityJob::class]);

        $this->actingAs($admin)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Async Logged Task'])
            ->assertCreated();

        Queue::assertPushed(RecordActivityJob::class, function (RecordActivityJob $job) use ($workspace): bool {
            return $job->workspaceId === $workspace->id
                && $job->subjectType === 'Task'
                && $job->subjectTitle === 'Async Logged Task'
                && $job->event === 'created';
        });
    }

    public function test_activity_logs_capture_all_four_domains_and_survive_deletion(): void
    {
        Storage::fake('local');
        [$workspace, $admin, $member, , , $list] = $this->bootstrapWorkspace('four-domains');
        $statuses = $list->statuses()->orderBy('order')->get();

        // 1. Task created + status changed + assigned + priority updated
        $taskId = $this->actingAs($admin)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Ship Activity Feed',
                'priority' => 'normal',
                'assignee_ids' => [$admin->id],
            ])
            ->assertCreated()
            ->json('task.id');

        $this->actingAs($admin)
            ->patchJson("/tasks/{$taskId}/move", ['status_id' => $statuses[1]->id, 'order' => 0])
            ->assertOk();

        $this->actingAs($admin)
            ->patchJson("/tasks/{$taskId}", [
                'priority' => 'high',
                'assignee_ids' => [$admin->id, $member->id],
            ])
            ->assertOk();

        // 2. Collaboration: attachment + proofing pin + resolve
        $attachmentId = $this->actingAs($admin)
            ->post("/tasks/{$taskId}/attachments", [
                'file' => UploadedFile::fake()->image('mockup.png'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('attachment.id');

        $commentId = $this->actingAs($admin)
            ->postJson("/tasks/{$taskId}/comments", [
                'body' => 'Check padding here',
                'assigned_to' => $member->id,
                'attachment_id' => $attachmentId,
                'pin_x' => 30.5,
                'pin_y' => 45.2,
            ])
            ->assertCreated()
            ->json('comment.id');

        $this->actingAs($member)
            ->patchJson("/comments/{$commentId}/resolve", ['is_resolved' => true])
            ->assertOk();

        // 3. Time Tracking: timer start + stop + manual log
        $this->actingAs($admin)->postJson("/tasks/{$taskId}/timer/start")->assertCreated();
        $this->actingAs($admin)->postJson("/tasks/{$taskId}/timer/stop")->assertOk();
        $this->actingAs($admin)->postJson("/tasks/{$taskId}/time-entries", ['duration_seconds' => 1200])->assertCreated();

        // 4. Hierarchy: Member added + role updated
        $newMemberId = $this->actingAs($admin)
            ->postJson('/workspace/members', [
                'name' => 'New Teammate',
                'email' => 'teammate@audit.test',
                'role' => 'member',
            ])
            ->assertCreated()
            ->json('member.id');

        $this->actingAs($admin)
            ->patchJson("/workspace/members/{$newMemberId}/role", ['role' => 'admin'])
            ->assertOk();

        // Verify per-task activity endpoint includes task, collaboration, and time events
        $taskActivity = $this->actingAs($admin)
            ->getJson("/tasks/{$taskId}/activity")
            ->assertOk();

        $events = array_column($taskActivity->json('activities'), 'event');
        $this->assertContains('created', $events);
        $this->assertContains('status_changed', $events);
        $this->assertContains('assigned', $events);
        $this->assertContains('attachment_added', $events);
        $this->assertContains('proofing_pin_added', $events);
        $this->assertContains('comment_resolved', $events);
        $this->assertContains('timer_started', $events);
        $this->assertContains('timer_stopped', $events);
        $this->assertContains('manual_time_logged', $events);

        // Verify status_changed captures old -> new status snapshot
        $statusLog = collect($taskActivity->json('activities'))->firstWhere('event', 'status_changed');
        $this->assertSame('To Do', $statusLog['properties']['old']['name']);
        $this->assertSame('In Progress', $statusLog['properties']['new']['name']);

        // Deleting task preserves snapshot title in activity_logs
        $this->actingAs($admin)->deleteJson("/tasks/{$taskId}")->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'Task',
            'subject_id' => $taskId,
            'subject_title' => 'Ship Activity Feed',
            'event' => 'deleted',
        ]);

        // Verify member events exist in workspace activity
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'WorkspaceMember',
            'event' => 'member_added',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'WorkspaceMember',
            'event' => 'member_role_updated',
        ]);
    }

    public function test_workspace_activity_page_filters_permissions_and_tenant_isolation(): void
    {
        [$wsA, $adminA, $memberA, $guestA, , $listA] = $this->bootstrapWorkspace('iso-a');
        [$wsB, $adminB, , , , $listB] = $this->bootstrapWorkspace('iso-b');

        $this->actingAs($adminA)->postJson("/lists/{$listA->id}/tasks", ['title' => 'Alpha Task'])->assertCreated();
        $taskBId = $this->actingAs($adminB)->postJson("/lists/{$listB->id}/tasks", ['title' => 'Beta Secret Task'])->assertCreated()->json('task.id');

        // Guest cannot view workspace-wide activity feed -> 403
        $this->actingAs($guestA)->get('/workspace/activity')->assertForbidden();

        // Admin & Member can render Blade page
        $this->actingAs($memberA)
            ->get('/workspace/activity')
            ->assertOk()
            ->assertSee('workspaceActivity')
            ->assertSee('Alpha Task')
            ->assertDontSee('Beta Secret Task');

        // Filtered JSON endpoint by user_id & event
        $filtered = $this->actingAs($adminA)
            ->getJson("/workspace/activity?user_id={$adminA->id}&event=created")
            ->assertOk();

        $titles = array_column($filtered->json('data'), 'subject_title');
        $this->assertContains('Alpha Task', $titles);
        $this->assertNotContains('Beta Secret Task', $titles);

        // Tenant isolation on single-task activity endpoint
        $this->actingAs($adminA)->getJson("/tasks/{$taskBId}/activity")->assertNotFound();

        // Task detail modal on workspace page exposes Activity tab
        $this->actingAs($adminA)
            ->get('/')
            ->assertOk()
            ->assertSee('data-task-activity-tab', false);
    }
}
