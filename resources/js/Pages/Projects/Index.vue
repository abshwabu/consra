<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

defineProps({
    projects: { type: Array, default: () => [] },
    clients: { type: Array, default: () => [] },
});

const showCreate = ref(false);
const form = useForm({
    code: '',
    name: '',
    client_id: '',
    site_location: '',
    contract_value: '',
    type: 'commercial',
});

function submit() {
    form.post('/projects', {
        onSuccess: () => {
            form.reset();
            showCreate.value = false;
        },
    });
}
</script>

<template>
    <Head title="Projects — Consra ERP" />
    <AppLayout title="Projects & WBS">
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <p class="text-sm text-slate-600">Select a project to open its Gantt schedule, budget variance, or client portal.</p>
                <button
                    type="button"
                    class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-400"
                    @click="showCreate = !showCreate"
                >
                    {{ showCreate ? 'Cancel' : '+ New Project' }}
                </button>
            </div>

            <form v-if="showCreate" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Project Code</label>
                    <input v-model="form.code" required placeholder="PRJ-2026-01" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Project Name</label>
                    <input v-model="form.name" required placeholder="Bole Office Complex" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Client</label>
                    <select v-model="form.client_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">— Select Client —</option>
                        <option v-for="c in clients" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Contract Value (ETB)</label>
                    <input v-model="form.contract_value" type="number" step="0.01" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div class="sm:col-span-2 flex justify-end">
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">
                        Save Project
                    </button>
                </div>
            </form>

            <div class="grid gap-4 md:grid-cols-2">
                <div v-for="p in projects" :key="p.id" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-xs font-semibold text-amber-600">{{ p.code }}</div>
                            <h3 class="text-base font-bold text-slate-900">{{ p.name }}</h3>
                            <div class="text-xs text-slate-500">{{ p.site_location || 'Ethiopia' }}</div>
                        </div>
                        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">{{ p.status }}</span>
                    </div>

                    <div class="text-xs text-slate-600 flex justify-between">
                        <span>Progress: <strong>{{ p.progress_percent }}%</strong></span>
                        <span>Contract: <strong>{{ p.currency }} {{ Number(p.contract_value || 0).toLocaleString() }}</strong></span>
                    </div>

                    <div class="pt-2 border-t border-slate-100 flex flex-wrap gap-2 text-xs">
                        <Link :href="`/projects/${p.id}/gantt`" class="rounded bg-slate-900 px-3 py-1.5 font-medium text-white">Open Gantt</Link>
                        <Link :href="`/projects/${p.id}/budget-variance`" class="rounded border border-slate-300 px-3 py-1.5 font-medium text-slate-700">Budget Variance</Link>
                        <Link :href="`/client-portal/projects/${p.id}`" class="rounded border border-amber-300 bg-amber-50 px-3 py-1.5 font-medium text-amber-900">Client Portal</Link>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
