<script setup>
import { ref } from 'vue';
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
    startDate: {
        type: String,
        required: true,
    },
    endDate: {
        type: String,
        required: true,
    },
});

const start = ref(props.startDate);
const end = ref(props.endDate);

const applyRange = () => {
    router.get(route('reports.occupancy'), {
        start_date: start.value,
        end_date: end.value,
    }, { preserveState: true });
};

const exportReport = (format = 'csv') => {
    window.location.href = route('reports.export', {
        report: 'occupancy',
        start_date: start.value,
        end_date: end.value,
        format,
    });
};
</script>

<template>
    <Head title="Occupancy & RevPAR Analytics - HMS" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </span>
                    Occupancy & RevPAR Analytics
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Industry standard KPIs: Occupancy Percentage, Average Daily Rate (ADR), and Revenue Per Available Room (RevPAR).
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
                    onclick="window.print()"
                    class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Report
                </button>
            </div>
        </div>

        <!-- Date Filter Controls -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex flex-wrap items-center gap-4">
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

            <button
                @click="applyRange"
                class="px-4 py-1.5 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition"
            >
                Calculate KPIs
            </button>
        </div>

        <!-- Hospitality KPI Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <!-- Occupancy % -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Occupancy Rate</span>
                <div class="text-3xl font-black text-blue-600 dark:text-blue-400 mt-1">
                    {{ report.kpis.occupancy_rate }}%
                </div>
                <div class="w-full bg-gray-100 dark:bg-gray-700 h-1.5 rounded-full overflow-hidden mt-2">
                    <div
                        class="bg-blue-600 h-full rounded-full"
                        :style="{ width: `${Math.min(100, report.kpis.occupancy_rate)}%` }"
                    ></div>
                </div>
                <p class="text-[11px] text-gray-400 mt-1.5">
                    {{ report.kpis.occupied_nights }} / {{ report.kpis.available_nights }} room nights
                </p>
            </div>

            <!-- ADR -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Average Daily Rate (ADR)</span>
                <div class="text-3xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ formatNaira(report.kpis.adr) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-2">
                    Revenue per occupied room night
                </p>
            </div>

            <!-- RevPAR -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-purple-100 dark:border-purple-900/40 shadow-xs">
                <span class="text-xs font-semibold text-purple-600 dark:text-purple-400 uppercase tracking-wider">RevPAR</span>
                <div class="text-3xl font-black text-purple-600 dark:text-purple-400 mt-1">
                    {{ formatNaira(report.kpis.revpar) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-2">
                    Revenue per available room night
                </p>
            </div>

            <!-- Total Room Revenue -->
            <div class="p-5 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Room Revenue</span>
                <div class="text-3xl font-black text-gray-900 dark:text-white mt-1">
                    {{ formatNaira(report.kpis.room_revenue) }}
                </div>
                <p class="text-[11px] text-gray-400 mt-2">
                    Across {{ report.days_count }} calendar day(s)
                </p>
            </div>
        </div>

        <!-- Room Type Category Breakdown -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Performance by Room Category</h3>
                <span class="text-xs text-gray-400">Analysis across {{ report.room_types.length }} room types</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Room Category</th>
                            <th class="px-6 py-3.5 text-center">Rooms</th>
                            <th class="px-6 py-3.5 text-center">Avail. Nights</th>
                            <th class="px-6 py-3.5 text-center">Sold Nights</th>
                            <th class="px-6 py-3.5 text-right">Occupancy %</th>
                            <th class="px-6 py-3.5 text-right">Category Revenue</th>
                            <th class="px-6 py-3.5 text-right">ADR</th>
                            <th class="px-6 py-3.5 text-right">RevPAR</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr
                            v-for="rt in report.room_types"
                            :key="rt.room_type.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 font-bold text-gray-900 dark:text-white">
                                {{ rt.room_type.name }}
                            </td>
                            <td class="px-6 py-3.5 text-center text-gray-600 dark:text-gray-300 font-medium">
                                {{ rt.rooms_count }}
                            </td>
                            <td class="px-6 py-3.5 text-center text-gray-600 dark:text-gray-300">
                                {{ rt.available_nights }}
                            </td>
                            <td class="px-6 py-3.5 text-center font-bold text-blue-600 dark:text-blue-400">
                                {{ rt.occupied_nights }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <span class="font-bold text-xs">{{ rt.occupancy_rate }}%</span>
                                    <div class="w-12 bg-gray-200 dark:bg-gray-700 h-1.5 rounded-full overflow-hidden">
                                        <div class="bg-blue-600 h-full rounded-full" :style="{ width: `${Math.min(100, rt.occupancy_rate)}%` }"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-3.5 text-right font-bold text-gray-900 dark:text-white">
                                {{ formatNaira(rt.revenue) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                {{ formatNaira(rt.adr) }}
                            </td>
                            <td class="px-6 py-3.5 text-right text-xs font-semibold text-purple-600 dark:text-purple-400">
                                {{ formatNaira(rt.revpar) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
