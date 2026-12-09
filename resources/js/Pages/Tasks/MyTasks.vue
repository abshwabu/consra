<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    tasks: Array,
    projects: Array,
    users: Array,
    workload: Array,
});

const viewMode = ref('kanban'); // kanban | list | workload
const filterProjectId = ref('');
const filterUserId = ref('');
const filterStatus = ref('');

const kanbanColumns = [
    { key: 'not_started', label: 'Not Started' },
    { key: 'in_progress', label: 'In Progress' },
    { key: 'blocked', label: 'Blocked' },
    { key: 'in_review', label: 'In Review' },
    { key: 'done', label: 'Done' },
];

const filteredTasks = computed(() => {
    return (props.tasks || []).filter((t) => {
        if (filterProjectId.value && String(t.project_id) !== String(filterProjectId.value)) return false;
        if (filterUserId.value && String(t.assigned_to) !== String(filterUserId.value)) return false;
        if (filterStatus.value && t.status !== filterStatus.value) return false;
        return true;
    });
});

function tasksForColumn(statusKey) {
    return filteredTasks.value.filter((t) => t.status === statusKey);
}

const selectedAccountability = ref(null);

async function openAccountability(task) {
    const res = await fetch(`/api/v1/wbs/${task.id}/accountability`, {
        headers: { Accept: 'application/json' },
    });
    if (res.ok) {
        const json = await res.json();
        selectedAccountability.value = json.data;
    }
}
</script>

<template>
    <Head title="My Tasks & Accountability" />
    <AppLayout title="My Tasks & Accountability">
    <div class="space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-slate-900">My Tasks & Accountability</h1>
                <p class="text-sm text-slate-600">RACI ownership, blockers, time logging, and team workload</p>
            </div>
            <div class="flex items-center gap-2 bg-white border border-slate-200 rounded-lg p-1 text-sm">
                <button
                    v-for="mode in ['kanban', 'list', 'workload']"
                    :key="mode"
                    @click="viewMode = mode"
                    class="px-3 py-1.5 rounded-md capitalize font-medium"
                    :class="viewMode === mode ? 'bg-amber-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                >
                    {{ mode }}
                </button>
            </div>
        </header>

        <!-- Filters -->
        <div class="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap gap-3 text-sm">
            <select v-model="filterProjectId" class="border border-slate-300 rounded-lg px-3 py-1.5">
                <option value="">All Projects</option>
                <option v-for="p in projects" :key="p.id" :value="p.id">{{ p.code }} — {{ p.name }}</option>
            </select>
            <select v-model="filterUserId" class="border border-slate-300 rounded-lg px-3 py-1.5">
                <option value="">All Assignees</option>
                <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
            <select v-model="filterStatus" class="border border-slate-300 rounded-lg px-3 py-1.5">
                <option value="">All Statuses</option>
                <option v-for="col in kanbanColumns" :key="col.key" :value="col.key">{{ col.label }}</option>
            </select>
        </div>

        <!-- Kanban View -->
        <div v-if="viewMode === 'kanban'" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div v-for="col in kanbanColumns" :key="col.key" class="bg-slate-100 rounded-xl p-3 space-y-3">
                <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-slate-600">
                    <span>{{ col.label }}</span>
                    <span class="px-2 py-0.5 rounded-full bg-white text-slate-700">{{ tasksForColumn(col.key).length }}</span>
                </div>
                <div
                    v-for="task in tasksForColumn(col.key)"
                    :key="task.id"
                    @click="openAccountability(task)"
                    class="bg-white rounded-lg p-3 border border-slate-200 shadow-xs cursor-pointer hover:border-amber-400 space-y-2"
                >
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-mono text-slate-400">{{ task.code || `#${task.id}` }}</span>
                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 capitalize">{{ task.priority }}</span>
                    </div>
                    <div class="font-medium text-sm text-slate-900">{{ task.title }}</div>
                    <div class="flex items-center justify-between text-xs text-slate-500">
                        <span>{{ task.progress_percent }}%</span>
                        <span>{{ task.due_date || task.planned_end_date || 'No due date' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- List View -->
        <div v-else-if="viewMode === 'list'" class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Task</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Priority</th>
                        <th class="px-4 py-3">Due Date</th>
                        <th class="px-4 py-3">Progress</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="task in filteredTasks" :key="task.id" class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ task.title }}</td>
                        <td class="px-4 py-3 capitalize">{{ task.status.replace('_', ' ') }}</td>
                        <td class="px-4 py-3 capitalize">{{ task.priority }}</td>
                        <td class="px-4 py-3">{{ task.due_date || task.planned_end_date || '—' }}</td>
                        <td class="px-4 py-3">{{ task.progress_percent }}%</td>
                        <td class="px-4 py-3 text-right">
                            <button @click="openAccountability(task)" class="text-amber-600 hover:underline text-xs font-medium">
                                Accountability
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Workload View -->
        <div v-else class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Person</th>
                        <th class="px-4 py-3">Assigned Tasks</th>
                        <th class="px-4 py-3">Overdue</th>
                        <th class="px-4 py-3">Blocked</th>
                        <th class="px-4 py-3">Planned Hours</th>
                        <th class="px-4 py-3">Logged Hours</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="row in workload" :key="row.user_id">
                        <td class="px-4 py-3 font-medium text-slate-900">{{ row.name }}</td>
                        <td class="px-4 py-3">{{ row.assigned_tasks_count }}</td>
                        <td class="px-4 py-3 text-rose-600 font-medium">{{ row.overdue_tasks_count }}</td>
                        <td class="px-4 py-3 text-amber-600">{{ row.blocked_tasks_count }}</td>
                        <td class="px-4 py-3">{{ row.hours_planned }}h</td>
                        <td class="px-4 py-3">{{ row.hours_logged }}h</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Accountability Modal -->
        <div v-if="selectedAccountability" class="fixed inset-0 bg-slate-900/40 flex items-center justify-center p-4 z-50">
            <div class="bg-white rounded-xl max-w-2xl w-full p-6 space-y-4 max-h-[85vh] overflow-y-auto">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-slate-900">{{ selectedAccountability.title }}</h2>
                    <button @click="selectedAccountability = null" class="text-slate-400 hover:text-slate-600">Close</button>
                </div>
                <div class="grid grid-cols-2 gap-3 text-xs bg-slate-50 p-3 rounded-lg">
                    <div v-for="role in ['R', 'A', 'C', 'I']" :key="role">
                        <span class="font-semibold">{{ role }}:</span>
                        {{ (selectedAccountability.raci[role] || []).map((a) => a.name).join(', ') || 'Unassigned' }}
                    </div>
                </div>
                <div class="text-xs text-slate-600">
                    <span class="font-semibold">Approved By:</span>
                    {{ selectedAccountability.approved_by ? `${selectedAccountability.approved_by.name} (${selectedAccountability.approved_by.approved_at})` : 'Pending Approval' }}
                </div>
                <div class="space-y-1">
                    <h3 class="text-xs font-semibold uppercase text-slate-500">Ownership History</h3>
                    <div v-for="h in selectedAccountability.ownership_history" :key="h.id" class="text-xs text-slate-700 border-l-2 border-amber-400 pl-2">
                        [{{ h.raci_role }}] {{ h.from || 'Unassigned' }} → {{ h.to }} (by {{ h.changed_by }}, {{ h.reason }})
                    </div>
                </div>
            </div>
        </div>
    </div>
    </AppLayout>
</template>
