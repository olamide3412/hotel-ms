<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    runs: {
        type: Object,
        required: true,
    },
    stats: {
        type: Object,
        required: true,
    },
});

const getStatusBadge = (status) => {
    switch (status) {
        case 'paid':
            return { label: 'Paid / Disbursed', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' };
        case 'approved':
            return { label: 'Approved', class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' };
        case 'draft':
        default:
            return { label: 'Draft', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' };
    }
};
</script>

<template>
    <Head title="Payroll Management - HMS" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </span>
                    Payroll Management
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Monthly staff payroll runs, Nigerian statutory deductions (PAYE, Pension), and payslip generation.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('payroll.settings.index')"
                    class="px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    Tax & Pension Config
                </Link>
                <Link
                    :href="route('payroll.runs.create')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    + New Payroll Run
                </Link>
            </div>
        </div>

        <!-- FIRS Guidance Verification Notice -->
        <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 flex items-start gap-3 shadow-xs">
            <span class="p-1 rounded-lg bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300 mt-0.5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </span>
            <div>
                <h4 class="text-xs font-bold text-amber-900 dark:text-amber-200 uppercase tracking-wider">
                    Statutory Compliance Advisory (FIRS / LIRS Guidance)
                </h4>
                <p class="text-xs text-amber-800 dark:text-amber-300 mt-0.5">
                    PAYE tax brackets, Consolidated Relief Allowance (CRA), and Pension Reform Act rates (8% employee / 10% employer) are dynamically loaded from your configuration. Please verify against current official Federal Inland Revenue Service (FIRS) / State IRS tax schedules before authorizing bank disbursement.
                </p>
            </div>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">YTD Paid Net Payroll</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ formatNaira(stats.ytd_paid) }}
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Active Staff Count</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.active_employees }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-amber-100 dark:border-amber-900/40 shadow-xs">
                <span class="text-xs font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Pending Approvals</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ stats.pending_approvals }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Payroll Runs</span>
                <div class="text-2xl font-black text-purple-600 dark:text-purple-400 mt-1">{{ stats.total_runs }}</div>
            </div>
        </div>

        <!-- Payroll Runs Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Payroll Period</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5 text-center">Staff</th>
                            <th class="px-6 py-3.5 text-right">Total Gross</th>
                            <th class="px-6 py-3.5 text-right">Deductions (PAYE + Pension)</th>
                            <th class="px-6 py-3.5 text-right">Net Payable</th>
                            <th class="px-6 py-3.5">Prepared By</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="runs.data.length === 0">
                            <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                                No payroll runs found. Click "+ New Payroll Run" to process monthly staff salaries.
                            </td>
                        </tr>
                        <tr
                            v-for="run in runs.data"
                            :key="run.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 font-bold text-gray-900 dark:text-white">
                                {{ run.period_label }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-semibold uppercase tracking-wider',
                                        getStatusBadge(run.status).class
                                    ]"
                                >
                                    {{ getStatusBadge(run.status).label }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 text-center font-semibold text-gray-700 dark:text-gray-300">
                                {{ run.payslips_count }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-medium text-gray-900 dark:text-white">
                                {{ formatNaira(run.total_gross) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs font-medium text-rose-600 dark:text-rose-400">
                                -{{ formatNaira(run.total_deductions) }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-bold text-emerald-600 dark:text-emerald-400">
                                {{ formatNaira(run.total_net) }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ run.run_by?.name || 'Admin' }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <Link
                                    :href="route('payroll.runs.show', run.id)"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                                >
                                    View Run →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="runs.links && runs.links.length > 3" class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div class="flex gap-1">
                    <Component
                        :is="link.url ? Link : 'span'"
                        v-for="(link, i) in runs.links"
                        :key="i"
                        :href="link.url"
                        v-html="link.label"
                        :class="[
                            'px-3 py-1.5 rounded-lg text-xs font-semibold transition',
                            link.active
                                ? 'bg-blue-600 text-white'
                                : link.url
                                ? 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
                                : 'text-gray-400 cursor-not-allowed'
                        ]"
                    />
                </div>
            </div>
        </div>
    </div>
</template>
