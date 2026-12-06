<?php

namespace App\Domains\Automation\Models;

use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskRecurrence extends Model
{
    use BelongsToWorkspace;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    public const WEEKDAY_ISO_MAP = [
        'mon' => 1,
        'tue' => 2,
        'wed' => 3,
        'thu' => 4,
        'fri' => 5,
        'sat' => 6,
        'sun' => 7,
    ];

    protected $fillable = [
        'workspace_id',
        'task_id',
        'frequency',
        'interval',
        'days_of_week',
        'day_of_month',
        'next_run_at',
        'last_run_at',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'interval' => 'integer',
            'days_of_week' => 'array',
            'day_of_month' => 'integer',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('next_run_at', '<=', now());
    }

    /**
     * Compute the next scheduled execution timestamp from `$from` (defaults to current `next_run_at` or now).
     */
    public function calculateNextRunAt(?Carbon $from = null): Carbon
    {
        $base = ($from ?? $this->next_run_at ?? now())->copy();
        $interval = max(1, (int) ($this->interval ?? 1));

        if ($this->frequency === 'daily') {
            return $base->addDays($interval);
        }

        if ($this->frequency === 'weekly') {
            $isoDays = collect($this->days_of_week ?? [])
                ->map(fn ($day) => self::WEEKDAY_ISO_MAP[strtolower((string) $day)] ?? null)
                ->filter()
                ->unique()
                ->sort()
                ->values();

            if ($isoDays->isEmpty()) {
                return $base->addWeeks($interval);
            }

            $currentIso = $base->dayOfWeekIso;
            $nextSameWeek = $isoDays->first(fn (int $iso) => $iso > $currentIso);

            if ($nextSameWeek !== null) {
                return $base->addDays($nextSameWeek - $currentIso);
            }

            $firstIso = (int) $isoDays->first();
            $weekStart = $base->copy()->startOfWeek(Carbon::MONDAY)->addWeeks($interval);

            return $weekStart
                ->addDays($firstIso - 1)
                ->setTime($base->hour, $base->minute, $base->second);
        }

        // Monthly (clamped safely so day 31 in Jan lands on Feb 28/29 without overflowing to March)
        $targetMonth = $base->copy()->startOfMonth()->addMonthsNoOverflow($interval);
        $desiredDay = $this->day_of_month ? (int) $this->day_of_month : $base->day;
        $clampedDay = min(max(1, $desiredDay), $targetMonth->daysInMonth);

        return $targetMonth
            ->day($clampedDay)
            ->setTime($base->hour, $base->minute, $base->second);
    }
}
