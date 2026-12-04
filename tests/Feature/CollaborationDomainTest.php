<?php

namespace Tests\Feature;

use App\Domains\Collaboration\Events\CommentAddedEvent;
use App\Domains\Collaboration\Events\CommentResolvedEvent;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CollaborationDomainTest extends TestCase
{
    use RefreshDatabase;

    private function createWorkspaceTask(string $slug): array
    {
        $owner = User::factory()->create();
        $reviewer = User::factory()->create();
        $workspace = Workspace::create([
            'name' => "Collab {$slug}",
            'slug' => $slug,
            'owner_id' => $owner->id,
        ]);
        $workspace->users()->attach($owner->id, ['role' => 'admin']);
        $workspace->users()->attach($reviewer->id, ['role' => 'member']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Design', 'color' => '#EC4899', 'icon' => 'palette', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Assets');
        session()->forget('current_workspace_id');

        $task = $this->actingAs($owner)
            ->postJson("/lists/{$list->id}/tasks", ['title' => 'Hero Banner Mockup'])
            ->assertCreated()
            ->json('task');

        return [$owner, $reviewer, $workspace, $list, $task];
    }

    public function test_upload_proofing_attachments_and_pin_comments_and_resolve_assigned_comments(): void
    {
        Storage::fake('local');
        Event::fake([CommentAddedEvent::class, CommentResolvedEvent::class]);

        [$owner, $reviewer, $workspace, $list, $task] = $this->createWorkspaceTask('proofing-flow');

        // Upload image attachment
        $image = UploadedFile::fake()->image('banner.png', 800, 600);
        $attachRes = $this->actingAs($owner)
            ->post("/tasks/{$task['id']}/attachments", ['file' => $image], ['Accept' => 'application/json'])
            ->assertCreated();

        $attachmentId = $attachRes->json('attachment.id');
        $this->assertTrue($attachRes->json('attachment.is_image'));
        Storage::disk('local')->assertExists($attachRes->json('attachment.file_path'));

        // Stream file authorized
        $this->actingAs($reviewer)
            ->get("/attachments/{$attachmentId}/file")
            ->assertOk();

        // Upload PDF attachment
        $pdf = UploadedFile::fake()->create('spec.pdf', 120, 'application/pdf');
        $pdfRes = $this->actingAs($owner)
            ->post("/tasks/{$task['id']}/attachments", ['file' => $pdf], ['Accept' => 'application/json'])
            ->assertCreated();
        $pdfId = $pdfRes->json('attachment.id');
        $this->assertTrue($pdfRes->json('attachment.is_pdf'));

        // Pin comment on PDF page 2 + assign to reviewer
        $pinCommentRes = $this->actingAs($owner)
            ->postJson("/tasks/{$task['id']}/comments", [
                'body' => 'Fix brand contrast on page 2 header',
                'assigned_to' => $reviewer->id,
                'attachment_id' => $pdfId,
                'pin_x' => 42.75,
                'pin_y' => 18.50,
                'page_number' => 2,
            ])
            ->assertCreated()
            ->assertJsonPath('comment.pin_x', 42.75)
            ->assertJsonPath('comment.page_number', 2)
            ->assertJsonPath('comment.is_resolved', false);

        $commentId = $pinCommentRes->json('comment.id');

        Event::assertDispatched(CommentAddedEvent::class, function (CommentAddedEvent $e) use ($workspace, $list, $commentId): bool {
            return $e->comment->id === $commentId
                && $e->comment->workspace_id === $workspace->id
                && $e->taskListId === $list->id;
        });

        // Coordinates out of 0..100 must fail
        $this->actingAs($owner)
            ->postJson("/tasks/{$task['id']}/comments", [
                'body' => 'Invalid pin',
                'attachment_id' => $attachmentId,
                'pin_x' => 150,
                'pin_y' => 10,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pin_x']);

        // Projection reflects unresolved_comments_count = 1 and attachments_count = 2
        $proj = $this->actingAs($owner)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();
        $this->assertSame(1, $proj->json('tasks.0.unresolved_comments_count'));
        $this->assertSame(2, $proj->json('tasks.0.attachments_count'));

        // Resolve assigned comment
        $this->actingAs($reviewer)
            ->patchJson("/comments/{$commentId}/resolve", ['is_resolved' => true])
            ->assertOk()
            ->assertJsonPath('comment.is_resolved', true)
            ->assertJsonPath('comment.resolved_by', $reviewer->id);

        Event::assertDispatched(CommentResolvedEvent::class, fn (CommentResolvedEvent $e) => $e->comment->id === $commentId && $e->comment->is_resolved === true);

        // Projection now reflects unresolved_comments_count = 0
        $projAfter = $this->actingAs($owner)
            ->getJson("/lists/{$list->id}/projection")
            ->assertOk();
        $this->assertSame(0, $projAfter->json('tasks.0.unresolved_comments_count'));

        // Reopen via toggle
        $this->actingAs($owner)
            ->patchJson("/comments/{$commentId}/resolve")
            ->assertOk()
            ->assertJsonPath('comment.is_resolved', false)
            ->assertJsonPath('comment.resolved_by', null);
    }

    public function test_attachments_and_comments_are_tenant_isolated(): void
    {
        Storage::fake('local');
        [$ownerA] = $this->createWorkspaceTask('collab-iso-a');
        [$ownerB, , , , $taskB] = $this->createWorkspaceTask('collab-iso-b');

        $attachB = $this->actingAs($ownerB)
            ->post("/tasks/{$taskB['id']}/attachments", [
                'file' => UploadedFile::fake()->image('secret.png'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('attachment');

        $commentB = $this->actingAs($ownerB)
            ->postJson("/tasks/{$taskB['id']}/comments", [
                'body' => 'Confidential note',
                'assigned_to' => $ownerB->id,
            ])
            ->assertCreated()
            ->json('comment');

        $this->actingAs($ownerA)->get("/attachments/{$attachB['id']}/file")->assertNotFound();
        $this->actingAs($ownerA)->patchJson("/comments/{$commentB['id']}/resolve")->assertNotFound();
    }
}
