<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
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

        // @money($amount) prints an amount in the signed-in user's school currency.
        Blade::directive('money', fn (string $amount) => "<?php echo e(auth()->user()->institution->formatMoney($amount)); ?>");
    }
}
