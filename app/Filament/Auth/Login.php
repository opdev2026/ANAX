<?php

namespace App\Filament\Auth;

use App\Services\Security\LoginSecurityService;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    /**
     * Refuses the attempt while the email is locked out. Failures are recorded by the auth Failed listener.
     */
    public function authenticate(): ?LoginResponse
    {
        $email = (string) ($this->data['email'] ?? '');

        if ($email !== '' && app(LoginSecurityService::class)->isLockedOut($email)) {
            throw ValidationException::withMessages([
                'data.email' => 'Too many failed sign-in attempts. Try again later.',
            ]);
        }

        return parent::authenticate();
    }
}
