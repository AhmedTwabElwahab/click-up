<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\TimeTracking\Events\TimerStateChangedEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TimeTrackingDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bootstrapTwoTasks(string $slug): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "Timer {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Ops', 'color' => '#10B981', 'icon' => 'clock', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Daily Work');
        session()->forget('current_workspace_id');

        $task1 = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Task One'])
            ->assertCreated()
            ->json('task');

        $task2 = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Task Two'])
            ->assertCreated()
            ->json('task');

        return [$user, $workspace, $list, $task1, $task2];
    }

    public function test_single_active_timer_auto_stops_previous_timer_and_calculates_duration(): void
    {
        Event::fake([TimerStateChangedEvent::class]);
        [$user, $workspace, $list, $task1, $task2] = $this->bootstrapTwoTasks('single-timer');

        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));

        $start1 = $this->actingAs($user)
            ->postJson("/tasks/{$task1['id']}/timer/start", ['description' => 'Initial research'])
            ->assertCreated();

        $entry1Id = $start1->json('time_entry.id');
        $this->assertNull($start1->json('time_entry.ended_at'));

        // Projection reports active timer
        $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk()
            ->assertJsonPath('active_timer.task_id', $task1['id']);

        // Advance 90 seconds, start timer on Task 2 -> Task 1 timer MUST auto-stop with 90s
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:01:30'));

        $start2 = $this->actingAs($user)
            ->postJson("/tasks/{$task2['id']}/timer/start", ['is_billable' => true])
            ->assertCreated();

        $this->assertCount(1, $start2->json('stopped_entries'));
        $this->assertSame($entry1Id, $start2->json('stopped_entries.0.id'));
        $this->assertSame(90, $start2->json('stopped_entries.0.duration_seconds'));

        $this->assertDatabaseHas('time_entries', [
            'id' => $entry1Id,
            'duration_seconds' => 90,
        ]);

        // Advance 45 seconds and stop Task 2 timer
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:02:15'));

        $stop2 = $this->actingAs($user)
            ->postJson("/tasks/{$task2['id']}/timer/stop")
            ->assertOk();

        $this->assertSame(45, $stop2->json('time_entry.duration_seconds'));
        $this->assertNotNull($stop2->json('time_entry.ended_at'));

        // Stopping again when no active timer returns 422
        $this->actingAs($user)
            ->postJson("/tasks/{$task2['id']}/timer/stop")
            ->assertUnprocessable();

        // Add manual time entry of 1 hour (3600s) to Task 1
        $this->actingAs($user)
            ->postJson("/tasks/{$task1['id']}/time-entries", [
                'duration_seconds' => 3600,
                'description' => 'Offline architecture notes',
                'is_billable' => true,
            ])
            ->assertCreated();

        // Projection total_tracked_seconds for Task 1 = 90 + 3600 = 3690, Task 2 = 45, active_timer = null
        $proj = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();

        $tasksById = collect($proj->json('tasks'))->keyBy('id');
        $this->assertSame(3690, $tasksById[$task1['id']]['total_tracked_seconds']);
        $this->assertSame(45, $tasksById[$task2['id']]['total_tracked_seconds']);
        $this->assertNull($proj->json('active_timer'));

        Event::assertDispatched(TimerStateChangedEvent::class, function (TimerStateChangedEvent $e) use ($workspace, $list): bool {
            return $e->broadcastAs() === 'TimerToggled'
                && $e->broadcastOn()[0]->name === "private-workspace.{$workspace->id}.list.{$list->id}";
        });
    }

    public function test_time_entries_are_strictly_isolated_across_workspaces(): void
    {
        [$userA] = $this->bootstrapTwoTasks('timer-iso-a');
        [$userB, , , $taskB] = $this->bootstrapTwoTasks('timer-iso-b');

        $entryB = $this->actingAs($userB)
            ->postJson("/tasks/{$taskB['id']}/time-entries", ['duration_seconds' => 600])
            ->assertCreated()
            ->json('time_entry');

        $this->actingAs($userA)->postJson("/tasks/{$taskB['id']}/timer/start")->assertNotFound();
        $this->actingAs($userA)->deleteJson("/time-entries/{$entryB['id']}")->assertNotFound();
    }
}
