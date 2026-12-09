<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTaxRateRequest;
use App\Http\Resources\TaxRateResource;
use App\Models\TaxRate;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TaxRateController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', TaxRate::class);

        $taxRates = TaxRate::query()->orderBy('code')->get();

        return ApiResponse::success(TaxRateResource::collection($taxRates));
    }

    public function store(StoreTaxRateRequest $request): JsonResponse
    {
        Gate::authorize('create', TaxRate::class);

        $taxRate = TaxRate::create($request->validated());

        return ApiResponse::success(new TaxRateResource($taxRate), 'Tax rate created.', 201);
    }

    public function destroy(TaxRate $taxRate): JsonResponse
    {
        Gate::authorize('delete', $taxRate);

        $taxRate->delete();

        return ApiResponse::success(message: 'Tax rate deleted.');
    }
}
