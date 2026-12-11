<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'business_name',
        'email',
        'phone',
        'password',
        'forecast_horizon',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'forecast_horizon' => 'integer',
        ];
    }

    public function dataImports(): HasMany
    {
        return $this->hasMany(DataImport::class, 'uploaded_by');
    }

    public function watchedCommodities(): BelongsToMany
    {
        return $this->belongsToMany(Commodity::class, 'user_watchlists')->withTimestamps();
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function canManageAdmin(string $permission): bool
    {
        if (! $this->isAdmin() || ! $this->isActive()) {
            return false;
        }

        return match ($this->admin_role ?? 'super') {
            'super' => true,
            'data_ml' => in_array($permission, ['data', 'audit'], true),
            'support' => in_array($permission, ['users', 'audit'], true),
            default => false,
        };
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }
}
