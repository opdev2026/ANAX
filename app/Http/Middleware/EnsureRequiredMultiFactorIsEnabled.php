<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filament only enforces MFA for a whole panel, so role-based MFA (requires_mfa) is enforced here:
 * users whose roles require it must enrol an authenticator app before using any panel page.
 */
class EnsureRequiredMultiFactorIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $request->routeIs('filament.*.auth.*') || ! $user->requiresMfa() || $user->hasEnabledAppAuthentication()) {
            return $next($request);
        }

        $profileUrl = Filament::getCurrentOrDefaultPanel()->getProfileUrl();

        return $profileUrl === null ? $next($request) : redirect()->to($profileUrl);
    }
}
