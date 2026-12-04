<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolCashierAudit extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_cashier_audits';

    protected $fillable = [
        'branch_id',
        'external_user_id',
        'cashier_number',
        'balance',
        'audit_date',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:2',
            'audit_date' => 'date:Y-m-d',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
