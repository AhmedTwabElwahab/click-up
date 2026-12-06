<?php

namespace App\Domains\Hierarchy\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    public const ROLES = ['admin', 'member', 'guest'];

    protected $fillable = ['name', 'slug', 'owner_id'];

    public function isOwner(User $user): bool
    {
        return (int) $this->owner_id === (int) $user->id;
    }

    public function isAdminOrOwner(User $user): bool
    {
        if ($this->isOwner($user)) {
            return true;
        }

        return $this->users()
            ->where('users.id', $user->id)
            ->wherePivot('role', 'admin')
            ->exists();
    }

    public function isMemberOrHigher(User $user): bool
    {
        if ($this->isOwner($user)) {
            return true;
        }

        return $this->users()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'member'])
            ->exists();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class)->orderBy('order');
    }
}
