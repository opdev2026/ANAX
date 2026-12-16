<?php

namespace App\Providers\Filament\Concerns;

use App\Filament\Auth\Login;
use App\Http\Middleware\EnsureLoginWindow;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RedirectIfPasswordResetRequired;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;

/**
 * Shared sign-in, profile and access middleware for every panel.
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
            ->authMiddleware([
                Authenticate::class,
                EnsureUserIsActive::class,
                EnsureLoginWindow::class,
                RedirectIfPasswordResetRequired::class,
            ]);
    }
}
