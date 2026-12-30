<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Model
{
    public const ROLE_MEMBER = 'member';

    public const ROLE_ADMIN = 'admin';

    protected $table = 'users';

    public $timestamps = false;

    /**
     * Only safe self-registration fields are fillable.
     * Assign privileged columns (`role`, `master_admin`, `verified`, `disabled`) explicitly.
     */
    protected $fillable = [
        'name',
        'email',
        'password_hash',
        'created_at',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected $casts = [
        'id' => 'integer',
        'master_admin' => 'boolean',
        'verified' => 'boolean',
        'disabled' => 'boolean',
        'created_at' => 'integer',
    ];

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isMasterAdmin(): bool
    {
        return $this->isAdmin() && (bool) $this->master_admin;
    }

    public function isVerified(): bool
    {
        return (bool) $this->verified;
    }

    public function isDisabled(): bool
    {
        return (bool) $this->disabled;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('disabled', false);
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('verified', true);
    }

    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_ADMIN);
    }

    public function scopeMembers(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_MEMBER);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(Grant::class, 'user_id');
    }

    public function device(): HasOne
    {
        return $this->hasOne(Device::class, 'user_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'user_id');
    }
}
