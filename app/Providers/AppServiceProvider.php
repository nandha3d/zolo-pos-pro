<?php

namespace App\Providers;

use App\Domain\Identity\Auth\ZoloUserProvider;
use App\Domain\Identity\Models\ZoloPersonalAccessToken;
use App\Domain\Identity\Models\ZoloUser;
use App\Domain\Identity\Services\NavigationRegistry;
use App\Domain\Identity\Services\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        Blade::anonymousComponentPath(resource_path('views'));
        Sanctum::usePersonalAccessTokenModel(ZoloPersonalAccessToken::class);

        View::composer('components.layout.app-shell', static function (BladeView $view): void {
            $user = auth()->user();
            $sections = app(NavigationRegistry::class)->forUser($user instanceof ZoloUser ? $user : null);
            $view->with('navigationSections', $sections);
        });

        Auth::provider('zolo_eloquent', static function (Application $app, array $config): ZoloUserProvider {
            return new ZoloUserProvider($app['hash'], (string) $config['model']);
        });

        RateLimiter::for('platform-auth', static function (Request $request): Limit {
            $actorKey = strtolower(trim((string) $request->input('email', '')));
            if ($actorKey === '') {
                $actorKey = (string) ($request->user('platform')?->getAuthIdentifier() ?? 'anon');
            }

            return Limit::perMinute(10)->by($request->ip().'|'.$actorKey);
        });
    }
}
