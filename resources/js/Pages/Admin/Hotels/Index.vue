<script setup>
import { ref, watch, computed } from 'vue';
import { useForm, Head, router, usePage } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps({
    hotels: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({ search: '', status: '' }),
    },
    stats: {
        type: Object,
        default: () => ({
            total_branches: 0,
            active_branches: 0,
            total_rooms: 0,
            total_staff: 0,
        }),
    },
});

defineOptions({ layout: AdminLayout });

const page = usePage();
const toast = useToast();
const currentActiveHotelId = computed(() => page.props.activeHotel?.id);

// Search & Filtering State
const search = ref(props.filters.search || '');
const selectedStatus = ref(props.filters.status || '');

const applyFilters = () => {
    router.get(
        route('admin.hotels.index'),
        {
            search: search.value,
            status: selectedStatus.value,
        },
        { preserveState: true, replace: true }
    );
};

let searchTimeout;
watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 350);
});

// Modal State
const isModalOpen = ref(false);
const isEditMode = ref(false);
const editingHotelId = ref(null);

// Form
const form = useForm({
    name: '',
    slug: '',
    address: '',
    phone: '',
    email: '',
    tax_id: '',
    currency_code: 'NGN',
    vat_rate_percent: 7.5,
    service_charge_rate_percent: 10.0,
    consumption_tax_rate_percent: 5.0,
    invoice_prefix: '',
    reservation_prefix: '',
    timezone: 'Africa/Lagos',
    is_active: true,
});

// Auto-generate slug and prefixes on name typing when creating
watch(() => form.name, (newName) => {
    if (!isEditMode.value && newName) {
        form.slug = newName
            .toLowerCase()
            .replace(/[^a-z0-9\s-]/g, '')
            .trim()
            .replace(/\s+/g, '-');

        const clean = newName.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 3);
        const prefix = clean || 'HTL';
        form.invoice_prefix = `${prefix}-INV-`;
        form.reservation_prefix = `${prefix}-RES-`;
    }
});

const openCreateModal = () => {
    isEditMode.value = false;
    editingHotelId.value = null;
    form.reset();
    form.currency_code = 'NGN';
    form.vat_rate_percent = 7.5;
    form.service_charge_rate_percent = 10.0;
    form.consumption_tax_rate_percent = 5.0;
    form.timezone = 'Africa/Lagos';
    form.is_active = true;
    form.clearErrors();
    isModalOpen.value = true;
};

const openEditModal = (hotel) => {
    isEditMode.value = true;
    editingHotelId.value = hotel.id;
    form.name = hotel.name;
    form.slug = hotel.slug;
    form.address = hotel.address || '';
    form.phone = hotel.phone || '';
    form.email = hotel.email || '';
    form.tax_id = hotel.tax_id || '';
    form.currency_code = hotel.currency_code || 'NGN';
    form.vat_rate_percent = Number((hotel.vat_rate_bps / 100).toFixed(2));
    form.service_charge_rate_percent = Number((hotel.service_charge_rate_bps / 100).toFixed(2));
    form.consumption_tax_rate_percent = Number((hotel.consumption_tax_rate_bps / 100).toFixed(2));
    form.invoice_prefix = hotel.invoice_prefix || '';
    form.reservation_prefix = hotel.reservation_prefix || '';
    form.timezone = hotel.timezone || 'Africa/Lagos';
    form.is_active = Boolean(hotel.is_active);
    form.clearErrors();
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    form.reset();
    form.clearErrors();
};

const submitForm = () => {
    if (isEditMode.value) {
        form.put(route('admin.hotels.update', editingHotelId.value), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    } else {
        form.post(route('admin.hotels.store'), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
            },
        });
    }
};

const toggleStatus = (hotel) => {
    router.patch(route('admin.hotels.toggle-status', hotel.id), {}, {
        preserveScroll: true,
    });
};

const switchToHotel = (hotelId) => {
    router.post(route('hotel.switch'), { hotel_id: hotelId }, {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Branches & Properties Management" />

    <div class="space-y-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-2">
                    <span>🏨</span>
                    <span>Hotel Branches & Properties</span>
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage multi-tenant properties, local state tax rules, contact details, and branch scoping across your hotel group.
                </p>
            </div>
            <div>
                <button
                    @click="openCreateModal"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow-sm hover:shadow transition transform active:scale-95"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Add New Branch</span>
                </button>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- Total Properties -->
            <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700 shadow-xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 flex items-center justify-center font-black">
                    🏛️
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Total Branches</div>
                    <div class="text-xl font-black text-gray-900 dark:text-white">{{ stats.total_branches }}</div>
                </div>
            </div>

            <!-- Active Branches -->
            <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700 shadow-xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center font-black">
                    ✓
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Active Properties</div>
                    <div class="text-xl font-black text-emerald-600 dark:text-emerald-400">{{ stats.active_branches }}</div>
                </div>
            </div>

            <!-- Total Rooms -->
            <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700 shadow-xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 flex items-center justify-center font-black">
                    🛏️
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Total Rooms</div>
                    <div class="text-xl font-black text-gray-900 dark:text-white">{{ stats.total_rooms }}</div>
                </div>
            </div>

            <!-- Total Staff -->
            <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700 shadow-xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-black">
                    👥
                </div>
                <div>
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Total System Users</div>
                    <div class="text-xl font-black text-gray-900 dark:text-white">{{ stats.total_staff }}</div>
                </div>
            </div>
        </div>

        <!-- Filter & Search Bar -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200/80 dark:border-gray-700 shadow-xs flex flex-col sm:flex-row gap-3 items-center justify-between">
            <div class="relative w-full sm:w-80">
                <input
                    v-model="search"
                    type="text"
                    placeholder="Search by branch name, address, TIN..."
                    class="w-full pl-9 pr-4 py-2 text-xs bg-gray-50 dark:bg-gray-700/50 border border-gray-200 dark:border-gray-600 rounded-xl text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none transition"
                />
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div>

            <div class="flex items-center gap-3 w-full sm:w-auto">
                <select
                    v-model="selectedStatus"
                    @change="applyFilters"
                    class="w-full sm:w-44 px-3 py-2 text-xs bg-gray-50 dark:bg-gray-700/50 border border-gray-200 dark:border-gray-600 rounded-xl text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none transition"
                >
                    <option value="">All Statuses</option>
                    <option value="active">Active Only</option>
                    <option value="inactive">Disabled Only</option>
                </select>
            </div>
        </div>

        <!-- Branches Card Grid -->
        <div v-if="hotels.data && hotels.data.length" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <div
                v-for="h in hotels.data"
                :key="h.id"
                class="bg-white dark:bg-gray-800 rounded-3xl border shadow-xs hover:shadow-md transition flex flex-col justify-between overflow-hidden"
                :class="h.id === currentActiveHotelId
                    ? 'border-primary ring-1 ring-primary/30'
                    : 'border-gray-200/80 dark:border-gray-700'"
            >
                <div class="p-5 space-y-4">
                    <!-- Top Row: Logo/Icon, Name & Status Pill -->
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-11 h-11 rounded-2xl bg-primary/10 text-primary flex items-center justify-center font-bold text-lg overflow-hidden shrink-0">
                                <img v-if="h.logo_path" :src="`/storage/${h.logo_path}`" :alt="h.name" class="w-full h-full object-cover" />
                                <span v-else>🏨</span>
                            </div>
                            <div class="min-w-0">
                                <div class="font-black text-sm text-gray-900 dark:text-white truncate">
                                    {{ h.name }}
                                </div>
                                <div class="text-[11px] text-gray-400 font-mono truncate mt-0.5">
                                    /{{ h.slug }}<span v-if="h.tax_id" class="font-sans"> · TIN: {{ h.tax_id }}</span>
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="toggleStatus(h)"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold transition shrink-0 cursor-pointer"
                            :class="h.is_active
                                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 hover:bg-emerald-100'
                                : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400 hover:bg-gray-200'"
                            :title="h.is_active ? 'Click to disable branch' : 'Click to enable branch'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="h.is_active ? 'bg-emerald-500' : 'bg-gray-400'"></span>
                            <span>{{ h.is_active ? 'Active' : 'Disabled' }}</span>
                        </button>
                    </div>

                    <div v-if="h.id === currentActiveHotelId" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-primary/10 text-primary uppercase tracking-wider">
                        <i class="fa-solid fa-circle-check text-[10px]"></i>
                        <span>Active Session Branch</span>
                    </div>

                    <!-- Address & Contact -->
                    <div class="space-y-1.5 text-xs text-gray-600 dark:text-gray-300">
                        <div class="flex items-start gap-2">
                            <i class="fa-solid fa-location-dot text-gray-400 mt-0.5 shrink-0"></i>
                            <span class="line-clamp-2" :title="h.address">{{ h.address || 'No address specified' }}</span>
                        </div>
                        <div v-if="h.phone || h.email" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-gray-500 dark:text-gray-400">
                            <span v-if="h.phone"><i class="fa-solid fa-phone mr-1"></i>{{ h.phone }}</span>
                            <span v-if="h.email" class="truncate"><i class="fa-solid fa-envelope mr-1"></i>{{ h.email }}</span>
                        </div>
                    </div>

                    <!-- Inventory & Staff Summary -->
                    <div class="grid grid-cols-2 gap-2.5 p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/70 text-xs">
                        <div>
                            <div class="text-[10px] font-bold uppercase text-gray-400">Rooms</div>
                            <div class="font-black text-gray-900 dark:text-white">
                                {{ h.rooms_count ?? 0 }} <span class="text-[10px] font-semibold text-gray-400">({{ h.room_types_count ?? 0 }} Types)</span>
                            </div>
                        </div>
                        <div>
                            <div class="text-[10px] font-bold uppercase text-gray-400">Staff Users</div>
                            <div class="font-black text-gray-900 dark:text-white">
                                {{ h.users_count ?? 0 }} Assigned
                            </div>
                        </div>
                    </div>

                    <!-- Statutory Tax Configuration -->
                    <div class="space-y-1.5">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Tax &amp; Billing Rates</div>
                        <div class="flex flex-wrap gap-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200/50">
                                VAT: {{ (h.vat_rate_bps / 100).toFixed(1) }}%
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-purple-50 dark:bg-purple-950/40 text-purple-700 dark:text-purple-300 border border-purple-200/50">
                                Service: {{ (h.service_charge_rate_bps / 100).toFixed(1) }}%
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/50">
                                Cons: {{ (h.consumption_tax_rate_bps / 100).toFixed(1) }}%
                            </span>
                        </div>
                        <div class="text-[10px] text-gray-400 font-mono">
                            Prefix: {{ h.invoice_prefix || 'INV-' }} / {{ h.reservation_prefix || 'RES-' }}
                        </div>
                    </div>
                </div>

                <!-- Card Footer Actions -->
                <div class="px-5 py-3.5 bg-gray-50/70 dark:bg-gray-900/40 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between gap-2">
                    <button
                        v-if="h.id !== currentActiveHotelId && h.is_active"
                        type="button"
                        @click="switchToHotel(h.id)"
                        class="px-3.5 py-2 text-xs font-bold bg-primary/10 hover:bg-primary/20 text-primary rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer"
                        title="Switch active session to this branch"
                    >
                        <span>Switch Branch</span>
                        <span>&rarr;</span>
                    </button>
                    <span v-else class="text-[11px] font-semibold text-gray-400">
                        {{ h.id === currentActiveHotelId ? 'Currently viewing' : 'Branch disabled' }}
                    </span>

                    <button
                        type="button"
                        @click="openEditModal(h)"
                        class="px-3.5 py-2 text-xs font-bold bg-white dark:bg-gray-800 hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200 border border-gray-200 dark:border-gray-600 rounded-xl transition inline-flex items-center gap-1.5 cursor-pointer"
                        title="Edit Branch Information & Taxes"
                    >
                        <i class="fa-solid fa-pen-to-square text-[11px]"></i>
                        <span>Edit Branch</span>
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="bg-white dark:bg-gray-800 rounded-3xl border border-gray-200/80 dark:border-gray-700 py-12 text-center text-gray-500 dark:text-gray-400 text-xs">
            No hotel branches found matching your search criteria.
        </div>

        <!-- Pagination -->
        <div v-if="hotels.links && hotels.links.length > 3" class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200/80 dark:border-gray-700 px-4 py-3 flex items-center justify-between text-xs">
            <div class="text-gray-500">
                Showing {{ hotels.from || 0 }} to {{ hotels.to || 0 }} of {{ hotels.total || 0 }} branches
            </div>
            <div class="flex gap-1">
                <button
                    v-for="(link, i) in hotels.links"
                    :key="i"
                    @click="link.url && router.get(link.url, {}, { preserveState: true })"
                        v-html="link.label"
                        :disabled="!link.url"
                        class="px-2.5 py-1 rounded-lg text-xs font-semibold transition"
                        :class="[
                            link.active ? 'bg-primary text-white font-bold' : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700',
                            !link.url ? 'opacity-40 cursor-not-allowed' : ''
                        ]"
                    ></button>
                </div>
            </div>

        <!-- Add / Edit Branch Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto border border-gray-200 dark:border-gray-700 shadow-2xl">
                <div class="p-6">
                    <div class="flex items-center justify-between pb-4 border-b border-gray-100 dark:border-gray-700">
                        <div>
                            <h2 class="text-lg font-black text-gray-900 dark:text-white">
                                {{ isEditMode ? 'Edit Hotel Branch' : 'Register New Hotel Branch' }}
                            </h2>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                Set up multi-tenant branch details, state taxes, and invoice prefixes.
                            </p>
                        </div>
                        <button @click="closeModal" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700">
                            ✕
                        </button>
                    </div>

                    <form @submit.prevent="submitForm" class="mt-4 space-y-4 text-xs">
                        
                        <!-- Row 1: Name & Slug -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">
                                    Branch Name <span class="text-red-500">*</span>
                                </label>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    placeholder="e.g. Abuja Luxury Suites & Towers"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                    required
                                />
                                <div v-if="form.errors.name" class="text-red-500 text-[11px] mt-1">{{ form.errors.name }}</div>
                            </div>

                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">
                                    URL Slug
                                </label>
                                <input
                                    v-model="form.slug"
                                    type="text"
                                    placeholder="e.g. abuja-luxury-suites"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none font-mono"
                                />
                                <div v-if="form.errors.slug" class="text-red-500 text-[11px] mt-1">{{ form.errors.slug }}</div>
                            </div>
                        </div>

                        <!-- Row 2: Address -->
                        <div>
                            <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">
                                Physical Address & State
                            </label>
                            <input
                                v-model="form.address"
                                type="text"
                                placeholder="Plot 202, Diplomatic Zone, Central Business District, Abuja, Nigeria"
                                class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                            />
                            <div v-if="form.errors.address" class="text-red-500 text-[11px] mt-1">{{ form.errors.address }}</div>
                        </div>

                        <!-- Row 3: Phone, Email & TIN -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Phone Number</label>
                                <input
                                    v-model="form.phone"
                                    type="text"
                                    placeholder="+234 9 461 2000"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                />
                            </div>

                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">Email Address</label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    placeholder="reservations.abj@hotel.ng"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                />
                            </div>

                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">FIRS Tax ID (TIN)</label>
                                <input
                                    v-model="form.tax_id"
                                    type="text"
                                    placeholder="TIN-20492837-0002"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none font-mono"
                                />
                            </div>
                        </div>

                        <!-- Nigerian Tax Matrix Box -->
                        <div class="p-3.5 rounded-xl bg-gray-50 dark:bg-gray-700/30 border border-gray-200 dark:border-gray-700 space-y-3">
                            <div class="font-black text-gray-900 dark:text-white flex items-center justify-between">
                                <span>Nigerian Statutory Tax Matrix</span>
                                <span class="text-[10px] font-normal text-gray-400">Basis Points Engine</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <label class="block font-bold text-gray-600 dark:text-gray-300 mb-1">
                                        Federal VAT (%)
                                    </label>
                                    <input
                                        v-model.number="form.vat_rate_percent"
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        max="100"
                                        class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                    />
                                    <span class="text-[10px] text-gray-400">Default: 7.5%</span>
                                </div>

                                <div>
                                    <label class="block font-bold text-gray-600 dark:text-gray-300 mb-1">
                                        Service Charge (%)
                                    </label>
                                    <input
                                        v-model.number="form.service_charge_rate_percent"
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        max="100"
                                        class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                    />
                                    <span class="text-[10px] text-gray-400">Default: 10.0%</span>
                                </div>

                                <div>
                                    <label class="block font-bold text-gray-600 dark:text-gray-300 mb-1">
                                        State Consumption Tax (%)
                                    </label>
                                    <input
                                        v-model.number="form.consumption_tax_rate_percent"
                                        type="number"
                                        step="0.1"
                                        min="0"
                                        max="100"
                                        class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none"
                                    />
                                    <span class="text-[10px] text-gray-400">5% in Lagos, 0% in Abuja</span>
                                </div>
                            </div>
                        </div>

                        <!-- Row 4: Prefixes & Active Toggle -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">
                                    Invoice Prefix
                                </label>
                                <input
                                    v-model="form.invoice_prefix"
                                    type="text"
                                    placeholder="ABJ-INV-"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none font-mono"
                                />
                            </div>

                            <div>
                                <label class="block font-bold text-gray-700 dark:text-gray-300 mb-1">
                                    Reservation Prefix
                                </label>
                                <input
                                    v-model="form.reservation_prefix"
                                    type="text"
                                    placeholder="ABJ-RES-"
                                    class="w-full px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-600 bg-gray-50 dark:bg-gray-700 text-gray-900 dark:text-white focus:ring-2 focus:ring-primary outline-none font-mono"
                                />
                            </div>
                        </div>

                        <!-- Active Branch Checkbox -->
                        <div class="flex items-center gap-2 pt-2">
                            <input
                                v-model="form.is_active"
                                id="is_active_checkbox"
                                type="checkbox"
                                class="w-4 h-4 text-primary rounded border-gray-300 dark:border-gray-600 focus:ring-primary"
                            />
                            <label for="is_active_checkbox" class="font-bold text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                                Branch is active and operational for booking & billing
                            </label>
                        </div>

                        <!-- Footer Actions -->
                        <div class="pt-4 border-t border-gray-100 dark:border-gray-700 flex justify-end gap-3">
                            <button
                                type="button"
                                @click="closeModal"
                                class="px-4 py-2 text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-xl transition"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="px-5 py-2 text-xs font-bold bg-primary hover:bg-primary-dark text-white rounded-xl shadow-xs transition flex items-center gap-2"
                                :class="{'opacity-75 cursor-not-allowed': form.processing}"
                            >
                                <span v-if="form.processing">Saving...</span>
                                <span v-else>{{ isEditMode ? 'Update Branch' : 'Create Branch' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</template>
