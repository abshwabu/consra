<?php

namespace App\Services;

use App\Models\Project;
use App\Models\TaskDependency;
use App\Models\WbsItem;
use App\Models\WorkCalendar;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CriticalPathService
{
    public function __construct(
        private readonly ProgressRollupService $rollupService,
    ) {}

    public function addDependency(
        Project $project,
        WbsItem $predecessor,
        WbsItem $successor,
        string $type = 'FS',
        int $lagDays = 0,
    ): TaskDependency {
        if ($predecessor->project_id !== $project->id || $successor->project_id !== $project->id) {
            throw new InvalidArgumentException('Both tasks must belong to the same project.');
        }

        if ($predecessor->id === $successor->id) {
            throw new InvalidArgumentException('A task cannot depend on itself.');
        }

        if (! in_array($type, TaskDependency::TYPES, true)) {
            throw new InvalidArgumentException("Invalid dependency type: {$type}");
        }

        if ($this->wouldCreateCycle($project, $predecessor->id, $successor->id)) {
            throw new InvalidArgumentException('Adding this dependency would create a circular dependency.');
        }

        return TaskDependency::create([
            'company_id' => $project->company_id,
            'project_id' => $project->id,
            'predecessor_id' => $predecessor->id,
            'successor_id' => $successor->id,
            'type' => $type,
            'lag_days' => $lagDays,
        ]);
    }

    /**
     * Reschedule a task to a new start date (and optional duration), shifting dependent tasks forward as needed.
     *
     * @return list<int> IDs of all tasks whose dates were updated
     */
    public function rescheduleTask(WbsItem $task, DateTimeInterface $newStartDate, ?int $newDurationDays = null): array
    {
        $project = $task->project()->firstOrFail();
        $calendar = $project->effectiveCalendar();

        $duration = $newDurationDays ?? ($task->is_milestone ? 0 : max(1, (int) $task->duration_days));
        if ($task->is_milestone) {
            $duration = 0;
        }

        $start = $calendar->nextWorkingDay($newStartDate);
        $end = $calendar->calculateEndDate($start, $duration);

        $updatedIds = [];

        DB::transaction(function () use ($task, $project, $calendar, $start, $end, $duration, &$updatedIds): void {
            $task->update([
                'planned_start_date' => $start->toDateString(),
                'planned_end_date' => $end->toDateString(),
                'duration_days' => $duration,
            ]);
            $updatedIds[] = $task->id;

            $items = WbsItem::query()
                ->where('project_id', $project->id)
                ->get()
                ->keyBy('id');

            $dependencies = TaskDependency::query()
                ->where('project_id', $project->id)
                ->get();

            $outgoing = $dependencies->groupBy('predecessor_id');
            $queue = [$task->id];
            $visited = [];

            while (! empty($queue)) {
                $currentId = array_shift($queue);
                if (isset($visited[$currentId])) {
                    continue;
                }
                $visited[$currentId] = true;

                /** @var WbsItem|null $pred */
                $pred = $items->get($currentId);
                if (! $pred || ! $pred->planned_start_date || ! $pred->planned_end_date) {
                    continue;
                }

                foreach ($outgoing->get($currentId, collect()) as $dep) {
                    /** @var WbsItem|null $succ */
                    $succ = $items->get($dep->successor_id);
                    if (! $succ) {
                        continue;
                    }

                    $succDuration = $succ->is_milestone ? 0 : max(1, (int) $succ->duration_days);
                    $requiredStart = $this->computeRequiredSuccessorStart($pred, $succDuration, $dep, $calendar);

                    $currentSuccStart = $succ->planned_start_date
                        ? CarbonImmutable::instance($succ->planned_start_date)->startOfDay()
                        : null;

                    if ($currentSuccStart === null || $currentSuccStart->lt($requiredStart)) {
                        $newSuccEnd = $calendar->calculateEndDate($requiredStart, $succDuration);
                        $succ->update([
                            'planned_start_date' => $requiredStart->toDateString(),
                            'planned_end_date' => $newSuccEnd->toDateString(),
                        ]);
                        $succ->refresh();
                        $items->put($succ->id, $succ);
                        $updatedIds[] = $succ->id;
                    }

                    $queue[] = $succ->id;
                }
            }
        });

        $this->rollupService->recalculate($project);
        $this->calculate($project);

        return array_values(array_unique($updatedIds));
    }

    /**
     * Run forward & backward CPM pass for the project and persist float/critical flags.
     *
     * @return array{project_duration_days: int, critical_task_ids: list<int>}
     */
    public function calculate(Project $project): array
    {
        $items = WbsItem::query()
            ->where('project_id', $project->id)
            ->get()
            ->keyBy('id');

        if ($items->isEmpty()) {
            return ['project_duration_days' => 0, 'critical_task_ids' => []];
        }

        $parentIds = $items->pluck('parent_id')->filter()->unique()->flip();
        $leafIds = $items->keys()->filter(fn (int $id) => ! $parentIds->has($id))->values()->all();

        $dependencies = TaskDependency::query()
            ->where('project_id', $project->id)
            ->whereIn('predecessor_id', $leafIds)
            ->whereIn('successor_id', $leafIds)
            ->get();

        $order = $this->topologicalSort($leafIds, $dependencies);
        $incoming = $dependencies->groupBy('successor_id');
        $outgoing = $dependencies->groupBy('predecessor_id');

        $es = [];
        $ef = [];

        foreach ($order as $id) {
            /** @var WbsItem $node */
            $node = $items->get($id);
            $d = $node->is_milestone ? 0 : max(1, (int) $node->duration_days);

            $earlyStart = 0;
            foreach ($incoming->get($id, collect()) as $dep) {
                $p = $dep->predecessor_id;
                $lag = (int) $dep->lag_days;
                $candidate = match ($dep->type) {
                    'FS' => ($ef[$p] ?? 0) + $lag,
                    'SS' => ($es[$p] ?? 0) + $lag,
                    'FF' => ($ef[$p] ?? 0) + $lag - $d,
                    'SF' => ($es[$p] ?? 0) + $lag - $d,
                    default => ($ef[$p] ?? 0) + $lag,
                };
                $earlyStart = max($earlyStart, $candidate);
            }

            $es[$id] = $earlyStart;
            $ef[$id] = $earlyStart + $d;
        }

        $projectDuration = empty($ef) ? 0 : max($ef);

        $ls = [];
        $lf = [];

        foreach (array_reverse($order) as $id) {
            /** @var WbsItem $node */
            $node = $items->get($id);
            $d = $node->is_milestone ? 0 : max(1, (int) $node->duration_days);

            $lateFinish = $projectDuration;
            $hasOutgoing = false;

            foreach ($outgoing->get($id, collect()) as $dep) {
                $hasOutgoing = true;
                $s = $dep->successor_id;
                $lag = (int) $dep->lag_days;

                $candidateFinish = match ($dep->type) {
                    'FS' => ($ls[$s] ?? $projectDuration) - $lag,
                    'SS' => ($ls[$s] ?? $projectDuration) - $lag + $d,
                    'FF' => ($lf[$s] ?? $projectDuration) - $lag,
                    'SF' => ($lf[$s] ?? $projectDuration) - $lag + $d,
                    default => ($ls[$s] ?? $projectDuration) - $lag,
                };
                $lateFinish = min($lateFinish, $candidateFinish);
            }

            if (! $hasOutgoing) {
                $lateFinish = $projectDuration;
            }

            $lf[$id] = max(0, $lateFinish);
            $ls[$id] = $lf[$id] - $d;
        }

        $criticalIds = [];

        DB::transaction(function () use ($order, $items, $es, $ef, $ls, $lf, &$criticalIds): void {
            foreach ($order as $id) {
                $float = ($ls[$id] ?? 0) - ($es[$id] ?? 0);
                $isCritical = $float <= 0;
                if ($isCritical) {
                    $criticalIds[] = $id;
                }

                $items->get($id)->update([
                    'early_start' => $es[$id],
                    'early_finish' => $ef[$id],
                    'late_start' => $ls[$id],
                    'late_finish' => $lf[$id],
                    'total_float_days' => $float,
                    'is_critical' => $isCritical,
                ]);
            }

            // Propagate critical flag up to parent phases/work packages
            $byParent = $items->groupBy(fn (WbsItem $i) => $i->parent_id ?? 0);
            foreach ($items as $item) {
                if ($byParent->has($item->id)) {
                    $hasCriticalChild = $byParent->get($item->id)
                        ->contains(fn (WbsItem $child) => in_array($child->id, $criticalIds, true));
                    $item->update(['is_critical' => $hasCriticalChild]);
                }
            }
        });

        return [
            'project_duration_days' => $projectDuration,
            'critical_task_ids' => $criticalIds,
        ];
    }

    private function computeRequiredSuccessorStart(
        WbsItem $pred,
        int $succDuration,
        TaskDependency $dep,
        WorkCalendar $calendar,
    ): CarbonImmutable {
        $predStart = CarbonImmutable::instance($pred->planned_start_date)->startOfDay();
        $predEnd = CarbonImmutable::instance($pred->planned_end_date)->startOfDay();
        $lag = (int) $dep->lag_days;

        return match ($dep->type) {
            'FS' => $calendar->addWorkingDays($predEnd, 1 + $lag),
            'SS' => $calendar->addWorkingDays($predStart, $lag),
            'FF' => $calendar->calculateStartDate($calendar->addWorkingDays($predEnd, $lag), $succDuration),
            'SF' => $calendar->calculateStartDate($calendar->addWorkingDays($predStart, $lag), $succDuration),
            default => $calendar->addWorkingDays($predEnd, 1 + $lag),
        };
    }

    private function wouldCreateCycle(Project $project, int $predecessorId, int $successorId): bool
    {
        $outgoing = TaskDependency::query()
            ->where('project_id', $project->id)
            ->get()
            ->groupBy('predecessor_id');

        $queue = [$successorId];
        $visited = [];

        while (! empty($queue)) {
            $current = array_shift($queue);
            if ($current === $predecessorId) {
                return true;
            }
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;

            foreach ($outgoing->get($current, collect()) as $dep) {
                $queue[] = $dep->successor_id;
            }
        }

        return false;
    }

    /**
     * @param  list<int>  $nodeIds
     * @param  Collection<int, TaskDependency>  $dependencies
     * @return list<int>
     */
    private function topologicalSort(array $nodeIds, Collection $dependencies): array
    {
        $inDegree = array_fill_keys($nodeIds, 0);
        $adj = array_fill_keys($nodeIds, []);

        foreach ($dependencies as $dep) {
            if (isset($inDegree[$dep->successor_id]) && isset($adj[$dep->predecessor_id])) {
                $adj[$dep->predecessor_id][] = $dep->successor_id;
                $inDegree[$dep->successor_id]++;
            }
        }

        $queue = [];
        foreach ($inDegree as $id => $deg) {
            if ($deg === 0) {
                $queue[] = $id;
            }
        }

        $sorted = [];
        while (! empty($queue)) {
            $u = array_shift($queue);
            $sorted[] = $u;
            foreach ($adj[$u] as $v) {
                $inDegree[$v]--;
                if ($inDegree[$v] === 0) {
                    $queue[] = $v;
                }
            }
        }

        if (count($sorted) !== count($nodeIds)) {
            throw new InvalidArgumentException('Circular dependency detected in project schedule.');
        }

        return $sorted;
    }
}
