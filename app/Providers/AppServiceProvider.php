<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\ActivityLogPolicy;
use App\Settings\SecuritySettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Strict mode (lazy loading, missing attributes, silent discards) is on outside production so N+1 queries fail fast.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User || ! $user->hasRole('owner')) {
                return null;
            }

            // Deletion and restore stay with the policies (users are deactivated, system roles are protected).
            return in_array($ability, ['delete', 'forceDelete', 'restore'], true) ? null : true;
        });

        Gate::policy(Activity::class, ActivityLogPolicy::class);

        Password::defaults(function (): Password {
            $security = $this->app->make(SecuritySettings::class);

            $rule = Password::min($security->password_min_length)->mixedCase()->numbers();

            return $security->password_requires_symbols ? $rule->symbols() : $rule;
        });
    }
}
