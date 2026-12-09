<script setup>
import { Head } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    appName: { type: String, default: 'Consra ERP' },
    dates: { type: Object, default: null },
});

const phrases = [
    'Build on Schedule.',
    'Control Every Birr.',
    'Command Every Site.',
    'Sync Even Offline.',
];
const activePhraseIndex = ref(0);
const activeTab = ref('schedule');

const animatedProgress = ref(0);
const animatedCpi = ref('0.00');
const animatedSpi = ref('0.00');

const moduleTabs = [
    {
        id: 'schedule',
        label: 'WBS & Critical Path',
        badge: 'Modules 02 & 03',
        title: 'Unlimited WBS, Gantt Rescheduling & RACI Accountability',
        description:
            'Plan phases, work packages, and tasks with FS/SS/FF/SF dependencies, baseline comparisons, weighted progress roll-ups, and full assignment ownership history.',
        highlights: ['Critical Path Engine', 'Interactive Gantt Chart', 'Overdue & Blocker Alerts'],
    },
    {
        id: 'finance',
        label: 'BOQ, EVM & Ledger',
        badge: 'Modules 04, 05 & 12',
        title: 'Real-Time Earned Value Reconciled with Double-Entry GL',
        description:
            'Import Excel BOQs, lock versioned budgets, track commitments vs actuals, issue IPC progress billing with retention, and monitor PV/EV/AC S-curves.',
        highlights: ['Ethiopian VAT & WHT', 'Multi-Currency FX', 'Live Project P&L'],
    },
    {
        id: 'site',
        label: 'Procurement, Fleet & Site',
        badge: 'Modules 06–10',
        title: 'From Purchase Requisitions to Daily Site & Safety Logs',
        description:
            'Enforce 3-way PO/GRN/Bill matching, weighted-average site stores, equipment hour costing, Ethiopian payroll rules, RFIs, snags, and change orders.',
        highlights: ['3-Way Match & Budget Guard', 'Change Order Auto-Rollup', 'QR/GPS Site Attendance'],
    },
    {
        id: 'mobile',
        label: 'Docs & Offline Mobile',
        badge: 'Modules 11 & 13',
        title: 'Drawing Register + Offline-First Flutter Site App',
        description:
            'Control drawing revisions with automatic superseded tracking, log every download, and empower site teams offline with Drift SQLite, geotagged photos, and delta sync.',
        highlights: ['Resumable Chunked Uploads', 'Expiring Client Share Links', 'Conflict-Safe Sync Queue'],
    },
];

const featureCards = [
    { title: 'Multi-Tenant Core', desc: 'Strict company isolation, RBAC, audit trails & multi-step approvals.', icon: 'M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z' },
    { title: 'WBS & Gantt', desc: 'Critical path scheduling, baselines, and weighted progress.', icon: 'M4 6h16M4 12h10M4 18h14' },
    { title: 'BOQ & Cost Control', desc: 'Cost codes, commitments, actuals & threshold alerts.', icon: 'M3 3v18h18M7 14l4-4 4 3 5-6' },
    { title: 'Finance & IPCs', desc: 'Double-entry GL, period locking, retention & tax rules.', icon: 'M12 8c-2.2 0-4 1.3-4 3s1.8 3 4 3 4 1.3 4 3-1.8 3-4 3m0-15v18' },
    { title: 'Site Ops & Safety', desc: 'Daily reports, NCRs, snags, permits & change orders.', icon: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z' },
    { title: 'Offline Site App', desc: 'Flutter + Drift SQLite queue, voice notes & geotagged camera.', icon: 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z' },
];

let phraseTimer = null;
let counterTimer = null;

onMounted(() => {
    phraseTimer = setInterval(() => {
        activePhraseIndex.value = (activePhraseIndex.value + 1) % phrases.length;
    }, 2800);

    let step = 0;
    counterTimer = setInterval(() => {
        step += 1;
        const ratio = Math.min(1, step / 30);
        animatedProgress.value = Math.round(74 * ratio);
        animatedCpi.value = (1.14 * ratio).toFixed(2);
        animatedSpi.value = (1.06 * ratio).toFixed(2);
        if (step >= 30) clearInterval(counterTimer);
    }, 35);
});

onBeforeUnmount(() => {
    if (phraseTimer) clearInterval(phraseTimer);
    if (counterTimer) clearInterval(counterTimer);
});
</script>

<template>
    <Head title="Consra ERP — Construction Command Center" />

    <div class="relative min-h-screen overflow-hidden bg-slate-950 text-slate-100">
        <!-- Animated blueprint grid & glowing atmospheric orbs -->
        <div class="pointer-events-none fixed inset-0 bg-blueprint-grid opacity-70" />
        <div class="pointer-events-none fixed -top-32 -left-24 h-96 w-96 rounded-full bg-amber-500/20 blur-3xl animate-float-slow" />
        <div class="pointer-events-none fixed top-1/3 -right-24 h-[28rem] w-[28rem] rounded-full bg-sky-500/15 blur-3xl animate-float-reverse" />
        <div class="pointer-events-none fixed -bottom-32 left-1/3 h-80 w-80 rounded-full bg-orange-500/15 blur-3xl animate-float-slow" />

        <!-- Top Navbar -->
        <header class="relative z-10 mx-auto flex max-w-7xl items-center justify-between px-6 py-5">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-amber-400 to-orange-600 font-black text-slate-950 shadow-lg shadow-amber-500/25">
                    C
                </div>
                <div>
                    <div class="text-lg font-bold tracking-tight text-white">{{ appName }}</div>
                    <div class="text-[11px] uppercase tracking-widest text-amber-400/90">Construction ERP</div>
                </div>
            </div>

            <nav class="hidden items-center gap-6 text-sm text-slate-300 md:flex">
                <a href="#modules" class="transition hover:text-white">Modules</a>
                <a href="/dashboards/executive" class="transition hover:text-white">Executive EVM</a>
                <a href="/documents" class="transition hover:text-white">Documents</a>
                <a href="/site-ops" class="transition hover:text-white">Site Ops</a>
            </nav>

            <div class="flex items-center gap-3">
                <a
                    href="/workspace"
                    class="rounded-lg bg-gradient-to-r from-amber-400 to-orange-500 px-4 py-2 text-sm font-semibold text-slate-950 shadow-lg shadow-amber-500/20 transition hover:brightness-110"
                >
                    Open Workspace
                </a>
            </div>
        </header>

        <!-- Hero Section -->
        <section class="relative z-10 mx-auto grid max-w-7xl items-center gap-12 px-6 pt-10 pb-20 lg:grid-cols-12">
            <div class="space-y-7 lg:col-span-7">
                <!-- Dual Calendar Live Badge -->
                <div
                    v-if="dates"
                    class="inline-flex flex-wrap items-center gap-2 rounded-full border border-amber-400/30 bg-slate-900/80 px-4 py-1.5 text-xs text-slate-200 backdrop-blur"
                >
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-ping" />
                    <span class="font-semibold text-amber-300">{{ dates.ethiopian_human }}</span>
                    <span class="text-slate-500">•</span>
                    <span class="text-slate-300">{{ dates.gregorian }}</span>
                    <span class="hidden text-slate-500 sm:inline">({{ dates.ethiopian_amharic }})</span>
                </div>

                <!-- Animated Headline -->
                <div class="space-y-3">
                    <h1 class="text-4xl font-extrabold tracking-tight text-white sm:text-5xl lg:text-6xl leading-tight">
                        One Construction Platform.
                        <span class="block mt-2 min-h-[1.25em]">
                            <transition
                                mode="out-in"
                                enter-active-class="transition duration-500 ease-out"
                                enter-from-class="opacity-0 translate-y-3"
                                enter-to-class="opacity-100 translate-y-0"
                                leave-active-class="transition duration-300 ease-in"
                                leave-from-class="opacity-100 translate-y-0"
                                leave-to-class="opacity-0 -translate-y-3"
                            >
                                <span
                                    :key="activePhraseIndex"
                                    class="inline-block bg-gradient-to-r from-amber-300 via-orange-400 to-amber-200 bg-clip-text text-transparent animate-text-shimmer"
                                >
                                    {{ phrases[activePhraseIndex] }}
                                </span>
                            </transition>
                        </span>
                    </h1>

                    <p class="max-w-2xl text-base text-slate-300 sm:text-lg leading-relaxed">
                        Unify WBS scheduling, BOQ cost control, double-entry accounting, procurement, site safety,
                        drawing revisions, and offline-first mobile field operations in a single multi-tenant ERP.
                    </p>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center gap-4">
                    <a
                        href="/workspace"
                        class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-amber-400 to-orange-500 px-6 py-3.5 text-sm font-bold text-slate-950 shadow-xl shadow-amber-500/25 transition hover:-translate-y-0.5 hover:brightness-110"
                    >
                        Open Workspace
                        <span aria-hidden="true">→</span>
                    </a>
                    <a
                        href="/dashboards/executive"
                        class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-900/70 px-6 py-3.5 text-sm font-semibold text-white backdrop-blur transition hover:border-amber-400/50 hover:bg-slate-800"
                    >
                        Executive EVM Dashboard
                    </a>
                    <a
                        href="#modules"
                        class="px-3 py-2 text-sm font-medium text-slate-300 transition hover:text-amber-300"
                    >
                        Explore 13 Modules
                    </a>
                </div>

                <!-- Live Metric Strip -->
                <div class="grid grid-cols-3 gap-4 pt-4 border-t border-slate-800/80 max-w-lg">
                    <div>
                        <div class="text-2xl font-extrabold text-white">13</div>
                        <div class="text-xs text-slate-400">Integrated Modules</div>
                    </div>
                    <div>
                        <div class="text-2xl font-extrabold text-amber-400">ETB + FX</div>
                        <div class="text-xs text-slate-400">Multi-Currency Ledger</div>
                    </div>
                    <div>
                        <div class="text-2xl font-extrabold text-emerald-400">Offline</div>
                        <div class="text-xs text-slate-400">Flutter + Drift Sync</div>
                    </div>
                </div>
            </div>

            <!-- Interactive Animated Project Health & S-Curve Card -->
            <div class="lg:col-span-5">
                <div class="relative rounded-2xl border border-slate-800 bg-slate-900/85 p-6 shadow-2xl backdrop-blur-xl">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wider text-amber-400">Live Project Pulse</div>
                            <div class="text-base font-bold text-white">Bole Commercial Tower — G+14</div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-xs font-semibold text-emerald-300">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
                            On Track
                        </span>
                    </div>

                    <!-- Animated KPI Row -->
                    <div class="mt-5 grid grid-cols-3 gap-3">
                        <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3">
                            <div class="text-[11px] text-slate-400">Completion</div>
                            <div class="mt-1 text-xl font-bold text-white">{{ animatedProgress }}%</div>
                            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                                <div
                                    class="h-full rounded-full bg-gradient-to-r from-amber-400 to-orange-500 transition-all duration-300"
                                    :style="{ width: animatedProgress + '%' }"
                                />
                            </div>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3">
                            <div class="text-[11px] text-slate-400">Cost Index (CPI)</div>
                            <div class="mt-1 text-xl font-bold text-emerald-400">{{ animatedCpi }}</div>
                            <div class="mt-1 text-[10px] text-emerald-300/80">Under Budget</div>
                        </div>
                        <div class="rounded-xl border border-slate-800 bg-slate-950/70 p-3">
                            <div class="text-[11px] text-slate-400">Schedule (SPI)</div>
                            <div class="mt-1 text-xl font-bold text-sky-400">{{ animatedSpi }}</div>
                            <div class="mt-1 text-[10px] text-sky-300/80">Ahead of Plan</div>
                        </div>
                    </div>

                    <!-- Animated S-Curve SVG -->
                    <div class="mt-5 rounded-xl border border-slate-800 bg-slate-950/80 p-4">
                        <div class="mb-2 flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-300">Earned Value S-Curve</span>
                            <span class="text-slate-500">PV vs EV vs AC</span>
                        </div>
                        <svg viewBox="0 0 360 120" class="h-32 w-full">
                            <line x1="0" y1="30" x2="360" y2="30" stroke="rgba(148,163,184,0.1)" />
                            <line x1="0" y1="60" x2="360" y2="60" stroke="rgba(148,163,184,0.1)" />
                            <line x1="0" y1="90" x2="360" y2="90" stroke="rgba(148,163,184,0.1)" />

                            <!-- Planned Value (PV) -->
                            <path
                                d="M 10 108 C 90 105, 160 65, 350 18"
                                fill="none"
                                stroke="#38bdf8"
                                stroke-width="2.5"
                                stroke-dasharray="4 4"
                            />
                            <!-- Earned Value (EV) animated draw -->
                            <path
                                d="M 10 108 C 95 100, 175 52, 290 28"
                                fill="none"
                                stroke="#34d399"
                                stroke-width="3"
                                class="animate-draw-curve"
                            />
                            <!-- Actual Cost (AC) animated draw -->
                            <path
                                d="M 10 108 C 100 103, 180 68, 290 44"
                                fill="none"
                                stroke="#fbbf24"
                                stroke-width="2.5"
                                class="animate-draw-curve"
                            />
                        </svg>
                    </div>

                    <!-- Quick Site Status -->
                    <div class="mt-4 flex items-center justify-between text-xs text-slate-400">
                        <span>42 Workers Checked In (GPS)</span>
                        <span class="text-amber-300">0 Open Critical Risks</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Interactive Module Explorer -->
        <section id="modules" class="relative z-10 mx-auto max-w-7xl px-6 py-16">
            <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-widest text-amber-400">Architecture</div>
                    <h2 class="mt-1 text-3xl font-bold text-white">Built for Contractors, Consultants & Clients</h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="tab in moduleTabs"
                        :key="tab.id"
                        type="button"
                        class="rounded-lg px-3.5 py-2 text-xs font-semibold transition"
                        :class="activeTab === tab.id
                            ? 'bg-amber-400 text-slate-950 shadow-md shadow-amber-500/20'
                            : 'border border-slate-800 bg-slate-900/70 text-slate-300 hover:border-slate-700 hover:text-white'"
                        @click="activeTab = tab.id"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <div
                v-for="tab in moduleTabs.filter(t => t.id === activeTab)"
                :key="tab.id"
                class="rounded-2xl border border-slate-800 bg-slate-900/75 p-8 backdrop-blur"
            >
                <span class="inline-block rounded-full bg-amber-400/15 px-3 py-1 text-xs font-semibold text-amber-300">
                    {{ tab.badge }}
                </span>
                <h3 class="mt-3 text-2xl font-bold text-white">{{ tab.title }}</h3>
                <p class="mt-2 max-w-3xl text-slate-300">{{ tab.description }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <span
                        v-for="item in tab.highlights"
                        :key="item"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-700/80 bg-slate-950/60 px-3.5 py-2 text-xs font-medium text-slate-200"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-400" />
                        {{ item }}
                    </span>
                </div>
            </div>

            <!-- 6-Card Capability Grid -->
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="card in featureCards"
                    :key="card.title"
                    class="group rounded-2xl border border-slate-800/90 bg-slate-900/60 p-6 transition duration-300 hover:-translate-y-1 hover:border-amber-400/40 hover:bg-slate-900"
                >
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-400/10 text-amber-400 transition group-hover:bg-amber-400 group-hover:text-slate-950">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="card.icon" />
                        </svg>
                    </div>
                    <h4 class="mt-4 text-base font-bold text-white">{{ card.title }}</h4>
                    <p class="mt-1.5 text-sm text-slate-400">{{ card.desc }}</p>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="relative z-10 border-t border-slate-800/80 py-8 text-center text-xs text-slate-500">
            Consra Construction ERP • Multi-Tenant • Gregorian & Ethiopian Calendar • Offline-First Field Sync
        </footer>
    </div>
</template>
