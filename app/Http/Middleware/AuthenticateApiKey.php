<?php

namespace App\Http\Middleware;

use App\Contracts\ModuleRegistryInterface;
use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bearer API key check for /api/v1. Usage: ->middleware('api.key') or ->middleware('api.key:invoices:read'). */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        if (! app(ModuleRegistryInterface::class)->isEnabled('api_access')) {
            return response()->json(['error' => 'API access is switched off for this company.'], 403);
        }

        $key = ApiKey::findActive($request->bearerToken());
        if ($key === null) {
            return response()->json(['error' => 'Missing, revoked or expired API key.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if ($scope !== null && ! $key->allows($scope)) {
            return response()->json(['error' => "This key does not have the {$scope} scope."], 403);
        }

        ApiKey::query()->whereKey($key->getKey())->update(['last_used_at' => now(), 'use_count' => $key->use_count + 1]);
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
