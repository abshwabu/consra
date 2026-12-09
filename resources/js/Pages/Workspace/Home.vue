<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    stats: { type: Object, required: true },
    projects: { type: Array, default: () => [] },
    recentRisks: { type: Array, default: () => [] },
});
</script>

<template>
    <Head title="Workspace — Consra ERP" />
    <AppLayout title="Workspace Home">
        <div class="space-y-6">
            <!-- KPI Strip -->
            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-medium uppercase text-slate-500">Active Projects</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.projects_count }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-medium uppercase text-slate-500">Total Contract Value</div>
                    <div class="mt-1 text-2xl font-bold text-emerald-700">ETB {{ Number(stats.contract_value || 0).toLocaleString() }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-medium uppercase text-slate-500">Open Tasks</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.open_tasks }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="text-xs font-medium uppercase text-slate-500">Active Risks</div>
                    <div class="mt-1 text-2xl font-bold text-amber-600">{{ stats.open_risks }}</div>
                </div>
            </section>

            <!-- Quick Actions -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-base font-semibold text-slate-800">Quick Actions</h2>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Link href="/projects" class="rounded-lg border border-slate-200 p-3.5 hover:border-amber-400 hover:bg-amber-50/40 transition">
                        <div class="font-semibold text-sm text-slate-900">Manage Projects & WBS</div>
                        <div class="text-xs text-slate-500 mt-0.5">Open Gantt, budgets & baselines</div>
                    </Link>
                    <Link href="/my-tasks" class="rounded-lg border border-slate-200 p-3.5 hover:border-amber-400 hover:bg-amber-50/40 transition">
                        <div class="font-semibold text-sm text-slate-900">My Tasks & Time Logs</div>
                        <div class="text-xs text-slate-500 mt-0.5">Kanban, blockers & progress</div>
                    </Link>
                    <Link href="/dashboards/executive" class="rounded-lg border border-slate-200 p-3.5 hover:border-amber-400 hover:bg-amber-50/40 transition">
                        <div class="font-semibold text-sm text-slate-900">Executive & EVM S-Curve</div>
                        <div class="text-xs text-slate-500 mt-0.5">Cash, AR/AP, CPI/SPI health</div>
                    </Link>
                    <Link href="/site-ops" class="rounded-lg border border-slate-200 p-3.5 hover:border-amber-400 hover:bg-amber-50/40 transition">
                        <div class="font-semibold text-sm text-slate-900">Daily Site & Change Orders</div>
                        <div class="text-xs text-slate-500 mt-0.5">Site reports, snags & RFIs</div>
                    </Link>
                </div>
            </section>

            <!-- Projects List -->
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-800">Active Projects</h2>
                    <Link href="/projects" class="text-xs font-semibold text-amber-600 hover:underline">View all →</Link>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="py-2 pr-4">Code</th>
                                <th class="py-2 pr-4">Project</th>
                                <th class="py-2 pr-4">Progress</th>
                                <th class="py-2 pr-4">Contract Value</th>
                                <th class="py-2">Shortcuts</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="p in projects" :key="p.id">
                                <td class="py-2.5 pr-4 font-semibold">{{ p.code }}</td>
                                <td class="py-2.5 pr-4">{{ p.name }}</td>
                                <td class="py-2.5 pr-4">{{ p.progress_percent }}%</td>
                                <td class="py-2.5 pr-4">{{ p.currency }} {{ Number(p.contract_value || 0).toLocaleString() }}</td>
                                <td class="py-2.5 flex flex-wrap gap-2 text-xs">
                                    <Link :href="`/projects/${p.id}/gantt`" class="rounded bg-slate-100 px-2 py-1 font-medium text-slate-700 hover:bg-slate-200">Gantt</Link>
                                    <Link :href="`/projects/${p.id}/budget-variance`" class="rounded bg-slate-100 px-2 py-1 font-medium text-slate-700 hover:bg-slate-200">Budget</Link>
                                    <Link :href="`/client-portal/projects/${p.id}`" class="rounded bg-amber-100 px-2 py-1 font-medium text-amber-800 hover:bg-amber-200">Client Portal</Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
