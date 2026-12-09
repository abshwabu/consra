<script setup>
import { Head } from '@inertiajs/vue3';

defineProps({
    appName: String,
    dates: Object,
});
</script>

<template>
    <Head title="Consra ERP" />
    <main class="min-h-screen flex items-center justify-center p-6">
        <div class="max-w-xl w-full bg-white rounded-xl shadow-sm border border-slate-200 p-8 space-y-4">
            <h1 class="text-2xl font-bold text-slate-900">{{ appName }}</h1>
            <p class="text-slate-600">
                Multi-tenant Construction ERP Foundation (Laravel 11, PostgreSQL, Vue 3 Inertia, Filament).
            </p>
            <div v-if="dates" class="bg-slate-50 rounded-lg p-4 text-sm space-y-1">
                <div><span class="font-medium">Gregorian:</span> {{ dates.gregorian }}</div>
                <div><span class="font-medium">Ethiopian:</span> {{ dates.ethiopian_human }} ({{ dates.ethiopian_amharic }})</div>
            </div>
            <div class="pt-2">
                <a href="/admin" class="inline-flex items-center px-4 py-2 rounded-lg bg-amber-600 text-white text-sm font-medium hover:bg-amber-700">
                    Open Filament Admin Panel
                </a>
            </div>
        </div>
    </main>
</template>
