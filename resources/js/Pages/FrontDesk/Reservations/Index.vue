<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatNaira } from '@/Utils/naira';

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

const applyFilters = () => {
    router.get(
        route('frontdesk.reservations.index'),
        {
            search: search.value,
            status: selectedStatus.value,
            date: selectedDate.value,
        },
        { preserveState: true, replace: true }
    );
};

let searchTimeout;
watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(applyFilters, 400);
});

// Quick Check-In
const quickCheckIn = (reservation) => {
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

// Quick Check-Out
const quickCheckOut = (reservation) => {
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

            <!-- Filters -->
            <div class="flex items-center gap-3 w-full sm:w-auto">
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

        </div>

        <!-- Reservations Table Card -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl overflow-hidden shadow-xs">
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
                                <div class="font-semibold text-gray-800 dark:text-gray-200">
                                    {{ res.arrival_date }} → {{ res.departure_date }}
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
                            </td>

                            <!-- Action Buttons -->
                            <td class="py-4 px-6 text-right space-x-2 whitespace-nowrap">
                                
                                <!-- Check In Button -->
                                <button
                                    v-if="res.status === 'confirmed' || res.status === 'tentative'"
                                    @click="quickCheckIn(res)"
                                    class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs shadow-xs transition"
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

            <!-- Pagination Bar -->
            <div v-if="reservations.links && reservations.links.length > 3" class="p-4 border-t border-gray-100 dark:border-gray-700 flex justify-center">
                <Pagination :links="reservations.links" />
            </div>
        </div>

    </div>
</template>
