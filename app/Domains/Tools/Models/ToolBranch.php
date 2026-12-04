<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolBranch extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_branches';

    protected $fillable = [
        'name',
        'cost_center',
        'acc_number',
        'created_by',
        'updated_by',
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
