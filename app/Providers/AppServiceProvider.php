<?php

namespace App\Providers;

use App\Contracts\Notifications\SmsChannelInterface;
use App\Contracts\Notifications\TelegramChannelInterface;
use App\Services\Notifications\LogSmsChannel;
use App\Services\Notifications\LogTelegramChannel;
use App\Support\Date\EthiopianDate;
use App\Support\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->bind(SmsChannelInterface::class, LogSmsChannel::class);
        $this->app->bind(TelegramChannelInterface::class, LogTelegramChannel::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::macro('toEthiopian', function (): EthiopianDate {
            return EthiopianDate::fromGregorian($this);
        });

        CarbonImmutable::macro('toEthiopian', function (): EthiopianDate {
            return EthiopianDate::fromGregorian($this);
        });

        Carbon::macro('formatDual', function (): array {
            return EthiopianDate::dualDisplay($this);
        });

        CarbonImmutable::macro('formatDual', function (): array {
            return EthiopianDate::dualDisplay($this);
        });
    }
}
