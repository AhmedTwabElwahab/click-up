<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\TaskList;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HierarchyDomainTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithWorkspace(string $slug): array
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "Workspace {$slug}",
            'slug' => $slug,
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return [$user, $workspace];
    }

    public function test_create_space_folder_list_with_default_statuses_and_custom_fields(): void
    {
        [$user, $workspace] = $this->createUserWithWorkspace('alpha');

        $spaceRes = $this->actingAs($user)
            ->postJson('/spaces', ['name' => 'Engineering', 'color' => '#6366F1', 'icon' => 'code'])
            ->assertCreated();

        $spaceId = $spaceRes->json('space.id');
        $this->assertDatabaseHas('spaces', [
            'id' => $spaceId,
            'workspace_id' => $workspace->id,
            'name' => 'Engineering',
        ]);

        $folderRes = $this->actingAs($user)
            ->postJson("/spaces/{$spaceId}/folders", ['name' => 'Backend'])
            ->assertCreated();
        $folderId = $folderRes->json('folder.id');

        $listRes = $this->actingAs($user)
            ->postJson("/spaces/{$spaceId}/lists", ['name' => 'Sprint 1', 'folder_id' => $folderId])
            ->assertCreated();
        $listId = $listRes->json('list.id');

        $this->assertCount(3, $listRes->json('list.statuses'));
        $this->assertSame(['To Do', 'In Progress', 'Complete'], array_column($listRes->json('list.statuses'), 'name'));

        $this->actingAs($user)
            ->postJson("/lists/{$listId}/statuses", ['name' => 'QA Review', 'color' => '#F59E0B', 'type' => 'in_progress'])
            ->assertCreated()
            ->assertJsonPath('status.name', 'QA Review');

        $this->actingAs($user)
            ->postJson("/lists/{$listId}/custom-fields", [
                'name' => 'Client Tier',
                'type' => 'dropdown',
                'options' => ['Enterprise', 'Pro', 'Starter'],
            ])
            ->assertCreated()
            ->assertJsonPath('custom_field.options', ['Enterprise', 'Pro', 'Starter']);

        $indexRes = $this->actingAs($user)->getJson('/spaces')->assertOk();
        $this->assertCount(1, $indexRes->json('spaces'));
        $this->assertCount(1, $indexRes->json('spaces.0.folders.0.task_lists'));
    }

    public function test_reorder_hierarchy_updates_order_atomically(): void
    {
        [$user, $workspace] = $this->createUserWithWorkspace('reorder-ws');
        session(['current_workspace_id' => $workspace->id]);

        $s1 = Space::create(['name' => 'First', 'order' => 0]);
        $s2 = Space::create(['name' => 'Second', 'order' => 1]);
        $s3 = Space::create(['name' => 'Third', 'order' => 2]);

        $this->actingAs($user)
            ->patchJson('/spaces/reorder', ['ids' => [$s3->id, $s1->id, $s2->id]])
            ->assertOk();

        $this->assertSame(0, $s3->fresh()->order);
        $this->assertSame(1, $s1->fresh()->order);
        $this->assertSame(2, $s2->fresh()->order);
    }

    public function test_strict_multi_tenancy_isolation_blocks_cross_workspace_access(): void
    {
        [$userA, $wsA] = $this->createUserWithWorkspace('tenant-a');
        [$userB, $wsB] = $this->createUserWithWorkspace('tenant-b');

        $spaceB = Space::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsB->id,
            'name' => 'Secret Space B',
            'color' => '#EF4444',
            'icon' => 'lock',
            'order' => 0,
        ]);

        $folderB = Folder::withoutGlobalScope('workspace')->create([
            'workspace_id' => $wsB->id,
            'space_id' => $spaceB->id,
            'name' => 'Secret Folder B',
            'order' => 0,
        ]);

        session(['current_workspace_id' => $wsB->id]);
        $listB = app(CreateTaskListAction::class)->execute($spaceB, 'Secret List B', $folderB->id);
        $fieldB = CustomField::create([
            'workspace_id' => $wsB->id,
            'task_list_id' => $listB->id,
            'name' => 'Secret Budget',
            'type' => 'currency',
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        // User A attempting to switch header to Workspace B gets 403
        $this->actingAs($userA)
            ->getJson('/spaces', ['X-Workspace-Id' => (string) $wsB->id])
            ->assertForbidden();

        // User A querying /spaces sees 0 spaces (cannot see Workspace B's space)
        $this->actingAs($userA)
            ->getJson('/spaces')
            ->assertOk()
            ->assertJsonCount(0, 'spaces');

        // User A attempting to mutate Workspace B entities gets 404 due to BelongsToWorkspace global scope before SubstituteBindings
        $this->actingAs($userA)
            ->patchJson("/spaces/{$spaceB->id}", ['name' => 'Hacked'])
            ->assertNotFound();

        $this->actingAs($userA)
            ->patchJson("/folders/{$folderB->id}", ['name' => 'Hacked'])
            ->assertNotFound();

        $this->actingAs($userA)
            ->patchJson("/lists/{$listB->id}", ['name' => 'Hacked'])
            ->assertNotFound();

        $this->actingAs($userA)
            ->deleteJson("/custom-fields/{$fieldB->id}")
            ->assertNotFound();

        $this->assertSame('Secret Space B', Space::withoutGlobalScope('workspace')->find($spaceB->id)->name);
        $this->assertNotNull(TaskList::withoutGlobalScope('workspace')->find($listB->id));
    }
}
