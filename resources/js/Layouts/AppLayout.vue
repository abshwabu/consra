<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps({
    title: { type: String, default: '' },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || null);
const tenant = computed(() => page.props.tenant || null);
const moreOpen = ref(false);

const primaryLinks = [
    { label: 'Home', href: '/workspace' },
    { label: 'Projects', href: '/projects' },
    { label: 'Tasks', href: '/my-tasks' },
    { label: 'Site Ops', href: '/site-ops' },
    { label: 'Documents', href: '/documents' },
];

const moreLinks = [
    { label: 'Executive & EVM', href: '/dashboards/executive' },
    { label: 'Procurement', href: '/procurement' },
    { label: 'Inventory', href: '/inventory' },
    { label: 'Fleet', href: '/fleet' },
    { label: 'HR & Payroll', href: '/hr' },
];

function isActive(href) {
    return page.url.startsWith(href);
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Single Clean Top Navbar -->
        <header class="sticky top-0 z-30 border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 h-14">
                <div class="flex items-center gap-6">
                    <Link href="/workspace" class="flex items-center gap-2 font-bold text-slate-900">
                        <span class="flex h-7 w-7 items-center justify-center rounded-md bg-amber-500 text-xs font-black text-white">C</span>
                        <span>Consra</span>
                    </Link>

                    <nav class="hidden md:flex items-center gap-1 text-sm">
                        <Link
                            v-for="item in primaryLinks"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-md px-3 py-1.5 font-medium transition"
                            :class="isActive(item.href) ? 'bg-slate-100 text-slate-900' : 'text-slate-600 hover:text-slate-900'"
                        >
                            {{ item.label }}
                        </Link>

                        <div class="relative">
                            <button
                                type="button"
                                class="rounded-md px-3 py-1.5 font-medium text-slate-600 hover:text-slate-900"
                                @click="moreOpen = !moreOpen"
                            >
                                More ▾
                            </button>
                            <div
                                v-if="moreOpen"
                                class="absolute left-0 mt-1 w-44 rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
                                @mouseleave="moreOpen = false"
                            >
                                <Link
                                    v-for="item in moreLinks"
                                    :key="item.href"
                                    :href="item.href"
                                    class="block px-3.5 py-2 text-sm text-slate-700 hover:bg-slate-50"
                                    @click="moreOpen = false"
                                >
                                    {{ item.label }}
                                </Link>
                                <div class="my-1 border-t border-slate-100" />
                                <a href="/admin" class="block px-3.5 py-2 text-sm text-slate-500 hover:bg-slate-50">
                                    Admin Panel
                                </a>
                            </div>
                        </div>
                    </nav>
                </div>

                <div class="flex items-center gap-3 text-xs">
                    <span v-if="tenant" class="hidden sm:inline text-slate-500">{{ tenant.name }}</span>
                    <span v-if="user" class="font-medium text-slate-800">{{ user.name }}</span>
                    <button
                        type="button"
                        class="rounded-md border border-slate-200 px-2.5 py-1 text-slate-600 hover:bg-slate-100"
                        @click="logout"
                    >
                        Sign out
                    </button>
                </div>
            </div>
        </header>

        <!-- Clean Centered Content -->
        <main class="mx-auto max-w-6xl px-6 py-8">
            <h1 v-if="title" class="mb-6 text-xl font-bold text-slate-900">{{ title }}</h1>
            <slot />
        </main>
    </div>
</template>
