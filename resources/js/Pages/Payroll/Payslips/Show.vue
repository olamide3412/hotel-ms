<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    payslip: {
        type: Object,
        required: true,
    },
});

const { hasFeature } = useHotelFeatures();
const p = props.payslip;
const emp = p.employee;
const run = p.payroll_run;
const hotel = run?.hotel;
</script>

<template>
    <Head :title="`Payslip - ${emp?.full_name} (${run?.period_label})`" />

    <div class="max-w-3xl mx-auto space-y-6 pb-20">
        <!-- Top Action Bar (hidden on print) -->
        <div class="flex items-center justify-between print:hidden">
            <Link
                :href="route('payroll.runs.show', run.id)"
                class="inline-flex items-center gap-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:text-blue-600 transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Back to {{ run.period_label }} Payroll
            </Link>

            <div class="flex items-center gap-2">
                <a
                    v-if="hasFeature('pdf_excel_exports')"
                    :href="route('payroll.payslips.pdf', p.id)"
                    class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-xs flex items-center gap-2"
                >
                    Download PDF
                </a>
                <button
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print / Save Payslip PDF
                </button>
            </div>
        </div>

        <!-- Printable Official Payslip Sheet -->
        <div class="bg-white text-gray-900 rounded-3xl border border-gray-200/80 p-8 sm:p-10 shadow-sm print:border-none print:shadow-none print:p-0">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-6 border-b border-gray-200 gap-4">
                <div>
                    <h1 class="text-2xl font-black tracking-tight text-gray-900">{{ hotel?.name || 'Grand Continental Hotel' }}</h1>
                    <p class="text-xs text-gray-500 mt-1">
                        {{ hotel?.address || 'Victoria Island, Lagos, Nigeria' }} • Phone: {{ hotel?.phone || '+234 1 234 5678' }}
                    </p>
                    <p class="text-xs text-gray-400">RC Number: 1048291 • TIN: 20918471-0001</p>
                </div>

                <div class="sm:text-right">
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-gray-100 text-gray-800">
                        Official Payslip
                    </span>
                    <h2 class="text-lg font-black text-gray-900 mt-1">{{ run?.period_label }}</h2>
                    <p class="text-xs text-gray-400 font-mono">Run Ref: PR-{{ run?.period_year }}-{{ String(run?.period_month).padStart(2, '0') }}</p>
                </div>
            </div>

            <!-- Employee Info Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 py-6 border-b border-gray-200 text-xs">
                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">Employee Name</span>
                    <p class="font-bold text-gray-900 text-sm mt-0.5">{{ emp?.full_name }}</p>
                </div>
                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">Staff Code / ID</span>
                    <p class="font-bold text-gray-900 font-mono mt-0.5">{{ emp?.employee_code || 'EMP-001' }}</p>
                </div>
                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">Department</span>
                    <p class="font-semibold text-gray-800 mt-0.5">{{ emp?.department?.name || 'General' }}</p>
                </div>
                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">Designation</span>
                    <p class="font-semibold text-gray-800 mt-0.5">{{ emp?.job_title }}</p>
                </div>

                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">National ID (NIN)</span>
                    <p class="font-semibold text-gray-800 font-mono mt-0.5">{{ emp?.nin || 'Not Provided' }}</p>
                </div>
                <div>
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">Bank Name</span>
                    <p class="font-semibold text-gray-800 mt-0.5">{{ emp?.bank_name }}</p>
                </div>
                <div class="col-span-2">
                    <span class="text-gray-400 font-medium uppercase tracking-wider text-[10px]">NUBAN Account Number</span>
                    <p class="font-bold text-gray-900 font-mono mt-0.5">{{ emp?.bank_account_number }}</p>
                </div>
            </div>

            <!-- Earnings and Deductions Table -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 py-6 border-b border-gray-200 text-xs">
                <!-- Left: Earnings -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between font-bold text-gray-900 uppercase tracking-wider text-[11px] pb-2 border-b border-gray-100">
                        <span>Earnings</span>
                        <span>Amount</span>
                    </div>

                    <div class="flex items-center justify-between text-gray-700">
                        <span>Basic Monthly Salary</span>
                        <span class="font-semibold text-gray-900">{{ formatNaira(p.gross) }}</span>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-gray-100 font-bold text-gray-900">
                        <span>Total Gross Earnings</span>
                        <span class="text-sm">{{ formatNaira(p.gross) }}</span>
                    </div>
                </div>

                <!-- Right: Deductions -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between font-bold text-gray-900 uppercase tracking-wider text-[11px] pb-2 border-b border-gray-100">
                        <span>Statutory Deductions</span>
                        <span>Amount</span>
                    </div>

                    <div class="flex items-center justify-between text-gray-700">
                        <span>PAYE Income Tax (FIRS / State IRS)</span>
                        <span class="font-medium text-rose-600">-{{ formatNaira(p.paye) }}</span>
                    </div>

                    <div class="flex items-center justify-between text-gray-700">
                        <span>Employee Pension (8% PRA Contribution)</span>
                        <span class="font-medium text-blue-600">-{{ formatNaira(p.pension_employee) }}</span>
                    </div>

                    <div v-if="Number(p.nhf) > 0" class="flex items-center justify-between text-gray-700">
                        <span>National Housing Fund (NHF)</span>
                        <span class="font-medium text-gray-900">-{{ formatNaira(p.nhf) }}</span>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-gray-100 font-bold text-gray-900">
                        <span>Total Deductions</span>
                        <span class="text-sm text-rose-600">-{{ formatNaira(p.total_deductions) }}</span>
                    </div>
                </div>
            </div>

            <!-- Tax Relief Memo & Employer Contribution -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 py-4 border-b border-gray-200 text-xs text-gray-500">
                <div class="p-3 bg-gray-50 rounded-xl">
                    <span class="font-semibold text-gray-700 block mb-1">Consolidated Relief Allowance (CRA) Memo:</span>
                    <div>Relief Allowed: <span class="font-mono text-gray-900">{{ formatNaira(p.cra_relief) }}</span></div>
                    <div>Net Taxable Base: <span class="font-mono text-gray-900">{{ formatNaira(p.taxable_income) }}</span></div>
                </div>

                <div class="p-3 bg-blue-50/60 rounded-xl">
                    <span class="font-semibold text-blue-900 block mb-1">Employer Statutory Contribution:</span>
                    <div>Employer Pension (10%): <span class="font-mono font-semibold text-blue-900">{{ formatNaira(p.pension_employer) }}</span></div>
                    <div class="text-[10px] text-blue-700 mt-0.5">Remitted directly to employee PFA alongside 8% deduction.</div>
                </div>
            </div>

            <!-- Net Take-Home Highlight -->
            <div class="pt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-emerald-50/60 p-6 rounded-2xl border border-emerald-100 mt-6">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-emerald-800">Net Salary Disbursed</span>
                    <p class="text-xs text-emerald-700 mt-0.5">Credited to {{ emp?.bank_name }} • Account: {{ emp?.bank_account_number }}</p>
                </div>
                <div class="text-right">
                    <div class="text-3xl font-black text-emerald-700">
                        {{ formatNaira(p.net) }}
                    </div>
                </div>
            </div>

            <!-- Signatures Section -->
            <div class="pt-10 grid grid-cols-2 gap-12 text-xs text-gray-400">
                <div>
                    <div class="border-b border-gray-300 pb-8 mb-2"></div>
                    <p class="font-semibold text-gray-700">Authorized Signatory / Accountant</p>
                    <p class="text-[10px] text-gray-400">Date: {{ new Date().toLocaleDateString('en-GB') }}</p>
                </div>
                <div>
                    <div class="border-b border-gray-300 pb-8 mb-2"></div>
                    <p class="font-semibold text-gray-700">Employee Acknowledgment</p>
                    <p class="text-[10px] text-gray-400">Signature</p>
                </div>
            </div>
        </div>
    </div>
</template>
