<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;

class ToolAccountingEntry extends Model
{
    use TracksToolAuthor;

    public const TYPE_NETWORK = 'network';

    public const TYPE_CASH = 'cash';

    protected $table = 'tool_accounting_entries';

    protected $fillable = [
        'entry_type',
        'account_number',
        'analytical_account',
        'description',
        'debit_local',
        'credit_local',
        'currency',
        'cost_center',
        'due_date',
        'created_by',
        'updated_by',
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
