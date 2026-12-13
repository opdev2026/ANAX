<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Security\LoginSecurityService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Auto-discovered by Laravel (handleFailed, handleLogin). Do not also register it with Event::listen: it would run twice.
 */
class RecordLoginAttempt
{
    public function __construct(
        private LoginSecurityService $security,
        private Request $request,
    ) {}

    public function handleFailed(Failed $event): void
    {
        $this->security->recordFailure(
            (string) ($event->credentials['email'] ?? ''),
            $event->user,
            $this->request->ip(),
            $this->request->userAgent(),
        );
    }

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->security->recordSuccess($event->user, $this->request->ip(), $this->request->userAgent());
        }
    }
}
