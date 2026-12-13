<?php

namespace App\Providers;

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
        $this->forceRootUrl();
    }

    /**
     * Behind nginx the app lives under /backend/webtopics, but in web requests
     * Laravel only sees the host, so url(), asset() and route() lose the prefix.
     * APP_URL is the single source of truth for every generated URL
     * (RSS self link, h-entry webmention link, ActivityPub ids, WebFinger, Turtle IRIs).
     */
    private function forceRootUrl(): void
    {
        $root = rtrim((string) config('app.url'), '/');

        if ($root === '') {
            return;
        }

        URL::forceRootUrl($root);

        if (str_starts_with($root, 'https://')) {
            URL::forceScheme('https');
        }
    }
}
