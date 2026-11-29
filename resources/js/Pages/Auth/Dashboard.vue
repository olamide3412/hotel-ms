<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    metrics: {
        type: Object,
        required: true,
    },
    lowStockItems: {
        type: Array,
        default: () => [],
    },
    recentLogs: {
        type: Array,
        default: () => [],
    },
    recentReservations: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || {});
const activeHotel = computed(() => page.props.activeHotel || { name: 'Eko Grand Hotel & Suites' });
</script>

<template>
    <Head title="Hotel Operations Dashboard - HMS" />

    <div class="space-y-6">
        
        <!-- Welcome Hero Banner -->
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-primary via-purple-700 to-indigo-800 dark:from-gray-800 dark:to-gray-900 border border-primary/20 dark:border-gray-700/80 p-6 sm:p-8 text-white shadow-lg">
            <div class="absolute -top-24 -right-24 w-72 h-72 bg-white/10 rounded-full blur-2xl pointer-events-none"></div>
            <div class="absolute -bottom-24 -left-24 w-72 h-72 bg-purple-500/20 rounded-full blur-2xl pointer-events-none"></div>

            <div class="relative z-10 flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                <div>
                    <span class="inline-block px-3 py-1 bg-white/20 dark:bg-gray-700/60 backdrop-blur-md rounded-full text-[11px] font-extrabold uppercase tracking-wider mb-2">
                        🏨 {{ activeHotel.name }} • PMS Command Center
                    </span>
                    <h1 class="text-2xl sm:text-3xl font-black tracking-tight">
                        Welcome back, {{ user.name || 'Admin' }}! 👋
                    </h1>
                    <p class="mt-1 text-xs sm:text-sm text-purple-100 dark:text-gray-300 max-w-xl leading-relaxed">
                        Today's occupancy is sitting at <strong>{{ metrics.occupancyRate }}%</strong> with <strong>{{ metrics.occupiedRooms }}</strong> rooms currently occupied and <strong>{{ metrics.availableRooms }}</strong> available for check-in.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 flex-shrink-0">
                    <Link 
                        :href="route('frontdesk.reservations.create')" 
                        class="px-5 py-3 bg-white text-primary dark:bg-secondary-200 dark:text-gray-900 font-black text-xs sm:text-sm rounded-2xl shadow-md hover:bg-gray-50 transition transform active:scale-95 flex items-center gap-1.5"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>New Walk-in Booking</span>
                    </Link>

                    <Link 
                        :href="route('frontdesk.rooms.index')" 
                        class="px-5 py-3 bg-white/15 hover:bg-white/25 text-white font-bold text-xs sm:text-sm rounded-2xl backdrop-blur-md transition flex items-center gap-1.5"
                    >
                        <span>Live Room Board</span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Low Stock Alert Banner (Phase 6) -->
        <div 
            v-if="metrics.lowStockCount > 0"
            class="p-5 rounded-3xl bg-rose-50 dark:bg-rose-950/40 border-2 border-rose-200 dark:border-rose-900/60 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4"
        >
            <div class="flex items-center gap-3.5">
                <div class="w-10 h-10 rounded-2xl bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center font-black">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-rose-900 dark:text-rose-200">
                        {{ metrics.lowStockCount }} Inventory Items Below Reorder Level!
                    </h3>
                    <p class="text-xs text-rose-700 dark:text-rose-400 mt-0.5">
                        <span v-for="(item, idx) in lowStockItems.slice(0, 3)" :key="item.id">
                            <strong>{{ item.name }}</strong> ({{ item.current_quantity }} {{ item.unit }}){{ idx < Math.min(lowStockItems.length, 3) - 1 ? ', ' : '' }}
                        </span>
                        <span v-if="metrics.lowStockCount > 3"> and {{ metrics.lowStockCount - 3 }} more</span>.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('inventory.stock.index', { low_stock: 1 })"
                    class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white transition shadow-2xs"
                >
                    View Low Stock Items
                </Link>
                <Link
                    :href="route('inventory.po.create')"
                    class="px-4 py-2 rounded-xl text-xs font-bold bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition"
                >
                    Restock via PO &rarr;
                </Link>
            </div>
        </div>

        <!-- 4 Primary KPI Cards Row -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            
            <!-- Card 1: Occupancy Rate -->
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-5 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-gray-400">Occupancy Rate</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                        {{ metrics.occupiedRooms }}/{{ metrics.totalRooms }} Rooms
                    </span>
                </div>
                <div class="text-3xl font-black text-gray-900 dark:text-white mt-2">
                    {{ metrics.occupancyRate }}%
                </div>
                <div class="mt-2 w-full bg-gray-100 dark:bg-gray-700 h-2 rounded-full overflow-hidden">
                    <div class="bg-primary h-full rounded-full transition-all duration-500" :style="{ width: `${metrics.occupancyRate}%` }"></div>
                </div>
            </div>

            <!-- Card 2: In-House Guests / Checked In -->
            <Link 
                :href="route('frontdesk.reservations.index', { status: 'checked_in' })"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-5 shadow-xs hover:shadow-md transition duration-200 group"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-emerald-500">In-House Guests</span>
                    <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 dark:bg-emerald-900/30 flex items-center justify-center font-bold text-xs group-hover:scale-110 transition">
                        🛎️
                    </div>
                </div>
                <div class="text-3xl font-black text-gray-900 dark:text-white mt-2">
                    {{ metrics.activeReservations }}
                </div>
                <div class="text-[11px] text-gray-400 mt-1">
                    Active checked-in stays
                </div>
            </Link>

            <!-- Card 3: Available Rooms -->
            <Link 
                :href="route('frontdesk.rooms.index')"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-5 shadow-xs hover:shadow-md transition duration-200 group"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-blue-500">Available Rooms</span>
                    <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-900/30 flex items-center justify-center font-bold text-xs group-hover:scale-110 transition">
                        🔑
                    </div>
                </div>
                <div class="text-3xl font-black text-gray-900 dark:text-white mt-2">
                    {{ metrics.availableRooms }}
                </div>
                <div class="text-[11px] text-gray-400 mt-1">
                    Clean & ready for guests
                </div>
            </Link>

            <!-- Card 4: Housekeeping & Maintenance -->
            <Link 
                :href="route('frontdesk.rooms.index')"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-5 shadow-xs hover:shadow-md transition duration-200 group"
            >
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-amber-500">Housekeeping Queue</span>
                    <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-900/30 flex items-center justify-center font-bold text-xs group-hover:scale-110 transition">
                        🧹
                    </div>
                </div>
                <div class="text-3xl font-black text-gray-900 dark:text-white mt-2">
                    {{ metrics.dirtyRooms }}
                </div>
                <div class="text-[11px] text-gray-400 mt-1">
                    Dirty rooms • {{ metrics.maintenanceRooms }} in repair
                </div>
            </Link>

        </div>

        <!-- 2 Column Section: Recent Bookings & Audit Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            <!-- Left (2 Cols): Recent Bookings -->
            <div class="lg:col-span-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white flex items-center gap-2">
                        <span>📅 Recent Reservations</span>
                    </h2>
                    <Link :href="route('frontdesk.reservations.index')" class="text-xs font-bold text-primary dark:text-secondary-200 hover:underline">
                        View All →
                    </Link>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="text-[10px] font-black uppercase text-gray-400 border-b border-gray-100 dark:border-gray-700 pb-2">
                                <th class="pb-2">Reservation #</th>
                                <th class="pb-2">Guest</th>
                                <th class="pb-2">Room</th>
                                <th class="pb-2">Dates</th>
                                <th class="pb-2">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                            <tr v-for="res in recentReservations" :key="res.id" class="hover:bg-gray-50/60 dark:hover:bg-gray-700/30">
                                <td class="py-3 font-bold">
                                    <Link :href="route('frontdesk.reservations.show', res.id)" class="text-primary dark:text-secondary-200 hover:underline">
                                        {{ res.reservation_number }}
                                    </Link>
                                </td>
                                <td class="py-3 font-semibold text-gray-800 dark:text-gray-200">
                                    {{ res.guest?.full_name }}
                                </td>
                                <td class="py-3 font-bold text-gray-900 dark:text-white">
                                    {{ res.room ? `#${res.room.room_number}` : 'Unassigned' }}
                                </td>
                                <td class="py-3 text-gray-500 dark:text-gray-400">
                                    {{ res.arrival_date }}
                                </td>
                                <td class="py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                        {{ res.status }}
                                    </span>
                                </td>
                            </tr>

                            <tr v-if="!recentReservations.length">
                                <td colspan="5" class="py-6 text-center text-gray-400">
                                    No reservations yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Right (1 Col): Recent Operations Audit Log -->
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-gray-700">
                    <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white flex items-center gap-2">
                        <span>📜 Activity Log</span>
                    </h2>
                    <Link :href="route('log.index')" class="text-xs font-bold text-primary dark:text-secondary-200 hover:underline">
                        All Logs →
                    </Link>
                </div>

                <div class="space-y-3">
                    <div 
                        v-for="log in recentLogs" 
                        :key="log.id"
                        class="text-xs p-3 rounded-2xl bg-gray-50 dark:bg-gray-700/40 border border-gray-100 dark:border-gray-700/60"
                    >
                        <div class="font-bold text-gray-900 dark:text-white leading-snug">
                            {{ log.log }}
                        </div>
                        <div class="flex items-center justify-between mt-1 text-[10px] text-gray-400">
                            <span>By {{ log.user?.name || 'Staff' }}</span>
                            <span>{{ log.created_at ? new Date(log.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '' }}</span>
                        </div>
                    </div>

                    <div v-if="!recentLogs.length" class="text-xs text-gray-400 text-center py-6">
                        No activity recorded yet.
                    </div>
                </div>
            </div>

        </div>

    </div>
</template>
