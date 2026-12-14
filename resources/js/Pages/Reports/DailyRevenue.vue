<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';

defineOptions({ layout: AdminLayout });
const { hasFeature } = useHotelFeatures();

const props = defineProps({
    report: {
        type: Object,
        required: true,
    },
    selectedDate: {
        type: String,
        required: true,
    },
    selectedStaffId: {
        type: [Number, String, null],
        default: null,
    },
    staffMembers: {
        type: Array,
        default: () => [],
    },
});

const activeStaff = computed(() =>
    props.staffMembers.find((s) => Number(s.id) === Number(props.selectedStaffId)) || null
);

const applyFilters = (date = props.selectedDate, staffId = props.selectedStaffId) => {
    const params = { date };
    if (staffId) params.staff_id = staffId;
    router.get(route('reports.dailyRevenue'), params, { preserveState: true });
};

const changeDate = (date) => applyFilters(date, props.selectedStaffId);
const changeStaff = (staffId) => applyFilters(props.selectedDate, staffId || null);

const offsetDate = (days) => {
    const d = new Date(props.selectedDate);
    d.setDate(d.getDate() + days);
    changeDate(d.toISOString().slice(0, 10));
};

const exportReport = (format = 'csv') => {
    const params = { report: 'daily-revenue', date: props.selectedDate, format };
    if (props.selectedStaffId) params.staff_id = props.selectedStaffId;
    window.location.href = route('reports.export', params);
};
</script>

<template>
    <Head :title="`Daily Revenue Report (${selectedDate}) - HMS`" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                    Daily Revenue & Settlement Report
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Daily sales audit reconciling room stays, F&B outlets, and Nigerian statutory taxes by payment method.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    @click="exportReport('csv')"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs flex items-center gap-2"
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
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Audit Report
                </button>
            </div>
        </div>

        <!-- Date & Staff Controls Ribbon -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs">
            <div class="flex flex-wrap items-center gap-2">
                <button
                    @click="offsetDate(-1)"
                    class="p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition cursor-pointer"
                    title="Previous Day"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </button>
                <input
                    type="date"
                    :value="selectedDate"
                    @change="changeDate($event.target.value)"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm font-bold text-gray-900 dark:text-white"
                />
                <button
                    @click="offsetDate(1)"
                    class="p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition cursor-pointer"
                    title="Next Day"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </button>
                <button
                    @click="changeDate(new Date().toISOString().slice(0, 10))"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 transition cursor-pointer"
                >
                    Today
                </button>

                <!-- Staff / Cashier Filter -->
                <div class="flex items-center gap-1.5 pl-2 sm:border-l border-gray-200 dark:border-gray-700">
                    <label class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Staff:</label>
                    <select
                        :value="selectedStaffId || ''"
                        @change="changeStaff($event.target.value)"
                        class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-bold text-gray-900 dark:text-white"
                    >
                        <option value="">All Staff</option>
                        <option v-for="s in staffMembers" :key="s.id" :value="s.id">
                            {{ s.name }} ({{ s.role }})
                        </option>
                    </select>
                    <button
                        v-if="selectedStaffId"
                        type="button"
                        @click="changeStaff(null)"
                        class="px-2 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300 text-[11px] font-bold hover:bg-rose-100 transition cursor-pointer"
                        title="Clear staff filter"
                    >
                        Clear
                    </button>
                </div>
            </div>

            <div class="text-xs text-gray-400 font-medium">
                Business Day Audit for
                <span class="font-bold text-gray-800 dark:text-gray-200">{{ selectedDate }}</span>
                <span v-if="activeStaff" class="ml-1.5 px-2 py-0.5 rounded-full bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200 font-bold">
                    Staff: {{ activeStaff.name }}
                </span>
            </div>
        </div>

        <!-- Staff Collections Breakdown (Click any staff to filter) -->
        <div
            v-if="report.payments_by_staff && report.payments_by_staff.length > 0"
            class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs space-y-2.5"
        >
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Collections by Staff / Cashier ({{ selectedDate }})
                </h2>
                <span class="text-[11px] text-gray-400">Click a staff member to filter</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    v-for="row in report.payments_by_staff"
                    :key="row.staff_id ?? 'system'"
                    type="button"
                    :disabled="!row.staff_id"
                    @click="row.staff_id && changeStaff(Number(selectedStaffId) === Number(row.staff_id) ? null : row.staff_id)"
                    :class="Number(selectedStaffId) === Number(row.staff_id)
                        ? 'bg-primary text-white border-primary shadow-xs'
                        : 'bg-gray-50 dark:bg-gray-900/60 text-gray-800 dark:text-gray-200 border-gray-200 dark:border-gray-700 hover:border-primary/60'"
                    class="px-3 py-2 rounded-xl border text-xs font-bold flex items-center gap-2 transition cursor-pointer disabled:cursor-default disabled:opacity-80"
                >
                    <span>{{ row.name }}</span>
                    <span class="font-mono font-black">{{ formatNaira(row.total) }}</span>
                    <span class="text-[10px] opacity-70">({{ row.count }})</span>
                </button>
            </div>
        </div>

        <!-- Reconciliation Top Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Revenue Billed</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">
                    {{ formatNaira(report.summary.total_billed) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Sum of room, dining, and statutory charges.</p>
            </div>

            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Total Payments Collected</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ formatNaira(report.summary.total_collected) }}
                </div>
                <p class="text-[11px] text-emerald-600/70 mt-1">Cash, POS cards, and bank transfers received.</p>
            </div>

            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Settlement Variance</span>
                <div class="text-2xl font-black mt-1" :class="Number(report.summary.variance) >= 0 ? 'text-blue-600 dark:text-blue-400' : 'text-amber-600'">
                    {{ formatNaira(report.summary.variance) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Payments collected vs billed charges.</p>
            </div>
        </div>

        <!-- Revenue Stream Breakdown & Payments Collected By Channel -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Left: Revenue Stream Breakdown -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-4">
                <h3 class="font-bold text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                    Revenue by Service Department
                </h3>

                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Room Accommodation</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ formatNaira(report.streams.room_charges) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Food & Beverage (POS)</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ formatNaira(report.streams.pos_charges) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Laundry & Valet</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ formatNaira(report.streams.laundry) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Taxes (VAT 7.5% + Consumption 5%)</span>
                        <span class="font-bold text-amber-600">{{ formatNaira(report.streams.tax) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600 dark:text-gray-300">Service Charge (10%)</span>
                        <span class="font-bold text-blue-600">{{ formatNaira(report.streams.service_charge) }}</span>
                    </div>
                    <div v-if="Number(report.streams.discount) > 0" class="flex items-center justify-between text-rose-500">
                        <span>Discounts & Concessions</span>
                        <span class="font-bold">-{{ formatNaira(report.streams.discount) }}</span>
                    </div>
                </div>
            </div>

            <!-- Right: Payment Channel Breakdown -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-4">
                <h3 class="font-bold text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                    Collections by Payment Channel
                </h3>

                <div class="space-y-3 text-sm">
                    <div
                        v-for="(pm, method) in report.payments_by_method"
                        :key="method"
                        class="flex items-center justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            <span class="text-gray-600 dark:text-gray-300">{{ pm.label }} ({{ pm.count }})</span>
                        </div>
                        <span class="font-bold text-gray-900 dark:text-white">{{ formatNaira(pm.total) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Transactions Log -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Daily Folio Charges Audit</h3>
                <span class="text-xs text-gray-400">Chronological transaction posting</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3">Time</th>
                            <th class="px-6 py-3">Room / Folio</th>
                            <th class="px-6 py-3">Guest</th>
                            <th class="px-6 py-3">Charge Description</th>
                            <th class="px-6 py-3 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="report.recent_transactions.length === 0">
                            <td colspan="5" class="px-6 py-10 text-center text-gray-400">
                                No folio items posted on this date.
                            </td>
                        </tr>
                        <tr
                            v-for="item in report.recent_transactions"
                            :key="item.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3 text-xs font-mono text-gray-500">
                                {{ item.created_at?.slice(11, 16) || '—' }}
                            </td>
                            <td class="px-6 py-3 font-semibold text-gray-900 dark:text-white">
                                {{ item.folio?.reservation?.room?.room_number ? `Room ${item.folio.reservation.room.room_number}` : `Folio #${item.folio_id}` }}
                            </td>
                            <td class="px-6 py-3 text-xs text-gray-600 dark:text-gray-300">
                                {{ item.folio?.reservation?.guest?.full_name || 'Walk-In / Direct' }}
                            </td>
                            <td class="px-6 py-3 text-xs text-gray-600 dark:text-gray-300">
                                {{ item.description }}
                            </td>
                            <td class="px-6 py-3 text-right font-bold text-gray-900 dark:text-white">
                                {{ formatNaira(item.amount) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
