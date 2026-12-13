<?php

namespace App\Http\Middleware\Concerns;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait SignsOutAndRedirects
{
    protected function signOutAndRedirectToLogin(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $loginUrl = Filament::getCurrentOrDefaultPanel()->getLoginUrl() ?? url('/');

        return redirect()->guest($loginUrl);
    }
}
