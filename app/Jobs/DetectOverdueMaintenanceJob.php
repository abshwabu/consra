<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Equipment;
use App\Models\User;
use App\Notifications\EquipmentMaintenanceDueNotification;
use App\Services\FleetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Permission\PermissionRegistrar;

class DetectOverdueMaintenanceJob implements ShouldQueue
{
    use Queueable;

    public function handle(TenantContext $tenantContext, FleetService $fleetService): void
    {
        Company::query()->where('is_active', true)->each(function (Company $company) use ($tenantContext, $fleetService): void {
            $tenantContext->runAs($company->id, function () use ($company, $fleetService): void {
                app(PermissionRegistrar::class)->setPermissionsTeamId($company->id);
                $managers = User::query()->where('company_id', $company->id)->role(['Owner', 'Project Manager'])->get();

                Equipment::query()->with('maintenanceSchedules')->each(function (Equipment $eq) use ($fleetService, $managers): void {
                    $fleetService->evaluateMaintenanceFlags($eq);

                    foreach ($eq->maintenanceSchedules()->where('is_overdue', true)->get() as $schedule) {
                        foreach ($managers as $manager) {
                            $manager->notify(new EquipmentMaintenanceDueNotification($schedule));
                        }
                    }
                });
            });
        });
    }
}
