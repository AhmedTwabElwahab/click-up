<?php

namespace Tests\Feature;

use App\Domains\Collaboration\Models\TaskComment;
use App\Domains\Hierarchy\Actions\CreateTaskListAction;
use App\Domains\Hierarchy\Models\CustomField;
use App\Domains\Hierarchy\Models\Space;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Tasks\Models\CustomFieldValue;
use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_attached_to_responses(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Shared hosting / Cloudflare reverse proxy HTTPS detection attaches HSTS header
        $proxiedHttps = $this->withServerVariables(['HTTP_X_FORWARDED_PROTO' => 'https'])
            ->get('/login')
            ->assertOk();
        $proxiedHttps->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        // Outside local environment, login view must NOT leak seeded demo credentials
        $response->assertDontSee('admin@clickup.local');
    }

    public function test_login_endpoint_enforces_brute_force_rate_limit(): void
    {
        RateLimiter::clear('auth-attempts');

        $hit429 = false;
        for ($i = 0; $i < 12; $i++) {
            $res = $this->post('/login', [
                'email' => 'brute@example.com',
                'password' => 'wrong-password',
            ]);

            if ($res->getStatusCode() === 429) {
                $hit429 = true;
                break;
            }
        }

        $this->assertTrue($hit429, 'Expected auth-attempts rate limiter to return HTTP 429.');
    }

    public function test_list_projection_maintains_constant_query_budget_without_n_plus_one(): void
    {
        $user = User::factory()->create();
        $workspace = Workspace::create([
            'name' => 'Perf Studio',
            'slug' => 'perf-studio',
            'owner_id' => $user->id,
        ]);
        $workspace->users()->attach($user->id, ['role' => 'admin']);

        session(['current_workspace_id' => $workspace->id]);
        $space = Space::create(['workspace_id' => $workspace->id, 'name' => 'Scale', 'color' => '#5B5CE6', 'icon' => 'layers', 'order' => 0]);
        $list = app(CreateTaskListAction::class)->execute($space, 'Heavy List');
        $status = $list->statuses()->orderBy('order')->first();
        $field = CustomField::create([
            'workspace_id' => $workspace->id,
            'task_list_id' => $list->id,
            'name' => 'Type',
            'type' => 'dropdown',
            'options' => ['Design', 'Engineering'],
            'order' => 0,
        ]);

        // Create 15 parent tasks + 30 subtasks + assignees + custom fields + comments + time entries
        for ($i = 1; $i <= 15; $i++) {
            $task = Task::create([
                'workspace_id' => $workspace->id,
                'task_list_id' => $list->id,
                'status_id' => $status->id,
                'title' => "Parent Task {$i}",
                'order' => $i,
                'created_by' => $user->id,
            ]);
            $task->assignees()->attach($user->id);
            CustomFieldValue::create([
                'workspace_id' => $workspace->id,
                'task_id' => $task->id,
                'custom_field_id' => $field->id,
                'value' => 'Engineering',
            ]);
            TaskComment::create([
                'workspace_id' => $workspace->id,
                'task_id' => $task->id,
                'user_id' => $user->id,
                'assigned_to' => $user->id,
                'body' => "Review item {$i}",
            ]);
            TimeEntry::create([
                'workspace_id' => $workspace->id,
                'task_id' => $task->id,
                'user_id' => $user->id,
                'started_at' => now()->subMinutes(30),
                'ended_at' => now(),
                'duration_seconds' => 1800,
            ]);

            for ($s = 1; $s <= 2; $s++) {
                Task::create([
                    'workspace_id' => $workspace->id,
                    'task_list_id' => $list->id,
                    'parent_id' => $task->id,
                    'status_id' => $status->id,
                    'title' => "Subtask {$i}.{$s}",
                    'order' => $s,
                    'created_by' => $user->id,
                ]);
            }
        }
        session()->forget('current_workspace_id');

        // Prime auth + session once
        $this->actingAs($user)->getJson("/lists/{$list->id}/projection")->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($user)->getJson("/lists/{$list->id}/projection")->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(15, $response->json('tasks'));
        $this->assertLessThanOrEqual(
            18,
            count($queries),
            'Projection query count exceeded constant budget (possible N+1): '.count($queries).' queries.'
        );
    }

    public function test_vite_entry_bundle_is_code_split_under_size_budget(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $entry = $manifest['resources/js/app.js'] ?? null;

        $this->assertNotNull($entry, 'Vite manifest missing resources/js/app.js entry.');
        $entryFile = public_path('build/'.$entry['file']);
        $this->assertFileExists($entryFile);

        $entryBytes = filesize($entryFile);
        $this->assertLessThan(
            200 * 1024,
            $entryBytes,
            'Main entry bundle is too large ('.round($entryBytes / 1024, 1).' KB); heavy libraries must be lazy-loaded.'
        );

        $dynamicImports = $entry['dynamicImports'] ?? [];
        $this->assertNotEmpty($dynamicImports, 'Expected dynamic lazy chunks (Calendar, Gantt, Proofing, Echo) in manifest.');
    }
}
