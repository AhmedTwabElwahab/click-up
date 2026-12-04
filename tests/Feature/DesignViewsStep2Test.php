<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignViewsStep2Test extends TestCase
{
    use RefreshDatabase;

    public function test_step2_list_and_board_views_render_with_projection_comments_count(): void
    {
        $user = User::factory()->create(['name' => 'Maya Chen']);
        $workspace = Workspace::create([
            'name' => 'Acme Studio',
            'slug' => 'acme-step2',
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Product',
            'color' => '#5B5CE6',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Website launch');
        $typeField = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Type',
            'type' => 'dropdown',
            'options' => ['Design', 'Engineering', 'Content'],
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        $taskId = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Design homepage',
                'priority' => 'high',
                'due_date' => '2026-12-10',
                'assignee_ids' => [$user->id],
                'custom_fields' => [$typeField->id => 'Design'],
            ])
            ->assertCreated()
            ->json('task.id');

        // 1 normal comment + 1 assigned comment => comments_count = 2, unresolved_comments_count = 1
        $this->actingAs($user)
            ->postJson("/tasks/{$taskId}/comments", ['body' => 'General update'])
            ->assertCreated();
        $this->actingAs($user)
            ->postJson("/tasks/{$taskId}/comments", [
                'body' => 'Check hero spacing',
                'assigned_to' => $user->id,
            ])
            ->assertCreated();

        $proj = $this->actingAs($user)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();

        $this->assertSame(2, $proj->json('tasks.0.comments_count'));
        $this->assertSame(1, $proj->json('tasks.0.unresolved_comments_count'));

        // Verify Step 2 UI toolbar, tabs, List View, and Board View markers render cleanly
        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('data-view-list', false)
            ->assertSee('data-view-board', false)
            ->assertSee('Group: Status')
            ->assertSee('Search tasks')
            ->assertSee('+ Fields')
            ->assertSee('Add task')
            ->assertSee('Task name')
            ->assertSee('Due date');
    }
}
