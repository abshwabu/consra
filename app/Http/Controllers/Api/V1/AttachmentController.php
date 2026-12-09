<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Models\Attachment;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttachmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Attachment::class);

        $attachments = Attachment::query()
            ->when($request->filled('attachable_type'), fn ($q) => $q->where('attachable_type', $request->string('attachable_type')))
            ->when($request->filled('attachable_id'), fn ($q) => $q->where('attachable_id', $request->integer('attachable_id')))
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($attachments, AttachmentResource::class);
    }

    public function store(StoreAttachmentRequest $request): JsonResponse
    {
        Gate::authorize('create', Attachment::class);

        $file = $request->file('file');
        $companyId = $request->user()->company_id;
        $path = $file->store("companies/{$companyId}/attachments", 'public');

        $attachment = Attachment::create([
            'attachable_type' => $request->string('attachable_type'),
            'attachable_id' => $request->integer('attachable_id'),
            'uploaded_by' => $request->user()->id,
            'disk' => 'public',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'collection' => $request->input('collection', 'default'),
        ]);

        return ApiResponse::success(new AttachmentResource($attachment), 'Attachment uploaded.', 201);
    }

    public function destroy(Attachment $attachment): JsonResponse
    {
        Gate::authorize('delete', $attachment);

        $attachment->delete();

        return ApiResponse::success(message: 'Attachment deleted.');
    }
}
