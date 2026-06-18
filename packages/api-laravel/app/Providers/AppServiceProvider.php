<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\VirtualData;
use App\Observers\VirtualDataObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Force HTTPS for all generated URLs outside local/testing so secrets in
        // links (e.g. the tokenised calendar feed) never transit in plaintext (H5).
        if ($this->app->environment('production', 'staging')) {
            URL::forceScheme('https');
        }

        VirtualData::observe(VirtualDataObserver::class);

        RateLimiter::for('workspace', function (Request $request) {
            $key = app()->bound('current_workspace')
                ? 'workspace:' . app('current_workspace')->id
                : 'ip:' . $request->ip();

            return Limit::perMinute(60)->by($key)->response(
                fn () => response()->json(['error' => 'Too many requests.'], 429),
            );
        });

        RateLimiter::for('auth', function (Request $request) {
            $workspaceSegment = app()->bound('current_workspace')
                ? app('current_workspace')->id
                : 'unknown';

            return Limit::perMinute(10)
                ->by('auth:' . $workspaceSegment . ':' . $request->ip())
                ->response(fn () => response()->json(['error' => 'Too many attempts. Try again later.'], 429));
        });

        RateLimiter::for('ai', function (Request $request) {
            $key = app()->bound('current_workspace')
                ? 'ai:' . app('current_workspace')->id
                : 'ai:ip:' . $request->ip();

            return Limit::perMinute(5)->by($key)->response(
                fn () => response()->json(['error' => 'AI rate limit exceeded. Try again in a minute.'], 429),
            );
        });

        RateLimiter::for('chat', function (Request $request) {
            $key = app()->bound('current_workspace')
                ? 'chat:' . app('current_workspace')->id
                : 'chat:ip:' . $request->ip();

            return Limit::perMinute(15)->by($key)->response(
                fn () => response()->json(['error' => 'Chat rate limit exceeded. Try again in a minute.'], 429),
            );
        });
    }
}
