<?php

use App\Http\Resources\ProjectResource;
use App\Http\Resources\TaskDependencyResource;
use App\Http\Resources\WbsItemResource;
use App\Models\Project;
use App\Support\Date\EthiopianDate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Dashboard', [
        'appName' => config('app.name', 'Consra ERP'),
        'dates' => EthiopianDate::dualDisplay(now()),
    ]);
});

Route::middleware(['auth', 'tenant'])->group(function (): void {
    Route::get('/projects/{project}/gantt', function (Project $project) {
        $items = $project->wbsItems()->orderBy('sort_order')->get();
        $dependencies = $project->dependencies()->get();
        $baseline = $project->baselines()->where('is_active', true)->with('items')->first();

        return Inertia::render('Projects/Gantt', [
            'project' => (new ProjectResource($project))->resolve(),
            'items' => WbsItemResource::collection($items)->resolve(),
            'dependencies' => TaskDependencyResource::collection($dependencies)->resolve(),
            'baselineItems' => $baseline?->items->keyBy('wbs_item_id') ?? (object) [],
        ]);
    })->name('projects.gantt');
});
