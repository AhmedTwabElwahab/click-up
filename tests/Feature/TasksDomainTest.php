<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Events\TaskCreatedEvent;
use App\Domains\Tasks\Events\TaskMovedEvent;
use App\Domains\Tasks\Events\TaskUpdatedEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class TasksDomainTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapList(string $slug = 'ws-main'): array
    {
        $user = User::factory()->create();
        $teammate = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);
        $workspace->users()->attach($teammate->id, ['role' => 'member']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Product', 'color' => '#7B68EE', 'icon' => 'layers', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Roadmap');
        $field = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Budget',
            'type' => 'currency',
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        return [$user, $teammate, $workspace, $list, $field];
    }

    public function test_create_task_and_enforces_one_level_subtask_depth(): void
    {
        Event::fake([TaskCreatedEvent::class]);
        [$user, $teammate, $workspace, $list, $field] = $this->bootstrapList('subtask-depth');

        $parentRes = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Build API Gateway',
                'priority' => 'high',
                'start_date' => '2026-12-05',
                'due_date' => '2026-12-10',
                'assignee_ids' => [$user->id, $teammate->id],
                'custom_fields' => [$field->id => '5000'],
            ])
            ->assertCreated();

        $parentId = $parentRes->json('task.id');

        Event::assertDispatched(TaskCreatedEvent::class, function (TaskCreatedEvent $event) use ($workspace, $list, $parentId): bool {
            $channels = $event->broadcastOn();

            return $event->task->id === $parentId
                && $event->broadcastAs() === 'TaskCreated'
                && $channels[0]->name === "private-workspace.{$workspace->id}.list.{$list->id}";
        });

        // 1-level subtask succeeds
        $subRes = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Write OpenAPI Spec',
                'parent_id' => $parentId,
            ])
            ->assertCreated();
        $subId = $subRes->json('task.id');

        // 2-level sub-subtask MUST fail with 422
        $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Nested Sub-Subtask Forbidden',
                'parent_id' => $subId,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_update_dates_move_status_dependencies_and_projection(): void
    {
        Event::fake([TaskCreatedEvent::class, TaskUpdatedEvent::class, TaskMovedEvent::class]);
        [$user, $teammate, $workspace, $list, $field] = $this->bootstrapList('projection-ws');
        $statuses = $list->statuses()->orderBy('order')->get();

        $taskA = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Design Database',
                'start_date' => '2026-12-05',
                'due_date' => '2026-12-07',
                'assignee_ids' => [$user->id],
                'custom_fields' => [$field->id => '1200'],
            ])->assertCreated()->json('task');

        $taskB = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Implement Models',
                'start_date' => '2026-12-08',
                'due_date' => '2026-12-12',
            ])->assertCreated()->json('task');

        // Date validation: due < start fails
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskA['id']}", [
                'start_date' => '2026-12-15',
                'due_date' => '2026-12-10',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['due_date']);

        // Valid date reschedule (Calendar/Gantt drag)
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskA['id']}", [
                'start_date' => '2026-12-06',
                'due_date' => '2026-12-09',
            ])
            ->assertOk();

        Event::assertDispatched(TaskUpdatedEvent::class, fn ($e) => $e->broadcastAs() === 'TaskUpdated');

        // Move task to In Progress status (Kanban drag)
        $inProgressId = $statuses[1]->id;
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskA['id']}/move", [
                'status_id' => $inProgressId,
                'order' => 0,
                'ordered_ids' => [$taskA['id']],
            ])
            ->assertOk()
            ->assertJsonPath('task.status_id', $inProgressId);

        Event::assertDispatched(TaskMovedEvent::class, fn ($e) => $e->broadcastAs() === 'TaskMoved');

        // Add dependency (Task B waiting_on Task A)
        $this->actingAs($user)
            ->postJson("/tasks/{$taskB['id']}/dependencies", [
                'depends_on_task_id' => $taskA['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();

        // Self-dependency rejected
        $this->actingAs($user)
            ->postJson("/tasks/{$taskB['id']}/dependencies", [
                'depends_on_task_id' => $taskB['id'],
                'type' => 'blocking',
            ])
            ->assertUnprocessable();

        // Single Source of Truth Projection
        $proj = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk()
            ->assertJsonStructure([
                'workspace_id',
                'list' => ['id', 'name'],
                'members',
                'statuses',
                'custom_fields',
                'tasks' => [
                    '*' => [
                        'id',
                        'title',
                        'status_id',
                        'subtasks',
                        'assignees',
                        'custom_field_values',
                        'dependencies',
                        'unresolved_comments_count',
                        'total_tracked_seconds',
                    ],
                ],
            ]);

        $this->assertCount(3, $proj->json('statuses'));
        $this->assertCount(1, $proj->json('custom_fields'));
        $this->assertCount(2, $proj->json('tasks'));

        // Deleting a status reassigns tasks cleanly
        $this->actingAs($user)
            ->deleteJson("/statuses/{$inProgressId}")
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertDatabaseHas('tasks', [
            'id' => $taskA['id'],
            'status_id' => $statuses[0]->id,
        ]);
    }

    public function test_projection_and_tasks_are_isolated_per_workspace(): void
    {
        [$userA] = $this->bootstrapList('tasks-iso-a');
        [$userB, , , $listB] = $this->bootstrapList('tasks-iso-b');

        $taskB = $this->actingAs($userB)
            ->postJson("/lists/{$listB->id}/tasks", ['title' => 'Private B Task'])
            ->assertCreated()
            ->json('task');

        // User A cannot view User B's list projection or update User B's task
        $this->actingAs($userA)
            ->getJson("/lists/{$listB->id}/projection")
            ->assertNotFound();

        $this->actingAs($userA)
            ->patchJson("/tasks/{$taskB['id']}", ['title' => 'Injected'])
            ->assertNotFound();
    }
}
