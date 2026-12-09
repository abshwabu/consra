<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreWorkCalendarRequest;
use App\Http\Resources\WorkCalendarResource;
use App\Models\WorkCalendar;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WorkCalendarController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', WorkCalendar::class);

        $calendars = WorkCalendar::query()->with('holidays')->get();

        return ApiResponse::success(WorkCalendarResource::collection($calendars));
    }

    public function store(StoreWorkCalendarRequest $request): JsonResponse
    {
        Gate::authorize('create', WorkCalendar::class);

        $calendar = WorkCalendar::create($request->validated());

        return ApiResponse::success(new WorkCalendarResource($calendar), 'Work calendar created.', 201);
    }

    public function addHoliday(Request $request, WorkCalendar $workCalendar): JsonResponse
    {
        Gate::authorize('update', $workCalendar);

        $data = $request->validate([
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:255'],
            'is_recurring' => ['sometimes', 'boolean'],
        ]);

        $workCalendar->holidays()->updateOrCreate(
            ['date' => $data['date']],
            ['name' => $data['name'], 'is_recurring' => $data['is_recurring'] ?? false]
        );

        return ApiResponse::success(new WorkCalendarResource($workCalendar->fresh('holidays')), 'Holiday saved.');
    }
}
