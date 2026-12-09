<?php

namespace App\Services;

use App\Models\Project;
use App\Models\WbsItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProgressRollupService
{
    /**
     * Recalculate weighted progress_percent and rolled-up dates from leaf tasks up to phases and the project.
     */
    public function recalculate(Project $project, string $weightMode = 'budget'): Project
    {
        $items = WbsItem::query()
            ->where('project_id', $project->id)
            ->orderBy('sort_order')
            ->get();

        if ($items->isEmpty()) {
            $project->update(['progress_percent' => 0]);

            return $project->fresh();
        }

        $byParent = $items->groupBy(fn (WbsItem $item) => $item->parent_id ?? 0);
        $roots = $byParent->get(0, collect());

        DB::transaction(function () use ($roots, $byParent, $project, $weightMode): void {
            foreach ($roots as $root) {
                $this->rollupNode($root, $byParent, $weightMode);
            }

            $projectProgress = $this->weightedAverage($roots, $weightMode);
            $startDates = $roots->pluck('planned_start_date')->filter();
            $endDates = $roots->pluck('planned_end_date')->filter();

            $updates = [
                'progress_percent' => $projectProgress,
            ];

            if ($startDates->isNotEmpty()) {
                $updates['planned_start_date'] = $startDates->min()->toDateString();
            }

            if ($endDates->isNotEmpty()) {
                $updates['planned_end_date'] = $endDates->max()->toDateString();
            }

            $project->update($updates);
        });

        return $project->fresh();
    }

    /**
     * @param  Collection<int, Collection<int, WbsItem>>  $byParent
     */
    private function rollupNode(WbsItem $node, Collection $byParent, string $weightMode): void
    {
        /** @var Collection<int, WbsItem> $children */
        $children = $byParent->get($node->id, collect());

        if ($children->isEmpty()) {
            return;
        }

        foreach ($children as $child) {
            $this->rollupNode($child, $byParent, $weightMode);
        }

        $progress = $this->weightedAverage($children, $weightMode);
        $startDates = $children->pluck('planned_start_date')->filter();
        $endDates = $children->pluck('planned_end_date')->filter();

        $updates = [
            'progress_percent' => $progress,
        ];

        if ($startDates->isNotEmpty()) {
            $updates['planned_start_date'] = $startDates->min()->toDateString();
        }

        if ($endDates->isNotEmpty()) {
            $updates['planned_end_date'] = $endDates->max()->toDateString();
        }

        $node->update($updates);
        $node->refresh();
    }

    /**
     * @param  Collection<int, WbsItem>  $nodes
     */
    private function weightedAverage(Collection $nodes, string $preferredMode): float
    {
        if ($nodes->isEmpty()) {
            return 0.0;
        }

        $mode = $this->resolveWeightMode($nodes, $preferredMode);

        $totalWeight = 0.0;
        $weightedSum = 0.0;

        foreach ($nodes as $node) {
            $weight = $this->nodeWeight($node, $mode);
            $totalWeight += $weight;
            $weightedSum += ((float) $node->progress_percent) * $weight;
        }

        if ($totalWeight <= 0.0) {
            return round((float) $nodes->avg('progress_percent'), 2);
        }

        return round($weightedSum / $totalWeight, 2);
    }

    /**
     * @param  Collection<int, WbsItem>  $nodes
     */
    private function resolveWeightMode(Collection $nodes, string $preferredMode): string
    {
        if ($preferredMode === 'budget' && (float) $nodes->sum('budget_amount') > 0) {
            return 'budget';
        }

        if ((float) $nodes->sum('effort_hours') > 0) {
            return 'effort';
        }

        if ((float) $nodes->sum('duration_days') > 0) {
            return 'duration';
        }

        return 'equal';
    }

    private function nodeWeight(WbsItem $node, string $mode): float
    {
        return match ($mode) {
            'budget' => (float) $node->budget_amount,
            'effort' => (float) $node->effort_hours,
            'duration' => max(0.0, (float) $node->duration_days),
            default => 1.0,
        };
    }
}
