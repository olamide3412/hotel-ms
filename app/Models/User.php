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
}
