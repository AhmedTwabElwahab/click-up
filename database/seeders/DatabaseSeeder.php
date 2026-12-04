<?php

namespace Database\Seeders;

use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Domains\Tasks\Models\TaskDependency;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@clickup.local'],
            ['name' => 'Ahmed TechLead', 'password' => 'password']
        );

        $designer = User::firstOrCreate(
            ['email' => 'sara@clickup.local'],
            ['name' => 'Sara Designer', 'password' => 'password']
        );

        $workspace = Workspace::firstOrCreate(
            ['slug' => 'acme-product-hq'],
            ['name' => 'Acme Product HQ', 'owner_id' => $admin->id]
        );
        $workspace->users()->syncWithoutDetaching([
            $admin->id => ['role' => 'admin'],
            $designer->id => ['role' => 'member'],
        ]);

        session(['current_workspace_id' => $workspace->id]);

        if (Space::where('workspace_id', $workspace->id)->exists()) {
            session()->forget('current_workspace_id');

            return;
        }

        $createList = app(CreateTaskListAction::class);

        $engSpace = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Engineering',
            'color' => '#6366F1',
            'icon' => 'code',
            'order' => 0,
        ]);

        $coreFolder = Folder::create([
            'workspace_id' => $workspace->id,
            'space_id' => $engSpace->id,
            'name' => 'Core Platform',
            'order' => 0,
        ]);

        $sprintList = $createList->execute($engSpace, 'Sprint 14 — Launch', $coreFolder->id);
        $createList->execute($engSpace, 'Tech Debt Backlog');

        $designSpace = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Design Studio',
            'color' => '#EC4899',
            'icon' => 'palette',
            'order' => 1,
        ]);
        $createList->execute($designSpace, 'Brand Assets & Proofing');

        $statuses = $sprintList->statuses()->orderBy('order')->get();
        $todo = $statuses[0];
        $inProgress = $statuses[1];
        $complete = $statuses[2];

        $tierField = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'name' => 'Track',
            'type' => 'dropdown',
            'options' => ['Backend', 'Frontend', 'DevOps', 'Design'],
            'order' => 0,
        ]);

        $budgetField = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'name' => 'Budget ($)',
            'type' => 'currency',
            'order' => 1,
        ]);

        $t1 = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'status_id' => $complete->id,
            'title' => 'Multi-Tenant Workspace Architecture',
            'description' => 'Configure Row-Level Multi-Tenancy via BelongsToWorkspace global scope and EnsureWorkspaceAccess middleware.',
            'priority' => 'urgent',
            'start_date' => now()->subDays(3),
            'due_date' => now()->subDay(),
            'order' => 0,
            'created_by' => $admin->id,
        ]);
        $t1->assignees()->sync([$admin->id]);
        CustomFieldValue::create(['workspace_id' => $workspace->id, 'task_id' => $t1->id, 'custom_field_id' => $tierField->id, 'value' => 'Backend']);
        CustomFieldValue::create(['workspace_id' => $workspace->id, 'task_id' => $t1->id, 'custom_field_id' => $budgetField->id, 'value' => '2400']);

        $t2 = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'status_id' => $inProgress->id,
            'title' => 'Real-Time 4-View Workspace Projection',
            'description' => 'Unified List, Kanban Board, Calendar, and Gantt chart powered by single projection endpoint and Laravel Reverb.',
            'priority' => 'high',
            'start_date' => now(),
            'due_date' => now()->addDays(4),
            'order' => 0,
            'created_by' => $admin->id,
        ]);
        $t2->assignees()->sync([$admin->id, $designer->id]);
        CustomFieldValue::create(['workspace_id' => $workspace->id, 'task_id' => $t2->id, 'custom_field_id' => $tierField->id, 'value' => 'Frontend']);
        CustomFieldValue::create(['workspace_id' => $workspace->id, 'task_id' => $t2->id, 'custom_field_id' => $budgetField->id, 'value' => '3800']);

        // 1-Level Subtasks under t2
        Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'parent_id' => $t2->id,
            'status_id' => $complete->id,
            'title' => 'Wire SortableJS Kanban drag & drop',
            'priority' => 'normal',
            'order' => 0,
            'created_by' => $admin->id,
        ]);
        Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'parent_id' => $t2->id,
            'status_id' => $inProgress->id,
            'title' => 'Integrate PDF.js interactive proofing pins',
            'priority' => 'high',
            'order' => 1,
            'created_by' => $designer->id,
        ]);

        $t3 = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $sprintList->id,
            'status_id' => $todo->id,
            'title' => 'Production QA & Proofing Sign-off',
            'description' => 'Upload final UI mockups & PDF specs, pin review comments, and verify live task time tracking.',
            'priority' => 'normal',
            'start_date' => now()->addDays(4),
            'due_date' => now()->addDays(7),
            'order' => 0,
            'created_by' => $designer->id,
        ]);
        $t3->assignees()->sync([$designer->id]);
        CustomFieldValue::create(['workspace_id' => $workspace->id, 'task_id' => $t3->id, 'custom_field_id' => $tierField->id, 'value' => 'Design']);

        // Gantt Dependencies: t2 waits on t1, t3 waits on t2
        TaskDependency::create([
            'workspace_id' => $workspace->id,
            'task_id' => $t2->id,
            'depends_on_task_id' => $t1->id,
            'type' => 'waiting_on',
        ]);
        TaskDependency::create([
            'workspace_id' => $workspace->id,
            'task_id' => $t3->id,
            'depends_on_task_id' => $t2->id,
            'type' => 'waiting_on',
        ]);

        // Assigned Comment requiring resolution
        TaskComment::create([
            'workspace_id' => $workspace->id,
            'task_id' => $t2->id,
            'user_id' => $admin->id,
            'assigned_to' => $designer->id,
            'is_resolved' => false,
            'body' => 'Please verify Kanban column spacing and status badge contrast before launch.',
        ]);

        // Time Entry logged on t2
        TimeEntry::create([
            'workspace_id' => $workspace->id,
            'task_id' => $t2->id,
            'user_id' => $admin->id,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subMinutes(45),
            'duration_seconds' => 4500,
            'description' => 'Implemented unified projection & Reverb events',
            'is_billable' => true,
        ]);

        session()->forget('current_workspace_id');
    }
}
