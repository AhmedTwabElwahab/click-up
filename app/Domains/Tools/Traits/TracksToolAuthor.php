<?php

namespace App\Domains\Tools\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait TracksToolAuthor
{
    public static function bootTracksToolAuthor(): void
    {
        static::creating(function ($model): void {
            $userId = Auth::id();
            if ($userId) {
                if (empty($model->created_by)) {
                    $model->created_by = $userId;
                }
                if (empty($model->updated_by)) {
                    $model->updated_by = $userId;
                }
            }
        });

        static::updating(function ($model): void {
            $userId = Auth::id();
            if ($userId) {
                $model->updated_by = $userId;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
