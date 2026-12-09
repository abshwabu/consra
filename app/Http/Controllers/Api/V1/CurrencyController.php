<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCurrencyRequest;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CurrencyController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Currency::class);

        $currencies = Currency::query()->orderByDesc('is_base')->orderBy('code')->get();

        return ApiResponse::success(CurrencyResource::collection($currencies));
    }

    public function store(StoreCurrencyRequest $request): JsonResponse
    {
        Gate::authorize('create', Currency::class);

        $currency = Currency::create($request->validated());

        return ApiResponse::success(new CurrencyResource($currency), 'Currency created.', 201);
    }

    public function destroy(Currency $currency): JsonResponse
    {
        Gate::authorize('delete', $currency);

        $currency->delete();

        return ApiResponse::success(message: 'Currency deleted.');
    }
}
