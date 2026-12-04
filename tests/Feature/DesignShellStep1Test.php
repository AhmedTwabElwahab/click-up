<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignShellStep1Test extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_renders_design_pdf_shell_with_collapsible_sidebar_topbar_and_live_counts(): void
    {
        $user = User::factory()->create(['name' => 'Maya Chen']);
        $workspace = Workspace::create([
            'name' => 'Acme Studio',
            'slug' => 'acme-studio',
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
        $folder = Folder::create([
            'workspace_id' => $workspace->id,
            'space_id' => $space->id,
            'name' => 'Launch 2026',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Website launch', $folder->id);
        session()->forget('current_workspace_id');

        $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Design homepage'])
            ->assertCreated();

        $taskId = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Write launch copy'])
            ->assertCreated()
            ->json('task.id');

        $this->actingAs($user)
            ->postJson("/tasks/{$taskId}/comments", [
                'body' => 'Please review typography spacing',
                'assigned_to' => $user->id,
            ])
            ->assertCreated();

        $response = $this->actingAs($user)->get('/')->assertOk();

        $response->assertSee('data-shell-sidebar', false)
            ->assertSee('data-shell-topbar', false)
            ->assertSee('bg-surface-sidebar', false)
            ->assertSee('Quick search')
            ->assertSee('My tasks')
            ->assertSee('Assigned comments')
            ->assertSee('Help &amp; shortcuts', false)
            ->assertSee('Acme Studio')
            ->assertSee('Maya Chen')
            ->assertSee('Admin');

        $spacesRes = $this->actingAs($user)->getJson('/spaces')->assertOk();
        $this->assertSame(2, $spacesRes->json('spaces.0.folders.0.task_lists.0.tasks_count'));
    }
}
