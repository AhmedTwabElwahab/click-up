<?php

namespace Tests\Feature;

use App\Domains\Automation\Models\Automation;
use App\Domains\Automation\Models\TaskRecurrence;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Reporting\Models\Dashboard;
use App\Domains\Reporting\Models\DashboardWidget;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportingDashboardsAndAutomationUiTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspaceFixture(string $slug): array
    {
        $owner = User::factory()->create(['name' => "Owner {$slug}"]);
        $member = User::factory()->create(['name' => "Member {$slug}"]);
        $guest = User::factory()->create(['name' => "Guest {$slug}"]);

        $workspace = Workspace::create([
            'name' => "Workspace {$slug}",
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'admin']);
        $workspace->users()->attach($member->id, ['role' => 'member']);
        $workspace->users()->attach($guest->id, ['role' => 'guest']);

        session(['current_workspace_id' => $workspace->id]);

        $spaceA = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Engineering',
            'color' => '#4F46E5',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $spaceB = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Marketing',
            'color' => '#10B981',
            'icon' => 'sparkles',
            'order' => 1,
        ]);

        $listA = app(CreateTaskListAction::class)->execute($spaceA, 'Core API');
        $listB = app(CreateTaskListAction::class)->execute($spaceB, 'Launch Campaign');

        $statusesA = $listA->statuses()->orderBy('order')->get();
        $openA = $statusesA->firstWhere('type', 'open');
        $inProgressA = $statusesA->firstWhere('type', 'in_progress');
        $closedA = $statusesA->firstWhere('type', 'closed');

        $budgetField = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $listA->id,
            'name' => 'Budget',
            'type' => 'currency',
            'order' => 0,
        ]);

        session()->forget('current_workspace_id');

        return [
            'workspace' => $workspace,
            'owner' => $owner,
            'member' => $member,
            'guest' => $guest,
            'spaceA' => $spaceA,
            'spaceB' => $spaceB,
            'listA' => $listA,
            'listB' => $listB,
            'openA' => $openA,
            'inProgressA' => $inProgressA,
            'closedA' => $closedA,
            'budgetField' => $budgetField,
        ];
    }

    public function test_custom_dashboards_crud_widget_aggregations_reorder_and_isolation(): void
    {
        $wsA = $this->createWorkspaceFixture('dash-a');
        $wsB = $this->createWorkspaceFixture('dash-b');

        // Seed tasks, assignees, time entries, and budget values in Workspace A
        session(['current_workspace_id' => $wsA['workspace']->id]);

        $t1 = Task::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_list_id' => $wsA['listA']->id,
            'status_id' => $wsA['openA']->id,
            'title' => 'Overdue API Spec',
            'priority' => 'urgent',
            'due_date' => now()->subDays(2),
            'order' => 0,
            'created_by' => $wsA['owner']->id,
        ]);
        $t1->assignees()->attach($wsA['owner']->id);

        $t2 = Task::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_list_id' => $wsA['listA']->id,
            'status_id' => $wsA['inProgressA']->id,
            'title' => 'Build Auth Middleware',
            'priority' => 'high',
            'due_date' => now()->subDay(),
            'order' => 1,
            'created_by' => $wsA['owner']->id,
        ]);
        $t2->assignees()->attach([$wsA['owner']->id, $wsA['member']->id]);

        $t3 = Task::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_list_id' => $wsA['listA']->id,
            'status_id' => $wsA['closedA']->id,
            'title' => 'Past Closed Task',
            'priority' => 'normal',
            'due_date' => now()->subDays(5), // Closed task must NOT count as overdue!
            'order' => 2,
            'created_by' => $wsA['owner']->id,
        ]);
        $t3->assignees()->attach($wsA['member']->id);

        $openBStatus = $wsA['listB']->statuses()->where('type', 'open')->firstOrFail();
        Task::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_list_id' => $wsA['listB']->id,
            'status_id' => $openBStatus->id,
            'title' => 'Marketing Overdue Banner',
            'priority' => 'normal',
            'due_date' => now()->subHours(6),
            'order' => 0,
            'created_by' => $wsA['owner']->id,
        ]);

        // Budget custom field values
        CustomFieldValue::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_id' => $t1->id,
            'custom_field_id' => $wsA['budgetField']->id,
            'value' => '1,250.50',
        ]);
        CustomFieldValue::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_id' => $t2->id,
            'custom_field_id' => $wsA['budgetField']->id,
            'value' => '749.50',
        ]);

        // Time entries (3600s billable + 1800s non-billable = 5400s total)
        TimeEntry::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_id' => $t1->id,
            'user_id' => $wsA['owner']->id,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
            'duration_seconds' => 3600,
            'is_billable' => true,
        ]);
        TimeEntry::create([
            'workspace_id' => $wsA['workspace']->id,
            'task_id' => $t2->id,
            'user_id' => $wsA['member']->id,
            'started_at' => now()->subMinutes(40),
            'ended_at' => now()->subMinutes(10),
            'duration_seconds' => 1800,
            'is_billable' => false,
        ]);

        session()->forget('current_workspace_id');

        // Seed noise task in Workspace B to confirm strict tenant isolation
        session(['current_workspace_id' => $wsB['workspace']->id]);
        Task::create([
            'workspace_id' => $wsB['workspace']->id,
            'task_list_id' => $wsB['listA']->id,
            'status_id' => $wsB['openA']->id,
            'title' => 'Tenant B Secret Overdue',
            'due_date' => now()->subDays(3),
            'order' => 0,
            'created_by' => $wsB['owner']->id,
        ]);
        session()->forget('current_workspace_id');

        // 1. Dashboards page renders cleanly & exposes Chart.js dashboard shell
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->get('/dashboards')
            ->assertOk()
            ->assertSee('dashboardsComponent')
            ->assertSee('Custom Dashboards');

        // 2. Guest can view dashboards, but receives 403 on mutations
        $this->actingAs($wsA['guest'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->get('/dashboards')
            ->assertOk();

        $this->actingAs($wsA['guest'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson('/dashboards', ['name' => 'Guest Dash'])
            ->assertForbidden();

        // 3. Create Dashboard
        $dashboard = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson('/dashboards', ['name' => 'Executive KPIs'])
            ->assertCreated()
            ->json('dashboard');

        // 4. Add all 5 widget types & validate aggregated datasets
        $wStatus = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Status Breakdown',
                'type' => 'tasks_by_status_pie',
                'grid_span' => 1,
                'config' => ['task_list_id' => $wsA['listA']->id, 'date_range' => 'all'],
            ])
            ->assertCreated()
            ->json('widget');

        $this->assertSame(3, $wStatus['data']['total']);
        $this->assertSame('doughnut', $wStatus['data']['chart_type']);

        $wOverdue = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Overdue Tasks',
                'type' => 'overdue_tasks_bar',
                'grid_span' => 1,
                'config' => ['date_range' => 'all'],
            ])
            ->assertCreated()
            ->json('widget');

        // 2 overdue in listA + 1 overdue in listB = 3 (closed task excluded, Tenant B excluded!)
        $this->assertSame(3, $wOverdue['data']['total']);

        $wWorkload = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Team Workload',
                'type' => 'workload_by_assignee_bar',
                'grid_span' => 2,
                'config' => ['space_id' => $wsA['spaceA']->id],
            ])
            ->assertCreated()
            ->json('widget');

        $this->assertSame(3, $wWorkload['data']['total_active']); // owner: 2 active, member: 1 active

        $wTime = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Tracked Hours',
                'type' => 'time_tracked_summary',
                'grid_span' => 1,
                'config' => ['task_list_id' => $wsA['listA']->id],
            ])
            ->assertCreated()
            ->json('widget');

        $this->assertSame(5400, $wTime['data']['total_seconds']);
        $this->assertSame(3600, $wTime['data']['billable_seconds']);
        $this->assertSame(1800, $wTime['data']['non_billable_seconds']);

        $wBudget = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Q4 Budget Sum',
                'type' => 'budget_custom_field_sum',
                'grid_span' => 1,
                'config' => ['custom_field_id' => $wsA['budgetField']->id],
            ])
            ->assertCreated()
            ->json('widget');

        $this->assertEquals(2000.0, $wBudget['data']['total_amount']);
        $this->assertSame(2, $wBudget['data']['tasks_with_value']);

        // 5. Reject cross-tenant scope reference (422)
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/dashboards/{$dashboard['id']}/widgets", [
                'title' => 'Leak Attempt',
                'type' => 'tasks_by_status_pie',
                'grid_span' => 1,
                'config' => ['task_list_id' => $wsB['listA']->id],
            ])
            ->assertUnprocessable();

        // 6. Reorder, update, and delete widget
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->patchJson("/dashboards/{$dashboard['id']}/widgets/reorder", [
                'ids' => [$wBudget['id'], $wStatus['id'], $wOverdue['id'], $wWorkload['id'], $wTime['id']],
            ])
            ->assertOk();

        $this->assertSame(0, DashboardWidget::withoutGlobalScope('workspace')->find($wBudget['id'])->order);
        $this->assertSame(1, DashboardWidget::withoutGlobalScope('workspace')->find($wStatus['id'])->order);

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->patchJson("/dashboard-widgets/{$wStatus['id']}", [
                'title' => 'Updated Status Pie',
                'grid_span' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('widget.title', 'Updated Status Pie')
            ->assertJsonPath('widget.grid_span', 2);

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->deleteJson("/dashboard-widgets/{$wTime['id']}")
            ->assertOk();
        $this->assertDatabaseMissing('dashboard_widgets', ['id' => $wTime['id']]);

        // 7. Tenant B cannot view or mutate Tenant A's dashboard
        $this->actingAs($wsB['owner'])
            ->withSession(['current_workspace_id' => $wsB['workspace']->id])
            ->getJson("/dashboards/{$dashboard['id']}")
            ->assertNotFound();

        $this->actingAs($wsB['owner'])
            ->withSession(['current_workspace_id' => $wsB['workspace']->id])
            ->deleteJson("/dashboards/{$dashboard['id']}")
            ->assertNotFound();

        // 8. Rename & delete dashboard cleanly
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->patchJson("/dashboards/{$dashboard['id']}", ['name' => 'Renamed KPIs'])
            ->assertOk()
            ->assertJsonPath('dashboard.name', 'Renamed KPIs');

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->deleteJson("/dashboards/{$dashboard['id']}")
            ->assertOk();
        $this->assertDatabaseMissing('dashboards', ['id' => $dashboard['id']]);
    }

    public function test_workflow_automation_rule_builder_api_validates_isolates_and_triggers(): void
    {
        $wsA = $this->createWorkspaceFixture('auto-ui-a');
        $wsB = $this->createWorkspaceFixture('auto-ui-b');

        // Guest blocked from managing automations
        $this->actingAs($wsA['guest'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/automations", [
                'name' => 'Guest rule',
                'trigger_event' => 'task_created',
                'action_type' => 'change_priority',
                'action_payload' => ['priority' => 'high'],
            ])
            ->assertForbidden();

        // Cross-tenant user_id in action_payload is rejected (422)
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/automations", [
                'name' => 'Cross Tenant Assign',
                'trigger_event' => 'status_changed',
                'trigger_conditions' => ['to_status_id' => $wsA['inProgressA']->id],
                'action_type' => 'assign_user',
                'action_payload' => ['user_id' => $wsB['owner']->id],
            ])
            ->assertUnprocessable();

        // Create active rule: When status changes to In Progress -> Assign member
        $rule = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/automations", [
                'name' => 'Auto-assign QA on In Progress',
                'scope' => 'list',
                'trigger_event' => 'status_changed',
                'trigger_conditions' => ['to_status_id' => $wsA['inProgressA']->id],
                'action_type' => 'assign_user',
                'action_payload' => ['user_id' => $wsA['member']->id],
            ])
            ->assertCreated()
            ->json('automation');

        $this->assertTrue($rule['is_active']);

        // List endpoint returns the rule
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->getJson("/lists/{$wsA['listA']->id}/automations")
            ->assertOk()
            ->assertJsonCount(1, 'automations');

        // Verify rule created via UI endpoint triggers live on task status change
        $task = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/tasks", [
                'title' => 'Verify Builder Rule',
                'status_id' => $wsA['openA']->id,
            ])
            ->assertCreated()
            ->json('task');

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->patchJson("/tasks/{$task['id']}/move", [
                'status_id' => $wsA['inProgressA']->id,
                'order' => 0,
            ])
            ->assertOk();

        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $task['id'],
            'user_id' => $wsA['member']->id,
        ]);

        // Pause toggle via PATCH /automations/{automation}
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->patchJson("/automations/{$rule['id']}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('automation.is_active', false);

        // Tenant B cannot toggle or delete Tenant A's automation
        $this->actingAs($wsB['owner'])
            ->withSession(['current_workspace_id' => $wsB['workspace']->id])
            ->patchJson("/automations/{$rule['id']}", ['is_active' => true])
            ->assertNotFound();

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->deleteJson("/automations/{$rule['id']}")
            ->assertOk();

        $this->assertDatabaseMissing('automations', ['id' => $rule['id']]);
    }

    public function test_task_recurrence_api_hydrates_task_modal_and_blocks_subtasks(): void
    {
        $wsA = $this->createWorkspaceFixture('rec-ui-a');
        $wsB = $this->createWorkspaceFixture('rec-ui-b');

        $parent = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/tasks", [
                'title' => 'Weekly Release Checklist',
                'status_id' => $wsA['openA']->id,
            ])
            ->assertCreated()
            ->json('task');

        $subtask = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->postJson("/lists/{$wsA['listA']->id}/tasks", [
                'title' => 'Tag Docker Image',
                'parent_id' => $parent['id'],
            ])
            ->assertCreated()
            ->json('task');

        // Subtask recurrence rejected with 422
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->putJson("/tasks/{$subtask['id']}/recurrence", [
                'frequency' => 'daily',
                'interval' => 1,
            ])
            ->assertUnprocessable();

        // Guest rejected with 403
        $this->actingAs($wsA['guest'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->putJson("/tasks/{$parent['id']}/recurrence", [
                'frequency' => 'daily',
                'interval' => 1,
            ])
            ->assertForbidden();

        // Upsert weekly recurrence with weekday pills
        $rec = $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->putJson("/tasks/{$parent['id']}/recurrence", [
                'frequency' => 'weekly',
                'interval' => 1,
                'days_of_week' => ['mon', 'thu'],
                'is_active' => true,
            ])
            ->assertOk()
            ->json('recurrence');

        $this->assertSame('weekly', $rec['frequency']);
        $this->assertSame(['mon', 'thu'], $rec['days_of_week']);
        $this->assertNotEmpty($rec['next_run_at']);

        // Task show endpoint hydrates recurrence for the Task Detail Modal
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->getJson("/tasks/{$parent['id']}")
            ->assertOk()
            ->assertJsonPath('task.recurrence.frequency', 'weekly')
            ->assertJsonPath('task.recurrence.is_active', true);

        // Tenant B cannot modify Tenant A's recurrence
        $this->actingAs($wsB['owner'])
            ->withSession(['current_workspace_id' => $wsB['workspace']->id])
            ->deleteJson("/tasks/{$parent['id']}/recurrence")
            ->assertNotFound();

        // Remove recurrence cleanly
        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->deleteJson("/tasks/{$parent['id']}/recurrence")
            ->assertOk();

        $this->assertDatabaseMissing('task_recurrences', ['task_id' => $parent['id']]);
    }

    public function test_workspace_shell_and_activity_page_expose_step3_ui_controls(): void
    {
        $wsA = $this->createWorkspaceFixture('ui-wire-a');

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->get('/')
            ->assertOk()
            ->assertSee('/dashboards')
            ->assertSee('Automations')
            ->assertSee('data-automation-builder')
            ->assertSee('data-recurrence-picker');

        $this->actingAs($wsA['owner'])
            ->withSession(['current_workspace_id' => $wsA['workspace']->id])
            ->get('/workspace/activity')
            ->assertOk()
            ->assertSee('automation_executed')
            ->assertSee('recurring_task_created');
    }
}
