<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateCompanySettingRequest;
use App\Http\Resources\CompanySettingResource;
use App\Models\CompanySetting;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CompanySettingController extends Controller
{
    public function show(): JsonResponse
    {
        Gate::authorize('viewAny', CompanySetting::class);

        $setting = CompanySetting::query()->firstOrFail();
        Gate::authorize('view', $setting);

        return ApiResponse::success(new CompanySettingResource($setting));
    }

    public function update(UpdateCompanySettingRequest $request): JsonResponse
    {
        $setting = CompanySetting::query()->firstOrFail();
        Gate::authorize('update', $setting);

        $setting->update($request->validated());

        return ApiResponse::success(new CompanySettingResource($setting->fresh()), 'Company settings updated.');
    }
}
