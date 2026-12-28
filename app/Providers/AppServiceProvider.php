<?php

namespace App\Providers;

use App\Ai\ClaudeProvider;
use App\Ai\Provider;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(Provider::class, fn () => new ClaudeProvider());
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

        // Each press costs money, and an answer takes a while.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(5)->by($request->user()->id));

        // A whole class often signs in from one school connection, so the tight limit is per account.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(10)->by('account:' . Str::lower($request->string('email')) . '|' . $request->ip()),
            Limit::perMinute(200)->by('address:' . $request->ip()),
        ]);

        // @money($amount) prints an amount in the signed-in user's school currency.
        Blade::directive('money', fn (string $amount) => "<?php echo e(auth()->user()->institution->formatMoney($amount)); ?>");
    }
}
