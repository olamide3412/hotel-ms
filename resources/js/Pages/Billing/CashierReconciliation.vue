<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useToast } from 'vue-toastification';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    selectedDate: { type: String, required: true },
    expected: { type: Object, required: true },
    history: { type: Object, required: true },
});

const toast = useToast();
const dateFilter = ref(props.selectedDate);

const form = useForm({
    shift_date: props.selectedDate,
    actual_cash: props.expected.cash,
    actual_pos_card: props.expected.pos_card,
    actual_transfer: props.expected.transfer,
    notes: '',
});

const changeDate = () => {
    router.get(route('billing.reconciliation.index'), { date: dateFilter.value }, { preserveState: false });
};

const submit = () => {
    form.post(route('billing.reconciliation.store'), {
        onSuccess: () => {
            form.notes = '';
        },
    });
};

const fmt = (val) => '₦' + Number(val || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
</script>

<template>
    <Head title="Cashier Shift Reconciliation" />

    <div class="max-w-6xl mx-auto py-6 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-gray-900 dark:text-white">🧾 Daily Cashier Shift Reconciliation</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400">Compare system-expected Folio &amp; POS collections against actual drawer/terminal totals.</p>
            </div>
            <div class="flex items-center gap-2">
                <input v-model="dateFilter" type="date" @change="changeDate" class="px-3 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-semibold" />
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700">
                <p class="text-xs font-bold uppercase text-gray-500">Expected Cash</p>
                <p class="text-xl font-black text-gray-900 dark:text-white mt-1">{{ fmt(expected.cash) }}</p>
            </div>
            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700">
                <p class="text-xs font-bold uppercase text-gray-500">Expected POS Card</p>
                <p class="text-xl font-black text-gray-900 dark:text-white mt-1">{{ fmt(expected.pos_card) }}</p>
            </div>
            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700">
                <p class="text-xs font-bold uppercase text-gray-500">Expected Bank Transfer</p>
                <p class="text-xl font-black text-gray-900 dark:text-white mt-1">{{ fmt(expected.transfer) }}</p>
            </div>
            <div class="bg-indigo-50 dark:bg-indigo-950/40 p-5 rounded-2xl border border-indigo-200 dark:border-indigo-800">
                <p class="text-xs font-bold uppercase text-indigo-600 dark:text-indigo-300">Total Expected</p>
                <p class="text-xl font-black text-indigo-900 dark:text-indigo-100 mt-1">{{ fmt(expected.total) }}</p>
            </div>
        </div>

        <form @submit.prevent="submit" class="bg-white dark:bg-gray-800 p-6 rounded-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h2 class="text-base font-extrabold text-gray-900 dark:text-white">Record Actual Shift Count ({{ selectedDate }})</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Actual Cash Counted (₦)</label>
                    <input v-model="form.actual_cash" type="number" step="0.01" min="0" required class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Actual POS Terminal Batch (₦)</label>
                    <input v-model="form.actual_pos_card" type="number" step="0.01" min="0" required class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Actual Bank Transfers Confirmed (₦)</label>
                    <input v-model="form.actual_transfer" type="number" step="0.01" min="0" required class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono" />
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Shift Notes / Variance Explanation</label>
                <input v-model="form.notes" type="text" placeholder="Optional handover remarks..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
            </div>
            <div class="flex justify-end">
                <button type="submit" :disabled="form.processing" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm shadow transition">
                    {{ form.processing ? 'Saving...' : 'Submit Shift Reconciliation' }}
                </button>
            </div>
        </form>

        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                <h2 class="text-sm font-extrabold uppercase tracking-wider text-gray-700 dark:text-gray-300">Recent Reconciliations</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-5 py-3">Date</th>
                            <th class="px-5 py-3">Cashier</th>
                            <th class="px-5 py-3 text-right">Actual Cash</th>
                            <th class="px-5 py-3 text-right">Actual POS</th>
                            <th class="px-5 py-3 text-right">Actual Transfer</th>
                            <th class="px-5 py-3 text-right">Variance</th>
                            <th class="px-5 py-3">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        <tr v-for="row in history.data" :key="row.id">
                            <td class="px-5 py-3 font-semibold">{{ row.shift_date?.slice(0, 10) }}</td>
                            <td class="px-5 py-3">{{ row.cashier?.name || 'Staff' }}</td>
                            <td class="px-5 py-3 text-right font-mono">{{ fmt(row.actual_cash) }}</td>
                            <td class="px-5 py-3 text-right font-mono">{{ fmt(row.actual_pos_card) }}</td>
                            <td class="px-5 py-3 text-right font-mono">{{ fmt(row.actual_transfer) }}</td>
                            <td class="px-5 py-3 text-right font-mono font-bold" :class="Number(row.variance) < 0 ? 'text-rose-600' : 'text-emerald-600'">
                                {{ fmt(row.variance) }}
                            </td>
                            <td class="px-5 py-3 text-xs text-gray-500">{{ row.notes || '—' }}</td>
                        </tr>
                        <tr v-if="!history.data?.length">
                            <td colspan="7" class="px-5 py-8 text-center text-gray-400 text-xs">No reconciliations logged yet.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

