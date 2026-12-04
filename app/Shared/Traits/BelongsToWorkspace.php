<?php

namespace App\Shared\Traits;

use App\Domains\Hierarchy\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder): void {
            $workspaceId = session('current_workspace_id');

            if ($workspaceId !== null) {
                $builder->where($builder->getModel()->getTable().'.workspace_id', (int) $workspaceId);
            }
        });

        static::creating(function (Model $model): void {
            if (empty($model->workspace_id)) {
                $workspaceId = session('current_workspace_id');
                if ($workspaceId !== null) {
                    $model->workspace_id = (int) $workspaceId;
                }
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
