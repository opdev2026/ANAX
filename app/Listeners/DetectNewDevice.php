<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Security\LoginSecurityService;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class DetectNewDevice
{
    public function __construct(
        private LoginSecurityService $security,
        private Request $request,
    ) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->security->detectNewDevice($event->user, $this->request->ip(), $this->request->userAgent());
        }
    }
}
