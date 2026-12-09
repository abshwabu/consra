<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    title: { type: String, default: '' },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || null);
const tenant = computed(() => page.props.tenant || null);
const dates = computed(() => page.props.dates || null);
const sidebarOpen = ref(false);

const navGroups = [
    {
        label: 'Overview',
        items: [
            { label: 'Workspace Home', href: '/workspace' },
            { label: 'Executive & EVM', href: '/dashboards/executive' },
        ],
    },
    {
        label: 'Projects & Tasks',
        items: [
            { label: 'Projects & WBS', href: '/projects' },
            { label: 'My Tasks', href: '/my-tasks' },
        ],
    },
    {
        label: 'Operations & Finance',
        items: [
            { label: 'Procurement', href: '/procurement' },
            { label: 'Inventory & Stores', href: '/inventory' },
            { label: 'Fleet & Equipment', href: '/fleet' },
            { label: 'HR & Payroll', href: '/hr' },
        ],
    },
    {
        label: 'Field & Docs',
        items: [
            { label: 'Site Operations', href: '/site-ops' },
            { label: 'Documents & Drawings', href: '/documents' },
        ],
    },
];

function isActive(href) {
    return page.url.startsWith(href);
}

function logout() {
    router.post('/logout');
}
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900 flex">
        <!-- Sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-40 w-64 bg-slate-950 text-slate-100 flex flex-col border-r border-slate-800 transition-transform lg:static lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex items-center justify-between px-5 py-4 border-b border-slate-800">
                <Link href="/workspace" class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br from-amber-400 to-orange-500 font-black text-slate-950">
                        C
                    </div>
                    <div>
                        <div class="text-sm font-bold text-white leading-tight">Consra ERP</div>
                        <div class="text-[11px] text-amber-400 truncate max-w-[140px]">{{ tenant?.name || 'Workspace' }}</div>
                    </div>
                </Link>
                <button type="button" class="lg:hidden text-slate-400" @click="sidebarOpen = false">✕</button>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
                <div v-for="group in navGroups" :key="group.label">
                    <div class="px-3 mb-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        {{ group.label }}
                    </div>
                    <ul class="space-y-1">
                        <li v-for="item in group.items" :key="item.href">
                            <Link
                                :href="item.href"
                                class="block rounded-lg px-3 py-2 text-sm font-medium transition"
                                :class="isActive(item.href)
                                    ? 'bg-amber-400 text-slate-950 font-semibold'
                                    : 'text-slate-300 hover:bg-slate-900 hover:text-white'"
                            >
                                {{ item.label }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="border-t border-slate-800 p-4 space-y-2 text-xs">
                <a
                    href="/admin"
                    class="block w-full rounded-lg border border-slate-700 px-3 py-2 text-center font-medium text-slate-300 hover:bg-slate-900 hover:text-white"
                >
                    Advanced Admin (Filament)
                </a>
                <button
                    type="button"
                    class="block w-full rounded-lg bg-slate-900 px-3 py-2 text-center font-medium text-rose-400 hover:bg-slate-800"
                    @click="logout"
                >
                    Sign Out
                </button>
            </div>
        </aside>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-slate-200 bg-white px-6 py-3.5">
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="rounded-md border border-slate-200 px-2.5 py-1 text-sm lg:hidden"
                        @click="sidebarOpen = true"
                    >
                        Menu
                    </button>
                    <h1 v-if="title" class="text-lg font-bold text-slate-900">{{ title }}</h1>
                </div>

                <div class="flex items-center gap-4 text-xs">
                    <span v-if="dates" class="hidden sm:inline-block rounded-full bg-slate-100 px-3 py-1 text-slate-600">
                        {{ dates.ethiopian_human }} • {{ dates.gregorian }}
                    </span>
                    <div v-if="user" class="flex items-center gap-2">
                        <span class="font-semibold text-slate-800">{{ user.name }}</span>
                        <span
                            v-for="role in user.roles"
                            :key="role"
                            class="rounded-full bg-amber-100 px-2 py-0.5 font-semibold text-amber-800"
                        >
                            {{ role }}
                        </span>
                    </div>
                </div>
            </header>

            <main class="flex-1 p-6">
                <slot />
            </main>
        </div>
    </div>
</template>
