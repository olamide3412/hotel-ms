<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    reportData: {
        type: Array,
        required: true,
    },
    departments: {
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
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const start = ref(props.startDate);
const end = ref(props.endDate);
const selectedDept = ref(props.filters.department_id || '');

const applyFilter = () => {
    router.get(route('attendance.report'), {
        start_date: start.value,
        end_date: end.value,
        department_id: selectedDept.value || undefined,
    }, { preserveState: true });
};

const aggregateStats = computed(() => {
    let totalPresent = 0;
    let totalLate = 0;
    let totalAbsent = 0;
    let totalLeave = 0;
    let totalDays = 0;

    props.reportData.forEach(r => {
        totalPresent += r.present_days;
        totalLate += r.late_days;
        totalAbsent += r.absent_days;
        totalLeave += r.on_leave_days;
        totalDays += r.total_tracked_days;
    });

    const avgRate = totalDays > 0 ? Math.round(((totalPresent + totalLate) / totalDays) * 100) : 0;

    return {
        totalPresent,
        totalLate,
        totalAbsent,
        totalLeave,
        avgRate,
    };
});
</script>

<template>
    <Head title="Attendance Analytics & Reports" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </span>
                    Staff Attendance Analytics & Reports
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Date-range compliance reporting, punctuality metrics, and absence tracking.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('attendance.index')"
                    class="px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs"
                >
                    Daily Attendance Sheet
                </Link>
                <button
                    onclick="window.print()"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Report
                </button>
            </div>
        </div>

        <!-- Filter Controls Bar -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex flex-wrap items-center gap-4">
            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-gray-500">From:</span>
                <input
                    v-model="start"
                    type="date"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-800 dark:text-gray-200"
                />
            </div>

            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-gray-500">To:</span>
                <input
                    v-model="end"
                    type="date"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-800 dark:text-gray-200"
                />
            </div>

            <div class="flex items-center gap-2">
                <span class="text-xs font-semibold text-gray-500">Department:</span>
                <select
                    v-model="selectedDept"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-800 dark:text-gray-200"
                >
                    <option value="">All Departments</option>
                    <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                        {{ dept.name }}
                    </option>
                </select>
            </div>

            <button
                @click="applyFilter"
                class="px-4 py-1.5 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 transition"
            >
                Filter
            </button>
        </div>

        <!-- Aggregate Summary Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Avg Compliance</span>
                <div class="text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ aggregateStats.avgRate }}%</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Present Shifts</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ aggregateStats.totalPresent }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-amber-100 dark:border-amber-900/40 shadow-xs">
                <span class="text-xs font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Late (Traffic)</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ aggregateStats.totalLate }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-rose-100 dark:border-rose-900/40 shadow-xs">
                <span class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider">Unexcused Absences</span>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ aggregateStats.totalAbsent }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">Approved Leave</span>
                <div class="text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ aggregateStats.totalLeave }}</div>
            </div>
        </div>

        <!-- Detailed Breakdown Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Staff Member</th>
                            <th class="px-6 py-3.5">Department</th>
                            <th class="px-6 py-3.5 text-center">Present</th>
                            <th class="px-6 py-3.5 text-center">Late</th>
                            <th class="px-6 py-3.5 text-center">Absent</th>
                            <th class="px-6 py-3.5 text-center">On Leave</th>
                            <th class="px-6 py-3.5 text-center">Tracked Days</th>
                            <th class="px-6 py-3.5 text-right">Attendance Rate</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="reportData.length === 0">
                            <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                                No staff records found for the specified period.
                            </td>
                        </tr>
                        <tr
                            v-for="row in reportData"
                            :key="row.employee.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5">
                                <Link
                                    :href="route('hr.employees.show', row.employee.id)"
                                    class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition"
                                >
                                    {{ row.employee.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">{{ row.employee.job_title }}</div>
                            </td>
                            <td class="px-6 py-3.5 text-gray-600 dark:text-gray-300 text-xs">
                                {{ row.department?.name || 'General' }}
                            </td>
                            <td class="px-6 py-3.5 text-center font-bold text-emerald-600 dark:text-emerald-400">
                                {{ row.present_days }}
                            </td>
                            <td class="px-6 py-3.5 text-center font-bold text-amber-600 dark:text-amber-400">
                                {{ row.late_days }}
                            </td>
                            <td class="px-6 py-3.5 text-center font-bold text-rose-600 dark:text-rose-400">
                                {{ row.absent_days }}
                            </td>
                            <td class="px-6 py-3.5 text-center font-bold text-blue-600 dark:text-blue-400">
                                {{ row.on_leave_days }}
                            </td>
                            <td class="px-6 py-3.5 text-center text-gray-600 dark:text-gray-300 font-semibold">
                                {{ row.total_tracked_days }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <div class="w-16 bg-gray-200 dark:bg-gray-700 h-2 rounded-full overflow-hidden">
                                        <div
                                            class="h-full rounded-full"
                                            :class="row.attendance_rate >= 80 ? 'bg-emerald-500' : row.attendance_rate >= 60 ? 'bg-amber-500' : 'bg-rose-500'"
                                            :style="{ width: `${Math.min(100, row.attendance_rate)}%` }"
                                        ></div>
                                    </div>
                                    <span class="text-xs font-bold text-gray-900 dark:text-white font-mono">
                                        {{ row.attendance_rate }}%
                                    </span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
