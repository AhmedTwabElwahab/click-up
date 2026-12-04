<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolTransaction extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_transactions';

    protected $fillable = [
        'branch_id',
        'device_id',
        'amount',
        'transaction_date',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'transaction_date' => 'date:Y-m-d',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(ToolDevice::class, 'device_id');
    }
}
