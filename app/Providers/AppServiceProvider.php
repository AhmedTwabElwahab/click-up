<?php

namespace App\Providers;

use App\Domains\Automation\Observers\TaskObserver;
use App\Domains\Hierarchy\Models\Workspace;
use App\Domains\Hierarchy\Policies\WorkspaceMemberPolicy;
use App\Domains\Tasks\Models\Task;
use App\Domains\TimeTracking\Models\TimeEntry;
use App\Domains\TimeTracking\Policies\TimeEntryPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Schema::defaultStringLength(191);

        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::policy(Workspace::class, WorkspaceMemberPolicy::class);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);

        Task::observe(TaskObserver::class);

        $this->configureRateLimiting();
        $this->configureSlowQueryMonitoring();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth-attempts', function (Request $request): Limit {
            $key = Str::lower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('workspace-mutations', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            return Limit::perMinute(20)->by((string) ($request->user()?->id ?: $request->ip()));
        });
    }

    private function configureSlowQueryMonitoring(): void
    {
        DB::whenQueryingForLongerThan(500, function (Connection $connection, $event): void {
            Log::warning('Slow SQL query threshold exceeded.', [
                'connection' => $connection->getName(),
                'sql' => $event->sql ?? null,
                'time_ms' => $event->time ?? null,
            ]);
        });
    }
}
