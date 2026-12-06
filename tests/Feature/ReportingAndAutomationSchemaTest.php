<?php

namespace Tests\Feature;

use App\Domains\Automation\Models\Automation;
use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Reporting\Models\Dashboard;
use App\Domains\Reporting\Models\DashboardWidget;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

class ReportingAndAutomationSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapWorkspace(string $slug): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Operations',
            'color' => '#4F46E5',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $listA = app(CreateTaskListAction::class)->execute($space, 'Sprint A');
        $listB = app(CreateTaskListAction::class)->execute($space, 'Sprint B');
        $status = $listA->statuses()->orderBy('order')->firstOrFail();

        $task = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $listA->id,
            'status_id' => $status->id,
            'title' => 'Weekly Audit Checklist',
            'priority' => 'high',
            'order' => 0,
            'created_by' => $user->id,
        ]);

        return [$workspace, $user, $space, $listA, $listB, $task];
    }

    public function test_reporting_and_automation_models_persist_casts_relationships_and_recurrence_math(): void
    {
        [$workspace, $user, $space, $listA, $listB, $task] = $this->bootstrapWorkspace('rep-auto-step1');

        // 1. Dashboard & Widgets
        $dashboard = Dashboard::create([
            'name' => 'Executive Pulse',
            'created_by' => $user->id,
        ]);

        $this->assertSame($workspace->id, $dashboard->workspace_id);

        $widgetSecond = DashboardWidget::create([
            'dashboard_id' => $dashboard->id,
            'title' => 'Budget Sum',
            'type' => 'budget_custom_field_sum',
            'config' => ['space_id' => $space->id, 'custom_field_id' => 9, 'date_range' => '30d'],
            'grid_span' => 2,
            'order' => 2,
        ]);

        $widgetFirst = DashboardWidget::create([
            'dashboard_id' => $dashboard->id,
            'title' => 'Tasks by Status',
            'type' => 'tasks_by_status_pie',
            'config' => ['task_list_id' => $listA->id],
            'grid_span' => 1,
            'order' => 1,
        ]);

        $orderedWidgets = $dashboard->widgets()->get();
        $this->assertCount(2, $orderedWidgets);
        $this->assertSame($widgetFirst->id, $orderedWidgets[0]->id);
        $this->assertSame($widgetSecond->id, $orderedWidgets[1]->id);
        $this->assertSame('30d', $orderedWidgets[1]->config['date_range']);
        $this->assertSame(2, $orderedWidgets[1]->grid_span);

        // 2. Automations (list-scoped + workspace-wide + inactive + other list)
        $listRule = Automation::create([
            'task_list_id' => $listA->id,
            'name' => 'Assign QA on Review',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => ['to_status_id' => 3],
            'action_type' => 'assign_user',
            'action_payload' => ['user_id' => $user->id],
            'created_by' => $user->id,
        ]);

        $globalRule = Automation::create([
            'task_list_id' => null,
            'name' => 'Global Welcome Comment',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => [],
            'action_type' => 'add_comment',
            'action_payload' => ['comment_body' => 'Status updated automatically'],
            'created_by' => $user->id,
        ]);

        Automation::create([
            'task_list_id' => $listA->id,
            'name' => 'Paused Rule',
            'is_active' => false,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => [],
            'action_type' => 'change_priority',
            'action_payload' => ['priority' => 'urgent'],
            'created_by' => $user->id,
        ]);

        Automation::create([
            'task_list_id' => $listB->id,
            'name' => 'Other List Rule',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => [],
            'action_type' => 'change_priority',
            'action_payload' => ['priority' => 'low'],
            'created_by' => $user->id,
        ]);

        $matchedIds = Automation::forTaskContext($listA->id, 'status_changed')->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$listRule->id, $globalRule->id], $matchedIds);
        $this->assertCount(2, $listA->automations);

        // 3. TaskRecurrence & Next-Run Date Calculation
        $recurrence = TaskRecurrence::create([
            'task_id' => $task->id,
            'frequency' => 'weekly',
            'interval' => 1,
            'days_of_week' => ['mon', 'wed'],
            'next_run_at' => Carbon::parse('2026-12-07 09:00:00'), // Monday
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->assertSame($recurrence->id, $task->fresh('recurrence')->recurrence->id);
        $this->assertSame(['mon', 'wed'], $recurrence->days_of_week);

        // Weekly from Monday 2026-12-07 with ['mon', 'wed'] -> Wednesday 2026-12-09
        $nextWeekly = $recurrence->calculateNextRunAt(Carbon::parse('2026-12-07 09:00:00'));
        $this->assertSame('2026-12-09 09:00:00', $nextWeekly->format('Y-m-d H:i:s'));

        // Daily interval=3
        $daily = new TaskRecurrence(['frequency' => 'daily', 'interval' => 3]);
        $this->assertSame('2026-12-10 09:00:00', $daily->calculateNextRunAt(Carbon::parse('2026-12-07 09:00:00'))->format('Y-m-d H:i:s'));

        // Monthly day_of_month=31 on Jan 31 -> clamps cleanly to Feb 28 (no overflow to March 3!)
        $monthly = new TaskRecurrence(['frequency' => 'monthly', 'interval' => 1, 'day_of_month' => 31]);
        $this->assertSame('2026-02-28 09:00:00', $monthly->calculateNextRunAt(Carbon::parse('2026-01-31 09:00:00'))->format('Y-m-d H:i:s'));

        // Cascade delete Dashboard removes its widgets cleanly
        $dashboard->delete();
        $this->assertDatabaseCount('dashboard_widgets', 0);

        // Deferred ActivityLog recorded with zero queued jobs
        app(DeferredCallbackCollection::class)->invoke();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'Dashboard',
            'event' => 'created',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $workspace->id,
            'subject_type' => 'Automation',
            'event' => 'created',
        ]);

        session()->forget('current_workspace_id');
    }

    public function test_reporting_and_automation_models_enforce_strict_workspace_isolation(): void
    {
        [$wsA, $userA, , $listA, , $taskA] = $this->bootstrapWorkspace('iso-rep-a');

        $dash = Dashboard::create(['name' => 'WS A Board', 'created_by' => $userA->id]);
        DashboardWidget::create([
            'dashboard_id' => $dash->id,
            'title' => 'A Overdue',
            'type' => 'overdue_tasks_bar',
            'grid_span' => 1,
            'order' => 0,
        ]);
        Automation::create([
            'task_list_id' => $listA->id,
            'name' => 'A Rule',
            'trigger_event' => 'task_created',
            'action_type' => 'change_priority',
            'action_payload' => ['priority' => 'high'],
            'created_by' => $userA->id,
        ]);
        TaskRecurrence::create([
            'task_id' => $taskA->id,
            'frequency' => 'daily',
            'interval' => 1,
            'next_run_at' => now()->addDay(),
            'is_active' => true,
            'created_by' => $userA->id,
        ]);

        [$wsB] = $this->bootstrapWorkspace('iso-rep-b');
        session(['current_workspace_id' => $wsB->id]);

        $this->assertSame(0, Dashboard::count());
        $this->assertSame(0, DashboardWidget::count());
        $this->assertSame(0, Automation::count());
        $this->assertSame(0, TaskRecurrence::count());

        // Switching back to Workspace A sees its records again
        session(['current_workspace_id' => $wsA->id]);
        $this->assertSame(1, Dashboard::count());
        $this->assertSame(1, DashboardWidget::count());
        $this->assertSame(1, Automation::count());
        $this->assertSame(1, TaskRecurrence::count());

        session()->forget('current_workspace_id');
    }
}
