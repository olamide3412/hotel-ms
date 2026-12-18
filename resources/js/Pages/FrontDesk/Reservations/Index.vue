<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatNaira } from '@/Utils/naira';
import { formatDate } from '@/Utils/date';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    reservations: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({ search: '', status: '', date: '' }),
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, checked_in: 0, confirmed: 0, today_arrivals: 0, today_departures: 0 }),
    },
    statuses: {
        type: Array,
        default: () => [],
    },
});

const toast = useToast();

const search = ref(props.filters.search || '');
const selectedStatus = ref(props.filters.status || '');
const selectedDate = ref(props.filters.date || '');
const checkoutFilter = ref(props.filters.checkout_filter || '');

// Persistent view mode ('table' | 'cards' | 'board') stored in localStorage
const VIEW_STORAGE_KEY = 'hotelms_reservations_view_mode';
const VALID_VIEWS = ['table', 'cards', 'board'];
const loadSavedViewMode = () => {
    try {
        const saved = window.localStorage.getItem(VIEW_STORAGE_KEY);
        if (saved && VALID_VIEWS.includes(saved)) {
            return saved;
        }
    } catch {
        // Ignore storage errors in private browsing
    }
    return 'table';
};

const viewMode = ref(loadSavedViewMode());

const setViewMode = (mode) => {
    if (!VALID_VIEWS.includes(mode)) return;
    viewMode.value = mode;
    try {
        window.localStorage.setItem(VIEW_STORAGE_KEY, mode);
    } catch {
        // Ignore storage errors
    }
};

// Grouped columns for Status Board (Kanban) view
const boardColumns = computed(() => {
    const items = props.reservations?.data || [];
    return [
        {
            key: 'upcoming',
            label: 'Upcoming & Arrivals',
            accent: 'border-t-blue-500',
            badge: 'bg-blue-500/15 text-blue-600 dark:text-blue-400',
            items: items.filter((r) => ['confirmed', 'tentative'].includes(r.status)),
        },
        {
            key: 'checked_in',
            label: 'In-House (Checked In)',
            accent: 'border-t-emerald-500',
            badge: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
            items: items.filter((r) => r.status === 'checked_in'),
        },
        {
            key: 'checked_out',
            label: 'Checked Out',
            accent: 'border-t-gray-400',
            badge: 'bg-gray-500/15 text-gray-600 dark:text-gray-300',
            items: items.filter((r) => r.status === 'checked_out'),
        },
        {
            key: 'cancelled',
            label: 'Cancelled / No-Show',
            accent: 'border-t-rose-500',
            badge: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
            items: items.filter((r) => ['cancelled', 'no_show'].includes(r.status)),
        },
    ];
});

const applyFilters = () => {
    router.get(
        route('frontdesk.reservations.index'),
        {
            search: search.value,
            status: selectedStatus.value,
            date: selectedDate.value,
            checkout_filter: checkoutFilter.value,
        },
        { preserveState: true, replace: true }
    );
};

const setCheckoutFilter = (val) => {
    checkoutFilter.value = val;
    applyFilters();
};

let searchTimeout;
watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(applyFilters, 400);
});

// Helper: check if reservation's arrival date is still in the future
const isFutureArrival = (res) => {
    const arr = String(res?.arrival_date || '').slice(0, 10);
    if (!arr) return false;
    const now = new Date();
    const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    return arr > today;
};

// Quick Check-In
const quickCheckIn = (reservation) => {
    if (isFutureArrival(reservation)) {
        toast.warning(`Check-in is only available on or after ${formatDate(reservation.arrival_date)}.`);
        return;
    }
    if (!reservation.room_id) {
        router.visit(route('frontdesk.reservations.show', reservation.id));
        return;
    }

    if (confirm(`Check in ${reservation.guest?.full_name} into Room ${reservation.room?.room_number}?`)) {
        router.post(route('frontdesk.reservations.checkin', reservation.id), {}, {
            preserveScroll: true,
        });
    }
};

const isOverdueDeparture = (reservation) => {
    const dep = String(reservation?.departure_date || '').slice(0, 10);
    return Boolean(reservation?.status === 'checked_in' && dep && dep < todayLocalDate());
};

// Quick Check-Out
const quickCheckOut = (reservation) => {
    if (isOverdueDeparture(reservation)) {
        toast.warning(`Checkout was due on ${formatDate(reservation.departure_date)}. Open the reservation to Extend Stay & settle, or use Manager Override.`);
        router.visit(route('frontdesk.reservations.show', reservation.id));
        return;
    }

    if (confirm(`Check out ${reservation.guest?.full_name} from Room ${reservation.room?.room_number}?`)) {
        router.post(route('frontdesk.reservations.checkout', reservation.id), {}, {
            preserveScroll: true,
        });
    }
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'checked_in':
            return 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20';
        case 'confirmed':
            return 'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/20';
        case 'tentative':
            return 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20';
        case 'checked_out':
            return 'bg-gray-500/10 text-gray-600 dark:text-gray-400 border-gray-500/20';
        case 'cancelled':
            return 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20';
        default:
            return 'bg-gray-100 text-gray-600 border-gray-200';
    }
};
</script>

<template>
    <Head title="Reservations & Bookings - Front Desk" />

    <div class="space-y-6">
        
        <!-- Header Banner -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                    📅 Reservations Desk
                </span>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-2 tracking-tight">
                    Guest Reservations & Stays
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage walk-in bookings, advance bookings, check-in flows, and folio links.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <Link 
                    :href="route('frontdesk.reservations.create')"
                    class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>New Reservation</span>
                </Link>

                <Link 
                    :href="route('frontdesk.rooms.index')"
                    class="px-4 py-3 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600 font-bold text-xs sm:text-sm rounded-2xl transition"
                >
                    Room Board
                </Link>
            </div>
        </div>

        <!-- KPI Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-gray-400 block">Total Stays</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">All-time bookings</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-500 block">Checked In</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ stats.checked_in }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">In-house guests</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-blue-500 block">Confirmed</span>
                <div class="text-2xl font-black text-blue-600 dark:text-blue-400 mt-1">{{ stats.confirmed }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Upcoming arrivals</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-500 block">Arrivals Today</span>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">{{ stats.today_arrivals }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Expected today</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500 block">Departures Today</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ stats.today_departures }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Checkouts today</span>
            </div>
        </div>

        <!-- Quick Checkout Queue Tabs (Due Out Today & Overdue) -->
        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                @click="setCheckoutFilter('')"
                :class="!checkoutFilter
                    ? 'bg-primary text-white border-primary shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-700 hover:border-primary/50'"
                class="px-3.5 py-2 rounded-xl border text-xs font-bold transition cursor-pointer"
            >
                All Reservations
            </button>
            <button
                type="button"
                @click="setCheckoutFilter('due_or_overdue')"
                :class="checkoutFilter === 'due_or_overdue'
                    ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800/60 hover:border-amber-500'"
                class="px-3.5 py-2 rounded-xl border text-xs font-bold transition flex items-center gap-1.5 cursor-pointer"
            >
                <i class="fa-solid fa-door-open text-[11px]"></i>
                <span>All Due Out &amp; Overdue</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-black/10 dark:bg-white/10">
                    {{ stats.due_or_overdue || 0 }}
                </span>
            </button>
            <button
                type="button"
                @click="setCheckoutFilter('due_today')"
                :class="checkoutFilter === 'due_today'
                    ? 'bg-amber-500 text-white border-amber-500 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-700 hover:border-amber-400'"
                class="px-3.5 py-2 rounded-xl border text-xs font-bold transition flex items-center gap-1.5 cursor-pointer"
            >
                <span>Due Out Today (12PM)</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-amber-500/15 text-amber-700 dark:text-amber-300">
                    {{ stats.due_today || 0 }}
                </span>
            </button>
            <button
                type="button"
                @click="setCheckoutFilter('overdue')"
                :class="checkoutFilter === 'overdue'
                    ? 'bg-rose-600 text-white border-rose-600 shadow-xs'
                    : 'bg-white dark:bg-gray-800 text-rose-600 dark:text-rose-300 border-rose-200 dark:border-rose-800/60 hover:border-rose-500'"
                class="px-3.5 py-2 rounded-xl border text-xs font-bold transition flex items-center gap-1.5 cursor-pointer"
            >
                <i class="fa-solid fa-clock text-[11px]"></i>
                <span>Overdue Checkouts</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-rose-500/15 text-rose-600 dark:text-rose-300">
                    {{ stats.overdue_checkouts || 0 }}
                </span>
            </button>
        </div>

        <!-- Filter Controls -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
            
            <!-- Search -->
            <div class="relative w-full sm:w-80">
                <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input 
                    v-model="search"
                    type="text" 
                    placeholder="Search by reservation #, guest name, phone..." 
                    class="w-full pl-10 pr-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-semibold text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                />
            </div>

            <!-- Filters + View Switcher -->
            <div class="flex flex-wrap items-center gap-3 w-full sm:w-auto justify-between sm:justify-end">
                <div class="flex flex-wrap items-center gap-2.5">
                    <select 
                        v-model="selectedStatus" 
                        @change="applyFilters"
                        class="px-3 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                    >
                        <option value="">All Statuses</option>
                        <option v-for="s in statuses" :key="s" :value="s">{{ s.toUpperCase() }}</option>
                    </select>

                    <input 
                        v-model="selectedDate"
                        @change="applyFilters"
                        type="date"
                        class="px-3 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                    />
                </div>

                <!-- Segmented View Switcher (Persisted in Browser) -->
                <div
                    class="inline-flex items-center p-1 rounded-xl bg-gray-100 dark:bg-gray-900/70 border border-gray-200 dark:border-gray-700"
                    role="group"
                    aria-label="Switch reservation view"
                >
                    <button
                        type="button"
                        @click="setViewMode('table')"
                        :class="viewMode === 'table'
                            ? 'bg-white dark:bg-gray-800 text-primary dark:text-white shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer"
                        title="Table List View"
                    >
                        <i class="fa-solid fa-table-list text-[11px]"></i>
                        <span>Table</span>
                    </button>
                    <button
                        type="button"
                        @click="setViewMode('cards')"
                        :class="viewMode === 'cards'
                            ? 'bg-white dark:bg-gray-800 text-primary dark:text-white shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer"
                        title="Card Grid View"
                    >
                        <i class="fa-solid fa-grip text-[11px]"></i>
                        <span>Cards</span>
                    </button>
                    <button
                        type="button"
                        @click="setViewMode('board')"
                        :class="viewMode === 'board'
                            ? 'bg-white dark:bg-gray-800 text-primary dark:text-white shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition inline-flex items-center gap-1.5 cursor-pointer"
                        title="Status Board View"
                    >
                        <i class="fa-solid fa-table-columns text-[11px]"></i>
                        <span>Board</span>
                    </button>
                </div>
            </div>

        </div>

        <!-- VIEW 1: Reservations Table List -->
        <div v-if="viewMode === 'table'" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-gray-700/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-black uppercase tracking-wider text-gray-400">
                            <th class="py-4 px-6">Reservation / Ref</th>
                            <th class="py-4 px-6">Guest</th>
                            <th class="py-4 px-6">Room / Type</th>
                            <th class="py-4 px-6">Stay Dates</th>
                            <th class="py-4 px-6">Rate / Total</th>
                            <th class="py-4 px-6">Status</th>
                            <th class="py-4 px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-xs">
                        <tr 
                            v-for="res in reservations.data" 
                            :key="res.id"
                            class="hover:bg-gray-50/80 dark:hover:bg-gray-700/30 transition duration-150"
                        >
                            <!-- Reservation Number & Source -->
                            <td class="py-4 px-6 font-bold text-gray-900 dark:text-white">
                                <Link :href="route('frontdesk.reservations.show', res.id)" class="text-primary dark:text-secondary-200 hover:underline">
                                    {{ res.reservation_number }}
                                </Link>
                                <span class="block text-[10px] text-gray-400 uppercase tracking-widest mt-0.5">
                                    {{ res.source }}
                                </span>
                            </td>

                            <!-- Guest Details -->
                            <td class="py-4 px-6">
                                <div class="font-extrabold text-gray-900 dark:text-white">
                                    {{ res.guest?.full_name }}
                                </div>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                    📞 {{ res.guest?.phone }}
                                </div>
                            </td>

                            <!-- Room & Room Type -->
                            <td class="py-4 px-6">
                                <span v-if="res.room" class="font-black text-gray-900 dark:text-white text-sm">
                                    Room #{{ res.room.room_number }}
                                </span>
                                <span v-else class="text-amber-500 font-bold italic text-xs">
                                    Unassigned
                                </span>
                                <span class="block text-[11px] text-gray-400 mt-0.5">
                                    {{ res.room_type?.name }}
                                </span>
                            </td>

                            <!-- Dates -->
                            <td class="py-4 px-6">
                                <div class="font-semibold text-gray-800 dark:text-gray-200 whitespace-nowrap">
                                    {{ formatDate(res.arrival_date) }} → {{ formatDate(res.departure_date) }}
                                </div>
                                <span class="text-[10px] text-gray-400 uppercase tracking-wider block mt-0.5">
                                    {{ res.adults }} Adult(s)
                                </span>
                            </td>

                            <!-- Rate / Total -->
                            <td class="py-4 px-6">
                                <div class="font-bold text-gray-900 dark:text-white">
                                    {{ formatNaira(res.rate_applied) }}
                                </div>
                                <div class="text-[10px] text-gray-400">
                                    per night
                                </div>
                            </td>

                            <!-- Status Badge -->
                            <td class="py-4 px-6">
                                <span 
                                    class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider border"
                                    :class="getStatusBadge(res.status)"
                                >
                                    {{ res.status }}
                                </span>
                                <div v-if="res.is_overdue_checkout" class="mt-1">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-black uppercase tracking-wider">
                                        <i class="fa-solid fa-clock text-[8px]"></i> Overdue Checkout
                                    </span>
                                </div>
                                <div v-else-if="res.is_due_out_today" class="mt-1">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-400/50 text-[9px] font-black uppercase tracking-wider">
                                        Due Out 12PM
                                    </span>
                                </div>
                                <div
                                    v-if="res.status === 'tentative' && res.hold_expires_at"
                                    class="mt-1 text-[10px] font-bold"
                                    :class="new Date(res.hold_expires_at) > new Date() ? 'text-amber-600 dark:text-amber-400' : 'text-rose-500'"
                                >
                                    {{ new Date(res.hold_expires_at) > new Date()
                                        ? `Online Hold · exp ${new Date(res.hold_expires_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
                                        : 'Online Hold Expired' }}
                                </div>
                            </td>

                            <!-- Action Buttons -->
                            <td class="py-4 px-6 text-right space-x-2 whitespace-nowrap">
                                
                                <!-- Check In Button -->
                                <button
                                    v-if="(res.status === 'confirmed' || res.status === 'tentative') && !isFutureArrival(res)"
                                    @click="quickCheckIn(res)"
                                    class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs shadow-xs transition cursor-pointer"
                                >
                                    Check In
                                </button>

                                <!-- Check Out Button -->
                                <button
                                    v-if="res.status === 'checked_in'"
                                    @click="quickCheckOut(res)"
                                    class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-bold text-xs shadow-xs transition"
                                >
                                    Check Out
                                </button>

                                <!-- View Details Link -->
                                <Link
                                    :href="route('frontdesk.reservations.show', res.id)"
                                    class="px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-lg font-bold text-xs transition inline-block"
                                >
                                    View
                                </Link>

                            </td>
                        </tr>

                        <tr v-if="!reservations.data || !reservations.data.length">
                            <td colspan="7" class="py-12 text-center text-gray-400">
                                No reservations found matching the current criteria.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Bar (Table View) -->
            <div v-if="reservations.links && reservations.links.length > 3" class="p-4 border-t border-gray-100 dark:border-gray-700 flex justify-center">
                <Pagination :links="reservations.links" />
            </div>
        </div>

        <!-- VIEW 2: Card Grid View -->
        <div v-else-if="viewMode === 'cards'" class="space-y-4">
            <div v-if="reservations.data && reservations.data.length" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div
                    v-for="res in reservations.data"
                    :key="res.id"
                    class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-5 shadow-xs hover:shadow-md transition flex flex-col justify-between gap-4"
                >
                    <div class="space-y-3">
                        <!-- Top row: Ref + Status -->
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <Link
                                    :href="route('frontdesk.reservations.show', res.id)"
                                    class="font-black text-sm text-primary dark:text-secondary-200 hover:underline block truncate"
                                >
                                    {{ res.reservation_number }}
                                </Link>
                                <span class="text-[10px] font-bold uppercase tracking-widest text-gray-400">
                                    {{ res.source }}
                                </span>
                            </div>
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider border shrink-0"
                                :class="getStatusBadge(res.status)"
                            >
                                {{ res.status }}
                            </span>
                        </div>

                        <!-- Alert Pills (Overdue / Due Out / Hold) -->
                        <div v-if="res.is_overdue_checkout || res.is_due_out_today || (res.status === 'tentative' && res.hold_expires_at)" class="flex flex-wrap gap-1.5">
                            <span v-if="res.is_overdue_checkout" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-black uppercase">
                                <i class="fa-solid fa-clock text-[8px]"></i> Overdue Checkout
                            </span>
                            <span v-else-if="res.is_due_out_today" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-400/50 text-[9px] font-black uppercase">
                                Due Out 12PM
                            </span>
                            <span
                                v-if="res.status === 'tentative' && res.hold_expires_at"
                                class="text-[10px] font-bold"
                                :class="new Date(res.hold_expires_at) > new Date() ? 'text-amber-600 dark:text-amber-400' : 'text-rose-500'"
                            >
                                {{ new Date(res.hold_expires_at) > new Date()
                                    ? `Online Hold · exp ${new Date(res.hold_expires_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}`
                                    : 'Online Hold Expired' }}
                            </span>
                        </div>

                        <!-- Guest Info -->
                        <div class="flex items-center gap-3 pt-1">
                            <div class="w-10 h-10 rounded-2xl bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200 font-black text-sm flex items-center justify-center shrink-0">
                                {{ (res.guest?.full_name || 'G').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0">
                                <div class="font-extrabold text-sm text-gray-900 dark:text-white truncate">
                                    {{ res.guest?.full_name }}
                                </div>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                                    📞 {{ res.guest?.phone || 'N/A' }}
                                </div>
                            </div>
                        </div>

                        <!-- Room & Dates Grid -->
                        <div class="grid grid-cols-2 gap-2.5 p-3 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/70 text-xs">
                            <div class="min-w-0">
                                <div class="text-[10px] font-bold uppercase text-gray-400">Room</div>
                                <div v-if="res.room" class="font-black text-gray-900 dark:text-white truncate">
                                    Room #{{ res.room.room_number }}
                                </div>
                                <div v-else class="text-amber-500 font-bold italic">Unassigned</div>
                                <div class="text-[10px] text-gray-400 truncate">{{ res.room_type?.name }}</div>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[10px] font-bold uppercase text-gray-400">Stay Dates</div>
                                <div class="font-bold text-gray-800 dark:text-gray-200 truncate">
                                    {{ formatDate(res.arrival_date) }}
                                </div>
                                <div class="text-[10px] text-gray-400 truncate">&rarr; {{ formatDate(res.departure_date) }} · {{ res.adults }}A</div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: Rate & Actions -->
                    <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between gap-2">
                        <div>
                            <div class="text-[10px] font-bold uppercase text-gray-400">Nightly Rate</div>
                            <div class="text-base font-black text-gray-900 dark:text-white">
                                {{ formatNaira(res.rate_applied) }}
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                v-if="(res.status === 'confirmed' || res.status === 'tentative') && !isFutureArrival(res)"
                                @click="quickCheckIn(res)"
                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer"
                            >
                                Check In
                            </button>
                            <button
                                v-if="res.status === 'checked_in'"
                                @click="quickCheckOut(res)"
                                class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer"
                            >
                                Check Out
                            </button>
                            <Link
                                :href="route('frontdesk.reservations.show', res.id)"
                                class="px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 rounded-xl font-bold text-xs transition"
                            >
                                View
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl py-12 text-center text-xs text-gray-400">
                No reservations found matching the current criteria.
            </div>

            <div v-if="reservations.links && reservations.links.length > 3" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 flex justify-center">
                <Pagination :links="reservations.links" />
            </div>
        </div>

        <!-- VIEW 3: Status Board (Kanban Columns) -->
        <div v-else class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 items-start">
                <div
                    v-for="col in boardColumns"
                    :key="col.key"
                    :class="col.accent"
                    class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 border-t-4 rounded-3xl p-4 shadow-xs space-y-3"
                >
                    <div class="flex items-center justify-between gap-2 pb-2 border-b border-gray-100 dark:border-gray-700">
                        <h3 class="text-xs font-black uppercase tracking-wider text-gray-800 dark:text-gray-100 truncate">
                            {{ col.label }}
                        </h3>
                        <span :class="col.badge" class="px-2 py-0.5 rounded-full text-[10px] font-black shrink-0">
                            {{ col.items.length }}
                        </span>
                    </div>

                    <div v-if="col.items.length" class="space-y-2.5 max-h-[65vh] overflow-y-auto pr-0.5">
                        <div
                            v-for="res in col.items"
                            :key="res.id"
                            class="p-3.5 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700 hover:border-primary/50 transition space-y-2 text-xs"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <Link
                                    :href="route('frontdesk.reservations.show', res.id)"
                                    class="font-black text-primary dark:text-secondary-200 hover:underline truncate"
                                >
                                    {{ res.reservation_number }}
                                </Link>
                                <span v-if="res.room" class="px-2 py-0.5 rounded-md bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 font-black text-[10px] text-gray-800 dark:text-gray-200 shrink-0">
                                    #{{ res.room.room_number }}
                                </span>
                                <span v-else class="text-[10px] font-bold text-amber-500 italic shrink-0">Unassigned</span>
                            </div>

                            <div>
                                <div class="font-extrabold text-gray-900 dark:text-white truncate">
                                    {{ res.guest?.full_name }}
                                </div>
                                <div class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                                    {{ res.room_type?.name }} · {{ formatDate(res.arrival_date) }} &rarr; {{ formatDate(res.departure_date) }}
                                </div>
                            </div>

                            <div v-if="res.is_overdue_checkout || res.is_due_out_today" class="flex flex-wrap gap-1">
                                <span v-if="res.is_overdue_checkout" class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-black uppercase">
                                    Overdue Checkout
                                </span>
                                <span v-else-if="res.is_due_out_today" class="px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-700 dark:text-amber-300 text-[9px] font-black uppercase">
                                    Due Out 12PM
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-2 border-t border-gray-200/70 dark:border-gray-700/70">
                                <span class="font-black text-gray-900 dark:text-white text-[11px]">
                                    {{ formatNaira(res.rate_applied) }}<span class="font-normal text-gray-400">/nt</span>
                                </span>
                                <div class="flex items-center gap-1">
                                    <button
                                        v-if="(res.status === 'confirmed' || res.status === 'tentative') && !isFutureArrival(res)"
                                        @click="quickCheckIn(res)"
                                        class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-[10px] transition cursor-pointer"
                                    >
                                        Check In
                                    </button>
                                    <button
                                        v-if="res.status === 'checked_in'"
                                        @click="quickCheckOut(res)"
                                        class="px-2.5 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-bold text-[10px] transition cursor-pointer"
                                    >
                                        Check Out
                                    </button>
                                    <Link
                                        :href="route('frontdesk.reservations.show', res.id)"
                                        class="px-2.5 py-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:border-primary text-gray-700 dark:text-gray-200 rounded-lg font-bold text-[10px] transition"
                                    >
                                        View
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="py-8 text-center text-[11px] text-gray-400 border border-dashed border-gray-200 dark:border-gray-700 rounded-2xl">
                        No stays in this column
                    </div>
                </div>
            </div>

            <div v-if="reservations.links && reservations.links.length > 3" class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 flex justify-center">
                <Pagination :links="reservations.links" />
            </div>
        </div>

    </div>
</template>
