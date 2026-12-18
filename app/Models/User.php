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
use App\Support\Permissions;
use DomainException;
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

    /** True when nobody else could administer the system if this user went away. */
    public function isLastSuperAdmin(): bool
    {
        return $this->exists && $this->hasRole(Permissions::SUPER_ADMIN)
            && static::query()->whereKeyNot($this->getKey())->where('active', true)
                ->whereHas('roles', fn ($q) => $q->where('name', Permissions::SUPER_ADMIN))->doesntExist();
    }

    public function disconnectGoogle(): void
    {
        $this->forceFill(['google_id' => null, 'google_avatar' => null])->save();
    }

    /** booting(), not booted(): these guards must run before HasRoles detaches the roles of a deleted user. */
    protected static function booting(): void
    {
        static::deleting(fn (User $user) => $user->guardAgainstLockout('delete'));

        static::updating(function (User $user): void {
            if ($user->isDirty('active') && ! $user->active) {
                $user->guardAgainstLockout('deactivate');
            }
            // A changed email may mean a different person: the old Google link must not carry over.
            if ($user->isDirty('email') && ! $user->isDirty('google_id')) {
                $user->google_id = null;
                $user->google_avatar = null;
            }
        });
    }

    private function guardAgainstLockout(string $verb): void
    {
        if ($this->is(auth()->user())) {
            throw new DomainException("You cannot {$verb} your own account.");
        }
        if ($this->isLastSuperAdmin()) {
            throw new DomainException("You cannot {$verb} the last Super Admin.");
        }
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
