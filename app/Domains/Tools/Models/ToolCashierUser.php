<?php

namespace App\Domains\Tools\Models;

use App\Domains\Tools\Traits\TracksToolAuthor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ToolCashierUser extends Model
{
    use TracksToolAuthor;

    protected $table = 'tool_cashier_users';

    protected $fillable = [
        'branch_id',
        'external_user_id',
        'cashier_number',
        'created_by',
        'updated_by',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ToolBranch::class, 'branch_id');
    }
}
