<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    rooms: {
        type: Array,
        required: true,
    },
    activeTasks: {
        type: Array,
        required: true,
    },
    recentVerified: {
        type: Array,
        default: () => [],
    },
    housekeepers: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        required: true,
    },
    floors: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const toast = useToast();

const activeTab = ref('matrix'); // 'matrix' | 'tasks' | 'history'
const selectedFloor = ref(props.filters.floor || '');
const selectedStatus = ref(props.filters.status || '');
const searchQuery = ref('');

// Modals
const isTaskModalOpen = ref(false);
const isAssignModalOpen = ref(false);
const isVerifyModalOpen = ref(false);

const taskForm = ref({
    room_id: '',
    type: 'cleaning',
    priority: 'normal',
    assigned_to: '',
    notes: '',
});

const activeTaskToAssign = ref(null);
const assignForm = ref({
    assigned_to: '',
    start_immediately: false,
});

const activeTaskToVerify = ref(null);
const verifyNotes = ref('');

const openCreateTaskModal = (room = null, defaultType = 'cleaning') => {
    taskForm.value = {
        room_id: room ? room.id : '',
        type: defaultType,
        priority: defaultType === 'maintenance' ? 'high' : 'normal',
        assigned_to: '',
        notes: '',
    };
    isTaskModalOpen.value = true;
};

const submitTask = () => {
    if (!taskForm.value.room_id) {
        toast.error('Please select a room.');
        return;
    }

    router.post(route('housekeeping.tasks.store'), taskForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isTaskModalOpen.value = false;
        },
    });
};

const openAssignModal = (task) => {
    activeTaskToAssign.value = task;
    assignForm.value = {
        assigned_to: task.assigned_to || '',
        start_immediately: false,
    };
    isAssignModalOpen.value = true;
};

const submitAssign = () => {
    if (!activeTaskToAssign.value) return;

    router.post(route('housekeeping.tasks.assign', activeTaskToAssign.value.id), assignForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isAssignModalOpen.value = false;
        },
    });
};

const updateTaskStatus = (task, newStatus) => {
    router.post(route('housekeeping.tasks.status', task.id), { status: newStatus }, {
        preserveScroll: true,
    });
};

const openVerifyModal = (task) => {
    activeTaskToVerify.value = task;
    verifyNotes.value = '';
    isVerifyModalOpen.value = true;
};

const submitVerify = () => {
    if (!activeTaskToVerify.value) return;

    router.post(route('housekeeping.tasks.verify', activeTaskToVerify.value.id), { notes: verifyNotes.value }, {
        preserveScroll: true,
        onSuccess: () => {
            isVerifyModalOpen.value = false;
        },
    });
};

const filteredRooms = computed(() => {
    return props.rooms.filter(room => {
        if (selectedFloor.value && room.floor != selectedFloor.value) return false;
        if (selectedStatus.value && room.status !== selectedStatus.value) return false;
        if (searchQuery.value) {
            const query = searchQuery.value.toLowerCase();
            const matchNumber = room.room_number.toLowerCase().includes(query);
            const matchType = room.room_type?.name.toLowerCase().includes(query);
            return matchNumber || matchType;
        }
        return true;
    });
});

const groupedRoomsByFloor = computed(() => {
    const groups = {};
    filteredRooms.value.forEach(room => {
        const floorKey = `Floor ${room.floor}`;
        if (!groups[floorKey]) {
            groups[floorKey] = [];
        }
        groups[floorKey].push(room);
    });
    return groups;
});

const getStatusBadge = (status) => {
    switch (status) {
        case 'available':
            return { label: 'Available', bg: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-300 dark:border-emerald-800' };
        case 'occupied':
            return { label: 'Occupied', bg: 'bg-blue-100 text-blue-800 dark:bg-blue-950/50 dark:text-blue-300 border-blue-300 dark:border-blue-800' };
        case 'dirty':
            return { label: 'Dirty', bg: 'bg-rose-100 text-rose-800 dark:bg-rose-950/50 dark:text-rose-300 border-rose-300 dark:border-rose-800' };
        case 'cleaning':
            return { label: 'Cleaning', bg: 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300 border-amber-300 dark:border-amber-800' };
        case 'maintenance':
        case 'out_of_service':
            return { label: 'Maintenance', bg: 'bg-purple-100 text-purple-800 dark:bg-purple-950/50 dark:text-purple-300 border-purple-300 dark:border-purple-800' };
        default:
            return { label: status, bg: 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300 border-gray-300 dark:border-gray-700' };
    }
};

const getTaskTypeBadge = (type) => {
    switch (type) {
        case 'cleaning':
            return { label: 'Cleaning', class: 'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300 border-blue-200 dark:border-blue-800' };
        case 'inspection':
            return { label: 'Inspection', class: 'bg-teal-50 text-teal-700 dark:bg-teal-950/50 dark:text-teal-300 border-teal-200 dark:border-teal-800' };
        case 'maintenance':
            return { label: 'Maintenance', class: 'bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300 border-purple-200 dark:border-purple-800' };
        default:
            return { label: type, class: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' };
    }
};

const formatDate = (dateStr) => {
    if (!dateStr) return 'N/A';
    return new Date(dateStr).toLocaleString('en-NG', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head title="Housekeeping & Room Operations" />

    <div class="space-y-6 pb-12">
        <!-- Top Title & Quick Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                        </svg>
                    </span>
                    Housekeeping & Rooms Board
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage cleaning workflows, staff room assignments, and supervisor release sign-offs.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <Link
                    :href="route('housekeeping.myTasks')"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-sm"
                >
                    <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    My Tasks (Mobile View)
                </Link>

                <button
                    @click="openCreateTaskModal()"
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-amber-600 hover:bg-amber-700 active:bg-amber-800 transition shadow-sm"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Create Task / Maintenance
                </button>
            </div>
        </div>

        <!-- Metrics Overview Stats Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Available</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-gray-900 dark:text-white">{{ stats.available }}</span>
                    <span class="text-xs text-gray-400">/ {{ stats.total }}</span>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Occupied</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-gray-900 dark:text-white">{{ stats.occupied }}</span>
                    <span class="text-xs text-gray-400">rooms</span>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Dirty (Needs Clean)</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-rose-600 dark:text-rose-400">{{ stats.dirty }}</span>
                    <span class="text-xs text-gray-400">rooms</span>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Cleaning In-Prog</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-amber-600 dark:text-amber-400">{{ stats.cleaning }}</span>
                    <span class="text-xs text-gray-400">rooms</span>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Maintenance</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-purple-500"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-purple-600 dark:text-purple-400">{{ stats.maintenance }}</span>
                    <span class="text-xs text-gray-400">rooms</span>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800/80 border border-gray-100 dark:border-gray-700/60 shadow-xs">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Awaiting Sign-off</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-teal-500"></span>
                </div>
                <div class="mt-2 flex items-baseline gap-1">
                    <span class="text-2xl font-black text-teal-600 dark:text-teal-400">{{ stats.awaiting_inspection }}</span>
                    <span class="text-xs text-gray-400">tasks</span>
                </div>
            </div>
        </div>

        <!-- Tab Controls & Filters -->
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 p-2 bg-white dark:bg-gray-800/90 rounded-2xl border border-gray-100 dark:border-gray-700/60 shadow-xs">
            <!-- Tabs -->
            <div class="flex items-center gap-1.5 p-1 bg-gray-100 dark:bg-gray-900/60 rounded-xl">
                <button
                    @click="activeTab = 'matrix'"
                    :class="[
                        'px-4 py-2 rounded-lg text-sm font-semibold transition',
                        activeTab === 'matrix'
                            ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-xs'
                            : 'text-gray-500 hover:text-gray-900 dark:hover:text-white'
                    ]"
                >
                    Room Status Grid ({{ rooms.length }})
                </button>
                <button
                    @click="activeTab = 'tasks'"
                    :class="[
                        'px-4 py-2 rounded-lg text-sm font-semibold transition flex items-center gap-2',
                        activeTab === 'tasks'
                            ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-xs'
                            : 'text-gray-500 hover:text-gray-900 dark:hover:text-white'
                    ]"
                >
                    Active Tasks
                    <span v-if="activeTasks.length" class="px-2 py-0.5 text-xs font-bold rounded-full bg-amber-500 text-white">
                        {{ activeTasks.length }}
                    </span>
                </button>
                <button
                    @click="activeTab = 'history'"
                    :class="[
                        'px-4 py-2 rounded-lg text-sm font-semibold transition',
                        activeTab === 'history'
                            ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-xs'
                            : 'text-gray-500 hover:text-gray-900 dark:hover:text-white'
                    ]"
                >
                    Inspection History
                </button>
            </div>

            <!-- Search & Filters -->
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="relative min-w-[180px]">
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search room #..."
                        class="w-full pl-9 pr-3 py-1.5 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <select
                    v-model="selectedFloor"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                    <option value="">All Floors</option>
                    <option v-for="floor in floors" :key="floor" :value="floor">Floor {{ floor }}</option>
                </select>

                <select
                    v-model="selectedStatus"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                    <option value="">All Statuses</option>
                    <option value="available">Available</option>
                    <option value="occupied">Occupied</option>
                    <option value="dirty">Dirty</option>
                    <option value="cleaning">Cleaning</option>
                    <option value="maintenance">Maintenance</option>
                </select>
            </div>
        </div>

        <!-- TAB 1: Room Status Matrix -->
        <div v-if="activeTab === 'matrix'" class="space-y-6">
            <div v-if="Object.keys(groupedRoomsByFloor).length === 0" class="text-center py-12 bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700">
                <p class="text-gray-500 dark:text-gray-400 text-sm">No rooms match the selected filters.</p>
            </div>

            <div v-for="(floorRooms, floorName) in groupedRoomsByFloor" :key="floorName" class="space-y-3">
                <div class="flex items-center gap-3">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        {{ floorName }}
                    </h2>
                    <div class="flex-1 h-px bg-gray-200 dark:bg-gray-700/60"></div>
                    <span class="text-xs text-gray-400 font-medium">{{ floorRooms.length }} Rooms</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    <div
                        v-for="room in floorRooms"
                        :key="room.id"
                        class="p-4 rounded-2xl bg-white dark:bg-gray-800 border transition hover:shadow-md flex flex-col justify-between"
                        :class="[
                            room.status === 'dirty' ? 'border-rose-300 dark:border-rose-900/60 ring-1 ring-rose-500/20' :
                            room.status === 'cleaning' ? 'border-amber-300 dark:border-amber-900/60 ring-1 ring-amber-500/20' :
                            room.status === 'maintenance' ? 'border-purple-300 dark:border-purple-900/60' :
                            'border-gray-200 dark:border-gray-700'
                        ]"
                    >
                        <div>
                            <!-- Card Header -->
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-xl font-extrabold text-gray-900 dark:text-white">
                                            Room {{ room.room_number }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                        {{ room.room_type?.name }}
                                    </p>
                                </div>
                                <span
                                    :class="[
                                        'px-2.5 py-1 rounded-full text-xs font-bold border uppercase tracking-wider',
                                        getStatusBadge(room.status).bg
                                    ]"
                                >
                                    {{ getStatusBadge(room.status).label }}
                                </span>
                            </div>

                            <!-- Occupant / Stay Details -->
                            <div v-if="room.current_reservation?.guest" class="mt-3 p-2 rounded-xl bg-blue-50/50 dark:bg-blue-950/20 border border-blue-100 dark:border-blue-900/30 text-xs">
                                <span class="font-semibold text-blue-900 dark:text-blue-300">
                                    Guest: {{ room.current_reservation.guest.full_name }}
                                </span>
                            </div>

                            <!-- Active Task Badge -->
                            <div v-if="room.latest_housekeeping_task && room.latest_housekeeping_task.status !== 'verified'" class="mt-3 p-2 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900/50 text-xs flex items-center justify-between">
                                <div class="flex items-center gap-1.5 truncate">
                                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                    <span class="font-semibold text-amber-900 dark:text-amber-300 capitalize truncate">
                                        {{ room.latest_housekeeping_task.type }}: {{ room.latest_housekeeping_task.status.replace('_', ' ') }}
                                    </span>
                                </div>
                                <span v-if="room.latest_housekeeping_task.assigned_to" class="text-amber-700 dark:text-amber-400 text-[11px] font-medium shrink-0 ml-1">
                                    {{ room.latest_housekeeping_task.assigned_to?.name }}
                                </span>
                            </div>
                        </div>

                        <!-- Card Action Buttons -->
                        <div class="mt-4 pt-3 border-t border-gray-100 dark:border-gray-700/60 flex flex-wrap gap-1.5">
                            <!-- Quick clean scheduling if dirty/available -->
                            <button
                                v-if="room.status === 'dirty' && (!room.latest_housekeeping_task || room.latest_housekeeping_task.status === 'verified')"
                                @click="openCreateTaskModal(room, 'cleaning')"
                                type="button"
                                class="w-full py-1.5 px-2.5 rounded-lg text-xs font-semibold bg-rose-600 hover:bg-rose-700 text-white transition flex items-center justify-center gap-1.5"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                Dispatch Clean Task
                            </button>

                            <!-- If task is pending, allow assigning or starting -->
                            <template v-else-if="room.latest_housekeeping_task && room.latest_housekeeping_task.status === 'pending'">
                                <button
                                    @click="openAssignModal(room.latest_housekeeping_task)"
                                    type="button"
                                    class="flex-1 py-1.5 px-2 rounded-lg text-xs font-medium bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 dark:hover:bg-gray-600 text-gray-800 dark:text-gray-200 transition"
                                >
                                    {{ room.latest_housekeeping_task.assigned_to ? 'Reassign' : 'Assign Staff' }}
                                </button>
                                <button
                                    @click="updateTaskStatus(room.latest_housekeeping_task, 'in_progress')"
                                    type="button"
                                    class="flex-1 py-1.5 px-2 rounded-lg text-xs font-semibold bg-amber-500 hover:bg-amber-600 text-white transition"
                                >
                                    Start Clean
                                </button>
                            </template>

                            <!-- If cleaning in progress, allow completing -->
                            <button
                                v-else-if="room.latest_housekeeping_task && room.latest_housekeeping_task.status === 'in_progress'"
                                @click="updateTaskStatus(room.latest_housekeeping_task, 'done')"
                                type="button"
                                class="w-full py-1.5 px-2.5 rounded-lg text-xs font-semibold bg-teal-600 hover:bg-teal-700 text-white transition"
                            >
                                Complete (Send for Inspection)
                            </button>

                            <!-- If task is done, supervisor can verify and release -->
                            <button
                                v-else-if="room.latest_housekeeping_task && room.latest_housekeeping_task.status === 'done'"
                                @click="openVerifyModal(room.latest_housekeeping_task)"
                                type="button"
                                class="w-full py-1.5 px-2.5 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition flex items-center justify-center gap-1.5"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                                Inspect & Release to Available
                            </button>

                            <!-- Options dropdown / secondary maintenance button -->
                            <div class="w-full flex items-center justify-between pt-1">
                                <button
                                    @click="openCreateTaskModal(room, 'maintenance')"
                                    type="button"
                                    class="text-[11px] font-medium text-purple-600 dark:text-purple-400 hover:underline flex items-center gap-1"
                                >
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    Report Issue
                                </button>
                                <button
                                    @click="openCreateTaskModal(room, 'cleaning')"
                                    type="button"
                                    class="text-[11px] font-medium text-gray-500 hover:text-gray-700 dark:hover:text-gray-300"
                                >
                                    Schedule Task
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: Active Tasks Queue -->
        <div v-else-if="activeTab === 'tasks'" class="space-y-4">
            <div v-if="activeTasks.length === 0" class="text-center py-16 bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700">
                <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 mx-auto flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h3 class="mt-3 text-sm font-bold text-gray-900 dark:text-white">All Tasks Up to Date!</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">There are no pending or in-progress housekeeping tasks.</p>
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                            <tr>
                                <th class="px-5 py-3.5">Task / Room</th>
                                <th class="px-5 py-3.5">Type</th>
                                <th class="px-5 py-3.5">Priority</th>
                                <th class="px-5 py-3.5">Assigned To</th>
                                <th class="px-5 py-3.5">Status</th>
                                <th class="px-5 py-3.5">Created</th>
                                <th class="px-5 py-3.5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                            <tr v-for="task in activeTasks" :key="task.id" class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition">
                                <td class="px-5 py-4">
                                    <div class="font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                        Room {{ task.room?.room_number }}
                                        <span class="text-xs font-normal text-gray-500">({{ task.room?.room_type?.name }})</span>
                                    </div>
                                    <p v-if="task.notes" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 line-clamp-1">
                                        {{ task.notes }}
                                    </p>
                                </td>

                                <td class="px-5 py-4">
                                    <span :class="['px-2.5 py-1 rounded-full text-xs font-semibold border', getTaskTypeBadge(task.type).class]">
                                        {{ getTaskTypeBadge(task.type).label }}
                                    </span>
                                </td>

                                <td class="px-5 py-4">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider',
                                            task.priority === 'high' ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 animate-pulse' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                                        ]"
                                    >
                                        {{ task.priority }}
                                    </span>
                                </td>

                                <td class="px-5 py-4">
                                    <div v-if="task.assigned_to" class="flex items-center gap-2 text-xs font-medium text-gray-900 dark:text-white">
                                        <div class="w-6 h-6 rounded-full bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center font-bold text-[10px]">
                                            {{ task.assigned_to.name.charAt(0) }}
                                        </div>
                                        {{ task.assigned_to.name }}
                                        <button @click="openAssignModal(task)" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                            </svg>
                                        </button>
                                    </div>
                                    <button
                                        v-else
                                        @click="openAssignModal(task)"
                                        type="button"
                                        class="text-xs font-semibold text-amber-600 dark:text-amber-400 hover:underline"
                                    >
                                        + Assign Housekeeper
                                    </button>
                                </td>

                                <td class="px-5 py-4">
                                    <span
                                        :class="[
                                            'px-2.5 py-1 rounded-full text-xs font-bold capitalize',
                                            task.status === 'pending' ? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' :
                                            task.status === 'in_progress' ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300' :
                                            'bg-teal-100 text-teal-800 dark:bg-teal-950/50 dark:text-teal-300'
                                        ]"
                                    >
                                        {{ task.status.replace('_', ' ') }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 text-xs text-gray-500 whitespace-nowrap">
                                    {{ formatDate(task.created_at) }}
                                </td>

                                <td class="px-5 py-4 text-right space-x-2 whitespace-nowrap">
                                    <button
                                        v-if="task.status === 'pending'"
                                        @click="updateTaskStatus(task, 'in_progress')"
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-amber-500 hover:bg-amber-600 text-white transition"
                                    >
                                        Start
                                    </button>

                                    <button
                                        v-if="task.status === 'in_progress'"
                                        @click="updateTaskStatus(task, 'done')"
                                        type="button"
                                        class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-teal-600 hover:bg-teal-700 text-white transition"
                                    >
                                        Mark Done
                                    </button>

                                    <button
                                        v-if="task.status === 'done'"
                                        @click="openVerifyModal(task)"
                                        type="button"
                                        class="px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition"
                                    >
                                        Verify & Release
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB 3: Inspection History -->
        <div v-else-if="activeTab === 'history'" class="space-y-4">
            <div v-if="recentVerified.length === 0" class="text-center py-16 bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700">
                <p class="text-xs text-gray-500 dark:text-gray-400">No verified inspection records found.</p>
            </div>

            <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-5 py-3.5">Room</th>
                            <th class="px-5 py-3.5">Task Type</th>
                            <th class="px-5 py-3.5">Cleaned By</th>
                            <th class="px-5 py-3.5">Verified By</th>
                            <th class="px-5 py-3.5">Verified At</th>
                            <th class="px-5 py-3.5">Supervisor Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-for="task in recentVerified" :key="task.id">
                            <td class="px-5 py-4 font-bold text-gray-900 dark:text-white">
                                Room {{ task.room?.room_number }}
                            </td>
                            <td class="px-5 py-4 capitalize text-xs">
                                {{ task.type }}
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-700 dark:text-gray-300">
                                {{ task.assigned_to?.name || 'Unassigned' }}
                            </td>
                            <td class="px-5 py-4 text-xs font-semibold text-emerald-600 dark:text-emerald-400">
                                {{ task.verified_by?.name || 'Supervisor' }}
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-500">
                                {{ formatDate(task.verified_at) }}
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-600 dark:text-gray-400 max-w-xs truncate">
                                {{ task.notes || '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Create Task / Maintenance Modal -->
    <div v-if="isTaskModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{ taskForm.type === 'maintenance' ? 'Report Maintenance Issue' : 'Schedule Housekeeping Task' }}
                </h3>
                <button @click="isTaskModalOpen = false" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form @submit.prevent="submitTask" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Room Number *</label>
                    <select
                        v-model="taskForm.room_id"
                        required
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    >
                        <option value="" disabled>Select Room...</option>
                        <option v-for="room in rooms" :key="room.id" :value="room.id">
                            Room {{ room.room_number }} ({{ room.room_type?.name }}) - Current: {{ room.status }}
                        </option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Type *</label>
                        <select
                            v-model="taskForm.type"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option value="cleaning">Cleaning</option>
                            <option value="inspection">Inspection</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Priority *</label>
                        <select
                            v-model="taskForm.priority"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option value="normal">Normal</option>
                            <option value="high">High (Urgent)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Assign Housekeeper</label>
                    <select
                        v-model="taskForm.assigned_to"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    >
                        <option value="">Leave Unassigned</option>
                        <option v-for="user in housekeepers" :key="user.id" :value="user.id">
                            {{ user.name }} ({{ user.role }})
                        </option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Instructions / Issue Notes</label>
                    <textarea
                        v-model="taskForm.notes"
                        rows="3"
                        placeholder="e.g. AC leaking water, guest spilled drink on carpet, change duvet..."
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isTaskModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-sm"
                    >
                        Confirm & Create
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Assign Staff Modal -->
    <div v-if="isAssignModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-sm shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                Assign Task: Room {{ activeTaskToAssign?.room?.room_number }}
            </h3>

            <form @submit.prevent="submitAssign" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Select Housekeeper</label>
                    <select
                        v-model="assignForm.assigned_to"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    >
                        <option value="">Unassigned</option>
                        <option v-for="user in housekeepers" :key="user.id" :value="user.id">
                            {{ user.name }} ({{ user.role }})
                        </option>
                    </select>
                </div>

                <label class="flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                    <input type="checkbox" v-model="assignForm.start_immediately" class="rounded text-amber-600 focus:ring-amber-500" />
                    Start cleaning immediately (Room status &rarr; Cleaning)
                </label>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isAssignModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-sm"
                    >
                        Save Assignment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Supervisor Verify Modal -->
    <div v-if="isVerifyModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-emerald-100 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                        Supervisor Inspection Sign-off
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Room {{ activeTaskToVerify?.room?.room_number }} will be released back to <strong>Available</strong>.
                    </p>
                </div>
            </div>

            <form @submit.prevent="submitVerify" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Inspection Notes (Optional)</label>
                    <textarea
                        v-model="verifyNotes"
                        rows="3"
                        placeholder="Inspected room: Bed made properly, bathroom sanitized, mini-bar restocked. Approved."
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isVerifyModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-sm"
                    >
                        Sign Off & Release Room
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
