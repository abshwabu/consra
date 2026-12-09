<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    utilization: Array,
});
</script>

<template>
    <Head title="Equipment & Fleet" />
    <AppLayout title="Equipment & Fleet Utilization">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">Equipment & Fleet Utilization</h1>
            <p class="text-sm text-slate-600">Asset register, utilization %, cost per hour, and overdue maintenance alerts</p>
        </header>

        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Equipment</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3 text-right">Hours Used</th>
                        <th class="px-4 py-3 text-right">Downtime</th>
                        <th class="px-4 py-3 text-right">Utilization</th>
                        <th class="px-4 py-3 text-right">Cost / Hr</th>
                        <th class="px-4 py-3 text-right">Maintenance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="row in utilization" :key="row.equipment_id">
                        <td class="px-4 py-2.5 font-mono text-xs">{{ row.code }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ row.name }}</td>
                        <td class="px-4 py-2.5 capitalize">{{ row.ownership_type }}</td>
                        <td class="px-4 py-2.5 text-right">{{ row.hours_used }}h</td>
                        <td class="px-4 py-2.5 text-right">{{ row.downtime_hours }}h</td>
                        <td class="px-4 py-2.5 text-right">{{ row.utilization_percent }}%</td>
                        <td class="px-4 py-2.5 text-right">{{ row.cost_per_hour }}</td>
                        <td class="px-4 py-2.5 text-right">
                            <span v-if="row.overdue_maintenance_count > 0" class="px-2 py-0.5 rounded bg-rose-100 text-rose-700 text-xs">
                                {{ row.overdue_maintenance_count }} Overdue
                            </span>
                            <span v-else class="text-xs text-emerald-600">OK</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    </AppLayout>
</template>
