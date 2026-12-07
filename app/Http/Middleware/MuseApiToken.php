<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MuseApiToken
{
    /**
     * Authenticates requests to MUSE endpoints using either `Authorization: Bearer <token>`
     * or `Api-Token: <token>`, validated against `services.muse.api_key` or `app.api_token`.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $validTokens = array_values(array_unique(array_filter([
            trim((string) config('services.muse.api_key', '')),
            trim((string) config('app.api_token', '')),
        ])));

        if ($validTokens === []) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $providedToken = trim((string) ($request->bearerToken() ?: $request->header('Api-Token', '')));

        if ($providedToken === '') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        foreach ($validTokens as $expected) {
            if (hash_equals($expected, $providedToken)) {
                return $next($request);
            }
        }

        return response()->json(['message' => 'Unauthorized'], 401);
    }
}
