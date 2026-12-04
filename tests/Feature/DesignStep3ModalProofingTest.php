<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesignStep3ModalProofingTest extends TestCase
{
    use RefreshDatabase;

    public function test_step3_calendar_gantt_task_modal_and_proofing_lightbox_render_and_bind_data(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['name' => 'Maya Chen']);
        $workspace = Workspace::create([
            'name' => 'Acme Studio',
            'slug' => 'acme-step3',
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
        session()->forget('current_workspace_id');

        $taskId = $this->actingAs($user)
            ->postJson("/lists/{$list->id}/tasks", [
                'title' => 'Design homepage',
                'start_date' => '2026-12-04',
                'due_date' => '2026-12-10',
                'priority' => 'high',
            ])
            ->assertCreated()
            ->json('task.id');

        $pdfId = $this->actingAs($user)
            ->post("/tasks/{$taskId}/attachments", [
                'file' => UploadedFile::fake()->create('Homepage exploration.pdf', 240, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('attachment.id');

        $this->actingAs($user)
            ->postJson("/tasks/{$taskId}/comments", [
                'body' => 'Give the headline more breathing room',
                'assigned_to' => $user->id,
                'attachment_id' => $pdfId,
                'pin_x' => 54.25,
                'pin_y' => 32.10,
                'page_number' => 1,
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->postJson("/tasks/{$taskId}/timer/start")
            ->assertCreated();

        // Task detail API carries all Step 3 modal & proofing datasets
        $this->actingAs($user)
            ->getJson("/tasks/{$taskId}")
            ->assertOk()
            ->assertJsonCount(1, 'task.attachments')
            ->assertJsonCount(1, 'task.comments')
            ->assertJsonCount(1, 'task.time_entries');

        // Verify Step 3 Calendar, Gantt, Task Detail Modal, and Dark Proofing Lightbox markers
        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('data-view-calendar', false)
            ->assertSee('Workspace time zone')
            ->assertSee('data-view-gantt', false)
            ->assertSee('Drag task edges to adjust dates')
            ->assertSee('data-task-modal', false)
            ->assertSee('TIME TRACKING')
            ->assertSee('Add Manual Time')
            ->assertSee('Open proofing')
            ->assertSee('Copy link')
            ->assertSee('data-proofing-lightbox', false)
            ->assertSee('Pinned comments')
            ->assertSee('Add pin')
            ->assertSee('Click anywhere to leave feedback');
    }
}
