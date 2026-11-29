<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    shifts: {
        type: Array,
        required: true,
    },
    assignments: {
        type: Array,
        required: true,
    },
    employees: {
        type: Array,
        required: true,
    },
    selectedDate: {
        type: String,
        required: true,
    },
});

const showCreateShiftModal = ref(false);
const showAssignModal = ref(false);

const shiftForm = useForm({
    name: '',
    start_time: '08:00',
    end_time: '16:00',
});

const assignForm = useForm({
    employee_id: props.employees[0]?.id || '',
    shift_id: props.shifts[0]?.id || '',
    start_date: props.selectedDate,
    end_date: props.selectedDate,
    notes: '',
});

const changeDate = (date) => {
    router.get(route('hr.shifts.index'), { date }, { preserveState: true });
};

const offsetDate = (days) => {
    const d = new Date(props.selectedDate);
    d.setDate(d.getDate() + days);
    changeDate(d.toISOString().slice(0, 10));
};

const createShift = () => {
    shiftForm.post(route('hr.shifts.store'), {
        onSuccess: () => {
            showCreateShiftModal.value = false;
            shiftForm.reset();
        },
    });
};

const assignShift = () => {
    assignForm.post(route('hr.shifts.assign'), {
        onSuccess: () => {
            showAssignModal.value = false;
            assignForm.reset();
        },
    });
};
</script>

<template>
    <Head title="Shifts & Rostering - HR" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </span>
                    Shifts & Roster Management
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage rotational shift schedules (morning, afternoon, night) and daily employee rosters.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <button
                    @click="showCreateShiftModal = true"
                    class="px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs"
                >
                    + Define Shift
                </button>
                <button
                    @click="showAssignModal = true"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                    </svg>
                    Assign Roster
                </button>
            </div>
        </div>

        <!-- Shift Types Pill Ribbon -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
            <div
                v-for="shift in shifts"
                :key="shift.id"
                class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-200/80 dark:border-gray-700/80 shadow-xs flex items-center justify-between"
            >
                <div>
                    <span class="text-sm font-bold text-gray-900 dark:text-white">{{ shift.name }}</span>
                    <p class="text-xs font-mono text-purple-600 dark:text-purple-400 font-semibold mt-0.5">
                        {{ shift.start_time.slice(0, 5) }} - {{ shift.end_time.slice(0, 5) }}
                    </p>
                </div>
                <span class="p-2 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-300">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </span>
            </div>
        </div>

        <!-- Daily Roster Date Filter Bar -->
        <div class="flex items-center justify-between bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 shadow-xs">
            <div class="flex items-center gap-2">
                <button
                    @click="offsetDate(-1)"
                    class="p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 transition"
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

            <div class="text-xs text-gray-500 font-medium">
                {{ assignments.length }} Staff Assigned for {{ selectedDate }}
            </div>
        </div>

        <!-- Assignments Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Employee</th>
                            <th class="px-6 py-3.5">Department</th>
                            <th class="px-6 py-3.5">Shift Type</th>
                            <th class="px-6 py-3.5">Hours</th>
                            <th class="px-6 py-3.5">Notes</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="assignments.length === 0">
                            <td colspan="6" class="px-6 py-12 text-center text-gray-400">
                                No shift assignments scheduled for this date. Click "+ Assign Roster" to deploy staff.
                            </td>
                        </tr>
                        <tr
                            v-for="item in assignments"
                            :key="item.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5">
                                <Link
                                    :href="route('hr.employees.show', item.employee_id)"
                                    class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition"
                                >
                                    {{ item.employee?.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">{{ item.employee?.job_title }}</div>
                            </td>
                            <td class="px-6 py-3.5 text-gray-600 dark:text-gray-300">
                                {{ item.employee?.department?.name || '—' }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-300">
                                    {{ item.shift?.name }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-600 dark:text-gray-300">
                                {{ item.shift?.start_time.slice(0, 5) }} - {{ item.shift?.end_time.slice(0, 5) }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ item.notes || '—' }}
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <Link
                                    :href="route('hr.employees.show', item.employee_id)"
                                    class="text-xs font-semibold text-blue-600 hover:underline"
                                >
                                    Profile →
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal: Create Shift -->
        <div v-if="showCreateShiftModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Define Shift Timing</h3>
                    <button @click="showCreateShiftModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <form @submit.prevent="createShift" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Shift Name *</label>
                        <input
                            v-model="shiftForm.name"
                            type="text"
                            required
                            placeholder="e.g. Morning Shift, Night Shift"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Start Time *</label>
                            <input
                                v-model="shiftForm.start_time"
                                type="time"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">End Time *</label>
                            <input
                                v-model="shiftForm.end_time"
                                type="time"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showCreateShiftModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="shiftForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50"
                        >
                            {{ shiftForm.processing ? 'Saving...' : 'Save Shift' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Assign Shift to Employee -->
        <div v-if="showAssignModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Assign Staff to Shift Roster</h3>
                    <button @click="showAssignModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <form @submit.prevent="assignShift" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Select Employee *</label>
                        <select
                            v-model="assignForm.employee_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                {{ emp.full_name }} ({{ emp.department?.name }} - {{ emp.job_title }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Select Shift *</label>
                        <select
                            v-model="assignForm.shift_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option v-for="s in shifts" :key="s.id" :value="s.id">
                                {{ s.name }} ({{ s.start_time.slice(0, 5) }} - {{ s.end_time.slice(0, 5) }})
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Start Date *</label>
                            <input
                                v-model="assignForm.start_date"
                                type="date"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">End Date (Optional)</label>
                            <input
                                v-model="assignForm.end_date"
                                type="date"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Notes / Station (Optional)</label>
                        <input
                            v-model="assignForm.notes"
                            type="text"
                            placeholder="e.g. Front Desk Lead, Poolside Bar"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showAssignModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="assignForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50"
                        >
                            {{ assignForm.processing ? 'Assigning...' : 'Confirm Assignment' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
