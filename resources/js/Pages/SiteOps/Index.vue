<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    dailyReports: Array,
    changeOrders: Array,
    snags: Array,
    rfis: Array,
});
</script>

<template>
    <Head title="Site Operations, Quality & Safety" />
    <AppLayout title="Site Operations, Quality & Safety">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">Site Operations, Quality & Safety</h1>
            <p class="text-sm text-slate-600">Daily site logs, snags, RFIs, safety, and change orders</p>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm">Daily Site Reports</div>
                <div class="divide-y divide-slate-100">
                    <div v-for="r in dailyReports" :key="r.id" class="p-4 text-sm space-y-1">
                        <div class="flex justify-between font-medium">
                            <span>{{ r.project?.code }} · {{ r.report_date }}</span>
                            <span class="capitalize text-xs px-2 py-0.5 rounded bg-slate-100">{{ r.weather }} · {{ r.workforce_count }} workers</span>
                        </div>
                        <p class="text-slate-600 text-xs">{{ r.work_done }}</p>
                    </div>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm">Change Orders</div>
                <div class="divide-y divide-slate-100">
                    <div v-for="co in changeOrders" :key="co.id" class="p-4 text-sm flex justify-between items-center">
                        <div>
                            <div class="font-medium">{{ co.co_number }} — {{ co.title }}</div>
                            <div class="text-xs text-slate-500">Cost: ETB {{ co.cost_impact }} · Schedule: {{ co.schedule_impact_days }}d</div>
                        </div>
                        <span class="text-xs px-2 py-0.5 rounded bg-amber-100 text-amber-800 capitalize">{{ co.approval_status }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </AppLayout>
</template>
