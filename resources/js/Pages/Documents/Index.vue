<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    documents: { type: Array, default: () => [] },
    drawings: { type: Array, default: () => [] },
    contractDocuments: { type: Array, default: () => [] },
    folders: { type: Array, default: () => [] },
});

const searchQuery = ref('');
const selectedPreview = ref(null);

const filteredDocuments = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.documents;
    return props.documents.filter((doc) =>
        [doc.document_number, doc.title, doc.category, ...(doc.tags || [])]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q)
    );
});

const filteredDrawings = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.drawings;
    return props.drawings.filter((d) =>
        [d.drawing_number, d.title, d.discipline, d.current_revision_code]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q)
    );
});

function openPreview(item, type) {
    selectedPreview.value = { ...item, type };
}
</script>

<template>
    <Head title="Documents & Drawings — Consra ERP" />
    <AppLayout title="Document & Drawing Management">
    <div class="space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">Document & Drawing Management</h1>
                <p class="text-sm text-slate-600">Folders, versioned documents, drawing register, transmittals, and contract expiry tracking.</p>
            </div>
            <input
                v-model="searchQuery"
                type="search"
                placeholder="Search documents, drawings, tags..."
                class="w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm"
            />
        </header>

        <section class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Document Library</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="doc in filteredDocuments" :key="doc.id" class="flex items-center justify-between py-2.5">
                        <div>
                            <div class="font-medium text-slate-900">{{ doc.document_number }} — {{ doc.title }}</div>
                            <div class="text-xs text-slate-500">
                                v{{ doc.current_version_number }} • {{ doc.category }}
                                <span v-if="doc.checked_out_by"> • Checked out</span>
                            </div>
                        </div>
                        <button
                            v-if="doc.current_version_id"
                            type="button"
                            class="rounded bg-slate-900 px-2.5 py-1 text-xs font-medium text-white"
                            @click="openPreview({ url: `/api/v1/dms/document-versions/${doc.current_version_id}/preview`, title: doc.title, mime: doc.current_version?.mime_type }, 'document')"
                        >
                            Preview
                        </button>
                    </li>
                </ul>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-lg font-semibold text-slate-800">Drawing Register</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="drawing in filteredDrawings" :key="drawing.id" class="flex items-center justify-between py-2.5">
                        <div>
                            <div class="font-medium text-slate-900">{{ drawing.drawing_number }} — {{ drawing.title }}</div>
                            <div class="text-xs text-slate-500">
                                {{ drawing.discipline }} • Current: {{ drawing.current_revision_code || 'Pending' }}
                            </div>
                        </div>
                        <button
                            v-if="drawing.current_revision_id"
                            type="button"
                            class="rounded bg-indigo-600 px-2.5 py-1 text-xs font-medium text-white"
                            @click="openPreview({ url: `/api/v1/dms/drawing-revisions/${drawing.current_revision_id}/preview`, title: drawing.title, mime: drawing.current_revision?.mime_type }, 'drawing')"
                        >
                            Preview
                        </button>
                    </li>
                </ul>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold text-slate-800">Contract Documents & Expiry Dates</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs uppercase text-slate-500">
                        <tr>
                            <th class="py-2 pr-4">Reference</th>
                            <th class="py-2 pr-4">Title</th>
                            <th class="py-2 pr-4">Type</th>
                            <th class="py-2 pr-4">Expiry Date</th>
                            <th class="py-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="item in contractDocuments" :key="item.id">
                            <td class="py-2 pr-4 font-medium">{{ item.reference_number }}</td>
                            <td class="py-2 pr-4">{{ item.title }}</td>
                            <td class="py-2 pr-4">{{ item.doc_type }}</td>
                            <td class="py-2 pr-4">{{ item.expiry_date }}</td>
                            <td class="py-2"><span class="rounded bg-slate-100 px-2 py-0.5 text-xs">{{ item.status }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-if="selectedPreview" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-6">
            <div class="flex h-[80vh] w-full max-w-4xl flex-col rounded-xl bg-white p-4 shadow-xl">
                <div class="mb-3 flex items-center justify-between border-b pb-2">
                    <h3 class="font-semibold text-slate-900">{{ selectedPreview.title }}</h3>
                    <button type="button" class="text-sm text-slate-600" @click="selectedPreview = null">Close</button>
                </div>
                <img
                    v-if="selectedPreview.mime && selectedPreview.mime.startsWith('image/')"
                    :src="selectedPreview.url"
                    :alt="selectedPreview.title"
                    class="max-h-full w-auto object-contain"
                />
                <iframe v-else :src="selectedPreview.url" class="h-full w-full rounded border" />
            </div>
        </div>
    </div>
    </AppLayout>
</template>
