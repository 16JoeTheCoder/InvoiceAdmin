<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A read-only key for the REST API and the MCP endpoint. Only a SHA-256 hash is stored;
 * the full token is shown once, when the key is made.
 */
class ApiKey extends Model
{
    public const SCOPES = [
        'invoices:read' => 'Invoices and their lines',
        'customers:read' => 'Customers',
        'products:read' => 'Products, prices and stock',
        'reports:read' => 'Business summary (sales, receivables, overdue)',
    ];

    protected $fillable = ['name', 'prefix', 'token_hash', 'scopes_json', 'created_by', 'last_used_at', 'use_count', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'scopes_json' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return array{0: self, 1: string} the saved key and its one-time plain token */
    public static function issue(string $name, array $scopes, ?Carbon $expiresAt = null, ?int $userId = null): array
    {
        $prefix = 'kai_'.Str::lower(Str::random(8));
        $token = $prefix.'_'.Str::random(40);
        $key = static::query()->create([
            'name' => $name,
            'prefix' => $prefix,
            'token_hash' => hash('sha256', $token),
            'scopes_json' => array_values(array_intersect(array_keys(self::SCOPES), $scopes)),
            'created_by' => $userId,
            'expires_at' => $expiresAt,
        ]);

        return [$key, $token];
    }

    public static function findActive(?string $token): ?self
    {
        if (! is_string($token) || ! preg_match('/^kai_[a-z0-9]{8}_[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }
        $key = static::query()->where('token_hash', hash('sha256', $token))->first();

        return $key && $key->isActive() ? $key : null;
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes_json ?? [], true);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
