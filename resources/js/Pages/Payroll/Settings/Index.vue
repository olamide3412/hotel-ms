<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    setting: {
        type: Object,
        required: true,
    },
});

const payeBands = (props.setting.paye_bands || []).map(b => ({
    ...b,
    monthly_limit: b.monthly_limit ?? (b.monthly_limit_kobo ? b.monthly_limit_kobo / 100 : null),
}));

const form = useForm({
    pension_employee_rate_bps: props.setting.pension_employee_rate_bps,
    pension_employer_rate_bps: props.setting.pension_employer_rate_bps,
    nhf_rate_bps: props.setting.nhf_rate_bps || '',
    paye_bands: JSON.parse(JSON.stringify(payeBands)),
});

const addBand = () => {
    form.paye_bands.push({
        name: 'New Custom Tax Bracket',
        rate_percentage: 10,
        monthly_limit: 50000.00,
    });
};

const removeBand = (index) => {
    form.paye_bands.splice(index, 1);
};

const submit = () => {
    form.put(route('payroll.settings.update'));
};
</script>

<template>
    <Head title="Payroll & Tax Settings - HMS" />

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
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Statutory Payroll Configuration</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Configure progressive PAYE tax brackets and Pension Reform Act rates.</p>
                </div>
            </div>
        </div>

        <!-- FIRS Advisory Notice -->
        <div class="p-5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 flex items-start gap-4 shadow-xs">
            <span class="p-2 rounded-xl bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </span>
            <div>
                <h3 class="text-sm font-bold text-amber-900 dark:text-amber-200 uppercase tracking-wider">
                    Verify Before Go-Live (FIRS / State IRS Statutory Notice)
                </h3>
                <p class="text-xs text-amber-800 dark:text-amber-300 mt-1 leading-relaxed">
                    Under Nigerian tax law and ongoing fiscal reforms, personal income tax rules and statutory deductions must be confirmed with your tax auditor or current Federal Inland Revenue Service (FIRS) / State Internal Revenue Service (e.g. LIRS) gazetted schedules. 
                    These rates directly control payroll deduction computations.
                </p>
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Pension Rates -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-4">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                    Pension Reform Act (PRA) & Housing Deductions
                </h2>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">
                            Employee Pension (BPS) *
                        </label>
                        <div class="relative">
                            <input
                                v-model.number="form.pension_employee_rate_bps"
                                type="number"
                                required
                                min="0"
                                max="3000"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                            <span class="absolute right-3 top-2.5 text-xs text-gray-400 font-bold">
                                {{ (form.pension_employee_rate_bps / 100).toFixed(1) }}%
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Default: 800 bps (8.0% of Gross)</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">
                            Employer Pension (BPS) *
                        </label>
                        <div class="relative">
                            <input
                                v-model.number="form.pension_employer_rate_bps"
                                type="number"
                                required
                                min="0"
                                max="3000"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                            <span class="absolute right-3 top-2.5 text-xs text-gray-400 font-bold">
                                {{ (form.pension_employer_rate_bps / 100).toFixed(1) }}%
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Default: 1000 bps (10.0% of Gross)</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">
                            NHF Deduction (Optional BPS)
                        </label>
                        <div class="relative">
                            <input
                                v-model.number="form.nhf_rate_bps"
                                type="number"
                                min="0"
                                max="1000"
                                placeholder="e.g. 250 for 2.5%"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                            <span v-if="form.nhf_rate_bps" class="absolute right-3 top-2.5 text-xs text-gray-400 font-bold">
                                {{ (form.nhf_rate_bps / 100).toFixed(1) }}%
                            </span>
                        </div>
                        <p class="text-[11px] text-gray-400 mt-1">Leave empty to disable NHF</p>
                    </div>
                </div>
            </div>

            <!-- PAYE Progressive Tax Bands -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-gray-700">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                            Progressive PAYE Tax Brackets
                        </h2>
                        <p class="text-xs text-gray-400">Monthized tax brackets applied sequentially to net taxable income after CRA relief.</p>
                    </div>

                    <button
                        type="button"
                        @click="addBand"
                        class="px-3 py-1.5 rounded-xl text-xs font-semibold text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/60 hover:bg-blue-100 transition"
                    >
                        + Add Tax Bracket
                    </button>
                </div>

                <div class="space-y-3">
                    <div
                        v-for="(band, idx) in form.paye_bands"
                        :key="idx"
                        class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center p-3 rounded-xl bg-gray-50 dark:bg-gray-900/60 border border-gray-100 dark:border-gray-700"
                    >
                        <div class="sm:col-span-5">
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wider mb-0.5">Bracket Label</label>
                            <input
                                v-model="band.name"
                                type="text"
                                required
                                class="w-full px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-900 dark:text-white"
                            />
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wider mb-0.5">Tax Rate (%)</label>
                            <div class="relative">
                                <input
                                    v-model.number="band.rate_percentage"
                                    type="number"
                                    step="0.5"
                                    min="0"
                                    max="100"
                                    required
                                    class="w-full px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-900 dark:text-white"
                                />
                                <span class="absolute right-2.5 top-1.5 text-xs text-gray-400 font-bold">%</span>
                            </div>
                        </div>

                        <div class="sm:col-span-3">
                            <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wider mb-0.5">Monthly Cap (₦ Naira)</label>
                            <input
                                v-model.number="band.monthly_limit"
                                type="number"
                                step="0.01"
                                placeholder="Null (Uncapped)"
                                class="w-full px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-900 dark:text-white font-mono"
                            />
                        </div>

                        <div class="sm:col-span-1 text-right pt-4 sm:pt-0">
                            <button
                                type="button"
                                @click="removeBand(idx)"
                                class="p-1 text-gray-400 hover:text-rose-600 transition"
                                title="Remove bracket"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </div>
                    </div>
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
                    :disabled="form.processing"
                    class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 transition shadow-xs flex items-center gap-2"
                >
                    <svg v-if="form.processing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>{{ form.processing ? 'Saving...' : 'Save Configuration' }}</span>
                </button>
            </div>
        </form>
    </div>
</template>
