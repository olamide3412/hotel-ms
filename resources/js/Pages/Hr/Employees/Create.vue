<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    hotels: {
        type: Array,
        default: () => [],
    },
    selectedHotelId: {
        type: Number,
        default: null,
    },
    departments: {
        type: Array,
        required: true,
    },
    banks: {
        type: Array,
        required: true,
    },
    users: {
        type: Array,
        default: () => [],
    },
});

const form = useForm({
    hotel_id: props.selectedHotelId || props.hotels[0]?.id || '',
    department_id: '',
    user_id: '',
    first_name: '',
    last_name: '',
    phone: '',
    email: '',
    nin: '',
    bank_name: props.banks[0] || 'Zenith Bank',
    bank_account_number: '',
    employment_date: new Date().toISOString().slice(0, 10),
    employment_status: 'active',
    job_title: '',
    base_salary_naira: '',
    base_salary: '',
});

const filteredDepartments = computed(() => {
    if (!form.hotel_id) return props.departments;
    const match = props.departments.filter(d => Number(d.hotel_id) === Number(form.hotel_id));
    return match.length > 0 ? match : props.departments;
});

watch(() => form.hotel_id, () => {
    if (filteredDepartments.value.length > 0) {
        if (!filteredDepartments.value.some(d => d.id === form.department_id)) {
            form.department_id = filteredDepartments.value[0].id;
        }
    } else {
        form.department_id = '';
    }
}, { immediate: true });

const parsedSalary = computed(() => {
    const val = parseFloat(form.base_salary_naira);
    return isNaN(val) || val < 0 ? 0 : val;
});

const submit = () => {
    form.base_salary = form.base_salary_naira;
    form.post(route('hr.employees.store'));
};
</script>

<template>
    <Head title="Onboard Employee - HR" />

    <div class="max-w-4xl mx-auto space-y-6 pb-16">
        <!-- Breadcrumb / Header -->
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                <Link
                    :href="route('hr.employees.index')"
                    class="p-2 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </Link>
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Onboard New Employee</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Register staff profile, Nigerian banking details, and role assignments.</p>
                </div>
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- Section 1: Personal & Identification -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-5">
                <div class="flex items-center gap-2.5 pb-3 border-b border-gray-100 dark:border-gray-700">
                    <span class="p-1.5 rounded-lg bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                    </span>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Personal Information</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">First Name *</label>
                        <input
                            v-model="form.first_name"
                            type="text"
                            required
                            placeholder="e.g. Babatunde"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.first_name" class="text-xs text-rose-500 mt-1">{{ form.errors.first_name }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Last Name *</label>
                        <input
                            v-model="form.last_name"
                            type="text"
                            required
                            placeholder="e.g. Adeyemi"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.last_name" class="text-xs text-rose-500 mt-1">{{ form.errors.last_name }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Phone Number *</label>
                        <input
                            v-model="form.phone"
                            type="tel"
                            required
                            placeholder="e.g. 0803 123 4567"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.phone" class="text-xs text-rose-500 mt-1">{{ form.errors.phone }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Email Address</label>
                        <input
                            v-model="form.email"
                            type="email"
                            placeholder="e.g. b.adeyemi@grandlagos.ng"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.email" class="text-xs text-rose-500 mt-1">{{ form.errors.email }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">National Identity Number (NIN)</label>
                        <input
                            v-model="form.nin"
                            type="text"
                            maxlength="20"
                            placeholder="11-digit NIN"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none font-mono"
                        />
                        <p class="text-[11px] text-gray-400 mt-0.5">Nigerian NIMC identity number (11 digits).</p>
                        <div v-if="form.errors.nin" class="text-xs text-rose-500 mt-1">{{ form.errors.nin }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Link System User Account (Optional)</label>
                        <select
                            v-model="form.user_id"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option value="">-- No User Account Link --</option>
                            <option v-for="user in users" :key="user.id" :value="user.id">
                                {{ user.name }} ({{ user.role }} - {{ user.email }})
                            </option>
                        </select>
                        <p class="text-[11px] text-gray-400 mt-0.5">Links this employee to an active login account in HMS.</p>
                        <div v-if="form.errors.user_id" class="text-xs text-rose-500 mt-1">{{ form.errors.user_id }}</div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Department & Role -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-5">
                <div class="flex items-center gap-2.5 pb-3 border-b border-gray-100 dark:border-gray-700">
                    <span class="p-1.5 rounded-lg bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </span>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Department & Position</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Assigned Hotel Branch *</label>
                        <select
                            v-model="form.hotel_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="hotel in hotels" :key="hotel.id" :value="hotel.id">
                                {{ hotel.name }}
                            </option>
                        </select>
                        <div v-if="form.errors.hotel_id" class="text-xs text-rose-500 mt-1">{{ form.errors.hotel_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Department *</label>
                        <select
                            v-model="form.department_id"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="dept in filteredDepartments" :key="dept.id" :value="dept.id">
                                {{ dept.name }}
                            </option>
                        </select>
                        <div v-if="form.errors.department_id" class="text-xs text-rose-500 mt-1">{{ form.errors.department_id }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Job Title / Designation *</label>
                        <input
                            v-model="form.job_title"
                            type="text"
                            required
                            placeholder="e.g. Front Desk Officer, Head Bartender"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.job_title" class="text-xs text-rose-500 mt-1">{{ form.errors.job_title }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Employment Date *</label>
                        <input
                            v-model="form.employment_date"
                            type="date"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        />
                        <div v-if="form.errors.employment_date" class="text-xs text-rose-500 mt-1">{{ form.errors.employment_date }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Initial Status *</label>
                        <select
                            v-model="form.employment_status"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option value="active">Active</option>
                            <option value="on_leave">On Leave</option>
                            <option value="suspended">Suspended</option>
                            <option value="terminated">Terminated</option>
                        </select>
                        <div v-if="form.errors.employment_status" class="text-xs text-rose-500 mt-1">{{ form.errors.employment_status }}</div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Compensation & Nigerian Banking -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700/80 p-6 shadow-xs space-y-5">
                <div class="flex items-center gap-2.5 pb-3 border-b border-gray-100 dark:border-gray-700">
                    <span class="p-1.5 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                        </svg>
                    </span>
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Compensation & Nigerian Bank Details</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    <div class="md:col-span-1">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Monthly Base Salary (₦) *</label>
                        <div class="relative">
                            <span class="absolute left-3.5 top-2.5 text-gray-400 text-sm font-semibold">₦</span>
                            <input
                                v-model="form.base_salary_naira"
                                type="number"
                                step="1000"
                                min="0"
                                required
                                placeholder="120000"
                                class="w-full pl-8 pr-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                            />
                        </div>
                        <p class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-1 font-medium">
                            Parsed: {{ formatNaira(parsedSalary) }}
                        </p>
                        <div v-if="form.errors.base_salary" class="text-xs text-rose-500 mt-1">{{ form.errors.base_salary }}</div>
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Bank Name *</label>
                        <select
                            v-model="form.bank_name"
                            required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none"
                        >
                            <option v-for="bank in banks" :key="bank" :value="bank">
                                {{ bank }}
                            </option>
                        </select>
                        <div v-if="form.errors.bank_name" class="text-xs text-rose-500 mt-1">{{ form.errors.bank_name }}</div>
                    </div>

                    <div class="md:col-span-1">
                        <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">NUBAN Account Number *</label>
                        <input
                            v-model="form.bank_account_number"
                            type="text"
                            maxlength="10"
                            required
                            placeholder="10-digit NUBAN"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none font-mono"
                        />
                        <p class="text-[11px] text-gray-400 mt-0.5">10-digit Nigerian Uniform Bank Account Number.</p>
                        <div v-if="form.errors.bank_account_number" class="text-xs text-rose-500 mt-1">{{ form.errors.bank_account_number }}</div>
                    </div>
                </div>
            </div>

            <!-- Submit Buttons -->
            <div class="flex items-center justify-end gap-3 pt-4">
                <Link
                    :href="route('hr.employees.index')"
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                >
                    Cancel
                </Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 transition shadow-xs flex items-center gap-2"
                >
                    <svg v-if="form.processing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span>{{ form.processing ? 'Registering...' : 'Save & Onboard Employee' }}</span>
                </button>
            </div>
        </form>
    </div>
</template>
