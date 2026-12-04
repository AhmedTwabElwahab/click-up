<?php

namespace App\Shared\Jobs;

use App\Shared\Models\ActivityLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecordActivityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $workspaceId,
        public ?int $userId,
        public string $subjectType,
        public int $subjectId,
        public string $subjectTitle,
        public string $event,
        public ?array $properties = null,
        public ?string $occurredAt = null,
    ) {}

    public function handle(): void
    {
        try {
            ActivityLog::withoutGlobalScope('workspace')->create([
                'workspace_id' => $this->workspaceId,
                'user_id' => $this->userId,
                'subject_type' => $this->subjectType,
                'subject_id' => $this->subjectId,
                'subject_title' => mb_substr($this->subjectTitle, 0, 255),
                'event' => $this->event,
                'properties' => $this->properties,
                'created_at' => $this->occurredAt ?? now()->toDateTimeString(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to persist activity log entry.', [
                'workspace_id' => $this->workspaceId,
                'subject_type' => $this->subjectType,
                'subject_id' => $this->subjectId,
                'event' => $this->event,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
