<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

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
     */
    public function boot(): void
    {
        // Super Admin may do anything a policy or `can()` check guards. Returning
        // null (not false) for everyone else leaves their own rules untouched, so
        // Event Admin and the other roles keep exactly the permissions they have.
        Gate::before(fn (User $user) => $user->is_active && $user->isSuperAdmin() ? true : null);

        if ($this->app->isProduction() && str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
