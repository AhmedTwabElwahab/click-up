<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolCashierUser extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_cashier_users';

    protected $fillable = [
        'workspace_id',
        'branch_id',
        'external_user_id',
        'cashier_number',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
