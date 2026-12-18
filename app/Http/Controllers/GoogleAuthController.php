<?php

namespace App\Http\Controllers;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Continue with Google". Only people already listed (and active) in Users get in:
 * nothing is ever auto-created. The first sign-in links the Google account to that user.
 */
class GoogleAuthController extends Controller
{
    /** Session key: signed in with Google, so no authenticator set-up is forced. */
    public const SESSION = 'auth.google';

    public const ERROR = 'google_error';

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->fail(__('Google sign-in did not finish. Please try again.'));
        }

        $id = (string) $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));
        $verified = filter_var($google->user['email_verified'] ?? true, FILTER_VALIDATE_BOOL);
        $noAccount = __('No active Kairos ERP account found for this email. Contact an administrator.');
        if ($id === '' || $email === '' || ! $verified) {
            return $this->fail($noAccount);
        }

        $user = User::query()->where('google_id', $id)->first()
            ?? User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! $user->active) {
            return $this->fail($noAccount);
        }
        if (filled($user->google_id) && $user->google_id !== $id) {
            return $this->fail(__('This account is linked to a different Google account. Ask an administrator to disconnect it.'));
        }

        $user->forceFill(['google_id' => $id, 'google_avatar' => $google->getAvatar()])->save();

        Filament::auth()->login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, true);

        return redirect('/');
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('filament.admin.auth.login')->with(self::ERROR, $message);
    }
}
