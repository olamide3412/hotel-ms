<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    roster: {
        type: Array,
        required: true,
    },
    selectedDate: {
        type: String,
        required: true,
    },
    stats: {
        type: Object,
        required: true,
    },
});

const activeStatusFilter = ref('all');
const activeDeptFilter = ref('all');
const clockingInEmployee = ref(null);
const markingAbsentEmployee = ref(null);

const clockInForm = useForm({
    employee_id: '',
    date: props.selectedDate,
    time: new Date().toTimeString().slice(0, 5),
    status: 'present',
    notes: '',
});

const clockOutForm = useForm({
    time: new Date().toTimeString().slice(0, 5),
});

const absentForm = useForm({
    employee_id: '',
    date: props.selectedDate,
    notes: '',
});

const changeDate = (date) => {
    router.get(route('attendance.index'), { date }, { preserveState: true });
};

const offsetDate = (days) => {
    const d = new Date(props.selectedDate);
    d.setDate(d.getDate() + days);
    changeDate(d.toISOString().slice(0, 10));
};

const openClockInModal = (item) => {
    clockingInEmployee.value = item;
    clockInForm.employee_id = item.employee.id;
    clockInForm.date = props.selectedDate;
    clockInForm.time = new Date().toTimeString().slice(0, 5);
    clockInForm.status = 'present';
    clockInForm.notes = '';
};

const submitClockIn = () => {
    clockInForm.post(route('attendance.clock-in'), {
        onSuccess: () => {
            clockingInEmployee.value = null;
        },
    });
};

const quickClockIn = (item) => {
    router.post(route('attendance.clock-in'), {
        employee_id: item.employee.id,
        date: props.selectedDate,
    });
};

const quickClockOut = (recordId) => {
    clockOutForm.time = new Date().toTimeString().slice(0, 5);
    clockOutForm.post(route('attendance.clock-out', recordId));
};

const openAbsentModal = (item) => {
    markingAbsentEmployee.value = item;
    absentForm.employee_id = item.employee.id;
    absentForm.date = props.selectedDate;
    absentForm.notes = '';
};

const submitAbsent = () => {
    absentForm.post(route('attendance.mark-absent'), {
        onSuccess: () => {
            markingAbsentEmployee.value = null;
        },
    });
};

const departments = computed(() => {
    const set = new Set();
    props.roster.forEach(r => {
        if (r.department?.name) set.add(r.department.name);
    });
    return Array.from(set).sort();
});

const filteredRoster = computed(() => {
    return props.roster.filter(item => {
        if (activeStatusFilter.value !== 'all') {
            if (activeStatusFilter.value === 'unmarked' && item.status !== 'not_marked') return false;
            if (activeStatusFilter.value !== 'unmarked' && item.status !== activeStatusFilter.value) return false;
        }
        if (activeDeptFilter.value !== 'all' && item.department?.name !== activeDeptFilter.value) {
            return false;
        }
        return true;
    });
});

const getStatusBadge = (status) => {
    switch (status) {
        case 'present':
            return { label: 'Present', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' };
        case 'late':
            return { label: 'Late (Transit Delay)', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' };
        case 'absent':
            return { label: 'Absent', class: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' };
        case 'on_leave':
            return { label: 'On Approved Leave', class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' };
        default:
            return { label: 'Not Marked', class: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-400' };
    }
};
</script>

<template>
    <Head title="Daily Supervisor Attendance Sheet" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                    Supervisor Attendance Verification
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Supervisor sign-in log with Lagos/Nigerian traffic grace period handling and shift verification.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('hr.shifts.index')"
                    class="px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs"
                >
                    Shifts / Roster
                </Link>
                <Link
                    :href="route('attendance.report')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Attendance Reports
                </Link>
            </div>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-6 gap-3">
            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Total Staff</span>
                <div class="text-xl font-black text-gray-900 dark:text-white mt-0.5">{{ stats.total_staff }}</div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Present</span>
                <div class="text-xl font-black text-emerald-600 dark:text-emerald-400 mt-0.5">{{ stats.present }}</div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-amber-100 dark:border-amber-900/40 shadow-xs">
                <span class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Late</span>
                <div class="text-xl font-black text-amber-600 dark:text-amber-400 mt-0.5">{{ stats.late }}</div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-rose-100 dark:border-rose-900/40 shadow-xs">
                <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider">Absent</span>
                <div class="text-xl font-black text-rose-600 dark:text-rose-400 mt-0.5">{{ stats.absent }}</div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">On Leave</span>
                <div class="text-xl font-black text-blue-600 dark:text-blue-400 mt-0.5">{{ stats.on_leave }}</div>
            </div>

            <div class="p-3.5 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Unmarked</span>
                <div class="text-xl font-black text-gray-500 mt-0.5">{{ stats.unmarked }}</div>
            </div>
        </div>

        <!-- Date Controls & Filters Bar -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Date Navigator -->
            <div class="flex items-center gap-2">
                <button
                    @click="offsetDate(-1)"
                    class="p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition"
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
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-sm font-semibold text-gray-900 dark:text-white"
                />
                <button
                    @click="offsetDate(1)"
                    class="p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition"
                    title="Next Day"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                </button>
                <button
                    @click="changeDate(new Date().toISOString().slice(0, 10))"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 transition"
                >
                    Today
                </button>
            </div>

            <!-- Department & Status Filters -->
            <div class="flex items-center gap-3">
                <select
                    v-model="activeDeptFilter"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-800 dark:text-gray-200"
                >
                    <option value="all">All Departments</option>
                    <option v-for="dept in departments" :key="dept" :value="dept">
                        {{ dept }}
                    </option>
                </select>

                <select
                    v-model="activeStatusFilter"
                    class="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-medium text-gray-800 dark:text-gray-200"
                >
                    <option value="all">All Attendance</option>
                    <option value="present">Present</option>
                    <option value="late">Late</option>
                    <option value="absent">Absent</option>
                    <option value="on_leave">On Leave</option>
                    <option value="unmarked">Unmarked Only</option>
                </select>
            </div>
        </div>

        <!-- Supervisor Roster Sheet -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Staff Member</th>
                            <th class="px-6 py-3.5">Department</th>
                            <th class="px-6 py-3.5">Assigned Shift</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5">Clock In</th>
                            <th class="px-6 py-3.5">Clock Out</th>
                            <th class="px-6 py-3.5">Supervisor</th>
                            <th class="px-6 py-3.5 text-right">Verification Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="filteredRoster.length === 0">
                            <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                                No staff records found for the selected filters.
                            </td>
                        </tr>
                        <tr
                            v-for="item in filteredRoster"
                            :key="item.employee.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5">
                                <Link
                                    :href="route('hr.employees.show', item.employee.id)"
                                    class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition"
                                >
                                    {{ item.employee.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">{{ item.employee.job_title }}</div>
                            </td>
                            <td class="px-6 py-3.5 text-gray-600 dark:text-gray-300 text-xs">
                                {{ item.department?.name || 'General' }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span v-if="item.shift" class="px-2 py-0.5 rounded-lg bg-purple-50 text-purple-700 dark:bg-purple-950/60 dark:text-purple-300 text-xs font-semibold">
                                    {{ item.shift.name }} ({{ item.shift.start_time.slice(0, 5) }})
                                </span>
                                <span v-else class="text-xs text-gray-400">No shift rostered</span>
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-semibold uppercase tracking-wider',
                                        getStatusBadge(item.status).class
                                    ]"
                                >
                                    {{ getStatusBadge(item.status).label }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 font-mono text-xs text-gray-700 dark:text-gray-300">
                                {{ item.record?.clock_in_at ? item.record.clock_in_at.slice(11, 16) : '—' }}
                            </td>
                            <td class="px-6 py-3.5 font-mono text-xs text-gray-700 dark:text-gray-300">
                                {{ item.record?.clock_out_at ? item.record.clock_out_at.slice(11, 16) : '—' }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ item.record?.recorded_by?.name || '—' }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <!-- Actions depending on attendance state -->
                                <div v-if="item.status === 'not_marked'" class="flex items-center justify-end gap-1.5">
                                    <button
                                        @click="quickClockIn(item)"
                                        class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white transition shadow-xs"
                                        title="Quick Clock-in (Now)"
                                    >
                                        Clock In
                                    </button>
                                    <button
                                        @click="openClockInModal(item)"
                                        class="px-2 py-1 rounded-lg text-xs text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                                        title="Custom Clock-in Time / Status"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </button>
                                    <button
                                        @click="openAbsentModal(item)"
                                        class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 transition"
                                    >
                                        Absent
                                    </button>
                                </div>

                                <div v-else-if="(item.status === 'present' || item.status === 'late') && !item.record?.clock_out_at" class="flex items-center justify-end gap-1.5">
                                    <button
                                        @click="quickClockOut(item.record.id)"
                                        class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-blue-600 hover:bg-blue-700 text-white transition shadow-xs"
                                    >
                                        Clock Out
                                    </button>
                                </div>

                                <div v-else class="text-xs text-gray-400 font-medium">
                                    Completed
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal: Custom Clock In -->
        <div v-if="clockingInEmployee" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Supervisor Clock-In</h3>
                    <button @click="clockingInEmployee = null" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <p class="text-xs text-gray-500">
                    Signing in <span class="font-bold text-gray-800 dark:text-gray-200">{{ clockingInEmployee.employee.full_name }}</span> for {{ selectedDate }}.
                </p>

                <form @submit.prevent="submitClockIn" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Time of Arrival *</label>
                        <input
                            v-model="clockInForm.time"
                            type="time"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Attendance Status *</label>
                        <select
                            v-model="clockInForm.status"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option value="present">Present (On-Time)</option>
                            <option value="late">Late (Traffic Delay)</option>
                        </select>
                        <p class="text-[11px] text-gray-400 mt-0.5">Note: System grants 15-minute grace period automatically against scheduled shift time.</p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Supervisor Notes (Optional)</label>
                        <input
                            v-model="clockInForm.notes"
                            type="text"
                            placeholder="e.g. Third Mainland Bridge gridlock"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="clockingInEmployee = null"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="clockInForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50"
                        >
                            {{ clockInForm.processing ? 'Saving...' : 'Confirm Clock-In' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Mark Absent -->
        <div v-if="markingAbsentEmployee" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Mark Staff Absent</h3>
                    <button @click="markingAbsentEmployee = null" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <p class="text-xs text-gray-500">
                    Confirming absence for <span class="font-bold text-gray-800 dark:text-gray-200">{{ markingAbsentEmployee.employee.full_name }}</span> on {{ selectedDate }}.
                </p>

                <form @submit.prevent="submitAbsent" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Absence Reason / Notes</label>
                        <textarea
                            v-model="absentForm.notes"
                            rows="3"
                            placeholder="e.g. Unreachable, no notice provided..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="markingAbsentEmployee = null"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="absentForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50"
                        >
                            {{ absentForm.processing ? 'Saving...' : 'Confirm Absence' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
