<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolBranch extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_branches';

    protected $fillable = [
        'workspace_id',
        'name',
        'cost_center',
        'acc_number',
    ];

    public function devices(): HasMany
    {
        return $this->hasMany(ToolDevice::class, 'branch_id');
    }

    public function cashierUsers(): HasMany
    {
        return $this->hasMany(ToolCashierUser::class, 'branch_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ToolTransaction::class, 'branch_id');
    }

    public function cashierInputs(): HasMany
    {
        return $this->hasMany(ToolCashierInput::class, 'branch_id');
    }

    public function cashierAudits(): HasMany
    {
        return $this->hasMany(ToolCashierAudit::class, 'branch_id');
    }
}
