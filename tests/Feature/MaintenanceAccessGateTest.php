<?php

namespace Tests\Feature;

use App\Domains\Hierarchy\Models\Workspace;
use App\Models\User;
use App\Shared\Support\MaintenanceAccessGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceAccessGateTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithWorkspace(string $email, string $password = 'secret1234'): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'password' => $password,
        ]);

        $workspace = Workspace::create([
            'name' => 'Test WS',
            'slug' => 'ws-'.md5($email),
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        return $user;
    }

    public function test_default_config_contains_admin_sedek_and_sara_allowlist(): void
    {
        $gate = app(MaintenanceAccessGate::class);
        $allowed = $gate->allowedEmails();

        $this->assertContains('admin@clickup.local', $allowed);
        $this->assertContains('sedek068@gmail.com', $allowed);
        $this->assertContains('sara@gmail.com', $allowed);
        $this->assertCount(3, $allowed);
    }

    public function test_allowed_emails_can_login_and_access_app_when_maintenance_gate_is_enabled(): void
    {
        config(['app.maintenance_access.enabled' => true]);

        $admin = $this->createUserWithWorkspace('admin@clickup.local');
        $sedek = $this->createUserWithWorkspace('sedek068@gmail.com');
        $sara = $this->createUserWithWorkspace('sara@gmail.com');

        // 1. Admin email login & access
        $this->post('/login', [
            'email' => 'admin@clickup.local',
            'password' => 'secret1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
        $this->get('/')->assertOk();
        $this->get('/tools')->assertOk();
        $this->post('/logout')->assertRedirect('/login');

        // 2. sedek068@gmail.com (case-insensitive check)
        $this->post('/login', [
            'email' => 'SEDEK068@GMAIL.COM',
            'password' => 'secret1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($sedek);
        $this->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');

        // 3. sara@gmail.com (case-insensitive check)
        $this->post('/login', [
            'email' => 'Sara@Gmail.com',
            'password' => 'secret1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($sara);
        $this->get('/')->assertOk();
        $this->get('/workspace/activity')->assertOk();
    }

    public function test_non_allowed_emails_are_blocked_on_login_and_register_with_maintenance_message(): void
    {
        config(['app.maintenance_access.enabled' => true]);

        $this->createUserWithWorkspace('outsider@example.com');

        // Login attempt blocked with 503 maintenance view and no session created
        $this->post('/login', [
            'email' => 'outsider@example.com',
            'password' => 'secret1234',
        ])
            ->assertStatus(503)
            ->assertSee('الموقع تحت الصيانة');

        $this->assertGuest();

        // JSON login attempt returns 503 JSON
        $this->postJson('/login', [
            'email' => 'outsider@example.com',
            'password' => 'secret1234',
        ])
            ->assertStatus(503)
            ->assertJsonPath('maintenance', true);

        // Register attempt with non-allowed email blocked and user NOT created
        $this->post('/register', [
            'name' => 'Blocked Signup',
            'email' => 'newperson@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])
            ->assertStatus(503)
            ->assertSee('الموقع تحت الصيانة');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'newperson@example.com']);
    }

    public function test_existing_authenticated_session_for_non_allowed_email_is_blocked_but_can_logout(): void
    {
        config(['app.maintenance_access.enabled' => true]);

        $outsider = $this->createUserWithWorkspace('member@company.com');

        // Web routes (workspace + global tools + dashboards) return 503 maintenance page
        $this->actingAs($outsider)
            ->get('/')
            ->assertStatus(503)
            ->assertSee('الموقع تحت الصيانة');

        $this->actingAs($outsider)
            ->get('/tools')
            ->assertStatus(503)
            ->assertSee('الموقع تحت الصيانة');

        $this->actingAs($outsider)
            ->get('/workspace/activity')
            ->assertStatus(503)
            ->assertSee('الموقع تحت الصيانة');

        // AJAX / JSON requests return structured 503 JSON
        $this->actingAs($outsider)
            ->getJson('/spaces')
            ->assertStatus(503)
            ->assertJsonPath('maintenance', true);

        // Blocked user can still log out to switch to an allowed account
        $this->actingAs($outsider)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_non_allowed_user_can_access_when_maintenance_gate_is_disabled(): void
    {
        config(['app.maintenance_access.enabled' => false]);

        $outsider = $this->createUserWithWorkspace('regular@company.com');

        $this->post('/login', [
            'email' => 'regular@company.com',
            'password' => 'secret1234',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($outsider);
        $this->get('/')->assertOk();
    }
}
