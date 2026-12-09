<script setup>
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    executive: { type: Object, required: true },
    health: { type: Object, default: null },
    accountability: { type: Array, default: () => [] },
});

const sCurvePoints = computed(() => props.health?.evm?.s_curve || []);

const maxCurveVal = computed(() => {
    const vals = sCurvePoints.value.flatMap((p) => [p.pv ?? 0, p.ev ?? 0, p.ac ?? 0]);
    return Math.max(1, ...vals);
});

function polyline(key) {
    const pts = sCurvePoints.value;
    if (!pts.length) return '';
    return pts
        .map((p, idx) => {
            if (p[key] === null || p[key] === undefined) return null;
            const x = pts.length === 1 ? 300 : (idx / (pts.length - 1)) * 560 + 20;
            const y = 180 - (p[key] / maxCurveVal.value) * 150;
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .filter(Boolean)
        .join(' ');
}

function ragClass(rag) {
    if (rag === 'green') return 'bg-emerald-100 text-emerald-800';
    if (rag === 'amber') return 'bg-amber-100 text-amber-800';
    return 'bg-rose-100 text-rose-800';
}
</script>

<template>
    <Head title="Executive & EVM — Consra ERP" />
    <AppLayout title="Executive & Earned Value Dashboard">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">Executive & Earned Value Dashboard</h1>
            <p class="text-sm text-slate-600">Portfolio cash position, profitability ranking, EVM S-curve, and accountability.</p>
        </header>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs uppercase text-slate-500">Cash Position</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ executive.cash_position?.toLocaleString() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs uppercase text-slate-500">Receivables (AR)</div>
                <div class="mt-1 text-xl font-bold text-emerald-700">{{ executive.accounts_receivable?.toLocaleString() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs uppercase text-slate-500">Payables (AP)</div>
                <div class="mt-1 text-xl font-bold text-rose-700">{{ executive.accounts_payable?.toLocaleString() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="text-xs uppercase text-slate-500">Active Projects</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ executive.project_count }}</div>
            </div>
        </section>

        <section v-if="health" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold text-slate-800">
                    Project Health: {{ health.project.code }} — {{ health.project.name }}
                </h2>
                <div class="flex gap-2 text-xs font-semibold uppercase">
                    <span class="rounded px-2 py-1" :class="ragClass(health.indicators.schedule)">Schedule: {{ health.indicators.schedule }}</span>
                    <span class="rounded px-2 py-1" :class="ragClass(health.indicators.cost)">Cost: {{ health.indicators.cost }}</span>
                    <span class="rounded px-2 py-1" :class="ragClass(health.indicators.overall)">Overall: {{ health.indicators.overall }}</span>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-4 lg:grid-cols-8 text-xs">
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">PV</div><div class="font-bold">{{ health.evm.pv }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">EV</div><div class="font-bold">{{ health.evm.ev }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">AC</div><div class="font-bold">{{ health.evm.ac }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">SPI</div><div class="font-bold">{{ health.evm.spi }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">CPI</div><div class="font-bold">{{ health.evm.cpi }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">EAC</div><div class="font-bold">{{ health.evm.eac }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">ETC</div><div class="font-bold">{{ health.evm.etc }}</div></div>
                <div class="rounded bg-slate-50 p-2.5"><div class="text-slate-500">VAC</div><div class="font-bold">{{ health.evm.vac }}</div></div>
            </div>

            <div>
                <div class="mb-2 text-xs font-medium text-slate-600">EVM S-Curve (Blue = PV, Green = EV, Red = AC)</div>
                <svg viewBox="0 0 600 200" class="h-48 w-full rounded border border-slate-100 bg-slate-50">
                    <polyline fill="none" stroke="#2563eb" stroke-width="2.5" :points="polyline('pv')" />
                    <polyline fill="none" stroke="#16a34a" stroke-width="2.5" :points="polyline('ev')" />
                    <polyline fill="none" stroke="#dc2626" stroke-width="2.5" :points="polyline('ac')" />
                </svg>
            </div>
        </section>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Profitability Ranking</h2>
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-slate-500">
                        <tr>
                            <th class="py-2">Project</th>
                            <th class="py-2">Revenue</th>
                            <th class="py-2">Expenses</th>
                            <th class="py-2">Profit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in executive.profitability_ranking" :key="p.project_id">
                            <td class="py-2 font-medium">{{ p.code }} — {{ p.name }}</td>
                            <td class="py-2">{{ p.revenue }}</td>
                            <td class="py-2">{{ p.expenses }}</td>
                            <td class="py-2 font-semibold">{{ p.net_profit }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Accountability Report</h2>
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-slate-500">
                        <tr>
                            <th class="py-2">Person</th>
                            <th class="py-2">Tasks</th>
                            <th class="py-2">Overdue</th>
                            <th class="py-2">Completion</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in accountability" :key="row.user_id">
                            <td class="py-2 font-medium">{{ row.name }}</td>
                            <td class="py-2">{{ row.assigned_tasks_count }}</td>
                            <td class="py-2 text-rose-600">{{ row.overdue_tasks_count }}</td>
                            <td class="py-2">{{ row.completion_rate }}%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    </AppLayout>
</template>
