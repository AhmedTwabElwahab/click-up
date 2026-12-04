<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskDependencyGuardTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapList(string $slug = 'dep-guard'): array
    {
        $user = User::factory()->create(['name' => 'Dependency Tester']);
        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Engineering',
            'color' => '#5B5CE6',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Sprint Board');
        $statuses = $list->statuses()->orderBy('order')->get();
        session()->forget('current_workspace_id');

        return [$user, $workspace, $list, $statuses];
    }

    public function test_circular_dependencies_and_self_linking_are_rejected_with_422(): void
    {
        [$user, , $list] = $this->bootstrapList('dep-cycles');

        $taskA = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task A'])->assertCreated()->json('task');
        $taskB = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task B'])->assertCreated()->json('task');
        $taskC = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task C'])->assertCreated()->json('task');
        $taskD = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Task D'])->assertCreated()->json('task');

        // Self-linking rejected
        $this->actingAs($user)
            ->postJson("/tasks/{$taskA['id']}/dependencies", [
                'depends_on_task_id' => $taskA['id'],
                'type' => 'waiting_on',
            ])
            ->assertUnprocessable();

        // A waits on B (valid)
        $this->actingAs($user)
            ->postJson("/tasks/{$taskA['id']}/dependencies", [
                'depends_on_task_id' => $taskB['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();

        // Direct 2-node loop: B waits on A -> 422
        $this->actingAs($user)
            ->postJson("/tasks/{$taskB['id']}/dependencies", [
                'depends_on_task_id' => $taskA['id'],
                'type' => 'waiting_on',
            ])
            ->assertUnprocessable();

        // Cross-type 2-node loop: A blocking B (meaning B waits on A) -> 422
        $this->actingAs($user)
            ->postJson("/tasks/{$taskA['id']}/dependencies", [
                'depends_on_task_id' => $taskB['id'],
                'type' => 'blocking',
            ])
            ->assertUnprocessable();

        // B waits on C (valid chain A -> B -> C)
        $this->actingAs($user)
            ->postJson("/tasks/{$taskB['id']}/dependencies", [
                'depends_on_task_id' => $taskC['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();

        // Transitive 3-node loop: C waits on A -> 422
        $this->actingAs($user)
            ->postJson("/tasks/{$taskC['id']}/dependencies", [
                'depends_on_task_id' => $taskA['id'],
                'type' => 'waiting_on',
            ])
            ->assertUnprocessable();

        // Non-cyclic diamond: A -> D and C -> D are valid
        $this->actingAs($user)
            ->postJson("/tasks/{$taskA['id']}/dependencies", [
                'depends_on_task_id' => $taskD['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson("/tasks/{$taskC['id']}/dependencies", [
                'depends_on_task_id' => $taskD['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();
    }

    public function test_blocked_task_status_changes_return_409_conflict_until_forced_or_unblocked(): void
    {
        [$user, , $list, $statuses] = $this->bootstrapList('dep-409');
        $openStatus = $statuses->firstWhere('type', 'open');
        $inProgressStatus = $statuses->firstWhere('type', 'in_progress');
        $closedStatus = $statuses->firstWhere('type', 'closed');

        $taskA = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'Foundation Schema'])->assertCreated()->json('task');
        $taskB = $this->actingAs($user)->postJson("/lists/{$list->id}/tasks", ['title' => 'API Endpoints'])->assertCreated()->json('task');

        // Task B waits on Task A (Task A is still open)
        $this->actingAs($user)
            ->postJson("/tasks/{$taskB['id']}/dependencies", [
                'depends_on_task_id' => $taskA['id'],
                'type' => 'waiting_on',
            ])
            ->assertCreated();

        // Projection exposes is_blocked & blocking_tasks_count accurately
        $proj = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();

        $tasksById = collect($proj->json('tasks'))->keyBy('id');
        $this->assertFalse($tasksById[$taskA['id']]['is_blocked']);
        $this->assertSame(0, $tasksById[$taskA['id']]['blocking_tasks_count']);
        $this->assertTrue($tasksById[$taskB['id']]['is_blocked']);
        $this->assertSame(1, $tasksById[$taskB['id']]['blocking_tasks_count']);
        $this->assertSame('Foundation Schema', $tasksById[$taskB['id']]['blocking_tasks'][0]['title']);

        // Moving Task B to in_progress without force_override -> 409 Conflict
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}/move", [
                'status_id' => $inProgressStatus->id,
                'order' => 0,
            ])
            ->assertStatus(409)
            ->assertJsonPath('blocking_tasks.0.id', $taskA['id'])
            ->assertJsonPath('blocking_tasks.0.title', 'Foundation Schema')
            ->assertJsonPath('blocking_tasks.0.status_name', $openStatus->name);

        // Moving Task B to closed without force_override -> 409 Conflict
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}/move", [
                'status_id' => $closedStatus->id,
                'order' => 0,
            ])
            ->assertStatus(409)
            ->assertJsonPath('blocking_tasks.0.id', $taskA['id']);

        // Updating Task B non-status fields (even passing its unchanged status_id) succeeds with 200
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}", [
                'title' => 'API Endpoints v2',
                'status_id' => $openStatus->id,
            ])
            ->assertOk();

        // Updating Task B status_id to closed via PATCH /tasks/{task} without force_override -> 409 Conflict
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}", [
                'status_id' => $closedStatus->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('blocking_tasks.0.id', $taskA['id']);

        $this->assertDatabaseHas('tasks', [
            'id' => $taskB['id'],
            'status_id' => $openStatus->id,
        ]);

        // Passing force_override: true succeeds on PATCH /tasks/{task}
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}", [
                'status_id' => $closedStatus->id,
                'force_override' => true,
            ])
            ->assertOk()
            ->assertJsonPath('task.status_id', $closedStatus->id);

        // Reset Task B back to open, then close Task A -> Task B automatically becomes unblocked
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}/move", ['status_id' => $openStatus->id, 'order' => 0])
            ->assertOk();

        $sinceBeforeClose = now()->subSecond()->toIso8601String();
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskA['id']}/move", ['status_id' => $closedStatus->id, 'order' => 0])
            ->assertOk();

        // /sync returns Task B with is_blocked=false because closing Task A unblocked it
        $syncRes = $this->actingAs($user)
            ->getJson('/lists/'.$list->id.'/sync?since='.urlencode($sinceBeforeClose))
            ->assertOk();

        $syncedB = collect($syncRes->json('updated_tasks'))->firstWhere('id', $taskB['id']);
        $this->assertNotNull($syncedB);
        $this->assertFalse($syncedB['is_blocked']);
        $this->assertSame(0, $syncedB['blocking_tasks_count']);

        // Now moving Task B to closed succeeds WITHOUT force_override
        $this->actingAs($user)
            ->patchJson("/tasks/{$taskB['id']}/move", ['status_id' => $closedStatus->id, 'order' => 0])
            ->assertOk()
            ->assertJsonPath('task.status_id', $closedStatus->id);
    }

    public function test_workspace_views_expose_blocked_badges_and_dependency_warning_modal(): void
    {
        [$user] = $this->bootstrapList('dep-ui');

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('data-dependency-warning-modal', false)
            ->assertSee('هذه المهمة تنتظر اكتمال المهام التالية أولاً:')
            ->assertSee('إلغاء (Cancel)')
            ->assertSee('تأكيد الإغلاق رغم ذلك (Complete Anyway)')
            ->assertSee('Waiting on', false);
    }
}
