<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CostCodeResource;
use App\Models\CostCode;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CostCodeController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', CostCode::class);

        return ApiResponse::success(CostCodeResource::collection(CostCode::query()->orderBy('code')->get()));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', CostCode::class);

        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:labor,materials,equipment,subcontract,overhead,contingency,other'],
            'description' => ['nullable', 'string'],
        ]);

        $costCode = CostCode::create($data);

        return ApiResponse::success(new CostCodeResource($costCode), 'Cost code created.', 201);
    }

    public function destroy(CostCode $costCode): JsonResponse
    {
        Gate::authorize('delete', $costCode);

        $costCode->delete();

        return ApiResponse::success(message: 'Cost code deleted.');
    }
}
