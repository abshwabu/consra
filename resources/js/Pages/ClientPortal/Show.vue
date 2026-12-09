<script setup>
defineProps({
    portal: { type: Object, required: true },
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 p-6 space-y-6">
        <header class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-xs uppercase text-slate-500">Client Portal (Read-Only)</div>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ portal.project.code }} — {{ portal.project.name }}</h1>
            <div class="mt-2 flex flex-wrap gap-4 text-sm text-slate-600">
                <span>Status: <strong>{{ portal.project.status }}</strong></span>
                <span>Progress: <strong>{{ portal.project.progress_percent }}%</strong></span>
                <span v-if="portal.project.site_location">Site: {{ portal.project.site_location }}</span>
            </div>
        </header>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Invoices</h2>
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-slate-500">
                        <tr>
                            <th class="py-2">Invoice #</th>
                            <th class="py-2">Date</th>
                            <th class="py-2">Amount</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="inv in portal.invoices" :key="inv.id">
                            <td class="py-2 font-medium">{{ inv.invoice_number }}</td>
                            <td class="py-2">{{ inv.invoice_date }}</td>
                            <td class="py-2">{{ inv.net_receivable }} {{ inv.currency }}</td>
                            <td class="py-2">{{ inv.status }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Shared Documents</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="doc in portal.documents" :key="doc.id" class="py-2">
                        <div class="font-medium text-slate-900">{{ doc.document_number }} — {{ doc.title }}</div>
                        <div class="text-xs text-slate-500">{{ doc.category }} • v{{ doc.current_version_number }}</div>
                    </li>
                </ul>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-800">Site Progress Photos</h2>
            <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-4">
                <div v-for="photo in portal.photos" :key="photo.id" class="overflow-hidden rounded-lg border border-slate-200">
                    <img :src="photo.url" :alt="photo.original_name" class="h-40 w-full object-cover" />
                    <div class="p-2 text-xs text-slate-600">{{ photo.original_name }}</div>
                </div>
            </div>
        </section>
    </div>
</template>
