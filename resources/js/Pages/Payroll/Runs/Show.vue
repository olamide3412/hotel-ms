<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    payrollRun: {
        type: Object,
        required: true,
    },
});

const run = computed(() => props.payrollRun);

const totalPaye = computed(() => {
    return run.value.payslips?.reduce((sum, p) => sum + Number(p.paye || 0), 0) || 0;
});

const totalEmployeePension = computed(() => {
    return run.value.payslips?.reduce((sum, p) => sum + Number(p.pension_employee || 0), 0) || 0;
});

const approveRun = () => {
    if (confirm(`Approve payroll run for ${run.value.period_label}? This confirms the tax and pension figures for disbursement.`)) {
        router.post(route('payroll.runs.approve', run.value.id));
    }
};

const markPaid = () => {
    if (confirm(`Mark payroll for ${run.value.period_label} as paid / disbursed? This indicates bank transfers have occurred.`)) {
        router.post(route('payroll.runs.pay', run.value.id));
    }
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'paid':
            return { label: 'Paid / Disbursed', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' };
        case 'approved':
            return { label: 'Approved by Management', class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' };
        case 'draft':
        default:
            return { label: 'Draft (Awaiting Approval)', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' };
    }
};
</script>

<template>
    <Head :title="`${run.period_label} Payroll Run - HMS`" />

    <div class="max-w-7xl mx-auto space-y-6 pb-16">
        <!-- Header & Action Bar -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <Link
                    :href="route('payroll.runs.index')"
                    class="p-2 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </Link>
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-black text-gray-900 dark:text-white">
                            {{ run.period_label }} Payroll Run
                        </h1>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider',
                                getStatusBadge(run.status).class
                            ]"
                        >
                            {{ getStatusBadge(run.status).label }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        Prepared by {{ run.run_by?.name || 'System' }} •
                        <span v-if="run.approved_by">Approved by {{ run.approved_by.name }} • </span>
                        {{ run.payslips?.length || 0 }} Employees Enrolled
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <button
                    onclick="window.print()"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs flex items-center gap-1.5"
                >
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Summary
                </button>

                <!-- Stage 1: Approve Draft -->
                <button
                    v-if="run.status === 'draft'"
                    @click="approveRun"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    Approve Payroll Run
                </button>

                <!-- Stage 2: Mark as Paid / Disbursed -->
                <button
                    v-if="run.status === 'approved'"
                    @click="markPaid"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    Confirm Bank Disbursement (Mark Paid)
                </button>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Gross</span>
                <div class="text-xl font-black text-gray-900 dark:text-white mt-1">
                    {{ formatNaira(run.total_gross) }}
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-rose-100 dark:border-rose-900/40 shadow-xs">
                <span class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider">Total PAYE Tax</span>
                <div class="text-xl font-black text-rose-600 dark:text-rose-400 mt-1">
                    {{ formatNaira(totalPaye) }}
                </div>
                <span class="text-[10px] text-gray-400">State IRS Remittance</span>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Employee Pension (8%)</span>
                <div class="text-xl font-black text-blue-600 dark:text-blue-400 mt-1">
                    {{ formatNaira(totalEmployeePension) }}
                </div>
                <span class="text-[10px] text-gray-400">PFA Statutory Deduction</span>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-purple-100 dark:border-purple-900/40 shadow-xs">
                <span class="text-xs font-semibold text-purple-600 dark:text-purple-400 uppercase tracking-wider">Employer Pension (10%)</span>
                <div class="text-xl font-black text-purple-600 dark:text-purple-400 mt-1">
                    {{ formatNaira(run.total_employer_pension) }}
                </div>
                <span class="text-[10px] text-gray-400">Hotel Contribution</span>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Net Salary Payout</span>
                <div class="text-xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ formatNaira(run.total_net) }}
                </div>
                <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold">Total Bank Transfer</span>
            </div>
        </div>

        <!-- Staff Payslip Breakdown Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Individual Staff Breakdown</h3>
                <span class="text-xs text-gray-500 font-medium">
                    All financial figures in Nigerian Naira (₦)
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Staff Member</th>
                            <th class="px-6 py-3.5">Bank & NUBAN</th>
                            <th class="px-6 py-3.5 text-right">Gross Pay</th>
                            <th class="px-6 py-3.5 text-right">CRA Relief</th>
                            <th class="px-6 py-3.5 text-right">PAYE Tax</th>
                            <th class="px-6 py-3.5 text-right">Pension (8%)</th>
                            <th class="px-6 py-3.5 text-right font-bold text-emerald-600">Net Take-Home</th>
                            <th class="px-6 py-3.5 text-right">Payslip</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr
                            v-for="slip in run.payslips"
                            :key="slip.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5">
                                <Link
                                    :href="route('hr.employees.show', slip.employee_id)"
                                    class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition"
                                >
                                    {{ slip.employee?.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">
                                    {{ slip.employee?.department?.name }} • {{ slip.employee?.job_title }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5 text-xs font-mono text-gray-600 dark:text-gray-300">
                                <div>{{ slip.employee?.bank_name }}</div>
                                <div class="text-gray-400">{{ slip.employee?.bank_account_number }}</div>
                            </td>
                            <td class="px-6 py-3.5 text-right font-medium text-gray-900 dark:text-white">
                                {{ formatNaira(slip.gross) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs text-gray-500">
                                {{ formatNaira(slip.cra_relief) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs font-medium text-rose-600 dark:text-rose-400">
                                -{{ formatNaira(slip.paye) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs font-medium text-blue-600 dark:text-blue-400">
                                -{{ formatNaira(slip.pension_employee) }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-black text-emerald-600 dark:text-emerald-400">
                                {{ formatNaira(slip.net) }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <Link
                                    :href="route('payroll.payslips.show', slip.id)"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                                >
                                    Payslip →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
