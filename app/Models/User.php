<?php

namespace App\Models;

use App\Support\SecurityAudit;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication
{
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'role',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
        'has_email_authentication',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
        'remember_token',
    ];

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isGestionnaire(): bool
    {
        return $this->role === 'gestionnaire';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'admin') {
            return in_array($this->role, ['super_admin', 'admin', 'gestionnaire']) || $this->is_admin;
        }

        return false;
    }

    /**
     * App Authentication (TOTP) implementations
     */
    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(?string $secret): void
    {
        $this->forceFill([
            'app_authentication_secret' => $secret,
        ])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * App Authentication Recovery Codes implementations
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(?array $codes): void
    {
        $this->forceFill([
            'app_authentication_recovery_codes' => $codes,
        ])->save();
    }

    /**
     * Email Authentication implementations
     */
    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->forceFill([
            'has_email_authentication' => $condition,
        ])->save();
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret) || $this->has_email_authentication;
    }

    public function hasFortiTokenEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    public function resetFortiToken(): void
    {
        $this->forceFill([
            'app_authentication_secret' => null,
            'app_authentication_recovery_codes' => null,
            'has_email_authentication' => false,
        ])->save();
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (blank($user->role)) {
                $user->role = 'gestionnaire';
            }

            if (auth()->check() && ! auth()->user()->isSuperAdmin()) {
                if (in_array($user->role, ['super_admin', 'admin'], true)) {
                    $user->role = 'gestionnaire';
                }
            }
        });

        static::updating(function (User $user) {
            if (auth()->check() && ! auth()->user()->isSuperAdmin() && $user->isDirty('role')) {
                $originalRole = $user->getOriginal('role');
                $isOwnAdminProfile = $user->id === auth()->id() && $originalRole === 'admin';
                if (! $isOwnAdminProfile && in_array($user->role, ['super_admin', 'admin'], true)) {
                    $user->role = $originalRole ?: 'gestionnaire';
                }
            }
        });

        static::saving(function (User $user) {
            if (in_array($user->role, ['super_admin', 'admin'], true)) {
                $user->is_admin = true;
            } else {
                $user->is_admin = false;
            }
        });

        static::created(function (User $user) {
            SecurityAudit::log('user_created', [
                'target_user_id' => $user->id,
                'target_email' => $user->email,
                'target_role' => $user->role,
            ]);
        });

        static::updated(function (User $user) {
            if ($user->wasChanged('role')) {
                SecurityAudit::log('user_role_updated', [
                    'target_user_id' => $user->id,
                    'target_email' => $user->email,
                    'old_role' => $user->getOriginal('role'),
                    'new_role' => $user->role,
                ]);
            }
        });

        static::deleted(function (User $user) {
            SecurityAudit::log('user_deleted', [
                'target_user_id' => $user->id,
                'target_email' => $user->email,
                'target_role' => $user->role,
            ]);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }
}

