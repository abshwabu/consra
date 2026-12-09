<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    stats: { type: Object, required: true },
    projects: { type: Array, default: () => [] },
});
</script>

<template>
    <Head title="Home — Consra" />
    <AppLayout>
        <div class="space-y-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Workspace</h1>
                    <p class="text-sm text-slate-500">Overview of your active construction projects and tasks.</p>
                </div>
                <Link
                    href="/projects"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    + New Project
                </Link>
            </div>

            <!-- Simple 3-Stat Row -->
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Active Projects</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.projects_count }}</div>
                </div>
                <div class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Open Tasks</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.open_tasks }}</div>
                </div>
                <div class="rounded-lg border border-slate-200 bg-white p-4">
                    <div class="text-xs text-slate-500">Active Risks</div>
                    <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.open_risks }}</div>
                </div>
            </div>

            <!-- Clean Projects Table -->
            <div class="rounded-lg border border-slate-200 bg-white overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-800">Projects</h2>
                    <Link href="/projects" class="text-xs font-medium text-slate-600 hover:text-slate-900">View all →</Link>
                </div>
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50 text-xs text-slate-500">
                        <tr>
                            <th class="px-5 py-2.5 font-medium">Project</th>
                            <th class="px-5 py-2.5 font-medium">Progress</th>
                            <th class="px-5 py-2.5 font-medium text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="p in projects" :key="p.id">
                            <td class="px-5 py-3">
                                <div class="font-medium text-slate-900">{{ p.name }}</div>
                                <div class="text-xs text-slate-500">{{ p.code }}</div>
                            </td>
                            <td class="px-5 py-3 text-slate-700">{{ p.progress_percent }}%</td>
                            <td class="px-5 py-3 text-right space-x-2 text-xs">
                                <Link :href="`/projects/${p.id}/gantt`" class="text-slate-700 hover:underline">Gantt</Link>
                                <Link :href="`/projects/${p.id}/budget-variance`" class="text-slate-700 hover:underline">Budget</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
