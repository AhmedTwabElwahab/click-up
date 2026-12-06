<?php

namespace Tests\Feature;

use App\Domains\Automation\Models\Automation;
use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Automation\Services\AutomationEngineService;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Tests\TestCase;

class AutomationEngineAndRecurringTasksTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapWorkspace(string $slug): array
    {
        $owner = User::factory()->create(['name' => "Owner {$slug}"]);
        $qa = User::factory()->create(['name' => "QA {$slug}"]);

        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
        $workspace->users()->attach([
            $owner->id => ['role' => 'admin'],
            $qa->id => ['role' => 'member'],
        ]);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Delivery',
            'color' => '#4F46E5',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Sprint Ops');
        $statuses = $list->statuses()->orderBy('order')->get();
        $field = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Budget',
            'type' => 'currency',
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        return [$workspace, $owner, $qa, $list, $statuses, $field];
    }

    public function test_workflow_automations_execute_on_status_change_creation_and_assignee_added_and_log_system_automation(): void
    {
        [$wsA, $ownerA, $qaA, $listA, $statusesA] = $this->bootstrapWorkspace('auto-a');
        [$wsB, $ownerB, $qaB, $listB] = $this->bootstrapWorkspace('auto-b');

        $openA = $statusesA->firstWhere('type', 'open');
        $inProgressA = $statusesA->firstWhere('type', 'in_progress');

        // Active rules on Workspace A
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsA->id,
            'task_list_id' => $listA->id,
            'name' => 'Auto-assign QA on In Progress',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => ['to_status_id' => $inProgressA->id],
            'action_type' => 'assign_user',
            'action_payload' => ['user_id' => $qaA->id],
            'created_by' => $ownerA->id,
        ]);

        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsA->id,
            'task_list_id' => null, // workspace-wide rule
            'name' => 'Auto-comment on In Progress',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => ['to_status_type' => 'in_progress'],
            'action_type' => 'add_comment',
            'action_payload' => ['comment_body' => 'Ready for QA review'],
            'created_by' => $ownerA->id,
        ]);

        // Trigger on task_created when priority=urgent -> assign ownerA
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsA->id,
            'task_list_id' => $listA->id,
            'name' => 'Urgent Intake Assignment',
            'is_active' => true,
            'trigger_event' => 'task_created',
            'trigger_conditions' => ['priority' => 'urgent'],
            'action_type' => 'assign_user',
            'action_payload' => ['user_id' => $ownerA->id],
            'created_by' => $ownerA->id,
        ]);

        // Trigger on assignee_added for qaA -> escalate priority to high
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsA->id,
            'task_list_id' => $listA->id,
            'name' => 'Escalate when QA assigned',
            'is_active' => true,
            'trigger_event' => 'assignee_added',
            'trigger_conditions' => ['user_id' => $qaA->id],
            'action_type' => 'change_priority',
            'action_payload' => ['priority' => 'high'],
            'created_by' => $ownerA->id,
        ]);

        // Paused rule (must NOT run)
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsA->id,
            'task_list_id' => $listA->id,
            'name' => 'Paused Rule',
            'is_active' => false,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => [],
            'action_type' => 'add_comment',
            'action_payload' => ['comment_body' => 'Should never appear'],
            'created_by' => $ownerA->id,
        ]);

        // Foreign Workspace B rule (must NOT affect Workspace A)
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsB->id,
            'task_list_id' => null,
            'name' => 'Foreign WS Rule',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => [],
            'action_type' => 'add_comment',
            'action_payload' => ['comment_body' => 'Cross-tenant leak'],
            'created_by' => $ownerB->id,
        ]);

        // 1. Create urgent task -> task_created rule assigns ownerA automatically
        $urgentTask = $this->actingAs($ownerA)
            ->postJson("/lists/{$listA->id}/tasks", [
                'title' => 'Production Hotfix',
                'priority' => 'urgent',
            ])
            ->assertCreated()
            ->json('task');

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $urgentTask['id'],
            'user_id' => $ownerA->id,
        ]);

        // 2. Create normal task and move it to In Progress -> assigns qaA & adds comment
        $normalTask = $this->actingAs($ownerA)
            ->postJson("/lists/{$listA->id}/tasks", [
                'title' => 'Checkout Flow',
                'priority' => 'normal',
                'status_id' => $openA->id,
            ])
            ->assertCreated()
            ->json('task');

        $this->actingAs($ownerA)
            ->patchJson("/tasks/{$normalTask['id']}/move", [
                'status_id' => $inProgressA->id,
                'order' => 0,
            ])
            ->assertOk();

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $normalTask['id'],
            'user_id' => $qaA->id,
        ]);
        $this->assertDatabaseHas('task_comments', [
            'task_id' => $normalTask['id'],
            'body' => 'Ready for QA review',
        ]);
        $this->assertDatabaseMissing('task_comments', ['body' => 'Should never appear']);
        $this->assertDatabaseMissing('task_comments', ['body' => 'Cross-tenant leak']);

        // 3. Explicitly assign qaA to another task -> assignee_added rule raises priority to high
        $plainTask = $this->actingAs($ownerA)
            ->postJson("/lists/{$listA->id}/tasks", [
                'title' => 'Verify Invoices',
                'priority' => 'low',
            ])
            ->assertCreated()
            ->json('task');

        $this->actingAs($ownerA)
            ->patchJson("/tasks/{$plainTask['id']}", [
                'assignee_ids' => [$qaA->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $plainTask['id'],
            'priority' => 'high',
        ]);

        // 4. Activity log records System Automation non-blocking via defer() with 0 queued jobs
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('activity_logs', [
            'workspace_id' => $wsA->id,
            'subject_type' => 'Task',
            'subject_id' => $normalTask['id'],
            'user_id' => null,
            'event' => 'automation_executed',
        ]);
    }

    public function test_automation_engine_prevents_infinite_loops_when_rules_trigger_each_other(): void
    {
        [$ws, $owner, , $list, $statuses] = $this->bootstrapWorkspace('auto-loop');
        $open = $statuses->firstWhere('type', 'open');
        $inProgress = $statuses->firstWhere('type', 'in_progress');
        $closed = $statuses->firstWhere('type', 'closed');

        // Ping-pong rules: In Progress -> Complete AND Complete -> In Progress
        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $ws->id,
            'task_list_id' => $list->id,
            'name' => 'Ping: In Progress -> Complete',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => ['to_status_id' => $inProgress->id],
            'action_type' => 'change_status',
            'action_payload' => ['status_id' => $closed->id],
            'created_by' => $owner->id,
        ]);

        Automation::withoutGlobalScope('workspace')->create([
            'workspace_id' => $ws->id,
            'task_list_id' => $list->id,
            'name' => 'Pong: Complete -> In Progress',
            'is_active' => true,
            'trigger_event' => 'status_changed',
            'trigger_conditions' => ['to_status_id' => $closed->id],
            'action_type' => 'change_status',
            'action_payload' => ['status_id' => $inProgress->id],
            'created_by' => $owner->id,
        ]);

        $task = $this->actingAs($owner)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Loop Guard Test Task',
                'status_id' => $open->id,
            ])
            ->assertCreated()
            ->json('task');

        // Move to In Progress -> Ping fires once (lands on Complete), Pong is blocked by $isAutomating guard
        $this->actingAs($owner)
            ->patchJson("/tasks/{$task['id']}/move", [
                'status_id' => $inProgress->id,
                'order' => 0,
            ])
            ->assertOk();

        $this->assertFalse(AutomationEngineService::isRunning());
        $this->assertDatabaseHas('tasks', [
            'id' => $task['id'],
            'status_id' => $closed->id,
        ]);

        // Exactly 1 automation execution recorded (no ping-pong loop!)
        $this->assertSame(
            1,
            \App\Shared\Models\ActivityLog::withoutGlobalScope('workspace')
                ->where('subject_id', $task['id'])
                ->where('event', 'automation_executed')
                ->count()
        );
    }

    public function test_process_recurring_tasks_command_clones_full_template_advances_schedule_and_is_idempotent(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 10:00:00')); // Monday 10:00

        try {
            [$ws, $owner, $qa, $list, $statuses, $field] = $this->bootstrapWorkspace('recurring-cron');
            $open = $statuses->firstWhere('type', 'open');
            $closed = $statuses->firstWhere('type', 'closed');

            session(['current_workspace_id' => $ws->id]);

            // Template task currently CLOSED, with assignees, custom fields, and 2 subtasks
            $template = Task::create([
                'workspace_id' => $ws->id,
                'task_list_id' => $list->id,
                'status_id' => $closed->id,
                'title' => 'Weekly Branch Reconciliation',
                'description' => 'Audit all branch cash boxes & POS settlements.',
                'priority' => 'high',
                'start_date' => Carbon::parse('2026-11-30 09:00:00'),
                'due_date' => Carbon::parse('2026-12-02 17:00:00'), // 2 days + 8h duration
                'order' => 0,
                'created_by' => $owner->id,
            ]);
            $template->assignees()->sync([$owner->id, $qa->id]);
            CustomFieldValue::create([
                'workspace_id' => $ws->id,
                'task_id' => $template->id,
                'custom_field_id' => $field->id,
                'value' => '4500',
            ]);

            $sub1 = Task::create([
                'workspace_id' => $ws->id,
                'task_list_id' => $list->id,
                'parent_id' => $template->id,
                'status_id' => $closed->id,
                'title' => 'Check POS Settlement Files',
                'priority' => 'normal',
                'order' => 0,
                'created_by' => $owner->id,
            ]);
            $sub1->assignees()->sync([$qa->id]);
            CustomFieldValue::create([
                'workspace_id' => $ws->id,
                'task_id' => $sub1->id,
                'custom_field_id' => $field->id,
                'value' => '1200',
            ]);

            Task::create([
                'workspace_id' => $ws->id,
                'task_list_id' => $list->id,
                'parent_id' => $template->id,
                'status_id' => $closed->id,
                'title' => 'Verify Intermediate Cash Box',
                'priority' => 'low',
                'order' => 1,
                'created_by' => $owner->id,
            ]);

            // Due weekly recurrence (Mon & Wed, scheduled at 2026-12-07 09:00:00 -> already due!)
            $dueRecurrence = TaskRecurrence::create([
                'workspace_id' => $ws->id,
                'task_id' => $template->id,
                'frequency' => 'weekly',
                'interval' => 1,
                'days_of_week' => ['mon', 'wed'],
                'next_run_at' => Carbon::parse('2026-12-07 09:00:00'),
                'is_active' => true,
                'created_by' => $owner->id,
            ]);

            // Future recurrence (must NOT spawn)
            $futureTask = Task::create([
                'workspace_id' => $ws->id,
                'task_list_id' => $list->id,
                'status_id' => $open->id,
                'title' => 'Future Monthly Close',
                'order' => 1,
                'created_by' => $owner->id,
            ]);
            TaskRecurrence::create([
                'workspace_id' => $ws->id,
                'task_id' => $futureTask->id,
                'frequency' => 'monthly',
                'interval' => 1,
                'day_of_month' => 28,
                'next_run_at' => Carbon::parse('2026-12-28 09:00:00'),
                'is_active' => true,
                'created_by' => $owner->id,
            ]);

            // Inactive overdue recurrence (must NOT spawn)
            $pausedTask = Task::create([
                'workspace_id' => $ws->id,
                'task_list_id' => $list->id,
                'status_id' => $open->id,
                'title' => 'Paused Daily Report',
                'order' => 2,
                'created_by' => $owner->id,
            ]);
            TaskRecurrence::create([
                'workspace_id' => $ws->id,
                'task_id' => $pausedTask->id,
                'frequency' => 'daily',
                'interval' => 1,
                'next_run_at' => Carbon::parse('2026-12-06 09:00:00'),
                'is_active' => false,
                'created_by' => $owner->id,
            ]);

            session()->forget('current_workspace_id');

            // Execute Artisan command (simulating Shared Hosting Cron: schedule:run -> tasks:process-recurring)
            $this->artisan('tasks:process-recurring')->assertExitCode(0);

            // Exactly 1 new top-level clone created for $template
            $clones = Task::withoutGlobalScope('workspace')
                ->where('workspace_id', $ws->id)
                ->whereNull('parent_id')
                ->where('title', 'Weekly Branch Reconciliation')
                ->where('id', '!=', $template->id)
                ->with(['assignees', 'customFieldValues', 'subtasks.assignees', 'subtasks.customFieldValues'])
                ->get();

            $this->assertCount(1, $clones);
            $clone = $clones->first();

            $this->assertSame($open->id, $clone->status_id); // Reset to initial open status!
            $this->assertSame('Audit all branch cash boxes & POS settlements.', $clone->description);
            $this->assertSame('high', $clone->priority);
            $this->assertEqualsCanonicalizing([$owner->id, $qa->id], $clone->assignees->pluck('id')->all());
            $this->assertSame('4500', $clone->customFieldValues->firstWhere('custom_field_id', $field->id)?->value);
            $this->assertSame('2026-12-07 17:00:00', $clone->due_date?->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-05 09:00:00', $clone->start_date?->format('Y-m-d H:i:s'));

            // Subtasks cloned cleanly with open status, assignees, and custom field values
            $this->assertCount(2, $clone->subtasks);
            $this->assertSame($open->id, $clone->subtasks[0]->status_id);
            $this->assertSame([$qa->id], $clone->subtasks[0]->assignees->pluck('id')->all());
            $this->assertSame('1200', $clone->subtasks[0]->customFieldValues->firstWhere('custom_field_id', $field->id)?->value);

            // Cloned task does NOT own a duplicate recurrence
            $this->assertNull($clone->recurrence);

            // Template's next_run_at advanced from Mon Dec 7 -> Wed Dec 9 09:00:00
            $dueRecurrence->refresh();
            $this->assertSame('2026-12-09 09:00:00', $dueRecurrence->next_run_at->format('Y-m-d H:i:s'));
            $this->assertNotNull($dueRecurrence->last_run_at);

            // Future & Paused recurrences were NOT cloned
            $this->assertSame(1, Task::withoutGlobalScope('workspace')->where('title', 'Future Monthly Close')->count());
            $this->assertSame(1, Task::withoutGlobalScope('workspace')->where('title', 'Paused Daily Report')->count());

            // Second immediate run is 100% idempotent (clones 0 additional tasks)
            $this->artisan('tasks:process-recurring')->assertExitCode(0);
            $this->assertSame(
                2,
                Task::withoutGlobalScope('workspace')->where('title', 'Weekly Branch Reconciliation')->count()
            );

            // Deferred activity log recorded
            app(DeferredCallbackCollection::class)->invoke();
            $this->assertDatabaseHas('activity_logs', [
                'workspace_id' => $ws->id,
                'subject_id' => $clone->id,
                'event' => 'recurring_task_created',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_recurring_tasks_command_is_scheduled_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events());
        $match = $events->first(fn ($event) => str_contains((string) $event->command, 'tasks:process-recurring'));

        $this->assertNotNull($match, 'Expected tasks:process-recurring to be registered in routes/console.php schedule.');
        $this->assertSame('* * * * *', $match->expression);
    }
}
