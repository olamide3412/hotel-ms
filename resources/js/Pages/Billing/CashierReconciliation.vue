<script setup>
import { ref, computed } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatDate } from '@/Utils/date';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    selectedDate: { type: String, required: true },
    selectedCashierId: { type: [Number, String, null], default: null },
    canFilterStaff: { type: Boolean, default: false },
    staffList: { type: Array, default: () => [] },
    currentUserName: { type: String, default: 'Staff' },
    expected: { type: Object, required: true },
    history: { type: Object, required: true },
});

const dateFilter = ref(props.selectedDate);
const cashierFilter = ref(props.selectedCashierId ? String(props.selectedCashierId) : 'all');

const activeScopeLabel = computed(() => {
    if (!props.canFilterStaff) return props.currentUserName;
    if (!props.selectedCashierId) return 'All Staff (Branch Total)';
    return props.staffList.find((s) => Number(s.id) === Number(props.selectedCashierId))?.name || 'Selected Staff';
});

const form = useForm({
    shift_date: props.selectedDate,
    cashier_id: props.selectedCashierId || '',
    actual_cash: props.expected.cash,
    actual_pos_card: props.expected.pos_card,
    actual_transfer: props.expected.transfer,
    notes: '',
});

const applyFilters = () => {
    const params = { date: dateFilter.value };
    if (props.canFilterStaff) {
        params.cashier_id = cashierFilter.value || 'all';
    }
    router.get(route('billing.reconciliation.index'), params, { preserveState: false });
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
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Showing collections for <strong class="text-gray-800 dark:text-gray-200">{{ activeScopeLabel }}</strong> &middot; Folio &amp; POS totals vs. actual drawer/terminal count.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-if="canFilterStaff"
                    v-model="cashierFilter"
                    @change="applyFilters"
                    class="px-3 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-semibold text-gray-800 dark:text-gray-100"
                >
                    <option value="all">All Staff (Branch Total)</option>
                    <option v-for="staff in staffList" :key="staff.id" :value="String(staff.id)">
                        {{ staff.name }} ({{ staff.role }})
                    </option>
                </select>
                <span
                    v-else
                    class="px-3 py-2 bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 rounded-xl text-xs font-bold text-indigo-700 dark:text-indigo-300"
                >
                    <i class="fa-solid fa-user mr-1"></i> Your Shift: {{ currentUserName }}
                </span>
                <input v-model="dateFilter" type="date" @change="applyFilters" class="px-3 py-2 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-semibold" />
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
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-extrabold text-gray-900 dark:text-white">
                    Record Actual Shift Count ({{ formatDate(selectedDate) }})
                </h2>
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                    Reconciling for: <strong class="text-gray-800 dark:text-gray-200">{{ canFilterStaff && !selectedCashierId ? currentUserName : activeScopeLabel }}</strong>
                </span>
            </div>
            <div
                v-if="canFilterStaff && !selectedCashierId"
                class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200 flex items-center gap-2.5"
            >
                <i class="fa-solid fa-circle-info text-amber-600 dark:text-amber-400 shrink-0"></i>
                <span>
                    You are currently viewing the <strong>All Staff (Branch Total)</strong>. To record a shift reconciliation without mixing totals, select a specific staff member from the dropdown above first.
                </span>
            </div>
            <div v-else class="grid grid-cols-1 sm:grid-cols-3 gap-4">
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
            <div v-if="!canFilterStaff || selectedCashierId">
                <label class="block text-xs font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">Shift Notes / Variance Explanation</label>
                <input v-model="form.notes" type="text" placeholder="Optional handover remarks..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
            </div>
            <div v-if="!canFilterStaff || selectedCashierId" class="flex justify-end">
                <button type="submit" :disabled="form.processing" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-sm shadow transition cursor-pointer">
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
                            <td class="px-5 py-3 font-semibold">{{ formatDate(row.shift_date) }}</td>
                            <td class="px-5 py-3">{{ row.cashier?.name || 'Staff' }}</td>
                            <td class="px-5 py-3 text-right font-mono">
                                <div>{{ fmt(row.actual_cash) }}</div>
                                <div class="text-[10px] text-gray-400">Exp: {{ fmt(row.expected_cash) }}</div>
                            </td>
                            <td class="px-5 py-3 text-right font-mono">
                                <div>{{ fmt(row.actual_pos_card) }}</div>
                                <div class="text-[10px] text-gray-400">Exp: {{ fmt(row.expected_pos_card) }}</div>
                            </td>
                            <td class="px-5 py-3 text-right font-mono">
                                <div>{{ fmt(row.actual_transfer) }}</div>
                                <div class="text-[10px] text-gray-400">Exp: {{ fmt(row.expected_transfer) }}</div>
                            </td>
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

