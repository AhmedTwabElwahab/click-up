<?php

namespace Tests\Feature;

use App\Domains\Collaboration\Events\CommentUpdatedEvent;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Events\HierarchyUpdatedEvent;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Folder;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class HierarchyCrudAndCommentEditTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapHierarchy(string $slug = 'crud-ws'): array
    {
        $owner = User::factory()->create(['name' => 'Owner Maya']);
        $admin = User::factory()->create(['name' => 'Admin Alex']);
        $member = User::factory()->create(['name' => 'Member Leo']);

        $workspace = Workspace::create([
            'name' => "WS {$slug}",
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
        $workspace->users()->attach([
            $owner->id => ['role' => 'admin'],
            $admin->id => ['role' => 'admin'],
            $member->id => ['role' => 'member'],
        ]);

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
        CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Type',
            'type' => 'text',
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        return [$workspace, $owner, $admin, $member, $space, $folder, $list];
    }

    public function test_only_workspace_admin_or_owner_can_rename_or_delete_hierarchy_items(): void
    {
        [$workspace, $owner, $admin, $member, $space, $folder, $list] = $this->bootstrapHierarchy('perm-check');

        // Member is blocked (403) on rename & delete across Space, Folder, TaskList
        $this->actingAs($member)->patchJson("/spaces/{$space->id}", ['name' => 'No'])->assertForbidden();
        $this->actingAs($member)->deleteJson("/spaces/{$space->id}")->assertForbidden();
        $this->actingAs($member)->patchJson("/folders/{$folder->id}", ['name' => 'No'])->assertForbidden();
        $this->actingAs($member)->deleteJson("/folders/{$folder->id}")->assertForbidden();
        $this->actingAs($member)->patchJson("/lists/{$list->id}", ['name' => 'No'])->assertForbidden();
        $this->actingAs($member)->deleteJson("/lists/{$list->id}")->assertForbidden();

        // Admin can rename and broadcasts HierarchyUpdatedEvent on private-workspace.{id}
        Event::fake([HierarchyUpdatedEvent::class]);

        $this->actingAs($admin)
            ->patchJson("/spaces/{$space->id}", ['name' => 'Core Product'])
            ->assertOk()
            ->assertJsonPath('space.name', 'Core Product');

        $this->actingAs($admin)
            ->patchJson("/folders/{$folder->id}", ['name' => 'Q4 Launch'])
            ->assertOk()
            ->assertJsonPath('folder.name', 'Q4 Launch');

        $this->actingAs($admin)
            ->patchJson("/lists/{$list->id}", ['name' => 'Web Launch'])
            ->assertOk()
            ->assertJsonPath('list.name', 'Web Launch');

        Event::assertDispatched(HierarchyUpdatedEvent::class, function (HierarchyUpdatedEvent $event) use ($workspace): bool {
            return $event->workspaceId === $workspace->id
                && $event->broadcastAs() === 'HierarchyUpdated'
                && $event->broadcastOn()[0]->name === "private-workspace.{$workspace->id}";
        });
    }

    public function test_safe_cascade_deletions_for_list_folder_and_space(): void
    {
        Event::fake([HierarchyUpdatedEvent::class]);

        // 1. Delete TaskList cascades tasks, statuses, custom_fields
        [$ws1, $owner1, , , , , $list1] = $this->bootstrapHierarchy('cascade-list');
        $task1Id = $this->actingAs($owner1)->postJson("/lists/{$list1->id}/tasks", ['title' => 'T1'])->assertCreated()->json('task.id');
        $this->actingAs($owner1)->postJson("/lists/{$list1->id}/tasks", ['title' => 'Sub1', 'parent_id' => $task1Id])->assertCreated();

        $this->actingAs($owner1)->deleteJson("/lists/{$list1->id}")->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('task_lists', ['id' => $list1->id]);
        $this->assertDatabaseMissing('tasks', ['task_list_id' => $list1->id]);
        $this->assertDatabaseMissing('statuses', ['task_list_id' => $list1->id]);
        $this->assertDatabaseMissing('custom_fields', ['task_list_id' => $list1->id]);

        // 2. Delete Folder cascades nested TaskLists and Tasks (does NOT orphan lists)
        [$ws2, $owner2, , , , $folder2, $list2] = $this->bootstrapHierarchy('cascade-folder');
        $this->actingAs($owner2)->postJson("/lists/{$list2->id}/tasks", ['title' => 'Folder Task'])->assertCreated();

        $this->actingAs($owner2)->deleteJson("/folders/{$folder2->id}")->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('folders', ['id' => $folder2->id]);
        $this->assertDatabaseMissing('task_lists', ['id' => $list2->id]);
        $this->assertDatabaseMissing('tasks', ['task_list_id' => $list2->id]);

        // 3. Delete Space cascades nested Folders, TaskLists, and Tasks
        [$ws3, $owner3, , , $space3, $folder3, $list3] = $this->bootstrapHierarchy('cascade-space');
        $this->actingAs($owner3)->postJson("/lists/{$list3->id}/tasks", ['title' => 'Space Task'])->assertCreated();

        $this->actingAs($owner3)->deleteJson("/spaces/{$space3->id}")->assertOk()->assertJsonPath('deleted', true);
        $this->assertDatabaseMissing('spaces', ['id' => $space3->id]);
        $this->assertDatabaseMissing('folders', ['id' => $folder3->id]);
        $this->assertDatabaseMissing('task_lists', ['id' => $list3->id]);
        $this->assertDatabaseMissing('tasks', ['task_list_id' => $list3->id]);
    }

    public function test_comment_editing_enforces_strict_author_ownership_sets_edited_at_and_broadcasts(): void
    {
        Event::fake([CommentUpdatedEvent::class]);
        [$workspace, $owner, $admin, $member, , , $list] = $this->bootstrapHierarchy('comment-edit');

        $taskId = $this->actingAs($owner)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Hero Review'])
            ->assertCreated()
            ->json('task.id');

        $comment = $this->actingAs($member)
            ->postJson("/tasks/{$taskId}/comments", ['body' => 'Original comment text'])
            ->assertCreated()
            ->json('comment');

        $this->assertNull($comment['edited_at']);

        // Workspace admin & owner CANNOT edit member's comment -> 403 Forbidden
        $this->actingAs($admin)
            ->patchJson("/comments/{$comment['id']}", ['body' => 'Admin tampered text'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->patchJson("/comments/{$comment['id']}", ['body' => 'Owner tampered text'])
            ->assertForbidden();

        $this->assertDatabaseHas('task_comments', [
            'id' => $comment['id'],
            'body' => 'Original comment text',
            'edited_at' => null,
        ]);

        // Original author CAN edit -> 200 OK, sets edited_at, broadcasts CommentUpdatedEvent
        $updated = $this->actingAs($member)
            ->patchJson("/comments/{$comment['id']}", ['body' => 'Refined comment text'])
            ->assertOk()
            ->assertJsonPath('comment.body', 'Refined comment text');

        $this->assertNotNull($updated->json('comment.edited_at'));

        Event::assertDispatched(CommentUpdatedEvent::class, function (CommentUpdatedEvent $e) use ($workspace, $list, $comment): bool {
            return $e->comment->id === $comment['id']
                && $e->broadcastAs() === 'CommentUpdated'
                && $e->broadcastOn()[0]->name === "private-workspace.{$workspace->id}.list.{$list->id}";
        });

        // Workspace broadcast channel authorization check
        $outsider = User::factory()->create();
        $channels = Broadcast::getChannels();
        $this->assertArrayHasKey('workspace.{workspaceId}', $channels);
        $this->assertTrue($channels['workspace.{workspaceId}']($member, $workspace->id));
        $this->assertFalse($channels['workspace.{workspaceId}']($outsider, $workspace->id));

        // UI renders Delete confirmation modal & Comment edit markers
        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee('data-delete-hierarchy-modal', false)
            ->assertSee('data-comment-edit-btn', false)
            ->assertSee('(edited)');
    }
}
