<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCrewRequest;
use App\Http\Resources\CrewResource;
use App\Models\Crew;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CrewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Crew::class);

        $crews = Crew::query()->with('lead')->latest()->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($crews, CrewResource::class);
    }

    public function store(StoreCrewRequest $request): JsonResponse
    {
        Gate::authorize('create', Crew::class);

        $crew = Crew::create($request->validated());

        return ApiResponse::success(new CrewResource($crew->load('lead')), 'Crew created.', 201);
    }

    public function destroy(Crew $crew): JsonResponse
    {
        Gate::authorize('delete', $crew);

        $crew->delete();

        return ApiResponse::success(message: 'Crew deleted.');
    }
}
