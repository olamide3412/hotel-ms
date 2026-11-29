<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    leaveRequests: {
        type: Object,
        required: true,
    },
    employees: {
        type: Array,
        required: true,
    },
    stats: {
        type: Object,
        required: true,
    },
    leaveTypes: {
        type: Array,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const showCreateModal = ref(false);
const rejectingLeave = ref(null);

const createForm = useForm({
    employee_id: props.employees[0]?.id || '',
    type: 'annual',
    start_date: new Date().toISOString().slice(0, 10),
    end_date: new Date().toISOString().slice(0, 10),
    reason: '',
});

const rejectForm = useForm({
    rejection_reason: '',
});

const filterStatus = (status) => {
    router.get(route('hr.leave.index'), {
        status: status || undefined,
    }, { preserveState: true });
};

const submitLeaveRequest = () => {
    createForm.post(route('hr.leave.store'), {
        onSuccess: () => {
            showCreateModal.value = false;
            createForm.reset();
        },
    });
};

const approveLeave = (leaveId) => {
    if (confirm('Approve this leave request? This will automatically mark scheduled shift attendance as on-leave.')) {
        router.post(route('hr.leave.approve', leaveId));
    }
};

const openRejectModal = (leave) => {
    rejectingLeave.value = leave;
    rejectForm.reset();
};

const submitReject = () => {
    if (!rejectingLeave.value) return;
    rejectForm.post(route('hr.leave.reject', rejectingLeave.value.id), {
        onSuccess: () => {
            rejectingLeave.value = null;
        },
    });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'approved':
            return { label: 'Approved', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' };
        case 'rejected':
            return { label: 'Rejected', class: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' };
        case 'pending':
        default:
            return { label: 'Pending Review', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' };
    }
};
</script>

<template>
    <Head title="Leave Approvals & Management - HR" />

    <div class="space-y-6 pb-16">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </span>
                    Leave Management & Approvals
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Process staff leave requests (annual, sick, casual, maternity), track coverage, and approve absences.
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
                    @click="showCreateModal = true"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Record Leave Request
                </button>
            </div>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Requests</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-amber-100 dark:border-amber-900/40 shadow-xs">
                <span class="text-xs font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Awaiting Approval</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ stats.pending }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Approved</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ stats.approved }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-rose-100 dark:border-rose-900/40 shadow-xs">
                <span class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider">Rejected</span>
                <div class="text-2xl font-black text-rose-600 dark:text-rose-400 mt-1">{{ stats.rejected }}</div>
            </div>
        </div>

        <!-- Status Filter Tabs -->
        <div class="flex items-center gap-2">
            <button
                @click="filterStatus('')"
                :class="[
                    'px-3.5 py-1.5 rounded-xl text-xs font-semibold transition',
                    !filters.status ? 'bg-blue-600 text-white shadow-xs' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'
                ]"
            >
                All Requests
            </button>
            <button
                @click="filterStatus('pending')"
                :class="[
                    'px-3.5 py-1.5 rounded-xl text-xs font-semibold transition',
                    filters.status === 'pending' ? 'bg-amber-600 text-white shadow-xs' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'
                ]"
            >
                Pending ({{ stats.pending }})
            </button>
            <button
                @click="filterStatus('approved')"
                :class="[
                    'px-3.5 py-1.5 rounded-xl text-xs font-semibold transition',
                    filters.status === 'approved' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'
                ]"
            >
                Approved ({{ stats.approved }})
            </button>
            <button
                @click="filterStatus('rejected')"
                :class="[
                    'px-3.5 py-1.5 rounded-xl text-xs font-semibold transition',
                    filters.status === 'rejected' ? 'bg-rose-600 text-white shadow-xs' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'
                ]"
            >
                Rejected ({{ stats.rejected }})
            </button>
        </div>

        <!-- Leave Requests Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 dark:text-gray-400 font-semibold border-b border-gray-200/60 dark:border-gray-700/60">
                        <tr>
                            <th class="px-6 py-3.5">Employee</th>
                            <th class="px-6 py-3.5">Department</th>
                            <th class="px-6 py-3.5">Type</th>
                            <th class="px-6 py-3.5">Leave Period</th>
                            <th class="px-6 py-3.5">Reason</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <tr v-if="leaveRequests.data.length === 0">
                            <td colspan="7" class="px-6 py-12 text-center text-gray-400">
                                No leave requests match your criteria.
                            </td>
                        </tr>
                        <tr
                            v-for="leave in leaveRequests.data"
                            :key="leave.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-750 transition"
                        >
                            <td class="px-6 py-3.5">
                                <Link
                                    :href="route('hr.employees.show', leave.employee_id)"
                                    class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition"
                                >
                                    {{ leave.employee?.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">{{ leave.employee?.job_title }}</div>
                            </td>
                            <td class="px-6 py-3.5 text-gray-600 dark:text-gray-300 text-xs">
                                {{ leave.employee?.department?.name || '—' }}
                            </td>
                            <td class="px-6 py-3.5 capitalize font-medium text-gray-800 dark:text-gray-200">
                                {{ leave.type }}
                            </td>
                            <td class="px-6 py-3.5 font-mono text-xs text-gray-600 dark:text-gray-300">
                                {{ leave.start_date }} <span class="text-gray-400">to</span> {{ leave.end_date }}
                            </td>
                            <td class="px-6 py-3.5 text-xs text-gray-500 max-w-xs">
                                <div class="truncate">{{ leave.reason }}</div>
                                <div v-if="leave.rejection_reason" class="text-rose-500 text-[11px] mt-0.5">
                                    Reason: {{ leave.rejection_reason }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5">
                                <span
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-semibold uppercase tracking-wider',
                                        getStatusBadge(leave.status).class
                                    ]"
                                >
                                    {{ getStatusBadge(leave.status).label }}
                                </span>
                            </td>
                            <td class="px-6 py-3.5 text-right">
                                <div v-if="leave.status === 'pending'" class="flex items-center justify-end gap-1.5">
                                    <button
                                        @click="approveLeave(leave.id)"
                                        class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white transition shadow-xs"
                                    >
                                        Approve
                                    </button>
                                    <button
                                        @click="openRejectModal(leave)"
                                        class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300 transition"
                                    >
                                        Reject
                                    </button>
                                </div>
                                <div v-else class="text-xs text-gray-400">
                                    Processed
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="leaveRequests.links && leaveRequests.links.length > 3" class="px-6 py-4 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div class="flex gap-1">
                    <Component
                        :is="link.url ? Link : 'span'"
                        v-for="(link, i) in leaveRequests.links"
                        :key="i"
                        :href="link.url"
                        v-html="link.label"
                        :class="[
                            'px-3 py-1.5 rounded-lg text-xs font-semibold transition',
                            link.active
                                ? 'bg-blue-600 text-white'
                                : link.url
                                ? 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
                                : 'text-gray-400 cursor-not-allowed'
                        ]"
                    />
                </div>
            </div>
        </div>

        <!-- Modal: Create Leave Request -->
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-lg w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Record Leave Application</h3>
                    <button @click="showCreateModal = false" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <form @submit.prevent="submitLeaveRequest" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Employee *</label>
                        <select
                            v-model="createForm.employee_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                {{ emp.full_name }} ({{ emp.department?.name }} - {{ emp.job_title }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Leave Category *</label>
                        <select
                            v-model="createForm.type"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        >
                            <option v-for="t in leaveTypes" :key="t.value" :value="t.value">
                                {{ t.label }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Start Date *</label>
                            <input
                                v-model="createForm.start_date"
                                type="date"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">End Date *</label>
                            <input
                                v-model="createForm.end_date"
                                type="date"
                                required
                                class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Reason / Notes *</label>
                        <textarea
                            v-model="createForm.reason"
                            rows="3"
                            required
                            placeholder="State reason for absence..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="createForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50"
                        >
                            {{ createForm.processing ? 'Submitting...' : 'Submit Request' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: Reject Leave Reason -->
        <div v-if="rejectingLeave" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-md w-full p-6 shadow-xl border border-gray-100 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-2 border-b border-gray-100 dark:border-gray-700">
                    <h3 class="font-bold text-gray-900 dark:text-white">Reject Leave Request</h3>
                    <button @click="rejectingLeave = null" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
                </div>

                <p class="text-xs text-gray-500">
                    Rejecting application for <span class="font-bold text-gray-800 dark:text-gray-200">{{ rejectingLeave.employee?.full_name }}</span>.
                </p>

                <form @submit.prevent="submitReject" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Reason for Rejection *</label>
                        <textarea
                            v-model="rejectForm.rejection_reason"
                            rows="3"
                            required
                            placeholder="e.g. Critical staff shortage during peak occupancy..."
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button
                            type="button"
                            @click="rejectingLeave = null"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="rejectForm.processing"
                            class="px-5 py-2 rounded-xl text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50"
                        >
                            {{ rejectForm.processing ? 'Rejecting...' : 'Confirm Rejection' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
