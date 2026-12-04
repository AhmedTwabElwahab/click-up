<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TimeEntryCrudTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapTaskWithMembers(string $slug = 'time-crud'): array
    {
        $owner = User::factory()->create(['name' => 'Owner Maya']);
        $admin = User::factory()->create(['name' => 'Admin Alex']);
        $memberA = User::factory()->create(['name' => 'Member Leo']);
        $memberB = User::factory()->create(['name' => 'Member Sam']);

        $workspace = Workspace::create([
            'name' => "Time {$slug}",
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
        $workspace->users()->attach([
            $owner->id => ['role' => 'admin'],
            $admin->id => ['role' => 'admin'],
            $memberA->id => ['role' => 'member'],
            $memberB->id => ['role' => 'member'],
        ]);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Dev', 'color' => '#5B5CE6', 'icon' => 'code', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Sprint');
        session()->forget('current_workspace_id');

        $taskId = $this->actingAs($owner)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Build Time CRUD'])
            ->assertCreated()
            ->json('task.id');

        return [$workspace, $list, $taskId, $owner, $admin, $memberA, $memberB];
    }

    public function test_manual_time_supports_hours_minutes_date_and_start_end_and_returns_total_seconds(): void
    {
        Event::fake([TimerStateChangedEvent::class]);
        [$workspace, $list, $taskId, , , $memberA] = $this->bootstrapTaskWithMembers('manual-modes');

        // 1. Hours + minutes + date (1h 30m = 5400s)
        $res1 = $this->actingAs($memberA)
            ->postJson("/tasks/{$taskId}/time-entries", [
                'hours' => 1,
                'minutes' => 30,
                'date' => '2026-12-03',
                'description' => 'Design review',
                'is_billable' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('time_entry.duration_seconds', 5400)
            ->assertJsonPath('total_seconds', 5400);

        $this->assertStringStartsWith('2026-12-03', $res1->json('time_entry.started_at'));

        // 2. Duration minutes (45m = 2700s -> total 8100s)
        $this->actingAs($memberA)
            ->postJson("/tasks/{$taskId}/time-entries", [
                'duration_minutes' => 45,
                'date' => '2026-12-04',
                'description' => 'QA sweep',
            ])
            ->assertCreated()
            ->assertJsonPath('time_entry.duration_seconds', 2700)
            ->assertJsonPath('total_seconds', 8100);

        // 3. Explicit started_at + ended_at (20m = 1200s -> total 9300s)
        $this->actingAs($memberA)
            ->postJson("/tasks/{$taskId}/time-entries", [
                'started_at' => '2026-12-04 09:00:00',
                'ended_at' => '2026-12-04 09:20:00',
                'description' => 'Standup sync',
            ])
            ->assertCreated()
            ->assertJsonPath('time_entry.duration_seconds', 1200)
            ->assertJsonPath('total_seconds', 9300);

        // GET returns entries newest-first with total_seconds
        $this->actingAs($memberA)
            ->getJson("/tasks/{$taskId}/time-entries")
            ->assertOk()
            ->assertJsonCount(3, 'time_entries')
            ->assertJsonPath('total_seconds', 9300);

        Event::assertDispatched(TimerStateChangedEvent::class, function (TimerStateChangedEvent $e) use ($workspace, $list): bool {
            return $e->timeEntry->workspace_id === $workspace->id
                && $e->taskListId === $list->id;
        });
    }

    public function test_ownership_admin_permissions_and_running_timer_protection(): void
    {
        Event::fake([TimerStateChangedEvent::class]);
        [$workspace, $list, $taskId, $owner, $admin, $memberA, $memberB] = $this->bootstrapTaskWithMembers('perms');

        // Member A logs 1h (3600s)
        $entryId = $this->actingAs($memberA)
            ->postJson("/tasks/{$taskId}/time-entries", [
                'hours' => 1,
                'minutes' => 0,
                'description' => 'Initial work',
                'is_billable' => false,
            ])
            ->assertCreated()
            ->json('time_entry.id');

        // Member B CANNOT edit or delete Member A's entry -> 403
        $this->actingAs($memberB)
            ->patchJson("/time-entries/{$entryId}", ['hours' => 2, 'minutes' => 0])
            ->assertForbidden();

        $this->actingAs($memberB)
            ->deleteJson("/time-entries/{$entryId}")
            ->assertForbidden();

        // Member A CAN edit their own entry (1h -> 2h 15m = 8100s)
        $this->actingAs($memberA)
            ->patchJson("/time-entries/{$entryId}", [
                'hours' => 2,
                'minutes' => 15,
                'description' => 'Updated work',
                'is_billable' => true,
            ])
            ->assertOk()
            ->assertJsonPath('time_entry.duration_seconds', 8100)
            ->assertJsonPath('time_entry.description', 'Updated work')
            ->assertJsonPath('time_entry.is_billable', true)
            ->assertJsonPath('total_seconds', 8100);

        // Workspace Admin CAN edit and delete Member A's entry
        $this->actingAs($admin)
            ->patchJson("/time-entries/{$entryId}", [
                'duration_seconds' => 3000,
                'description' => 'Admin adjusted',
            ])
            ->assertOk()
            ->assertJsonPath('time_entry.duration_seconds', 3000)
            ->assertJsonPath('total_seconds', 3000);

        $this->actingAs($admin)
            ->deleteJson("/time-entries/{$entryId}")
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('total_seconds', 0);

        Event::assertDispatched(TimerStateChangedEvent::class, fn ($e) => $e->action === 'updated');
        Event::assertDispatched(TimerStateChangedEvent::class, fn ($e) => $e->action === 'deleted');

        // Running timer CANNOT be edited or deleted until stopped -> 422
        $runningId = $this->actingAs($memberA)
            ->postJson("/tasks/{$taskId}/timer/start")
            ->assertCreated()
            ->json('time_entry.id');

        $this->actingAs($memberA)
            ->patchJson("/time-entries/{$runningId}", ['duration_seconds' => 600])
            ->assertUnprocessable();

        $this->actingAs($owner)
            ->deleteJson("/time-entries/{$runningId}")
            ->assertUnprocessable();

        // Task modal renders manual time date picker & edit markers
        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee('Add Manual Time')
            ->assertSee('data-time-entry-edit-btn', false);
    }
}
