<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    project: Object,
    items: Array,
    dependencies: Array,
    baselineItems: Object,
});

const localItems = ref([...props.items]);
const dayWidth = 36;
const rowHeight = 44;

const dateRange = computed(() => {
    const dates = localItems.value
        .flatMap((i) => [i.planned_start_date, i.planned_end_date])
        .filter(Boolean)
        .map((d) => new Date(d));

    if (dates.length === 0) {
        const today = new Date();
        return { start: today, days: 30 };
    }

    const min = new Date(Math.min(...dates));
    const max = new Date(Math.max(...dates));
    min.setDate(min.getDate() - 2);
    max.setDate(max.getDate() + 5);

    const diffDays = Math.max(14, Math.ceil((max - min) / 86400000) + 1);
    return { start: min, days: diffDays };
});

const timelineDays = computed(() => {
    const arr = [];
    for (let i = 0; i < dateRange.value.days; i++) {
        const d = new Date(dateRange.value.start);
        d.setDate(d.getDate() + i);
        arr.push(d);
    }
    return arr;
});

function dayOffset(dateStr) {
    if (!dateStr) return 0;
    const d = new Date(dateStr);
    return Math.round((d - dateRange.value.start) / 86400000);
}

function barLeft(item) {
    return dayOffset(item.planned_start_date) * dayWidth;
}

function barWidth(item) {
    if (!item.planned_start_date || !item.planned_end_date) return dayWidth;
    if (item.is_milestone) return 18;
    const span = Math.max(1, dayOffset(item.planned_end_date) - dayOffset(item.planned_start_date) + 1);
    return span * dayWidth;
}

function baselineLeft(item) {
    const b = props.baselineItems?.[item.id];
    return b?.planned_start_date ? dayOffset(b.planned_start_date) * dayWidth : null;
}

function baselineWidth(item) {
    const b = props.baselineItems?.[item.id];
    if (!b?.planned_start_date || !b?.planned_end_date) return 0;
    return Math.max(1, dayOffset(b.planned_end_date) - dayOffset(b.planned_start_date) + 1) * dayWidth;
}

const rowIndexById = computed(() => {
    const map = {};
    localItems.value.forEach((item, idx) => {
        map[item.id] = idx;
    });
    return map;
});

const dependencyPaths = computed(() => {
    const byId = Object.fromEntries(localItems.value.map((i) => [i.id, i]));
    return (props.dependencies || []).map((dep) => {
        const pred = byId[dep.predecessor_id];
        const succ = byId[dep.successor_id];
        if (!pred || !succ) return null;

        const pRow = rowIndexById.value[pred.id];
        const sRow = rowIndexById.value[succ.id];
        const x1 = dep.type.startsWith('S') ? barLeft(pred) : barLeft(pred) + barWidth(pred);
        const y1 = pRow * rowHeight + rowHeight / 2;
        const x2 = dep.type.endsWith('S') ? barLeft(succ) : barLeft(succ) + barWidth(succ);
        const y2 = sRow * rowHeight + rowHeight / 2;
        const midX = (x1 + x2) / 2;

        return {
            id: dep.id,
            d: `M ${x1} ${y1} L ${midX} ${y1} L ${midX} ${y2} L ${x2} ${y2}`,
        };
    }).filter(Boolean);
});

const dragging = ref(null);
const statusMessage = ref('');

function startDrag(event, item) {
    if (item.node_type === 'phase' || item.node_type === 'work_package') return;
    dragging.value = {
        item,
        startX: event.clientX,
        origStart: item.planned_start_date,
        deltaDays: 0,
    };
    window.addEventListener('mousemove', onDragMove);
    window.addEventListener('mouseup', onDragEnd);
}

function onDragMove(event) {
    if (!dragging.value) return;
    const dx = event.clientX - dragging.value.startX;
    dragging.value.deltaDays = Math.round(dx / dayWidth);
}

async function onDragEnd() {
    window.removeEventListener('mousemove', onDragMove);
    window.removeEventListener('mouseup', onDragEnd);
    if (!dragging.value) return;

    const { item, origStart, deltaDays } = dragging.value;
    dragging.value = null;

    if (!deltaDays || !origStart) return;

    const newDate = new Date(origStart);
    newDate.setDate(newDate.getDate() + deltaDays);
    const iso = newDate.toISOString().slice(0, 10);

    try {
        statusMessage.value = 'Rescheduling...';
        const res = await fetch(`/api/v1/projects/${props.project.id}/wbs/${item.id}/reschedule`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
            },
            body: JSON.stringify({ planned_start_date: iso }),
        });

        if (res.ok) {
            const ganttRes = await fetch(`/api/v1/projects/${props.project.id}/gantt`, {
                headers: { Accept: 'application/json' },
            });
            if (ganttRes.ok) {
                const payload = await ganttRes.json();
                localItems.value = payload.data.items;
            }
            statusMessage.value = 'Schedule updated.';
        } else {
            statusMessage.value = 'Failed to reschedule task.';
        }
    } catch {
        statusMessage.value = 'Network error while rescheduling.';
    }
}
</script>

<template>
    <Head :title="`Gantt — ${project.name}`" />
    <AppLayout :title="`Gantt — ${project.code}`">
    <div>
        <header class="mb-4 flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-900">{{ project.code }} — {{ project.name }}</h1>
                <p class="text-sm text-slate-600">
                    Progress: {{ project.progress_percent }}% · Drag task bars horizontally to reschedule and shift dependents
                </p>
            </div>
            <div class="flex items-center gap-3 text-xs">
                <span v-if="statusMessage" class="px-2.5 py-1 rounded bg-slate-200 text-slate-700">{{ statusMessage }}</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-rose-500 inline-block"></span> Critical Path</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded bg-sky-500 inline-block"></span> Non-Critical</span>
                <span class="inline-flex items-center gap-1"><span class="w-3 h-1.5 rounded bg-slate-400 inline-block"></span> Baseline</span>
            </div>
        </header>

        <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-x-auto flex">
            <!-- WBS Tree Column -->
            <div class="w-80 shrink-0 border-r border-slate-200">
                <div class="h-10 px-4 flex items-center text-xs font-semibold uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                    WBS Task
                </div>
                <div
                    v-for="item in localItems"
                    :key="item.id"
                    class="px-4 flex items-center justify-between border-b border-slate-100 text-sm"
                    :style="{ height: `${rowHeight}px` }"
                >
                    <div class="truncate" :class="item.node_type === 'phase' ? 'font-semibold text-slate-900' : 'pl-4 text-slate-700'">
                        <span v-if="item.code" class="text-xs text-slate-400 mr-1.5">{{ item.code }}</span>
                        {{ item.title }}
                    </div>
                    <span class="text-xs font-medium ml-2" :class="item.is_critical ? 'text-rose-600' : 'text-slate-500'">
                        {{ item.progress_percent }}%
                    </span>
                </div>
            </div>

            <!-- Timeline Grid -->
            <div class="relative flex-1 overflow-x-auto">
                <div class="flex h-10 border-b border-slate-200 bg-slate-50" :style="{ width: `${timelineDays.length * dayWidth}px` }">
                    <div
                        v-for="(day, idx) in timelineDays"
                        :key="idx"
                        class="shrink-0 border-r border-slate-100 flex items-center justify-center text-[10px] text-slate-500"
                        :style="{ width: `${dayWidth}px` }"
                    >
                        {{ day.getDate() }}/{{ day.getMonth() + 1 }}
                    </div>
                </div>

                <div class="relative" :style="{ width: `${timelineDays.length * dayWidth}px`, height: `${localItems.length * rowHeight}px` }">
                    <!-- Dependency Arrows -->
                    <svg class="absolute inset-0 pointer-events-none w-full h-full">
                        <path
                            v-for="path in dependencyPaths"
                            :key="path.id"
                            :d="path.d"
                            fill="none"
                            stroke="#64748b"
                            stroke-width="1.5"
                        />
                    </svg>

                    <!-- Task Rows -->
                    <div
                        v-for="item in localItems"
                        :key="item.id"
                        class="relative border-b border-slate-100"
                        :style="{ height: `${rowHeight}px` }"
                    >
                        <!-- Baseline Ghost Bar -->
                        <div
                            v-if="baselineLeft(item) !== null"
                            class="absolute bottom-1 h-1.5 rounded bg-slate-400/70"
                            :style="{ left: `${baselineLeft(item)}px`, width: `${baselineWidth(item)}px` }"
                        ></div>

                        <!-- Task Bar -->
                        <div
                            v-if="item.planned_start_date"
                            @mousedown="startDrag($event, item)"
                            class="absolute top-2 h-6 rounded cursor-grab active:cursor-grabbing shadow-xs flex items-center px-2 text-[11px] text-white font-medium select-none"
                            :class="[
                                item.is_milestone ? 'rotate-45 !w-4 !h-4 !top-3.5 !px-0 bg-amber-500' :
                                item.node_type === 'phase' ? 'bg-slate-700 cursor-default' :
                                item.is_critical ? 'bg-rose-500' : 'bg-sky-500'
                            ]"
                            :style="{
                                left: `${barLeft(item) + (dragging?.item?.id === item.id ? dragging.deltaDays * dayWidth : 0)}px`,
                                width: `${barWidth(item)}px`,
                            }"
                        >
                            <span v-if="!item.is_milestone" class="truncate">{{ item.duration_days }}d</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </AppLayout>
</template>
