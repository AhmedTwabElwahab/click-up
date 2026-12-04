<?php

namespace App\Domains\Collaboration\Models;

use App\Domains\Tasks\Models\Task;
use App\Models\User;
use App\Shared\Traits\BelongsToWorkspace;
use App\Shared\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attachment extends Model
{
    use BelongsToWorkspace, LogsActivity;

    protected $fillable = [
        'workspace_id',
        'task_id',
        'user_id',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
    ];

    protected $appends = ['url', 'is_image', 'is_pdf'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pinComments(): HasMany
    {
        return $this->hasMany(TaskComment::class, 'attachment_id')->oldest();
    }

    public function getUrlAttribute(): string
    {
        return route('attachments.file', ['attachment' => $this->id]);
    }

    public function getIsImageAttribute(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function getIsPdfAttribute(): bool
    {
        return $this->mime_type === 'application/pdf';
    }

    protected function activitySubjectType(): string
    {
        return 'Attachment';
    }

    protected function activitySubjectTitle(): string
    {
        return (string) $this->file_name;
    }

    protected function resolveActivityEntries(string $hook): array
    {
        $props = [
            'task_id' => $this->task_id,
            'mime_type' => $this->mime_type,
        ];

        if ($hook === 'created') {
            return [['event' => 'attachment_added', 'properties' => $props]];
        }

        if ($hook === 'deleted') {
            return [['event' => 'deleted', 'properties' => $props]];
        }

        return [];
    }
}
