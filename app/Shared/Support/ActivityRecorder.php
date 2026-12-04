<?php

namespace App\Shared\Support;

use App\Shared\Jobs\RecordActivityJob;
use Illuminate\Support\Facades\Auth;

class ActivityRecorder
{
    public static function record(
        int $workspaceId,
        string $subjectType,
        int $subjectId,
        string $subjectTitle,
        string $event,
        ?array $properties = null,
        ?int $userId = null,
    ): void {
        if ($workspaceId <= 0) {
            return;
        }

        $actorId = $userId ?? Auth::id();

        RecordActivityJob::dispatch(
            workspaceId: $workspaceId,
            userId: $actorId ? (int) $actorId : null,
            subjectType: $subjectType,
            subjectId: $subjectId,
            subjectTitle: $subjectTitle !== '' ? $subjectTitle : "#{$subjectId}",
            event: $event,
            properties: $properties,
            occurredAt: now()->toDateTimeString(),
        );
    }
}
