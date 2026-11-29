<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    logs: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const search = ref(props.filters?.search || '');

const handleSearch = () => {
    router.get(route('reports.auditLog'), {
        search: search.value || undefined,
    }, { preserveState: true });
};

const clearSearch = () => {
    search.value = '';
    handleSearch();
};

const getActionType = (logText) => {
    const text = (logText || '').toLowerCase();
    if (text.includes('payment') || text.includes('settled') || text.includes('paid')) {
        return { label: 'Payment', color: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800' };
    }
    if (text.includes('check-in') || text.includes('checked in')) {
        return { label: 'Check-in', color: 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400 border-blue-200 dark:border-blue-800' };
    }
    if (text.includes('check-out') || text.includes('checked out')) {
        return { label: 'Check-out', color: 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400 border-purple-200 dark:border-purple-800' };
    }
    if (text.includes('expense') || text.includes('disbursement')) {
        return { label: 'Expense', color: 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400 border-amber-200 dark:border-amber-800' };
    }
    if (text.includes('void') || text.includes('deleted') || text.includes('cancelled')) {
        return { label: 'Security / Void', color: 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-400 border-rose-200 dark:border-rose-800' };
    }
    if (text.includes('payroll') || text.includes('salary')) {
        return { label: 'Payroll', color: 'bg-teal-100 text-teal-800 dark:bg-teal-900/30 dark:text-teal-400 border-teal-200 dark:border-teal-800' };
    }
    if (text.includes('reservation') || text.includes('booking')) {
        return { label: 'Reservation', color: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400 border-indigo-200 dark:border-indigo-800' };
    }
    return { label: 'Audit Trail', color: 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300 border-gray-200 dark:border-gray-700' };
};
</script>

<template>
    <Head title="Audit Activity Trail - HMS" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-slate-500/10 text-slate-600 dark:text-slate-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </span>
                    System Audit & Activity Trail
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Immutable event ledger recording operational events, payments, room status changes, and staff operations.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <button
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Audit
                </button>
            </div>
        </div>

        <!-- Search Controls Ribbon -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex flex-wrap items-center justify-between gap-4">
            <form @submit.prevent="handleSearch" class="flex items-center gap-2 max-w-md w-full">
                <div class="relative w-full">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </span>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Search audit records by description or staff..."
                        class="w-full pl-9 pr-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-semibold text-gray-800 dark:text-gray-200"
                    />
                </div>
                <button
                    type="submit"
                    class="px-4 py-1.5 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shrink-0"
                >
                    Search
                </button>
                <button
                    v-if="search"
                    type="button"
                    @click="clearSearch"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 transition shrink-0"
                >
                    Clear
                </button>
            </form>

            <div class="text-xs text-gray-400 font-medium">
                Showing {{ logs.data ? logs.data.length : 0 }} of {{ logs.total || 0 }} logged events
            </div>
        </div>

        <!-- Audit Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Timestamp</th>
                            <th class="px-6 py-3.5">Event Classification</th>
                            <th class="px-6 py-3.5">Activity Description</th>
                            <th class="px-6 py-3.5">Staff User</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="!logs.data || logs.data.length === 0">
                            <td colspan="4" class="px-6 py-12 text-center text-gray-400">
                                No audit activities matched your query.
                            </td>
                        </tr>
                        <tr
                            v-for="log in logs.data"
                            :key="log.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 text-xs font-mono text-gray-500 shrink-0 whitespace-nowrap">
                                <div>{{ log.created_at?.slice(0, 10) }}</div>
                                <div class="text-[11px] text-gray-400">{{ log.created_at?.slice(11, 19) }}</div>
                            </td>
                            <td class="px-6 py-3.5 shrink-0 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border"
                                    :class="getActionType(log.log).color"
                                >
                                    {{ getActionType(log.log).label }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-800 dark:text-gray-200 font-medium">
                                {{ log.log }}
                            </td>
                            <td class="px-6 py-3.5 shrink-0 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 font-bold text-xs flex items-center justify-center">
                                        {{ log.user?.name ? log.user.name.charAt(0).toUpperCase() : 'S' }}
                                    </div>
                                    <div>
                                        <div class="text-xs font-semibold text-gray-900 dark:text-white">
                                            {{ log.user?.name || 'System Auto' }}
                                        </div>
                                        <div class="text-[10px] text-gray-400">
                                            {{ log.user?.email || 'automated-task' }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Links -->
            <div v-if="logs.links && logs.links.length > 3" class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div class="text-xs text-gray-500">
                    Showing {{ logs.from }} to {{ logs.to }} of {{ logs.total }} records
                </div>
                <div class="flex items-center gap-1">
                    <template v-for="(link, i) in logs.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            class="px-3 py-1 rounded-lg text-xs font-semibold transition"
                            :class="link.active ? 'bg-blue-600 text-white' : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'"
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="px-3 py-1 text-xs text-gray-400 cursor-not-allowed"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
