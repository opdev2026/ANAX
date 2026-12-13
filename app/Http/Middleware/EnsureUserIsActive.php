<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\SignsOutAndRedirects;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out any user that is invited or deactivated, even if their session still exists.
 */
class EnsureUserIsActive
{
    use SignsOutAndRedirects;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isActive()) {
            return $this->signOutAndRedirectToLogin($request);
        }

        return $next($request);
    }
}
