<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\SignsOutAndRedirects;
use App\Models\User;
use App\Settings\CompanySettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces optional working hours and IP ranges configured on the user.
 */
class EnsureLoginWindow
{
    use SignsOutAndRedirects;

    public function __construct(private CompanySettings $company) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $this->isRestricted($user)) {
            return $next($request);
        }

        $withinHours = ! $this->hasLoginHours($user) || $this->isWithinLoginHours($user);
        $fromAllowedIp = empty($user->allowed_ip_ranges)
            || IpUtils::checkIp((string) $request->ip(), $user->allowed_ip_ranges);

        if ($withinHours && $fromAllowedIp) {
            return $next($request);
        }

        return $this->signOutAndRedirectToLogin($request);
    }

    private function isRestricted(User $user): bool
    {
        return $this->hasLoginHours($user) || ! empty($user->allowed_ip_ranges);
    }

    private function hasLoginHours(User $user): bool
    {
        return $user->login_hours_start !== null && $user->login_hours_end !== null;
    }

    /**
     * Times are compared as H:i:s strings in the company time zone. A window that crosses midnight is supported.
     */
    private function isWithinLoginHours(User $user): bool
    {
        $now = now($this->company->timezone ?: 'America/Los_Angeles')->format('H:i:s');
        $start = (string) $user->login_hours_start;
        $end = (string) $user->login_hours_end;

        if ($start <= $end) {
            return $now >= $start && $now <= $end;
        }

        return $now >= $start || $now <= $end;
    }
}
