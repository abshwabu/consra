<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    purchaseOrders: Array,
    subcontracts: Array,
    vendors: Array,
});
</script>

<template>
    <Head title="Procurement & Subcontracts" />
    <AppLayout title="Procurement & Subcontractors">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">Procurement & Subcontractors</h1>
            <p class="text-sm text-slate-600">Purchase orders, budget checks, GRNs, and subcontractor certificates</p>
        </header>

        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 font-semibold text-sm">Purchase Orders</div>
            <table class="w-full text-sm text-left">
                <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-2">PO #</th>
                        <th class="px-4 py-2">Vendor</th>
                        <th class="px-4 py-2 text-right">Amount</th>
                        <th class="px-4 py-2">Budget Check</th>
                        <th class="px-4 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="po in purchaseOrders" :key="po.id">
                        <td class="px-4 py-2.5 font-medium">{{ po.po_number }}</td>
                        <td class="px-4 py-2.5">{{ po.vendor?.name }}</td>
                        <td class="px-4 py-2.5 text-right">{{ po.currency }} {{ po.total_amount }}</td>
                        <td class="px-4 py-2.5">
                            <span v-if="po.exceeds_budget" class="text-xs px-2 py-0.5 rounded bg-rose-100 text-rose-700">
                                Overrun (+{{ po.budget_overrun_amount }})
                            </span>
                            <span v-else class="text-xs px-2 py-0.5 rounded bg-emerald-100 text-emerald-700">Within Budget</span>
                        </td>
                        <td class="px-4 py-2.5 capitalize">{{ po.status.replace('_', ' ') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    </AppLayout>
</template>
