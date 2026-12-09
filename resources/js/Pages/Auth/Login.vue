<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    email: 'owner@abyssinia.test',
    password: 'password',
    remember: true,
});

const quickAccounts = [
    { label: 'Owner (Abyssinia)', email: 'owner@abyssinia.test' },
    { label: 'Project Manager', email: 'pm@abyssinia.test' },
    { label: 'Accountant', email: 'accountant@abyssinia.test' },
    { label: 'Client (Read-Only)', email: 'client@abyssinia.test' },
];

function fillAccount(email) {
    form.email = email;
    form.password = 'password';
}

function submit() {
    form.post('/login');
}
</script>

<template>
    <Head title="Sign In — Consra ERP" />

    <div class="min-h-screen flex items-center justify-center bg-slate-950 p-6">
        <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-2xl space-y-6 text-slate-100">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 font-black text-slate-950">
                    C
                </div>
                <div>
                    <h1 class="text-xl font-bold text-white">Sign in to Consra ERP</h1>
                    <p class="text-xs text-slate-400">Construction Operations & Finance Workspace</p>
                </div>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1">Email</label>
                    <input
                        v-model="form.email"
                        type="email"
                        required
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-white focus:border-amber-400 focus:outline-none"
                    />
                    <div v-if="form.errors.email" class="mt-1 text-xs text-rose-400">{{ form.errors.email }}</div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-300 mb-1">Password</label>
                    <input
                        v-model="form.password"
                        type="password"
                        required
                        class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-white focus:border-amber-400 focus:outline-none"
                    />
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full rounded-xl bg-gradient-to-r from-amber-400 to-orange-500 py-2.5 text-sm font-bold text-slate-950 shadow-lg transition hover:brightness-110 disabled:opacity-60"
                >
                    {{ form.processing ? 'Signing in...' : 'Sign In to Workspace' }}
                </button>
            </form>

            <div class="border-t border-slate-800 pt-4">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">
                    Quick Demo Accounts (password: password)
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-for="acc in quickAccounts"
                        :key="acc.email"
                        type="button"
                        class="rounded-lg border border-slate-700 bg-slate-950 px-2.5 py-1.5 text-left text-xs text-slate-300 hover:border-amber-400/60 hover:text-white"
                        @click="fillAccount(acc.email)"
                    >
                        {{ acc.label }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
