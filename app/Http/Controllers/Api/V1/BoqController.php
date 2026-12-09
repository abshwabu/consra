<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BoqItemResource;
use App\Models\BoqItem;
use App\Models\Project;
use App\Services\BoqExcelService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BoqController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $items = BoqItem::query()->where('project_id', $project->id)->orderBy('sort_order')->get();

        return ApiResponse::success(BoqItemResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('create', BoqItem::class);
        Gate::authorize('update', $project);

        $data = $request->validate([
            'wbs_item_id' => ['nullable', 'integer', 'exists:wbs_items,id'],
            'cost_code_id' => ['nullable', 'integer', 'exists:cost_codes,id'],
            'item_code' => ['required', 'string', 'max:32'],
            'description' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:32'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_rate' => ['required', 'numeric', 'min:0'],
            'markup_percent' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $item = BoqItem::create([
            ...$data,
            'company_id' => $project->company_id,
            'project_id' => $project->id,
        ]);

        return ApiResponse::success(new BoqItemResource($item), 'BOQ item created.', 201);
    }

    public function export(Project $project, BoqExcelService $excel): BinaryFileResponse
    {
        Gate::authorize('view', $project);

        $path = $excel->exportToXlsx($project);

        return response()->download($path, "boq-{$project->code}.xlsx")->deleteFileAfterSend(true);
    }

    public function import(Request $request, Project $project, BoqExcelService $excel): JsonResponse
    {
        Gate::authorize('create', BoqItem::class);
        Gate::authorize('update', $project);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx'],
        ]);

        $count = $excel->importFromXlsx($project, $request->file('file')->getRealPath());

        return ApiResponse::success(['imported_count' => $count], 'BOQ imported.');
    }

    public function destroy(Project $project, BoqItem $boqItem): JsonResponse
    {
        Gate::authorize('delete', $boqItem);

        $boqItem->delete();

        return ApiResponse::success(message: 'BOQ item deleted.');
    }
}
