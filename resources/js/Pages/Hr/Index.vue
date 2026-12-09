<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    employees: Array,
    payrollRuns: Array,
});
</script>

<template>
    <Head title="HR, Labor & Payroll" />
    <AppLayout title="HR, Labor & Payroll">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">HR, Labor & Payroll</h1>
            <p class="text-sm text-slate-600">Employees, daily labor, attendance, and Ethiopian payroll runs</p>
        </header>

        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm">Payroll Runs</div>
            <table class="w-full text-sm text-left">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-2">Run #</th>
                        <th class="px-4 py-2">Period</th>
                        <th class="px-4 py-2 text-right">Gross</th>
                        <th class="px-4 py-2 text-right">Tax</th>
                        <th class="px-4 py-2 text-right">Net Pay</th>
                        <th class="px-4 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="run in payrollRuns" :key="run.id">
                        <td class="px-4 py-2.5 font-mono text-xs">{{ run.run_number }}</td>
                        <td class="px-4 py-2.5">{{ run.period_name }}</td>
                        <td class="px-4 py-2.5 text-right">ETB {{ run.total_gross }}</td>
                        <td class="px-4 py-2.5 text-right">ETB {{ run.total_income_tax }}</td>
                        <td class="px-4 py-2.5 text-right font-medium">ETB {{ run.total_net_pay }}</td>
                        <td class="px-4 py-2.5 capitalize">{{ run.status }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    </AppLayout>
</template>
