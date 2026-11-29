<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';

defineOptions({ layout: AdminLayout });
const { hasFeature } = useHotelFeatures();

const props = defineProps({
    expenses: {
        type: Object,
        required: true,
    },
    categorySummary: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        required: true,
    },
    startDate: {
        type: String,
        required: true,
    },
    endDate: {
        type: String,
        required: true,
    },
    pnl: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const start = ref(props.startDate);
const end = ref(props.endDate);
const selectedCategory = ref(props.filters?.category || '');

const applyFilters = () => {
    router.get(route('reports.expenses'), {
        start_date: start.value,
        end_date: end.value,
        category: selectedCategory.value || undefined,
    }, { preserveState: true });
};

const resetFilters = () => {
    selectedCategory.value = '';
    applyFilters();
};

const exportReport = (format = 'csv') => {
    window.location.href = route('reports.export', {
        report: 'expenses',
        start_date: start.value,
        end_date: end.value,
        format,
    });
};

// Modal for logging an expense
const showModal = ref(false);

const form = useForm({
    category: 'generator_diesel',
    title: '',
    amount_naira: '',
    date: new Date().toISOString().slice(0, 10),
    payment_method: 'bank_transfer',
    vendor: '',
    receipt_reference: '',
    notes: '',
});

const submitExpense = () => {
    form.post(route('reports.expenses.store'), {
        onSuccess: () => {
            showModal.value = false;
            form.reset();
            form.category = 'generator_diesel';
            form.date = new Date().toISOString().slice(0, 10);
            form.payment_method = 'bank_transfer';
        },
    });
};

const getCategoryColor = (categoryKey) => {
    switch (categoryKey) {
        case 'generator_diesel':
            return 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400 border-amber-200 dark:border-amber-800';
        case 'water_borehole_maintenance':
            return 'bg-cyan-100 text-cyan-800 dark:bg-cyan-900/30 dark:text-cyan-400 border-cyan-200 dark:border-cyan-800';
        case 'security_services':
            return 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400 border-indigo-200 dark:border-indigo-800';
        case 'waste_disposal':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800';
        case 'food_provisions':
            return 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-400 border-rose-200 dark:border-rose-800';
        case 'repairs_maintenance':
            return 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-400 border-orange-200 dark:border-orange-800';
        case 'staff_welfare':
            return 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400 border-purple-200 dark:border-purple-800';
        case 'utilities':
            return 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400 border-blue-200 dark:border-blue-800';
        default:
            return 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300 border-gray-200 dark:border-gray-700';
    }
};

const profitMargin = () => {
    const rev = Number(props.pnl.total_revenue || 0);
    if (!rev || rev === 0) return 0;
    return Math.round((Number(props.pnl.operating_profit || 0) / rev) * 100);
};
</script>

<template>
    <Head title="Operational Expenses & P&L - HMS" />

    <div class="space-y-6 pb-16">
        <!-- Page Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </span>
                    Operational Expenses & P&L
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Track Nigerian hospitality overheads (Generator AGO Diesel, LAWMA, Borehole, Security) & operational margin.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    @click="exportReport('csv')"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs"
                >
                    Export CSV
                </button>
                <button
                    v-if="hasFeature('pdf_excel_exports')"
                    @click="exportReport('excel')"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 transition shadow-xs"
                >
                    Export Excel
                </button>
                <button
                    v-if="hasFeature('pdf_excel_exports')"
                    @click="exportReport('pdf')"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 transition shadow-xs"
                >
                    Export PDF
                </button>
                <button
                    @click="showModal = true"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    + Log Expense
                </button>
            </div>
        </div>

        <!-- P&L Operational Snapshot Banner -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <!-- Total Revenue -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Gross Revenue</span>
                    <span class="p-1 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12" /></svg>
                    </span>
                </div>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-2">
                    {{ formatNaira(pnl.total_revenue) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Billed folio sales in date range</p>
            </div>

            <!-- Operating Overheads -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-rose-100 dark:border-rose-900/40 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider">Operating Expenses</span>
                    <span class="p-1 rounded-lg bg-rose-50 dark:bg-rose-900/30 text-rose-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6" /></svg>
                    </span>
                </div>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-2">
                    {{ formatNaira(pnl.total_expenses) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Total recorded operating costs</p>
            </div>

            <!-- Operating Profit / Net Margin -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Operating Profit</span>
                    <span class="p-1 rounded-lg bg-blue-50 dark:bg-blue-900/30 text-blue-600">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    </span>
                </div>
                <div class="text-2xl font-black mt-2" :class="Number(pnl.operating_profit) >= 0 ? 'text-blue-600 dark:text-blue-400' : 'text-rose-600'">
                    {{ formatNaira(pnl.operating_profit) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Revenue minus operating expenses</p>
            </div>

            <!-- Margin % -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-purple-100 dark:border-purple-900/40 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-purple-600 dark:text-purple-400 uppercase tracking-wider">Operating Margin</span>
                    <span class="p-1 rounded-lg bg-purple-50 dark:bg-purple-900/30 text-purple-600 font-mono text-xs font-bold">%</span>
                </div>
                <div class="text-2xl font-black text-purple-600 dark:text-purple-400 mt-2">
                    {{ profitMargin() }}%
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Operational profitability efficiency</p>
            </div>
        </div>

        <!-- Filter Ribbon -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-gray-500">From:</span>
                    <input
                        v-model="start"
                        type="date"
                        class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-semibold text-gray-800 dark:text-gray-200"
                    />
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-gray-500">To:</span>
                    <input
                        v-model="end"
                        type="date"
                        class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-semibold text-gray-800 dark:text-gray-200"
                    />
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-gray-500">Category:</span>
                    <select
                        v-model="selectedCategory"
                        class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-semibold text-gray-800 dark:text-gray-200"
                    >
                        <option value="">All Categories</option>
                        <option v-for="cat in categories" :key="cat.value" :value="cat.value">
                            {{ cat.label }}
                        </option>
                    </select>
                </div>

                <button
                    @click="applyFilters"
                    class="px-4 py-1.5 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition"
                >
                    Filter
                </button>

                <button
                    v-if="selectedCategory"
                    @click="resetFilters"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 transition"
                >
                    Clear Filter
                </button>
            </div>

            <div class="text-xs text-gray-400 font-medium">
                Showing {{ expenses.data ? expenses.data.length : 0 }} of {{ expenses.total || 0 }} expense items
            </div>
        </div>

        <!-- Nigerian Hospitality Overheads Summary Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            <div
                v-for="(summary, key) in categorySummary"
                :key="key"
                @click="selectedCategory = key; applyFilters()"
                class="cursor-pointer p-4 rounded-xl border bg-white dark:bg-gray-800 transition hover:shadow-md"
                :class="selectedCategory === key ? 'ring-2 ring-blue-500 border-transparent' : 'border-gray-100 dark:border-gray-700'"
            >
                <div class="text-xs text-gray-500 dark:text-gray-400 truncate" :title="summary.label">
                    {{ summary.label }}
                </div>
                <div class="text-base font-black text-gray-900 dark:text-white mt-1">
                    {{ formatNaira(summary.total) }}
                </div>
                <div class="text-[10px] text-gray-400 mt-0.5">
                    {{ summary.count }} record(s)
                </div>
            </div>
        </div>

        <!-- Expense Log Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Expense Ledger</h3>
                <span class="text-xs text-gray-400">Audited operational disbursements</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Date</th>
                            <th class="px-6 py-3.5">Category</th>
                            <th class="px-6 py-3.5">Title / Description</th>
                            <th class="px-6 py-3.5">Vendor & Reference</th>
                            <th class="px-6 py-3.5">Payment Method</th>
                            <th class="px-6 py-3.5">Recorded By</th>
                            <th class="px-6 py-3.5 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="!expenses.data || expenses.data.length === 0">
                            <td colspan="7" class="px-6 py-12 text-center text-gray-400">
                                No expenses logged for this period. Click "+ Log Expense" to add one.
                            </td>
                        </tr>
                        <tr
                            v-for="exp in expenses.data"
                            :key="exp.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 text-xs font-mono text-gray-600 dark:text-gray-400">
                                {{ exp.date?.slice(0, 10) }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border"
                                    :class="getCategoryColor(exp.category)"
                                >
                                    {{ exp.category_label || categories.find(c => c.value === exp.category)?.label || exp.category }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5">
                                <div class="font-semibold text-gray-900 dark:text-white">
                                    {{ exp.title }}
                                </div>
                                <div v-if="exp.notes" class="text-xs text-gray-400 truncate max-w-xs mt-0.5">
                                    {{ exp.notes }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-600 dark:text-gray-300">
                                <div>{{ exp.vendor || '—' }}</div>
                                <div v-if="exp.receipt_reference" class="text-[11px] font-mono text-gray-400">
                                    Ref: {{ exp.receipt_reference }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-600 dark:text-gray-300 uppercase font-mono">
                                {{ exp.payment_method?.replace('_', ' ') }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ exp.recorded_by?.name || 'System' }}
                            </td>
                            <td class="px-6 py-3.5 text-right font-bold text-gray-900 dark:text-white">
                                {{ formatNaira(exp.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Links -->
            <div v-if="expenses.links && expenses.links.length > 3" class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div class="text-xs text-gray-500">
                    Showing {{ expenses.from }} to {{ expenses.to }} of {{ expenses.total }} results
                </div>
                <div class="flex items-center gap-1">
                    <template v-for="(link, i) in expenses.links" :key="i">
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

        <!-- Add Expense Modal -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-xs flex items-center justify-center p-4"
        >
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2">
                        <span class="p-1.5 rounded-lg bg-amber-500/10 text-amber-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                        </span>
                        Log Operational Expense
                    </h3>
                    <button @click="showModal = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <form @submit.prevent="submitExpense" class="mt-4 space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Expense Category *</label>
                        <select
                            v-model="form.category"
                            required
                            class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm font-semibold text-gray-800 dark:text-gray-200"
                        >
                            <option v-for="cat in categories" :key="cat.value" :value="cat.value">
                                {{ cat.label }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Description / Title *</label>
                        <input
                            v-model="form.title"
                            type="text"
                            required
                            placeholder="e.g. 500L AGO Diesel for Perkins 150kVA Generator"
                            class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm text-gray-800 dark:text-gray-200"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Amount (NGN ₦) *</label>
                            <input
                                v-model="form.amount_naira"
                                type="number"
                                step="0.01"
                                min="0.01"
                                required
                                placeholder="450000"
                                class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm font-bold text-gray-800 dark:text-gray-200"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Date *</label>
                            <input
                                v-model="form.date"
                                type="date"
                                required
                                class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm font-semibold text-gray-800 dark:text-gray-200"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Payment Method *</label>
                            <select
                                v-model="form.payment_method"
                                required
                                class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm text-gray-800 dark:text-gray-200"
                            >
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="cash">Cash / Petty Cash</option>
                                <option value="pos">POS Terminal</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Vendor / Payee</label>
                            <input
                                v-model="form.vendor"
                                type="text"
                                placeholder="e.g. TotalEnergies Lekki"
                                class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm text-gray-800 dark:text-gray-200"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Receipt / Invoice Ref</label>
                        <input
                            v-model="form.receipt_reference"
                            type="text"
                            placeholder="e.g. INV-2026-9901 / NIP Transfer Ref"
                            class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm text-gray-800 dark:text-gray-200"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Internal Notes</label>
                        <textarea
                            v-model="form.notes"
                            rows="2"
                            placeholder="Any additional remarks or sign-off notes..."
                            class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm text-gray-800 dark:text-gray-200"
                        ></textarea>
                    </div>

                    <div class="pt-4 border-t border-gray-100 dark:border-gray-700 flex items-center justify-end gap-3">
                        <button
                            type="button"
                            @click="showModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 transition disabled:opacity-50"
                        >
                            {{ form.processing ? 'Saving...' : 'Record Expense' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
