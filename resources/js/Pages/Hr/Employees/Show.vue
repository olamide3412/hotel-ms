<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';

defineOptions({ layout: AdminLayout });
const { hasFeature } = useHotelFeatures();

const docForm = useForm({
    title: '',
    document_type: 'contract',
    file: null,
});

const handleDocFile = (e) => {
    docForm.file = e.target.files[0] || null;
};

const submitDocument = () => {
    docForm.post(route('hr.employees.documents.store', props.employee.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            docForm.reset();
        },
    });
};

const deleteDocument = (docId) => {
    if (confirm('Delete this document?')) {
        router.delete(route('hr.employees.documents.destroy', [props.employee.id, docId]), {
            preserveScroll: true,
        });
    }
};

const props = defineProps({
    employee: {
        type: Object,
        required: true,
    },
    hotels: {
        type: Array,
        default: () => [],
    },
    departments: {
        type: Array,
        default: () => [],
    },
    banks: {
        type: Array,
        default: () => [],
    },
    users: {
        type: Array,
        default: () => [],
    },
});

const activeTab = ref('attendance'); // 'attendance' | 'shifts' | 'leaves' | 'edit'

const editForm = useForm({
    hotel_id: props.employee.hotel_id,
    department_id: props.employee.department_id,
    user_id: props.employee.user_id || '',
    first_name: props.employee.first_name,
    last_name: props.employee.last_name,
    phone: props.employee.phone,
    email: props.employee.email || '',
    nin: props.employee.nin || '',
    bank_name: props.employee.bank_name,
    bank_account_number: props.employee.bank_account_number,
    employment_date: props.employee.employment_date,
    employment_status: props.employee.employment_status,
    job_title: props.employee.job_title,
    base_salary_naira: (props.employee.base_salary || 0).toString(),
    base_salary: (props.employee.base_salary || 0).toString(),
});

const filteredDepartments = computed(() => {
    if (!editForm.hotel_id) return props.departments;
    const match = props.departments.filter(d => Number(d.hotel_id) === Number(editForm.hotel_id));
    return match.length > 0 ? match : props.departments;
});

watch(() => editForm.hotel_id, (newHotelId, oldHotelId) => {
    if (oldHotelId && newHotelId !== oldHotelId) {
        if (filteredDepartments.value.length > 0) {
            if (!filteredDepartments.value.some(d => d.id === editForm.department_id)) {
                editForm.department_id = filteredDepartments.value[0].id;
            }
        }
    }
});

const saveEdit = () => {
    const parsedNaira = parseFloat(editForm.base_salary_naira);
    editForm.base_salary = isNaN(parsedNaira) ? '0.00' : parsedNaira.toFixed(2);

    editForm.put(route('hr.employees.update', props.employee.id), {
        onSuccess: () => {
            activeTab.value = 'attendance';
        },
    });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'active':
            return { label: 'Active', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' };
        case 'on_leave':
            return { label: 'On Leave', class: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' };
        case 'suspended':
            return { label: 'Suspended', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' };
        case 'terminated':
            return { label: 'Terminated', class: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' };
        default:
            return { label: status, class: 'bg-gray-100 text-gray-800' };
    }
};

const getAttendanceBadge = (status) => {
    switch (status) {
        case 'present':
            return { label: 'Present', class: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' };
        case 'late':
            return { label: 'Late', class: 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-300' };
        case 'absent':
            return { label: 'Absent', class: 'bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' };
        case 'on_leave':
            return { label: 'On Leave', class: 'bg-blue-100 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300' };
        default:
            return { label: status, class: 'bg-gray-100 text-gray-700' };
    }
};
</script>

<template>
    <Head :title="`${employee.full_name} - Staff Profile`" />

    <div class="max-w-6xl mx-auto space-y-6 pb-16">
        <!-- Back Navigation & Action Bar -->
        <div class="flex items-center justify-between">
            <Link
                :href="route('hr.employees.index')"
                class="inline-flex items-center gap-2 text-sm font-semibold text-gray-600 dark:text-gray-300 hover:text-blue-600 transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Back to Staff Directory
            </Link>

            <button
                @click="activeTab = 'edit'"
                class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-xs flex items-center gap-2"
            >
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                </svg>
                Edit Profile
            </button>
        </div>

        <!-- Profile Hero Card -->
        <div class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200/80 dark:border-gray-700/80 p-6 sm:p-8 shadow-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                <div class="flex items-center gap-5">
                    <div class="w-20 h-20 rounded-2xl bg-gradient-to-tr from-blue-600 to-indigo-500 text-white font-black text-2xl flex items-center justify-center shadow-md">
                        {{ employee.first_name[0] }}{{ employee.last_name[0] }}
                    </div>
                    <div>
                        <div class="flex items-center gap-3">
                            <h1 class="text-2xl font-black text-gray-900 dark:text-white">{{ employee.full_name }}</h1>
                            <span
                                :class="[
                                    'px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider',
                                    getStatusBadge(employee.employment_status).class
                                ]"
                            >
                                {{ getStatusBadge(employee.employment_status).label }}
                            </span>
                            <span v-if="employee.hotel" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300 border border-blue-200/50">
                                🏛️ {{ employee.hotel.name }}
                            </span>
                        </div>
                        <p class="text-sm font-semibold text-gray-500 dark:text-gray-400 mt-1 flex items-center gap-2">
                            <span>{{ employee.job_title }}</span>
                            <span>•</span>
                            <span class="text-blue-600 dark:text-blue-400">{{ employee.department?.name || 'General' }}</span>
                        </p>
                        <p class="text-xs text-gray-400 mt-1">
                            Staff ID: <span class="font-mono text-gray-600 dark:text-gray-300 font-semibold">{{ employee.employee_code }}</span>
                            • Joined {{ employee.employment_date }}
                        </p>
                    </div>
                </div>

                <!-- Quick Bank & Salary Highlight -->
                <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/60 border border-gray-100 dark:border-gray-700 text-right min-w-[200px]">
                    <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Base Monthly Salary</span>
                    <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-0.5">
                        {{ formatNaira(employee.base_salary) }}
                    </div>
                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-1 font-mono">
                        {{ employee.bank_name }} • {{ employee.bank_account_number }}
                    </div>
                </div>
            </div>

            <!-- Detail Grid -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-6 pt-6 text-sm">
                <div>
                    <span class="text-xs font-medium text-gray-400 uppercase tracking-wider">Phone</span>
                    <p class="font-semibold text-gray-900 dark:text-white mt-1">{{ employee.phone }}</p>
                </div>
                <div>
                    <span class="text-xs font-medium text-gray-400 uppercase tracking-wider">Email</span>
                    <p class="font-semibold text-gray-900 dark:text-white mt-1 truncate">{{ employee.email || '—' }}</p>
                </div>
                <div>
                    <span class="text-xs font-medium text-gray-400 uppercase tracking-wider">NIN</span>
                    <p class="font-semibold text-gray-900 dark:text-white mt-1 font-mono">{{ employee.nin || 'Not Provided' }}</p>
                </div>
                <div>
                    <span class="text-xs font-medium text-gray-400 uppercase tracking-wider">Linked User</span>
                    <p class="font-semibold text-gray-900 dark:text-white mt-1">
                        {{ employee.user ? `${employee.user.name} (${employee.user.role})` : 'None' }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="flex items-center gap-2 border-b border-gray-200 dark:border-gray-700 pb-2">
            <button
                @click="activeTab = 'attendance'"
                :class="[
                    'px-4 py-2 text-sm font-semibold rounded-xl transition',
                    activeTab === 'attendance'
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'
                ]"
            >
                Recent Attendance ({{ employee.attendance_records?.length || 0 }})
            </button>
            <button
                @click="activeTab = 'shifts'"
                :class="[
                    'px-4 py-2 text-sm font-semibold rounded-xl transition',
                    activeTab === 'shifts'
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'
                ]"
            >
                Roster / Shift Assignments ({{ employee.shift_assignments?.length || 0 }})
            </button>
            <button
                @click="activeTab = 'leaves'"
                :class="[
                    'px-4 py-2 text-sm font-semibold rounded-xl transition',
                    activeTab === 'leaves'
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'
                ]"
            >
                Leave History ({{ employee.leave_requests?.length || 0 }})
            </button>
            <button
                @click="activeTab = 'edit'"
                :class="[
                    'px-4 py-2 text-sm font-semibold rounded-xl transition',
                    activeTab === 'edit'
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'
                ]"
            >
                Edit Details
            </button>
        </div>

        <!-- Tab 1: Attendance Records -->
        <div v-if="activeTab === 'attendance'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Supervisor Attendance Log (Last 30 Records)</h3>
                <Link
                    :href="route('attendance.index')"
                    class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                >
                    Go to Daily Attendance Sheet →
                </Link>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Date</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5">Clock In</th>
                            <th class="px-6 py-3.5">Clock Out</th>
                            <th class="px-6 py-3.5">Verified By</th>
                            <th class="px-6 py-3.5">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="!employee.attendance_records || employee.attendance_records.length === 0">
                            <td colspan="6" class="px-6 py-8 text-center text-gray-400">
                                No attendance records logged yet for this employee.
                            </td>
                        </tr>
                        <tr
                            v-for="rec in employee.attendance_records"
                            :key="rec.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 font-medium text-gray-900 dark:text-white">
                                {{ rec.date }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider',
                                        getAttendanceBadge(rec.status).class
                                    ]"
                                >
                                    {{ getAttendanceBadge(rec.status).label }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-600 dark:text-gray-300">
                                {{ rec.clock_in_at ? rec.clock_in_at.slice(11, 16) : '—' }}
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-600 dark:text-gray-300">
                                {{ rec.clock_out_at ? rec.clock_out_at.slice(11, 16) : '—' }}
                            </td>
                            <td class="px-6 py-3.5 text-gray-500">
                                {{ rec.recorded_by?.name || 'System' }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ rec.notes || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 2: Shift Assignments -->
        <div v-if="activeTab === 'shifts'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Rotational Shift Schedule</h3>
                <Link
                    :href="route('hr.shifts.index')"
                    class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                >
                    Manage Roster / Shifts →
                </Link>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Date</th>
                            <th class="px-6 py-3.5">Shift Name</th>
                            <th class="px-6 py-3.5">Hours</th>
                            <th class="px-6 py-3.5">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="!employee.shift_assignments || employee.shift_assignments.length === 0">
                            <td colspan="4" class="px-6 py-8 text-center text-gray-400">
                                No shifts currently scheduled for this employee.
                            </td>
                        </tr>
                        <tr
                            v-for="shift in employee.shift_assignments"
                            :key="shift.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 font-medium text-gray-900 dark:text-white">
                                {{ shift.date }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span class="px-2 py-0.5 rounded-lg bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 text-xs font-semibold">
                                    {{ shift.shift?.name || 'Standard' }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 font-mono text-gray-600 dark:text-gray-300">
                                {{ shift.shift?.start_time ? shift.shift.start_time.slice(0, 5) : '08:00' }} -
                                {{ shift.shift?.end_time ? shift.shift.end_time.slice(0, 5) : '17:00' }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ shift.notes || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 3: Leave History -->
        <div v-if="activeTab === 'leaves'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <h3 class="font-bold text-gray-900 dark:text-white">Leave Requests & Approvals</h3>
                <Link
                    :href="route('hr.leave.index')"
                    class="text-xs font-semibold text-blue-600 dark:text-blue-400 hover:underline"
                >
                    Leave Approvals Desk →
                </Link>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Period</th>
                            <th class="px-6 py-3.5">Type</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5">Reason</th>
                            <th class="px-6 py-3.5">Approved By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="!employee.leave_requests || employee.leave_requests.length === 0">
                            <td colspan="5" class="px-6 py-8 text-center text-gray-400">
                                No leave requests recorded for this employee.
                            </td>
                        </tr>
                        <tr
                            v-for="leave in employee.leave_requests"
                            :key="leave.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5 font-medium text-gray-900 dark:text-white">
                                {{ leave.start_date }} to {{ leave.end_date }}
                            </td>
                            <td class="px-6 py-3.5 capitalize font-medium text-gray-700 dark:text-gray-300">
                                {{ leave.type }}
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider',
                                        leave.status === 'approved'
                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                            : leave.status === 'rejected'
                                            ? 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300'
                                            : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
                                    ]"
                                >
                                    {{ leave.status }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500 max-w-xs truncate">
                                {{ leave.reason }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500">
                                {{ leave.approved_by?.name || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tab 4: Edit Details Form -->
        <div v-if="activeTab === 'edit'" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs">
            <h3 class="font-bold text-gray-900 dark:text-white pb-4 border-b border-gray-100 dark:border-gray-700 mb-6">
                Update Employee Details
            </h3>

            <form @submit.prevent="saveEdit" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Assigned Hotel Branch *</label>
                        <select
                            v-model="editForm.hotel_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="hotel in hotels" :key="hotel.id" :value="hotel.id">
                                {{ hotel.name }}
                            </option>
                        </select>
                        <div v-if="editForm.errors.hotel_id" class="text-xs text-rose-500 mt-1">{{ editForm.errors.hotel_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Department *</label>
                        <select
                            v-model="editForm.department_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="dept in filteredDepartments" :key="dept.id" :value="dept.id">
                                {{ dept.name }}
                            </option>
                        </select>
                        <div v-if="editForm.errors.department_id" class="text-xs text-rose-500 mt-1">{{ editForm.errors.department_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Link System User Account</label>
                        <select
                            v-model="editForm.user_id"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option value="">-- No User Account Link --</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">
                                {{ user.name }} ({{ user.role }} - {{ user.email }})
                            </option>
                        </select>
                        <div v-if="editForm.errors.user_id" class="text-xs text-rose-500 mt-1">{{ editForm.errors.user_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Job Title *</label>
                        <input
                            v-model="editForm.job_title"
                            type="text"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="editForm.errors.job_title" class="text-xs text-rose-500 mt-1">{{ editForm.errors.job_title }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">First Name *</label>
                        <input
                            v-model="editForm.first_name"
                            type="text"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="editForm.errors.first_name" class="text-xs text-rose-500 mt-1">{{ editForm.errors.first_name }}</div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Last Name *</label>
                        <input
                            v-model="editForm.last_name"
                            type="text"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="editForm.errors.last_name" class="text-xs text-rose-500 mt-1">{{ editForm.errors.last_name }}</div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Phone Number</label>
                        <input
                            v-model="editForm.phone"
                            type="tel"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Status</label>
                        <select
                            v-model="editForm.employment_status"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option value="active">Active</option>
                            <option value="on_leave">On Leave</option>
                            <option value="suspended">Suspended</option>
                            <option value="terminated">Terminated</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Base Monthly Salary (₦)</label>
                        <input
                            v-model="editForm.base_salary_naira"
                            type="number"
                            step="1000"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Bank Name</label>
                        <input
                            v-model="editForm.bank_name"
                            type="text"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Bank Account Number (NUBAN)</label>
                        <input
                            v-model="editForm.bank_account_number"
                            type="text"
                            maxlength="10"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm font-mono"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100 dark:border-gray-700">
                    <button
                        type="button"
                        @click="activeTab = 'attendance'"
                        class="px-4 py-2 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="editForm.processing"
                        class="px-6 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 transition shadow-xs"
                    >
                        {{ editForm.processing ? 'Saving...' : 'Update Profile' }}
                    </button>
                </div>
            </form>
        </div>

        <!-- HR Employee Documents (Feature-Gated) -->
        <div v-if="hasFeature('hr_documents')" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-6 space-y-5 shadow-xs">
            <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-3">
                <div>
                    <h3 class="text-base font-bold text-gray-900 dark:text-white">📁 Employee Documents</h3>
                    <p class="text-xs text-gray-500">Employment contracts, NIN/ID copies, and certifications.</p>
                </div>
            </div>

            <form @submit.prevent="submitDocument" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Document Title</label>
                    <input v-model="docForm.title" type="text" required placeholder="e.g. Offer Letter 2026" class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Type</label>
                    <select v-model="docForm.document_type" class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-xs">
                        <option value="contract">Employment Contract</option>
                        <option value="id_copy">ID / NIN Copy</option>
                        <option value="certification">Certification</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">File (PDF/Image/DOC)</label>
                    <input type="file" required @change="handleDocFile" class="w-full text-xs text-gray-600 dark:text-gray-300" />
                </div>
                <div>
                    <button type="submit" :disabled="docForm.processing" class="w-full py-2 px-4 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-xs transition">
                        {{ docForm.processing ? 'Uploading...' : 'Upload Document' }}
                    </button>
                </div>
            </form>

            <div v-if="employee.documents?.length" class="divide-y divide-gray-100 dark:divide-gray-700">
                <div v-for="doc in employee.documents" :key="doc.id" class="py-3 flex items-center justify-between gap-4 text-xs">
                    <div>
                        <p class="font-bold text-gray-900 dark:text-white">{{ doc.title }}</p>
                        <p class="text-gray-500">{{ doc.document_type }} · {{ doc.original_name }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <a :href="`/storage/${doc.file_path}`" target="_blank" class="text-indigo-600 hover:underline font-semibold">View</a>
                        <button type="button" @click="deleteDocument(doc.id)" class="text-rose-600 hover:underline font-semibold">Delete</button>
                    </div>
                </div>
            </div>
            <p v-else class="text-xs text-gray-400 text-center py-3">No documents uploaded yet.</p>
        </div>
    </div>
</template>
