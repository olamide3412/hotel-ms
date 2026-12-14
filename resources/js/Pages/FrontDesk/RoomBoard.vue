<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { formatDate } from '@/Utils/date';
import { usePermissions } from '@/Composables/usePermissions';

defineOptions({ layout: AdminLayout });

const { can } = usePermissions();

const props = defineProps({
    rooms: {
        type: Array,
        required: true,
    },
    stats: {
        type: Object,
        required: true,
    },
    overdueCheckouts: {
        type: Array,
        default: () => [],
    },
    floors: {
        type: Array,
        default: () => [],
    },
    roomTypes: {
        type: Array,
        default: () => [],
    },
    statuses: {
        type: Array,
        default: () => [],
    },
});

const toast = useToast();

const selectedFloor = ref('');
const selectedType = ref('');
const selectedStatusFilter = ref('');
const onlyDueOutOrOverdue = ref(false);

// Room Action Modal
const isModalOpen = ref(false);
const activeRoom = ref(null);
const newStatus = ref('');
const statusNotes = ref('');

const canOverrideStatus = computed(() => can('rooms.override_status'));

const selectableStatuses = computed(() => {
    if (canOverrideStatus.value) {
        return props.statuses;
    }
    return props.statuses.filter((s) => !['occupied', 'out_of_service'].includes(s));
});

const isActiveRoomLocked = computed(() => {
    return activeRoom.value?.status === 'occupied' && !canOverrideStatus.value;
});

const openRoomModal = (room) => {
    activeRoom.value = room;
    newStatus.value = room.status;
    statusNotes.value = room.notes || '';
    isModalOpen.value = true;
};

const updateRoomStatus = () => {
    if (!activeRoom.value) return;

    router.patch(route('frontdesk.rooms.update-status', activeRoom.value.id), {
        status: newStatus.value,
        notes: statusNotes.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
};

// Filtered rooms
const filteredRooms = computed(() => {
    return props.rooms.filter(room => {
        if (selectedFloor.value && room.floor !== selectedFloor.value) return false;
        if (selectedType.value && room.room_type_id != selectedType.value) return false;
        if (selectedStatusFilter.value && room.status !== selectedStatusFilter.value) return false;
        if (onlyDueOutOrOverdue.value && !room.is_overdue_checkout && !room.is_due_out_today) return false;
        return true;
    });
});

// Group filtered rooms by floor
const roomsByFloor = computed(() => {
    const groups = {};
    filteredRooms.value.forEach(room => {
        const floorKey = `Floor ${room.floor}`;
        if (!groups[floorKey]) groups[floorKey] = [];
        groups[floorKey].push(room);
    });
    return groups;
});

// Status Badge Config
const getStatusBadge = (status) => {
    switch (status) {
        case 'available':
            return { bg: 'bg-emerald-500/10 border-emerald-500/20 text-emerald-600 dark:text-emerald-400', dot: 'bg-emerald-500', label: 'Available' };
        case 'occupied':
            return { bg: 'bg-indigo-500/10 border-indigo-500/20 text-indigo-600 dark:text-indigo-400', dot: 'bg-indigo-500', label: 'Occupied' };
        case 'dirty':
            return { bg: 'bg-amber-500/10 border-amber-500/20 text-amber-600 dark:text-amber-400', dot: 'bg-amber-500', label: 'Dirty' };
        case 'cleaning':
            return { bg: 'bg-sky-500/10 border-sky-500/20 text-sky-600 dark:text-sky-400', dot: 'bg-sky-500', label: 'Cleaning' };
        case 'maintenance':
            return { bg: 'bg-red-500/10 border-red-500/20 text-red-600 dark:text-red-400', dot: 'bg-red-500', label: 'Maintenance' };
        case 'out_of_service':
            return { bg: 'bg-gray-500/10 border-gray-500/20 text-gray-600 dark:text-gray-400', dot: 'bg-gray-500', label: 'Out of Service' };
        default:
            return { bg: 'bg-gray-500/10 border-gray-500/20 text-gray-500', dot: 'bg-gray-400', label: status };
    }
};

const currentReservation = (room) => {
    if (!room.reservations || !room.reservations.length) return null;
    return room.reservations[0];
};

const getRoomPhoto = (room) => {
    if (Array.isArray(room?.images) && room.images.length > 0) {
        return `/storage/${room.images[0]}`;
    }
    if (Array.isArray(room?.room_type?.images) && room.room_type.images.length > 0) {
        return `/storage/${room.room_type.images[0]}`;
    }
    return null;
};

const hasOwnRoomPhoto = (room) => Array.isArray(room?.images) && room.images.length > 0;
</script>

<template>
    <Head title="Live Room Board - Front Desk" />

    <div class="space-y-6">
        
        <!-- Header Banner & Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                    🛎️ Front Desk Operations
                </span>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-2 tracking-tight">
                    Live Room Status Board
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Real-time visual map of all guest rooms, occupancy, cleaning schedules, and maintenance states.
                </p>
            </div>

            <div class="flex items-center gap-3 flex-wrap sm:flex-nowrap">
                <Link 
                    :href="route('frontdesk.reservations.create')"
                    class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>New Walk-in / Booking</span>
                </Link>

                <Link 
                    :href="route('frontdesk.rooms.manage')"
                    class="px-4 py-3 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600 font-bold text-xs sm:text-sm rounded-2xl transition"
                >
                    Manage Rooms
                </Link>
            </div>
        </div>

        <!-- Overdue Checkout Alert Banner -->
        <div
            v-if="overdueCheckouts.length > 0"
            class="p-4 sm:p-5 rounded-3xl bg-rose-50 dark:bg-rose-950/40 border-2 border-rose-300 dark:border-rose-800/70 space-y-3"
        >
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded-2xl bg-rose-500/20 text-rose-600 dark:text-rose-300 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-bell text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-black text-rose-900 dark:text-rose-200">
                        {{ overdueCheckouts.length }} Overdue {{ overdueCheckouts.length === 1 ? 'Checkout' : 'Checkouts' }} Past 12:00 PM
                    </h3>
                    <p class="text-xs text-rose-700 dark:text-rose-300/90 mt-0.5">
                        Click a guest below to open their reservation, settle any balance, and either <strong>Check Out</strong> or <strong>Extend Stay</strong>.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link
                    v-for="item in overdueCheckouts"
                    :key="item.reservation_id"
                    :href="route('frontdesk.reservations.show', item.reservation_id)"
                    class="px-3 py-1.5 rounded-xl bg-white dark:bg-gray-800 border border-rose-300 dark:border-rose-700 hover:border-rose-500 text-xs font-bold text-gray-900 dark:text-white flex items-center gap-2 transition"
                >
                    <span class="px-1.5 py-0.5 rounded bg-rose-500/15 text-rose-600 dark:text-rose-300 font-mono text-[10px] font-black">
                        #{{ item.room_number }}
                    </span>
                    <span>{{ item.guest_name }}</span>
                    <span class="text-[10px] text-rose-600 dark:text-rose-300 font-semibold">
                        ({{ item.days_overdue > 0 ? `${item.days_overdue}d overdue` : 'Due 12:00 PM' }})
                    </span>
                </Link>
            </div>
        </div>

        <!-- KPI Status Counters Row -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-gray-400 block">Total Rooms</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">All properties</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-500 block">Available</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ stats.available }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Ready to assign</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-500 block">Occupied</span>
                <div class="text-2xl font-black text-indigo-600 dark:text-indigo-400 mt-1">{{ stats.occupied }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">In-house guests</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500 block">Dirty</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ stats.dirty }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Awaiting cleaning</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-sky-500 block">Cleaning</span>
                <div class="text-2xl font-black text-sky-600 dark:text-sky-400 mt-1">{{ stats.cleaning }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Housekeeping active</span>
            </div>

            <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-red-500 block">Maintenance</span>
                <div class="text-2xl font-black text-red-600 dark:text-red-400 mt-1">{{ stats.maintenance }}</div>
                <span class="text-[10px] text-gray-500 dark:text-gray-400">Repair / Out of order</span>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs flex flex-wrap items-center gap-3">
            <span class="text-xs font-bold text-gray-400 uppercase tracking-wider mr-2">Filters:</span>
            
            <select 
                v-model="selectedFloor"
                class="px-3 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
            >
                <option value="">All Floors</option>
                <option v-for="f in floors" :key="f" :value="f">Floor {{ f }}</option>
            </select>

            <select 
                v-model="selectedType"
                class="px-3 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
            >
                <option value="">All Room Types</option>
                <option v-for="t in roomTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>

            <select 
                v-model="selectedStatusFilter"
                class="px-3 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
            >
                <option value="">All Statuses</option>
                <option v-for="s in statuses" :key="s" :value="s">{{ s.toUpperCase() }}</option>
            </select>

            <button
                type="button"
                @click="onlyDueOutOrOverdue = !onlyDueOutOrOverdue"
                :class="onlyDueOutOrOverdue
                    ? 'bg-rose-600 text-white border-rose-600'
                    : 'bg-gray-50 dark:bg-gray-700 text-rose-600 dark:text-rose-300 border-rose-200 dark:border-rose-800/60 hover:border-rose-400'"
                class="px-3 py-2 border rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
            >
                <i class="fa-solid fa-clock text-[11px]"></i>
                <span>Due Out / Overdue ({{ (stats.overdue || 0) + (stats.due_out_today || 0) }})</span>
            </button>

            <button 
                v-if="selectedFloor || selectedType || selectedStatusFilter || onlyDueOutOrOverdue"
                @click="selectedFloor = ''; selectedType = ''; selectedStatusFilter = ''; onlyDueOutOrOverdue = false"
                class="text-xs font-bold text-red-500 hover:text-red-700 ml-auto cursor-pointer"
            >
                Clear Filters
            </button>
        </div>

        <!-- Room Cards Grid by Floor -->
        <div v-for="(floorRooms, floorName) in roomsByFloor" :key="floorName" class="space-y-3">
            <div class="flex items-center gap-3">
                <h2 class="text-sm font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    {{ floorName }}
                </h2>
                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-700"></div>
                <span class="text-xs font-bold text-gray-400">{{ floorRooms.length }} rooms</span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
                <div 
                    v-for="room in floorRooms" 
                    :key="room.id"
                    @click="openRoomModal(room)"
                    class="group relative bg-white dark:bg-gray-800 border-2 rounded-2xl shadow-xs hover:shadow-md transition-all duration-200 cursor-pointer overflow-hidden transform hover:-translate-y-0.5 flex flex-col"
                    :class="[
                        room.is_overdue_checkout ? 'border-rose-500 ring-2 ring-rose-500/25' : '',
                        !room.is_overdue_checkout && room.status === 'available' ? 'border-emerald-500/40 hover:border-emerald-500' : '',
                        !room.is_overdue_checkout && room.status === 'occupied' ? 'border-indigo-500/40 hover:border-indigo-500' : '',
                        !room.is_overdue_checkout && room.status === 'dirty' ? 'border-amber-500/40 hover:border-amber-500' : '',
                        !room.is_overdue_checkout && room.status === 'cleaning' ? 'border-sky-500/40 hover:border-sky-500' : '',
                        !room.is_overdue_checkout && room.status === 'maintenance' ? 'border-red-500/40 hover:border-red-500' : '',
                        !room.is_overdue_checkout && room.status === 'out_of_service' ? 'border-gray-500/40 hover:border-gray-500' : '',
                    ]"
                >
                    <!-- Room Photo (own photo first, fallback to Room Type photo) -->
                    <div v-if="getRoomPhoto(room)" class="relative h-24 w-full bg-gray-100 dark:bg-gray-900 overflow-hidden shrink-0">
                        <img
                            :src="getRoomPhoto(room)"
                            :alt="`Room #${room.room_number}`"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                        />
                        <span
                            v-if="!hasOwnRoomPhoto(room)"
                            class="absolute bottom-1.5 left-1.5 px-1.5 py-0.5 rounded bg-black/65 text-amber-300 text-[9px] font-bold uppercase tracking-wider"
                            title="Showing Room Type photo"
                        >
                            Type Photo
                        </span>
                    </div>

                    <div class="p-4 flex-1 flex flex-col justify-between">
                        <div>
                            <!-- Top Bar: Room Number + Status Dot -->
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xl font-black text-gray-900 dark:text-white tracking-tight">
                                    #{{ room.room_number }}
                                </span>
                                <div class="flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[10px] font-extrabold uppercase tracking-wider" :class="getStatusBadge(room.status).bg">
                                    <span class="w-1.5 h-1.5 rounded-full" :class="getStatusBadge(room.status).dot"></span>
                                    <span>{{ getStatusBadge(room.status).label }}</span>
                                </div>
                            </div>

                            <!-- Room Type & Rate -->
                            <div class="mt-2.5">
                                <div class="text-xs font-bold text-gray-800 dark:text-gray-200 truncate">
                                    {{ room.room_type?.name }}
                                </div>
                                <div class="text-[11px] font-semibold text-gray-500 dark:text-gray-400 mt-0.5">
                                    {{ formatNaira(room.room_type?.base_rate) }} <span class="text-[9px]">/night</span>
                                </div>
                            </div>
                        </div>

                        <!-- Active Guest / Reservation if Occupied -->
                        <div v-if="room.status === 'occupied' && currentReservation(room)" class="mt-3 pt-2.5 border-t border-gray-100 dark:border-gray-700/60">
                            <div
                                v-if="room.is_overdue_checkout"
                                class="mb-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-black uppercase tracking-wider animate-pulse"
                            >
                                <i class="fa-solid fa-clock text-[8px]"></i>
                                <span>Overdue Checkout</span>
                            </div>
                            <div
                                v-else-if="room.is_due_out_today"
                                class="mb-1.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-400/50 text-[9px] font-black uppercase tracking-wider"
                            >
                                <i class="fa-solid fa-door-open text-[8px]"></i>
                                <span>Due Out 12PM</span>
                            </div>
                            <div class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 truncate">
                                👤 {{ currentReservation(room).guest?.full_name }}
                            </div>
                            <div class="text-[10px] mt-0.5" :class="room.is_overdue_checkout ? 'text-rose-500 font-bold' : 'text-gray-400'">
                                Departs: {{ formatDate(currentReservation(room).departure_date) }}
                            </div>
                        </div>

                        <!-- Quick notes if maintenance or cleaning -->
                        <div v-else-if="room.notes" class="mt-3 pt-2.5 border-t border-gray-100 dark:border-gray-700/60 text-[10px] text-gray-400 italic truncate">
                            📝 {{ room.notes }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Room Action / Quick Detail Modal -->
        <div v-if="isModalOpen && activeRoom" @click.self="isModalOpen = false" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full max-h-[85vh] overflow-y-auto p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-5">
                
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <div>
                        <div class="text-xs font-bold text-primary dark:text-secondary-200 uppercase tracking-wider">
                            Room Details &amp; Quick Action
                        </div>
                        <h3 class="text-2xl font-black text-gray-900 dark:text-white mt-0.5">
                            Room #{{ activeRoom.room_number }}
                        </h3>
                    </div>
                    <button @click="isModalOpen = false" class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer">
                        ✕
                    </button>
                </div>

                <!-- Room Photo Preview in Modal -->
                <div v-if="getRoomPhoto(activeRoom)" class="relative h-40 w-full rounded-2xl overflow-hidden border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-900">
                    <img
                        :src="getRoomPhoto(activeRoom)"
                        :alt="`Room #${activeRoom.room_number}`"
                        class="w-full h-full object-cover"
                    />
                    <span
                        v-if="!hasOwnRoomPhoto(activeRoom)"
                        class="absolute bottom-2 left-2 px-2 py-0.5 rounded-full bg-black/70 text-amber-300 text-[10px] font-bold"
                    >
                        Room Type Photo
                    </span>
                </div>

                <!-- Room Info -->
                <div class="bg-gray-50 dark:bg-gray-700/40 p-4 rounded-2xl space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Room Type:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">{{ activeRoom.room_type?.name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Base Rate:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">{{ formatNaira(activeRoom.room_type?.base_rate) }} /night</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Floor:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">Floor {{ activeRoom.floor }}</span>
                    </div>
                    <div v-if="currentReservation(activeRoom)" class="pt-2 border-t border-gray-200 dark:border-gray-600 space-y-1">
                        <div class="flex justify-between">
                            <span class="text-gray-400 font-bold">In-house Guest:</span>
                            <span class="font-extrabold text-indigo-600 dark:text-indigo-400">{{ currentReservation(activeRoom).guest?.full_name }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-400 font-bold">Guest Phone:</span>
                            <span class="font-semibold text-gray-700 dark:text-gray-300">{{ currentReservation(activeRoom).guest?.phone }}</span>
                        </div>
                    </div>
                </div>

                <!-- Status Update Form -->
                <div class="space-y-3">
                    <div
                        v-if="isActiveRoomLocked"
                        class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-300 font-semibold"
                    >
                        <i class="fa-solid fa-lock mr-1.5"></i>
                        This room is actively <strong>Occupied</strong>. Please check out the guest reservation to release it (or request the <em>Override Room Status</em> permission).
                    </div>

                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                        Update Status
                    </label>
                    <select 
                        v-model="newStatus"
                        :disabled="isActiveRoomLocked"
                        class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white disabled:opacity-50"
                    >
                        <option v-if="isActiveRoomLocked" value="occupied">OCCUPIED (LOCKED)</option>
                        <option v-for="s in selectableStatuses" :key="s" :value="s">
                            {{ s.replace(/_/g, ' ').toUpperCase() }}
                        </option>
                    </select>

                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                        Notes / Reason
                    </label>
                    <input 
                        v-model="statusNotes"
                        type="text"
                        placeholder="e.g. AC servicing, guest checked out..."
                        class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                    />
                </div>

                <!-- Buttons -->
                <div class="flex items-center justify-between gap-3 pt-3 border-t border-gray-200 dark:border-gray-700">
                    <Link 
                        v-if="activeRoom.status === 'available'"
                        :href="route('frontdesk.reservations.create', { room_id: activeRoom.id, room_type_id: activeRoom.room_type_id })"
                        class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow transition"
                    >
                        Book This Room
                    </Link>

                    <Link 
                        v-else-if="currentReservation(activeRoom)"
                        :href="route('frontdesk.reservations.show', currentReservation(activeRoom).id)"
                        class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow transition"
                    >
                        View Reservation
                    </Link>

                    <div class="flex items-center gap-2 ml-auto">
                        <button 
                            @click="isModalOpen = false"
                            class="px-4 py-2.5 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition"
                        >
                            Cancel
                        </button>
                        <button 
                            @click="updateRoomStatus"
                            :disabled="isActiveRoomLocked"
                            class="px-5 py-2.5 bg-primary hover:bg-primary-dark text-white font-bold text-xs rounded-xl shadow transition disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            Save Status
                        </button>
                    </div>
                </div>

            </div>
        </div>

    </div>
</template>
