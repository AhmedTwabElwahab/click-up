<?php

namespace App\Domains\Tools\Models;

use App\Shared\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class ToolAccountingEntry extends Model
{
    use BelongsToWorkspace;

    public const TYPE_NETWORK = 'network';

    public const TYPE_CASH = 'cash';

    protected $table = 'tool_accounting_entries';

    protected $fillable = [
        'workspace_id',
        'entry_type',
        'account_number',
        'analytical_account',
        'description',
        'debit_local',
        'credit_local',
        'currency',
        'cost_center',
        'due_date',
    ];

    protected function casts(): array
    {
        return [
            'debit_local' => 'decimal:2',
            'credit_local' => 'decimal:2',
            'due_date' => 'date:Y-m-d',
        ];
    }
}
