<?php

namespace App\Models;

use App\Enums\RoleEnums;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    public function currentHotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class, 'current_hotel_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(Log::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_super_admin || $this->role === RoleEnums::SuperAdministrator->value;
    }

    public function isHotelManager(): bool
    {
        return $this->isSuperAdmin() || $this->role === RoleEnums::HotelManager->value;
    }

    public function isFrontDesk(): bool
    {
        return $this->isHotelManager() || $this->role === RoleEnums::FrontDesk->value;
    }

    /**
     * Resolve all permission names granted to this user via their assigned role.
     *
     * @return array<int, string>
     */
    public function getPermissionNames(): array
    {
        if ($this->isSuperAdmin()) {
            return \App\Support\PermissionCatalog::allPermissionNames();
        }

        $slug = strtolower(trim((string) $this->role));
        if ($slug === '') {
            return [];
        }

        $role = Role::with('permissions:id,name')->where('slug', $slug)->first();

        if ($role) {
            return $role->permissions->pluck('name')->all();
        }

        // Fallback for isolated tests or unseeded environments
        return \App\Support\PermissionCatalog::defaultPermissionsForSlug($slug);
    }

    /**
     * Return associative map [permission_name => true] for fast frontend/backend checks.
     *
     * @return array<string, bool>
     */
    public function getPermissionsMap(): array
    {
        $map = [];
        foreach ($this->getPermissionNames() as $name) {
            $map[$name] = true;
        }
        return $map;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->getPermissionNames(), true);
    }

    public function hasAnyPermission(array $permissions): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $granted = $this->getPermissionNames();
        foreach ($permissions as $perm) {
            if (in_array(trim($perm), $granted, true)) {
                return true;
            }
        }

        return false;
    }
}
