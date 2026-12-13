<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends users flagged by an owner to their profile (password change) before anything else.
 */
class RedirectIfPasswordResetRequired
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->must_reset_password || $request->routeIs('filament.*.auth.*')) {
            return $next($request);
        }

        $profileUrl = Filament::getCurrentOrDefaultPanel()->getProfileUrl();

        return $profileUrl === null ? $next($request) : redirect()->to($profileUrl);
    }
}
