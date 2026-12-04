<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function bootstrapMobileWorkspace(): array
    {
        $admin = User::factory()->create(['name' => 'Maya Mobile']);
        $workspace = Workspace::create([
            'name' => 'Mobile Studio',
            'slug' => 'mobile-studio',
            'owner_id' => $admin->id,
        ]);
        $workspace->users()->attach($admin->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create([
            'workspace_id' => $workspace->id,
            'name' => 'Product',
            'color' => '#5B5CE6',
            'icon' => 'layers',
            'order' => 0,
        ]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Mobile Launch');
        CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Team',
            'type' => 'dropdown',
            'options' => ['Design', 'Engineering'],
            'order' => 0,
        ]);
        session()->forget('current_workspace_id');

        return [$workspace, $admin, $list];
    }

    public function test_workspace_shell_and_four_views_expose_mobile_first_responsive_structures(): void
    {
        [, $admin] = $this->bootstrapMobileWorkspace();

        $res = $this->actingAs($admin)->get('/')->assertOk();

        // 1. Off-canvas drawer + compact mobile sticky header + horizontal scrollable view tabs
        $res->assertSee('mobileSidebarOpen', false)
            ->assertSee('data-mobile-sidebar-backdrop', false)
            ->assertSee('data-mobile-menu-btn', false)
            ->assertSee('data-mobile-quick-add-btn', false)
            ->assertSee('overflow-x-auto no-scrollbar', false);

        // 2. List View mobile card-list hybrid + 44px timer touch target + collapsible custom fields
        $res->assertSee('data-mobile-task-card', false)
            ->assertSee('min-w-[44px] min-h-[44px]', false)
            ->assertSee('expandedMobileFields', false);

        // 3. Kanban horizontal snap scrolling on mobile
        $res->assertSee('snap-x snap-mandatory', false)
            ->assertSee('w-[85vw] sm:w-80', false)
            ->assertSee('snap-center', false);

        // 4. Calendar mobile agenda mode + Gantt touch-pan-x & sticky w-32 column
        $res->assertSee('listWeek', false)
            ->assertSee('data-mobile-calendar-agenda', false)
            ->assertSee('touch-pan-x', false)
            ->assertSee('sticky left-0', false)
            ->assertSee('w-32', false);

        // 5. Task Modal mobile bottom-sheet + 4 mobile tabs + Proofing touch stack
        $res->assertSee('data-task-mobile-tabs', false)
            ->assertSee('rounded-t-2xl', false)
            ->assertSee('@touchend="handleProofingTouchEnd($event)"', false)
            ->assertSee('h-[60vh]', false)
            ->assertSee('h-[40vh]', false);
    }

    public function test_members_and_activity_pages_use_mobile_responsive_cards_and_ios_safe_inputs(): void
    {
        [, $admin] = $this->bootstrapMobileWorkspace();

        $membersRes = $this->actingAs($admin)->get('/workspace/members')->assertOk();
        $membersRes->assertSee('hidden md:grid', false)
            ->assertSee('w-[95vw] max-w-md', false)
            ->assertSee('text-base sm:text-13', false);

        $activityRes = $this->actingAs($admin)->get('/workspace/activity')->assertOk();
        $activityRes->assertSee('grid-cols-1 sm:flex', false)
            ->assertSee('text-base sm:text-xs', false);
    }

    public function test_alpine_workspace_component_supports_touch_sortable_delay_touch_pins_and_preserves_delta_sync(): void
    {
        $js = file_get_contents(resource_path('js/components/listWorkspaceComponent.js'));

        $this->assertStringContainsString('mobileSidebarOpen', $js);
        $this->assertStringContainsString('delay: 150', $js);
        $this->assertStringContainsString('delayOnTouchOnly: true', $js);
        $this->assertStringContainsString('changedTouches', $js);
        $this->assertStringContainsString('handleProofingTouchEnd', $js);
        $this->assertStringContainsString('/sync?', $js);
    }
}
