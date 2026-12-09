<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSubcontractorRequest;
use App\Http\Resources\SubcontractorResource;
use App\Models\Subcontractor;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubcontractorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Subcontractor::class);

        $subs = Subcontractor::query()->latest()->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($subs, SubcontractorResource::class);
    }

    public function store(StoreSubcontractorRequest $request): JsonResponse
    {
        Gate::authorize('create', Subcontractor::class);

        $sub = Subcontractor::create($request->validated());

        return ApiResponse::success(new SubcontractorResource($sub), 'Subcontractor created.', 201);
    }

    public function destroy(Subcontractor $subcontractor): JsonResponse
    {
        Gate::authorize('delete', $subcontractor);

        $subcontractor->delete();

        return ApiResponse::success(message: 'Subcontractor deleted.');
    }
}
