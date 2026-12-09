<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    project: Object,
    report: Object,
});

function formatMoney(val, currency = 'ETB') {
    return `${currency} ${Number(val || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
</script>

<template>
    <Head :title="`Budget Variance — ${project.name}`" />
    <AppLayout :title="`Budget Variance — ${project.code}`">
    <div class="space-y-6">
        <header class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">{{ project.code }} — Budget Variance Report</h1>
                <p class="text-sm text-slate-600" v-if="report.budget">
                    Active Budget: {{ report.budget.name }} (v{{ report.budget.version }}) · {{ report.budget.status }}
                </p>
                <p class="text-sm text-amber-600" v-else>No approved budget yet.</p>
            </div>
        </header>

        <!-- Summary KPIs -->
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <div class="text-xs text-slate-500">Approved Budget</div>
                <div class="text-lg font-bold text-slate-900 mt-1">{{ formatMoney(report.summary.total_budget, project.currency) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <div class="text-xs text-slate-500">Committed</div>
                <div class="text-lg font-bold text-sky-700 mt-1">{{ formatMoney(report.summary.total_committed, project.currency) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <div class="text-xs text-slate-500">Actual Spent</div>
                <div class="text-lg font-bold text-amber-700 mt-1">{{ formatMoney(report.summary.total_actual, project.currency) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <div class="text-xs text-slate-500">Forecast to Complete</div>
                <div class="text-lg font-bold text-slate-700 mt-1">{{ formatMoney(report.summary.total_forecast_to_complete, project.currency) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl p-4">
                <div class="text-xs text-slate-500">Variance</div>
                <div class="text-lg font-bold mt-1" :class="report.summary.total_variance < 0 ? 'text-rose-600' : 'text-emerald-600'">
                    {{ formatMoney(report.summary.total_variance, project.currency) }}
                </div>
            </div>
        </div>

        <!-- By Cost Code & By WBS -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Variance by Cost Code</div>
                <table class="w-full text-xs text-left">
                    <thead class="border-b border-slate-200 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2">Cost Code</th>
                            <th class="px-4 py-2 text-right">Budget</th>
                            <th class="px-4 py-2 text-right">Committed</th>
                            <th class="px-4 py-2 text-right">Actual</th>
                            <th class="px-4 py-2 text-right">Variance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in report.by_cost_code" :key="row.label">
                            <td class="px-4 py-2.5 font-medium">{{ row.label }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.budget, '') }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.committed, '') }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.actual, '') }}</td>
                            <td class="px-4 py-2.5 text-right font-medium" :class="row.variance < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ formatMoney(row.variance, '') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm text-slate-800">Variance by WBS Item</div>
                <table class="w-full text-xs text-left">
                    <thead class="border-b border-slate-200 text-slate-500 uppercase">
                        <tr>
                            <th class="px-4 py-2">WBS</th>
                            <th class="px-4 py-2 text-right">Budget</th>
                            <th class="px-4 py-2 text-right">Committed</th>
                            <th class="px-4 py-2 text-right">Actual</th>
                            <th class="px-4 py-2 text-right">Variance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="row in report.by_wbs_item" :key="row.label">
                            <td class="px-4 py-2.5 font-medium">{{ row.label }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.budget, '') }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.committed, '') }}</td>
                            <td class="px-4 py-2.5 text-right">{{ formatMoney(row.actual, '') }}</td>
                            <td class="px-4 py-2.5 text-right font-medium" :class="row.variance < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ formatMoney(row.variance, '') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </AppLayout>
</template>
