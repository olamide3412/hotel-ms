<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    employees: {
        type: Array,
        required: true,
    },
    departments: {
        type: Array,
        required: true,
    },
    hotels: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const searchQuery = ref(props.filters.search || '');
const selectedHotel = ref(props.filters.hotel_id || '');
const selectedDepartment = ref(props.filters.department_id || '');
const selectedStatus = ref(props.filters.status || '');

const applyFilters = () => {
    router.get(route('hr.employees.index'), {
        search: searchQuery.value || undefined,
        hotel_id: selectedHotel.value || undefined,
        department_id: selectedDepartment.value || undefined,
        status: selectedStatus.value || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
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
</script>

<template>
    <Head title="Staff & HR Directory" />

    <div class="space-y-6 pb-12">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </span>
                    Staff & HR Management
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage hotel staff personnel, department allocations, Nigerian banking records, and compensation.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('hr.departments.index')"
                    class="px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs"
                >
                    Departments
                </Link>
                <Link
                    :href="route('hr.employees.create')"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Onboard Employee
                </Link>
            </div>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Headcount</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-100 dark:border-emerald-900/40 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Active Staff</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ stats.active }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-blue-100 dark:border-blue-900/40 shadow-xs">
                <span class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider">On Approved Leave</span>
                <div class="text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ stats.on_leave }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Monthly Base Payroll</span>
                <div class="text-2xl font-black text-purple-600 dark:text-purple-400 mt-1">
                    {{ formatNaira(stats.total_payroll) }}
                </div>
            </div>
        </div>

        <!-- Filter Controls -->
        <div class="p-3 bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative min-w-[220px]">
                    <input
                        v-model="searchQuery"
                        @keyup.enter="applyFilters"
                        type="text"
                        placeholder="Search name, role, phone..."
                        class="w-full pl-9 pr-3 py-1.5 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <select
                    v-model="selectedHotel"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                    <option value="">All Branches</option>
                    <option v-for="hotel in hotels" :key="hotel.id" :value="hotel.id">
                        {{ hotel.name }}
                    </option>
                </select>

                <select
                    v-model="selectedDepartment"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                    <option value="">All Departments</option>
                    <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                        {{ dept.name }} ({{ dept.employees_count }})
                    </option>
                </select>

                <select
                    v-model="selectedStatus"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="on_leave">On Leave</option>
                    <option value="suspended">Suspended</option>
                    <option value="terminated">Terminated</option>
                </select>
            </div>

            <button
                @click="applyFilters"
                type="button"
                class="px-3.5 py-1.5 text-xs font-semibold rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 transition"
            >
                Filter
            </button>
        </div>

        <!-- Employee Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-5 py-3.5">Employee / Role</th>
                            <th class="px-5 py-3.5">Branch</th>
                            <th class="px-5 py-3.5">Department</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5">Contact</th>
                            <th class="px-5 py-3.5">Bank & Account</th>
                            <th class="px-5 py-3.5">Monthly Base</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-if="employees.length === 0">
                            <td colspan="8" class="px-5 py-12 text-center text-xs text-gray-400">
                                No employees found.
                            </td>
                        </tr>

                        <tr v-for="emp in employees" :key="emp.id" class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition">
                            <td class="px-5 py-4">
                                <Link :href="route('hr.employees.show', emp.id)" class="font-bold text-gray-900 dark:text-white hover:text-blue-600 transition">
                                    {{ emp.full_name }}
                                </Link>
                                <div class="text-xs text-gray-400">
                                    {{ emp.job_title }}
                                </div>
                            </td>

                            <td class="px-5 py-4">
                                <span v-if="emp.hotel" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 border border-blue-200/50">
                                    🏛️ {{ emp.hotel.name }}
                                </span>
                                <span v-else class="text-xs text-gray-400">
                                    —
                                </span>
                            </td>

                            <td class="px-5 py-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">
                                    {{ emp.department?.name }}
                                </span>
                            </td>

                            <td class="px-5 py-4">
                                <span :class="['px-2.5 py-0.5 rounded-full text-xs font-bold capitalize', getStatusBadge(emp.employment_status).class]">
                                    {{ getStatusBadge(emp.employment_status).label }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-600 dark:text-gray-300">
                                <div>{{ emp.phone }}</div>
                                <div v-if="emp.email" class="text-gray-400">{{ emp.email }}</div>
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-600 dark:text-gray-300">
                                <div class="font-semibold text-gray-900 dark:text-white">{{ emp.bank_name }}</div>
                                <div class="font-mono text-gray-400">{{ emp.bank_account_number }}</div>
                            </td>

                            <td class="px-5 py-4 text-sm font-black text-gray-900 dark:text-white">
                                {{ formatNaira(emp.base_salary) }}
                            </td>

                            <td class="px-5 py-4 text-right">
                                <Link
                                    :href="route('hr.employees.show', emp.id)"
                                    class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-950/50 dark:text-blue-300 hover:bg-blue-100 transition"
                                >
                                    View Profile &rarr;
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
