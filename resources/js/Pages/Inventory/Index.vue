<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    stocks: Array,
    alerts: Array,
});
</script>

<template>
    <Head title="Inventory & Site Stores" />
    <AppLayout title="Inventory & Site Materials">
    <div class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900">Inventory & Site Materials</h1>
            <p class="text-sm text-slate-600">Warehouse balances (weighted-average costing), site stores, and min-stock alerts</p>
        </header>

        <div v-if="alerts && alerts.length" class="bg-amber-50 border border-amber-200 rounded-xl p-4 space-y-1">
            <div class="font-semibold text-sm text-amber-900">Low Stock Alerts</div>
            <div v-for="alert in alerts" :key="alert.id" class="text-xs text-amber-800">{{ alert.message }}</div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Warehouse / Site Store</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3">Item</th>
                        <th class="px-4 py-3 text-right">Qty on Hand</th>
                        <th class="px-4 py-3 text-right">Avg Cost</th>
                        <th class="px-4 py-3 text-right">Total Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="s in stocks" :key="s.id">
                        <td class="px-4 py-2.5">{{ s.warehouse?.name }}</td>
                        <td class="px-4 py-2.5 font-mono text-xs">{{ s.item?.sku }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ s.item?.name }}</td>
                        <td class="px-4 py-2.5 text-right">{{ s.quantity_on_hand }} {{ s.item?.base_unit }}</td>
                        <td class="px-4 py-2.5 text-right">{{ s.average_unit_cost }}</td>
                        <td class="px-4 py-2.5 text-right font-medium">{{ s.total_value }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    </AppLayout>
</template>
