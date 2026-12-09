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
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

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

        Gate::before(function ($user) {
            if ($user && app()->bound(PermissionRegistrar::class)) {
                $registrar = app(PermissionRegistrar::class);
                if ($registrar->getPermissionsTeamId() === null) {
                    $companyId = app(TenantContext::class)->getCompanyId() ?? $user->company_id;
                    if ($companyId !== null) {
                        $registrar->setPermissionsTeamId($companyId);
                        if (method_exists($user, 'unsetRelation')) {
                            $user->unsetRelation('roles');
                            $user->unsetRelation('permissions');
                        }
                    }
                }
            }

            return null;
        });
    }
}
