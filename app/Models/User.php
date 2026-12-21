<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property Role $role
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'department', 'phone', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isPurchasing(): bool
    {
        return $this->role === Role::Purchasing;
    }

    public function isWarehouse(): bool
    {
        return $this->role === Role::Warehouse;
    }

    /** Cek apakah pengguna memiliki salah satu peran yang disebut. */
    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Pengguna aktif dengan peran tertentu (untuk mengirim notifikasi). */
    public function scopeActiveWithRole(Builder $query, Role ...$roles): Builder
    {
        return $query->where('is_active', true)->whereIn('role', array_map(fn (Role $r) => $r->value, $roles));
    }
}
