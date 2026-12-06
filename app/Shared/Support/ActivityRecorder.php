<?php

namespace App\Shared\Support;

use App\Shared\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

class ActivityRecorder
{
    public static function record(
        ?int $workspaceId,
        string $subjectType,
        int $subjectId,
        string $subjectTitle,
        string $event,
        ?array $properties = null,
        ?int $userId = null,
        bool $systemActor = false,
    ): void {
        if ($workspaceId !== null && $workspaceId <= 0) {
            return;
        }

        $actorId = $systemActor ? null : ($userId ?? Auth::id());
        $resolvedUserId = $actorId ? (int) $actorId : null;
        $resolvedTitle = mb_substr($subjectTitle !== '' ? $subjectTitle : "#{$subjectId}", 0, 255);
        $occurredAt = now()->toDateTimeString();

        // Execute post-response via Laravel 11 defer() — zero blocking overhead, zero queue daemon required
        defer(function () use (
            $workspaceId,
            $resolvedUserId,
            $subjectType,
            $subjectId,
            $resolvedTitle,
            $event,
            $properties,
            $occurredAt,
        ): void {
            try {
                ActivityLog::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $workspaceId,
                    'user_id' => $resolvedUserId,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'subject_title' => $resolvedTitle,
                    'event' => $event,
                    'properties' => $properties,
                    'created_at' => $occurredAt,
                ]);
            } catch (Throwable $exception) {
                Log::error('Failed to persist deferred activity log entry.', [
                    'workspace_id' => $workspaceId,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'event' => $event,
                    'error' => $exception->getMessage(),
                ]);
            }
        });
    }
}
