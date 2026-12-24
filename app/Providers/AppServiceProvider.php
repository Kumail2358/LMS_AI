<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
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
        // Makes each permission work with can('...'), @can and the "can:" route middleware.
        foreach (array_keys(Role::PERMISSIONS) as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // What the school's plan includes: can:feature,'homework' on a route, @can('feature', 'homework') in a view.
        Gate::define('feature', fn (User $user, string $feature) => $user->institution?->hasFeature($feature)
            ? Response::allow()
            : Response::deny("Your school's plan does not include this feature."));

        // @money($amount) prints an amount in the signed-in user's school currency.
        Blade::directive('money', fn (string $amount) => "<?php echo e(auth()->user()->institution->formatMoney($amount)); ?>");
    }
}
