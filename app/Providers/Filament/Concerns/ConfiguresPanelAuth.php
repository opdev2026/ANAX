<?php

namespace App\Providers\Filament\Concerns;

use App\Filament\Auth\Login;
use App\Http\Middleware\EnsureLoginWindow;
use App\Http\Middleware\EnsureRequiredMultiFactorIsEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedirectIfPasswordResetRequired;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;

/**
 * Shared sign-in, profile, MFA and access middleware for every panel.
 */
trait ConfiguresPanelAuth
{
    protected function configurePanelAuth(Panel $panel): Panel
    {
        return $panel
            ->login(Login::class)
            ->passwordReset()
            ->profile()
            ->databaseNotifications()
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureUserIsActive::class,
                EnsureLoginWindow::class,
                EnsureRequiredMultiFactorIsEnabled::class,
                RedirectIfPasswordResetRequired::class,
            ]);
    }
}
