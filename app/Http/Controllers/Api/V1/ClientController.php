<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreClientRequest;
use App\Http\Resources\ClientResource;
use App\Models\Client;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Client::class);

        $clients = Client::query()->latest()->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($clients, ClientResource::class);
    }

    public function store(StoreClientRequest $request): JsonResponse
    {
        Gate::authorize('create', Client::class);

        $client = Client::create($request->validated());

        return ApiResponse::success(new ClientResource($client), 'Client created.', 201);
    }

    public function show(Client $client): JsonResponse
    {
        Gate::authorize('view', $client);

        return ApiResponse::success(new ClientResource($client));
    }

    public function update(StoreClientRequest $request, Client $client): JsonResponse
    {
        Gate::authorize('update', $client);

        $client->update($request->validated());

        return ApiResponse::success(new ClientResource($client->fresh()), 'Client updated.');
    }

    public function destroy(Client $client): JsonResponse
    {
        Gate::authorize('delete', $client);

        $client->delete();

        return ApiResponse::success(message: 'Client deleted.');
    }
}
