<?php

namespace App\Support;

use App\Models\User;

/** One-time first-admin sign-up link. Only a SHA-256 hash of the token is stored, outside the web root. */
class AdminSetup
{
    private static function path(): string
    {
        return storage_path('app/private/admin-setup.json');
    }

    public static function adminExists(): bool
    {
        return User::role('Super Admin')->exists();
    }

    /** Creates a new link token (replacing any old one) and returns it in plain text once. */
    public static function issue(int $hours): string
    {
        $token = bin2hex(random_bytes(24));
        @mkdir(dirname(self::path()), 0700, true);
        file_put_contents(self::path(), json_encode([
            'hash' => hash('sha256', $token),
            'expires_at' => now()->addHours($hours)->timestamp,
        ]));
        @chmod(self::path(), 0600);

        return $token;
    }

    public static function valid(string $token): bool
    {
        if (! is_file(self::path()) || self::adminExists()) {
            return false;
        }
        $data = json_decode((string) file_get_contents(self::path()), true);

        return is_array($data)
            && ($data['expires_at'] ?? 0) > now()->timestamp
            && hash_equals((string) ($data['hash'] ?? ''), hash('sha256', $token));
    }

    public static function burn(): void
    {
        @unlink(self::path());
    }
}
