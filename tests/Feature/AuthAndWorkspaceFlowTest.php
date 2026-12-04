<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class AuthAndWorkspaceFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_can_register_with_bootstrapped_workspace(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('ClickUp Core');
        $this->get('/register')->assertOk()->assertSee('Create Workspace');

        $this->post('/register', [
            'name' => 'Maya Founder',
            'workspace_name' => 'Maya Labs',
            'email' => 'maya@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertRedirect('/');

        $this->assertAuthenticated();

        $this->get('/')
            ->assertOk()
            ->assertSee('Maya Labs')
            ->assertSee('listWorkspaceComponent');

        $user = User::where('email', 'maya@example.com')->firstOrFail();
        $this->assertCount(1, $user->workspaces);
        $this->assertDatabaseHas('spaces', ['name' => 'General']);
        $this->assertDatabaseHas('task_lists', ['name' => 'Getting Started']);
        $this->assertDatabaseCount('statuses', 3);

        // Logout & Login again
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'maya@example.com',
            'password' => 'secret1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_workspace_creation_switching_and_channel_authorization(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $ws1 = Workspace::create(['name' => 'WS One', 'slug' => 'ws-one', 'owner_id' => $user->id]);
        $ws1->users()->attach($user->id, ['role' => 'admin']);

        $wsForeign = Workspace::create(['name' => 'Foreign WS', 'slug' => 'ws-foreign', 'owner_id' => $otherUser->id]);
        $wsForeign->users()->attach($otherUser->id, ['role' => 'admin']);

        // Create second workspace for user
        $ws2Res = $this->actingAs($user)
            ->postJson('/workspaces', ['name' => 'WS Two'])
            ->assertCreated();
        $ws2Id = $ws2Res->json('workspace.id');

        // Switch between ws1 and ws2
        $this->actingAs($user)
            ->postJson('/workspaces/switch', ['workspace_id' => $ws1->id])
            ->assertOk()
            ->assertJsonPath('workspace_id', $ws1->id);

        // Switching to foreign workspace is forbidden
        $this->actingAs($user)
            ->postJson('/workspaces/switch', ['workspace_id' => $wsForeign->id])
            ->assertForbidden();

        // Broadcast channel authorization check
        session(['current_workspace_id' => $ws1->id]);
        $space = Space::create(['workspace_id' => $ws1->id, 'name' => 'Core', 'color' => '#6366F1', 'icon' => 'layers', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Main List');
        session()->forget('current_workspace_id');

        $channels = Broadcast::getChannels();
        $callback = $channels['workspace.{workspaceId}.list.{listId}'];

        $this->assertTrue($callback($user, $ws1->id, $list->id));
        $this->assertFalse($callback($otherUser, $ws1->id, $list->id));
        $this->assertFalse($callback($user, $ws2Id, $list->id));
    }

    public function test_database_seeder_populates_complete_product_state_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // Idempotent second run

        $this->assertDatabaseHas('users', ['email' => 'admin@clickup.local']);
        $this->assertDatabaseHas('workspaces', ['slug' => 'acme-product-hq']);
        $this->assertDatabaseCount('spaces', 2);
        $this->assertDatabaseCount('task_dependencies', 2);
        $this->assertDatabaseCount('task_comments', 1);
        $this->assertDatabaseCount('time_entries', 1);

        $admin = User::where('email', 'admin@clickup.local')->firstOrFail();
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('Acme Product HQ');
    }
}
