<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Jobs\SyncAccessGroup;
use App\Support\TrustedDevices;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/** Never add a `role`/`roles` column or method here: HasRoles owns them. */
#[Fillable(['name', 'email', 'password', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->active !== false; // a deactivated user is locked out at once, whatever the sign-in route
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    protected static function booted(): void
    {
        // A new password or a reset/changed authenticator removes every trusted device.
        static::updated(function (User $user): void {
            if ($user->wasChanged(['password', 'app_authentication_secret'])) {
                TrustedDevices::revokeAll($user);
            }
            if ($user->wasChanged('active') && ! $user->active) {
                TrustedDevices::revokeAll($user);
            }
        });

        // Active users' emails are the Cloudflare Access allow list.
        static::saved(function (User $user): void {
            if ($user->wasRecentlyCreated || $user->wasChanged(['email', 'active'])) {
                SyncAccessGroup::dispatch();
            }
        });
        static::deleted(fn () => SyncAccessGroup::dispatch());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
        ];
    }
}
