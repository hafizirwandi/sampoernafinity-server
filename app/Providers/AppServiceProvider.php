<?php

namespace App\Providers;

use App\Services\MidtransClient;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Discord\DiscordExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(MidtransClient::class, fn () => MidtransClient::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Discord isn't a built-in Socialite driver, so SocialiteProviders
        // registers it by extending Socialite on this event.
        Event::listen(SocialiteWasCalled::class, DiscordExtendSocialite::class);
    }
}
