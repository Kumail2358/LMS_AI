<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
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
        // @money($amount) prints an amount in the signed-in user's school currency.
        Blade::directive('money', fn (string $amount) => "<?php echo e(auth()->user()->institution->formatMoney($amount)); ?>");
    }
}
