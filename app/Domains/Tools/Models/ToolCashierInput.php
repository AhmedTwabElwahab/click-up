<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolCashierInput extends Model
{
    use BelongsToWorkspace;

    protected $table = 'tool_cashier_inputs';

    protected $fillable = [
        'workspace_id',
        'branch_id',
        'cashier_number',
        'cash_value',
        'network_value',
        'sales_return',
        'bond_number',
        'input_date',
    ];

    protected function casts(): array
    {
        return [
            'cash_value' => 'decimal:2',
            'network_value' => 'decimal:2',
            'sales_return' => 'decimal:2',
            'input_date' => 'date:Y-m-d',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
