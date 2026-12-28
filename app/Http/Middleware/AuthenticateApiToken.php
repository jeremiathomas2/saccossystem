<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Models\Member;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token authentication for the mobile API. Resolves the token to its
 * owner (staff User or Member), stores it on the request as `api_principal`
 * and — for staff — on the auth guard so existing services keep working.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (! $plain) {
            return $this->unauthorized('Missing API token.');
        }

        $token = ApiToken::findByPlain($plain);

        if (! $token || ! $token->isValid()) {
            return $this->unauthorized('Invalid or expired API token.');
        }

        $principal = $token->tokenable;

        if ($principal instanceof User && (! $principal->is_active || $principal->isLocked())) {
            return $this->unauthorized('This account is not active.');
        }

        if ($principal instanceof Member && $principal->status !== 'active') {
            return $this->unauthorized('This membership is not active.');
        }

        if (! $principal instanceof User && ! $principal instanceof Member) {
            return $this->unauthorized('Unsupported token owner.');
        }

        $token->forceFill(['last_used_at' => now()])->save();

        $request->attributes->set('api_principal', $principal);
        $request->attributes->set('api_token', $token);

        if ($principal instanceof User) {
            auth()->setUser($principal);
        }

        return $next($request);
    }

    protected function unauthorized(string $message): Response
    {
        return response()->json(['message' => $message], 401);
    }
}
