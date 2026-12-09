<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ScheduleBaseline;
use App\Models\ScheduleBaselineItem;
use App\Models\User;
use App\Models\WbsItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BaselineService
{
    public function capture(Project $project, User $user, string $name, ?string $notes = null): ScheduleBaseline
    {
        return DB::transaction(function () use ($project, $user, $name, $notes): ScheduleBaseline {
            $baseline = ScheduleBaseline::create([
                'company_id' => $project->company_id,
                'project_id' => $project->id,
                'created_by' => $user->id,
                'name' => $name,
                'notes' => $notes,
                'is_active' => true,
                'captured_at' => now(),
            ]);

            $items = WbsItem::query()
                ->where('project_id', $project->id)
                ->get();

            foreach ($items as $item) {
                ScheduleBaselineItem::create([
                    'baseline_id' => $baseline->id,
                    'wbs_item_id' => $item->id,
                    'planned_start_date' => $item->planned_start_date?->toDateString(),
                    'planned_end_date' => $item->planned_end_date?->toDateString(),
                    'duration_days' => $item->duration_days,
                    'budget_amount' => $item->budget_amount,
                    'progress_percent' => $item->progress_percent,
                ]);
            }

            return $baseline->load('items');
        });
    }

    /**
     * Compare a captured baseline against the current WBS schedule.
     *
     * @return list<array<string, mixed>>
     */
    public function compare(ScheduleBaseline $baseline): array
    {
        $baseline->loadMissing('items.wbsItem');

        $rows = [];
        foreach ($baseline->items as $bItem) {
            $current = $bItem->wbsItem;
            if (! $current) {
                continue;
            }

            $startVariance = null;
            if ($bItem->planned_start_date && $current->planned_start_date) {
                $startVariance = (int) CarbonImmutable::instance($bItem->planned_start_date)
                    ->diffInDays(CarbonImmutable::instance($current->planned_start_date), false);
            }

            $endVariance = null;
            if ($bItem->planned_end_date && $current->planned_end_date) {
                $endVariance = (int) CarbonImmutable::instance($bItem->planned_end_date)
                    ->diffInDays(CarbonImmutable::instance($current->planned_end_date), false);
            }

            $rows[] = [
                'wbs_item_id' => $current->id,
                'code' => $current->code,
                'title' => $current->title,
                'baseline_start' => $bItem->planned_start_date?->toDateString(),
                'baseline_end' => $bItem->planned_end_date?->toDateString(),
                'current_start' => $current->planned_start_date?->toDateString(),
                'current_end' => $current->planned_end_date?->toDateString(),
                'start_variance_days' => $startVariance,
                'end_variance_days' => $endVariance,
                'duration_variance_days' => (int) $current->duration_days - (int) $bItem->duration_days,
                'progress_delta' => round((float) $current->progress_percent - (float) $bItem->progress_percent, 2),
            ];
        }

        return $rows;
    }
}
