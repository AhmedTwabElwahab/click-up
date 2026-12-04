<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use App\Shared\Support\ActivityRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

class SharedHostingSyncAndDeferTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bootstrapList(string $slug = 'sync-ws'): array
    {
        $user = User::factory()->create(['name' => 'Maya Host']);
        $workspace = Workspace::create([
            'name' => "Shared {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Core',
            'color' => '#5B5CE6',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Shared List');
        session()->forget('current_workspace_id');

        return [$workspace, $user, $list];
    }

    public function test_activity_recorder_uses_laravel_defer_with_zero_queue_jobs(): void
    {
        [$workspace, $user, $list] = $this->bootstrapList('defer-check');

        $deferred = app(DeferredCallbackCollection::class);
        $beforeCount = count($deferred);

        ActivityRecorder::record(
            workspaceId: $workspace->id,
            subjectType: 'TaskList',
            subjectId: $list->id,
            subjectTitle: $list->name,
            event: 'updated',
            properties: ['note' => 'deferred test'],
            userId: $user->id,
        );

        // Registered as a deferred post-response callback, NOT persisted synchronously yet
        $this->assertGreaterThan($beforeCount, count($deferred));
        $this->assertDatabaseMissing('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_title' => $list->name,
            'event' => 'updated',
        ]);

        // Invoking deferred callbacks (as Laravel does after sending HTTP response) persists the log
        $deferred->invoke();

        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'TaskList',
            'subject_id' => $list->id,
            'event' => 'updated',
        ]);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_smart_delta_sync_returns_204_when_idle_and_delta_only_when_changed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:00:00'));
        [$workspace, $user, $list] = $this->bootstrapList('delta-sync');

        $t1 = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task One'])->assertCreated()->json('task');
        $t2 = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task Two'])->assertCreated()->json('task');
        $t3 = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task Three'])->assertCreated()->json('task');

        // Initial projection includes server_timestamp and state_hash
        $proj = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();

        $since = $proj->json('server_timestamp');
        $hash = $proj->json('state_hash');
        $this->assertNotEmpty($since);
        $this->assertNotEmpty($hash);

        // Idle poll -> 204 No Content (0 bytes)
        $idle = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since).'&hash='.urlencode($hash));
        $idle->assertNoContent();
        $this->assertSame('', $idle->getContent());

        // Update only Task 2 after 3 seconds -> returns ONLY Task 2 in updated_tasks
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:00:03'));
        $this->actingAs($user)
            ->patchJson("/tasks/{$t2['id']}", ['title' => 'Task Two Updated'])
            ->assertOk();

        $delta1 = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since).'&hash='.urlencode($hash))
            ->assertOk();

        $this->assertCount(1, $delta1->json('updated_tasks'));
        $this->assertSame($t2['id'], $delta1->json('updated_tasks.0.id'));
        $this->assertSame('Task Two Updated', $delta1->json('updated_tasks.0.title'));
        $this->assertCount(3, $delta1->json('existing_task_ids'));

        $since2 = $delta1->json('server_timestamp');
        $hash2 = $delta1->json('state_hash');

        // Subsequent poll with new timestamp & hash -> back to 204 No Content
        $this->actingAs($user)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since2).'&hash='.urlencode($hash2))
            ->assertNoContent();

        // Adding a comment on Task 1 triggers delta containing Task 1 with updated counts
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:00:08'));
        $this->actingAs($user)
            ->postJson("/tasks/{$t1['id']}/comments", ['body' => 'Ping', 'assigned_to' => $user->id])
            ->assertCreated();

        $delta2 = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since2).'&hash='.urlencode($hash2))
            ->assertOk();

        $this->assertCount(1, $delta2->json('updated_tasks'));
        $this->assertSame($t1['id'], $delta2->json('updated_tasks.0.id'));
        $this->assertSame(1, $delta2->json('updated_tasks.0.unresolved_comments_count'));

        $since3 = $delta2->json('server_timestamp');
        $hash3 = $delta2->json('state_hash');

        // Deleting Task 3 triggers 200 OK delta removing Task 3 from existing_task_ids
        Carbon::setTestNow(Carbon::parse('2026-12-04 12:00:14'));
        $this->actingAs($user)->deleteJson("/tasks/{$t3['id']}")->assertOk();

        $delta3 = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since3).'&hash='.urlencode($hash3))
            ->assertOk();

        $this->assertNotContains($t3['id'], $delta3->json('existing_task_ids'));
        $this->assertCount(2, $delta3->json('existing_task_ids'));

        // Tenant isolation on sync endpoint
        [, $otherUser] = $this->bootstrapList('other-sync');
        $this->actingAs($otherUser)
            ->getJson("/lists/{$list->id}/sync?since=".urlencode($since3))
            ->assertNotFound();
    }

    public function test_daemon_files_and_reverb_dependencies_are_cleanly_removed(): void
    {
        $this->assertFileDoesNotExist(config_path('reverb.php'));
        $this->assertFileDoesNotExist(base_path('routes/channels.php'));
        $this->assertFileDoesNotExist(resource_path('js/echo.js'));
        $this->assertFileDoesNotExist(app_path('Shared/Jobs/RecordActivityJob.php'));

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('QUEUE_CONNECTION=sync', $envExample);
        $this->assertStringNotContainsString('BROADCAST_CONNECTION=reverb', $envExample);
        $this->assertStringNotContainsString('REVERB_APP_KEY', $envExample);
    }
}
