<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    activeEmployees: {
        type: Array,
        required: true,
    },
    defaultMonth: {
        type: Number,
        required: true,
    },
    defaultYear: {
        type: Number,
        required: true,
    },
    totalEstimatedGrossKobo: {
        type: Number,
        required: true,
    },
});

const months = [
    { value: 1, label: 'January' },
    { value: 2, label: 'February' },
    { value: 3, label: 'March' },
    { value: 4, label: 'April' },
    { value: 5, label: 'May' },
    { value: 6, label: 'June' },
    { value: 7, label: 'July' },
    { value: 8, label: 'August' },
    { value: 9, label: 'September' },
    { value: 10, label: 'October' },
    { value: 11, label: 'November' },
    { value: 12, label: 'December' },
];

const form = useForm({
    month: props.defaultMonth,
    year: props.defaultYear,
    notes: '',
});

const submit = () => {
    form.post(route('payroll.runs.store'));
};
</script>

<template>
    <Head title="Generate Payroll Run - HMS" />

    <div class="max-w-4xl mx-auto space-y-6 pb-16">
        <!-- Header -->
        <div class="flex items-center justify-between">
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
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Initiate Monthly Payroll Run</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Compute gross-to-net salaries, statutory PAYE taxes, and pension remittances.</p>
                </div>
            </div>
        </div>

        <!-- FIRS Compliance Reminder -->
        <div class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 flex items-start gap-3">
            <span class="p-1 rounded-lg bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300 mt-0.5">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </span>
            <div class="text-xs text-amber-800 dark:text-amber-300">
                <span class="font-bold">Notice to Payroll Officer:</span> This will generate a draft payroll calculation applying current statutory rules (CRA, progressive PAYE tax brackets, 8% employee / 10% employer pension). You will have an opportunity to review every staff payslip before authorizing final approval.
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Period Parameters -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-5">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                    Payroll Period Selection
                </h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Select Month *</label>
                        <select
                            v-model="form.month"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="m in months" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                        <div v-if="form.errors.month" class="text-xs text-rose-500 mt-1">{{ form.errors.month }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Select Year *</label>
                        <select
                            v-model="form.year"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="y in [2024, 2025, 2026, 2027, 2028]" :key="y" :value="y">
                                {{ y }}
                            </option>
                        </select>
                        <div v-if="form.errors.year" class="text-xs text-rose-500 mt-1">{{ form.errors.year }}</div>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Payroll Notes / Memo (Optional)</label>
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="e.g. Standard monthly staff run with Eid / Independence Day overtime considerations"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                    </div>
                </div>
            </div>

            <!-- Active Staff Roster Preview -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
                <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <h3 class="font-bold text-gray-900 dark:text-white">Active Staff to be Processed</h3>
                        <p class="text-xs text-gray-400 mt-0.5">{{ activeEmployees.length }} active staff members will be enrolled in this run.</p>
                    </div>

                    <div class="text-right">
                        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Estimated Gross</span>
                        <div class="text-lg font-black text-emerald-600 dark:text-emerald-400">
                            {{ formatNaira(Number(totalEstimatedGross || (totalEstimatedGrossKobo / 100))) }}
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60 sticky top-0">
                            <tr>
                                <th class="px-6 py-3">Staff Name</th>
                                <th class="px-6 py-3">Department</th>
                                <th class="px-6 py-3">Job Title</th>
                                <th class="px-6 py-3 text-right">Base Monthly Salary</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            <tr
                                v-for="emp in activeEmployees"
                                :key="emp.id"
                                class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                            >
                                <td class="px-6 py-3 font-semibold text-gray-900 dark:text-white">
                                    {{ emp.full_name }}
                                </td>
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    {{ emp.department?.name || 'General' }}
                                </td>
                                <td class="px-6 py-3 text-xs text-gray-500">
                                    {{ emp.job_title }}
                                </td>
                                <td class="px-6 py-3 text-right font-medium text-gray-900 dark:text-white">
                                    {{ formatNaira(emp.base_salary) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4">
                <Link
                    :href="route('payroll.runs.index')"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                >
                    Cancel
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing || activeEmployees.length === 0"
                    class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 transition shadow-xs flex items-center gap-2"
                >
                    <svg v-if="form.processing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>{{ form.processing ? 'Computing Taxes & Gross...' : 'Generate Draft Payroll Run' }}</span>
                </button>
            </div>
        </form>
    </div>
</template>
