<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\Task;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkspaceMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspaceWithRoles(): array
    {
        $owner = User::factory()->create(['name' => 'Owner User', 'email' => 'owner@acme.test']);
        $admin = User::factory()->create(['name' => 'Admin User', 'email' => 'admin@acme.test']);
        $member = User::factory()->create(['name' => 'Member User', 'email' => 'member@acme.test']);
        $guest = User::factory()->create(['name' => 'Guest User', 'email' => 'guest@acme.test']);

        $workspace = Workspace::create([
            'name' => 'Acme Core',
            'slug' => 'acme-core-members',
            'owner_id' => $owner->id,
        ]);

        $workspace->users()->attach([
            $owner->id => ['role' => 'admin'],
            $admin->id => ['role' => 'admin'],
            $member->id => ['role' => 'member'],
            $guest->id => ['role' => 'guest'],
        ]);

        return [$workspace, $owner, $admin, $member, $guest];
    }

    public function test_only_workspace_admins_or_owner_can_access_and_modify_members(): void
    {
        [$workspace, $owner, $admin, $member, $guest] = $this->createWorkspaceWithRoles();

        foreach ([$member, $guest] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->get('/workspace/members')
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->postJson('/workspace/members', [
                    'name' => 'Blocked Person',
                    'email' => 'blocked@acme.test',
                    'role' => 'member',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->patchJson("/workspace/members/{$member->id}/role", ['role' => 'admin'])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->deleteJson("/workspace/members/{$guest->id}")
                ->assertForbidden();
        }

        // Admin and Owner can view the Members & Roles Blade page
        $this->actingAs($admin)
            ->get('/workspace/members')
            ->assertOk()
            ->assertSee('workspaceMembers')
            ->assertSee('Members &amp; Roles', false)
            ->assertSee('Owner User');

        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee('Members &amp; Roles', false);

        // Regular member does NOT see Members & Roles link in sidebar
        $this->actingAs($member)
            ->get('/')
            ->assertOk()
            ->assertDontSee('Members &amp; Roles', false);
    }

    public function test_smart_user_addition_attaches_existing_creates_new_and_blocks_duplicates(): void
    {
        Notification::fake();
        [$workspace, $owner, $admin] = $this->createWorkspaceWithRoles();

        $existingOutside = User::factory()->create([
            'name' => 'Existing Dev',
            'email' => 'existing@acme.test',
        ]);

        // 1. Existing user is attached without creating a duplicate User record
        $this->actingAs($admin)
            ->postJson('/workspace/members', [
                'name' => 'Existing Dev',
                'email' => 'EXISTING@acme.test',
                'role' => 'member',
            ])
            ->assertCreated()
            ->assertJsonPath('was_created', false)
            ->assertJsonPath('member.id', $existingOutside->id)
            ->assertJsonPath('member.role', 'member');

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->id,
            'user_id' => $existingOutside->id,
            'role' => 'member',
        ]);

        // 2. Duplicate attachment rejected with 422
        $this->actingAs($admin)
            ->postJson('/workspace/members', [
                'name' => 'Existing Dev',
                'email' => 'existing@acme.test',
                'role' => 'admin',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        // 3. Brand new email creates user with random password, triggers reset notification, and attaches
        $newRes = $this->actingAs($owner)
            ->postJson('/workspace/members', [
                'name' => 'Brand New Designer',
                'email' => 'newbie@acme.test',
                'role' => 'guest',
            ])
            ->assertCreated()
            ->assertJsonPath('was_created', true)
            ->assertJsonPath('member.email', 'newbie@acme.test')
            ->assertJsonPath('member.role', 'guest');

        $newUser = User::findOrFail($newRes->json('member.id'));
        $this->assertNotEmpty($newUser->password);
        Notification::assertSentTo($newUser, ResetPassword::class);
    }

    public function test_owner_cannot_have_role_changed_or_be_removed(): void
    {
        [$workspace, $owner, $admin] = $this->createWorkspaceWithRoles();

        // Admin cannot downgrade or remove owner
        $this->actingAs($admin)
            ->patchJson("/workspace/members/{$owner->id}/role", ['role' => 'member'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->deleteJson("/workspace/members/{$owner->id}")
            ->assertForbidden();

        // Even owner cannot remove or demote themselves
        $this->actingAs($owner)
            ->patchJson("/workspace/members/{$owner->id}/role", ['role' => 'guest'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->deleteJson("/workspace/members/{$owner->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'role' => 'admin',
        ]);
    }

    public function test_update_role_and_remove_member_unassigns_open_tasks_only_in_current_workspace(): void
    {
        [$workspace, $owner, $admin, $member] = $this->createWorkspaceWithRoles();

        $outsider = User::factory()->create();

        // Cannot modify a user outside this workspace -> 404
        $this->actingAs($admin)
            ->patchJson("/workspace/members/{$outsider->id}/role", ['role' => 'admin'])
            ->assertNotFound();

        // Update member role from member -> admin
        $this->actingAs($owner)
            ->patchJson("/workspace/members/{$member->id}/role", ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('member.role', 'admin');

        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspace->id,
            'user_id' => $member->id,
            'role' => 'admin',
        ]);

        // Setup open & closed tasks assigned to $member in this workspace
        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Eng', 'color' => '#4F46E5', 'icon' => 'code', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Sprint');
        $statuses = $list->statuses()->orderBy('order')->get();
        $openStatus = $statuses->firstWhere('type', 'open');
        $closedStatus = $statuses->firstWhere('type', 'closed');

        $openTask = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'status_id' => $openStatus->id,
            'title' => 'Open Task',
            'order' => 0,
            'created_by' => $owner->id,
        ]);
        $openTask->assignees()->attach($member->id);

        $closedTask = Task::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'status_id' => $closedStatus->id,
            'title' => 'Completed Task',
            'order' => 1,
            'created_by' => $owner->id,
        ]);
        $closedTask->assignees()->attach($member->id);
        session()->forget('current_workspace_id');

        // Remove member -> detached from workspace_user AND unassigned from open task (closed task preserved)
        $this->actingAs($owner)
            ->deleteJson("/workspace/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true)
            ->assertJsonPath('unassigned_tasks_count', 1);

        $this->assertDatabaseMissing('workspace_user', [
            'workspace_id' => $workspace->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseMissing('task_assignees', [
            'task_id' => $openTask->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseHas('task_assignees', [
            'task_id' => $closedTask->id,
            'user_id' => $member->id,
        ]);
    }
}
