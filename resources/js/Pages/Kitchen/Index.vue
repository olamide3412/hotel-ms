<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';

const props = defineProps({
    stations: { type: Array, required: true },
    selectedStationId: { type: Number, default: null },
    activeOrders: { type: Array, default: () => [] },
    recentlyBumped: { type: Array, default: () => [] },
});

const toast = useToast();

const ordersList = ref([...props.activeOrders]);
const selectedStation = ref(props.selectedStationId);
const isSoundEnabled = ref(true);
const isRecallDrawerOpen = ref(false);
const currentTime = ref(Date.now());
let timerInterval = null;
let pollInterval = null;

// Audio Chime via Web Audio API
const playChime = () => {
    if (!isSoundEnabled.value) return;
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(587.33, audioCtx.currentTime); // D5
        osc.frequency.setValueAtTime(880, audioCtx.currentTime + 0.15); // A5
        gain.gain.setValueAtTime(0.3, audioCtx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.5);
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.start();
        osc.stop(audioCtx.currentTime + 0.5);
    } catch (e) {
        // AudioContext not allowed or muted
    }
};

// Elapsed time calculations
const getElapsedSeconds = (openedAt) => {
    if (!openedAt) return 0;
    const openedTime = new Date(openedAt).getTime();
    return Math.max(0, Math.floor((currentTime.value - openedTime) / 1000));
};

const formatElapsed = (seconds) => {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${mins}:${secs < 10 ? '0' : ''}${secs}`;
};

const getSlaClass = (seconds) => {
    const mins = Math.floor(seconds / 60);
    if (mins >= 20) {
        return 'border-rose-500 bg-rose-950/20 text-rose-400 ring-2 ring-rose-500/50 animate-pulse';
    }
    if (mins >= 10) {
        return 'border-amber-500 bg-amber-950/20 text-amber-400';
    }
    return 'border-slate-700 bg-slate-900/60 text-emerald-400';
};

// Polling Heartbeat (Nigeria Network Resilience)
const pollOrders = async () => {
    try {
        const url = route('kitchen.poll', selectedStation.value ? { station_id: selectedStation.value } : {});
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            if (data.status === 'success') {
                const previousCount = ordersList.value.length;
                ordersList.value = data.orders;

                // If new ticket arrived, sound the chime
                if (data.orders.length > previousCount) {
                    playChime();
                    toast.info('New order ticket arrived!');
                }
            }
        }
    } catch (err) {
        // Silent catch for resilience during transient disconnects
    }
};

onMounted(() => {
    // 1-second interval to increment live ticket timers
    timerInterval = setInterval(() => {
        currentTime.value = Date.now();
    }, 1000);

    // 7-second background polling heartbeat
    pollInterval = setInterval(pollOrders, 7000);
});

onUnmounted(() => {
    clearInterval(timerInterval);
    clearInterval(pollInterval);
});

// Filter Station
const selectStation = (stationId) => {
    selectedStation.value = stationId;
    router.get(route('kitchen.index', stationId ? { station_id: stationId } : {}), {}, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: (page) => {
            ordersList.value = page.props.activeOrders;
        }
    });
};

// Bump Actions
const bumpTicket = (order) => {
    router.post(route('kitchen.orders.bump', order.id), {
        station_id: selectedStation.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            toast.success(`Order #${order.order_number} bumped!`);
            pollOrders();
        }
    });
};

const bumpItem = (item) => {
    router.post(route('kitchen.items.bump', item.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            pollOrders();
        }
    });
};

const recallTicket = (orderId = null) => {
    router.post(route('kitchen.recall'), { order_id: orderId }, {
        preserveScroll: true,
        onSuccess: () => {
            isRecallDrawerOpen.value = false;
            toast.success('Ticket recalled to kitchen queue.');
            pollOrders();
        }
    });
};

const toggleFullscreen = () => {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else {
        document.exitFullscreen().catch(() => {});
    }
};
</script>

<template>
    <Head title="Kitchen Display System (KDS)" />

    <div class="min-h-screen bg-slate-950 text-slate-100 flex flex-col font-sans select-none">
        <!-- High-Contrast KDS Top Bar -->
        <header class="h-16 bg-slate-900 border-b border-slate-800 px-4 sm:px-6 flex items-center justify-between gap-4">
            <!-- Left Brand & Status -->
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-2">
                    <span class="w-3 h-3 rounded-full bg-emerald-500 animate-pulse"></span>
                    <h1 class="text-lg font-black tracking-wider uppercase text-white flex items-center gap-2">
                        <i class="fa-solid fa-fire text-amber-500"></i>
                        <span>Kitchen Display</span>
                    </h1>
                </div>

                <div class="hidden sm:flex items-center gap-2 text-xs font-mono text-slate-400 border-l border-slate-800 pl-4">
                    <span>Queue:</span>
                    <span class="font-black text-amber-400 text-sm">{{ ordersList.length }}</span>
                    <span>Tickets</span>
                </div>
            </div>

            <!-- Center Station Switcher -->
            <div class="flex items-center gap-1.5 overflow-x-auto py-1 max-w-2xl">
                <button
                    @click="selectStation(null)"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap"
                    :class="selectedStation === null ? 'bg-amber-500 text-slate-950 shadow-md' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                >
                    All Stations
                </button>
                <button
                    v-for="stn in stations"
                    :key="stn.id"
                    @click="selectStation(stn.id)"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap"
                    :class="selectedStation === stn.id ? 'bg-amber-500 text-slate-950 shadow-md' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                >
                    {{ stn.name }}
                </button>
            </div>

            <!-- Right Controls -->
            <div class="flex items-center gap-2">
                <!-- Sound Toggle -->
                <button
                    @click="isSoundEnabled = !isSoundEnabled; playChime()"
                    class="p-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition text-xs"
                    :title="isSoundEnabled ? 'Chime Enabled (Click to Mute)' : 'Chime Muted'"
                >
                    <i :class="isSoundEnabled ? 'fa-solid fa-volume-high text-emerald-400' : 'fa-solid fa-volume-xmark text-slate-500'"></i>
                </button>

                <!-- Recall Button -->
                <button
                    @click="isRecallDrawerOpen = true"
                    class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white font-bold text-xs transition flex items-center gap-1.5"
                >
                    <i class="fa-solid fa-rotate-left text-amber-400"></i>
                    <span class="hidden sm:inline">Recall</span>
                </button>

                <!-- Fullscreen Toggle -->
                <button
                    @click="toggleFullscreen"
                    class="p-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition text-xs"
                    title="Toggle Fullscreen"
                >
                    <i class="fa-solid fa-expand"></i>
                </button>

                <!-- Exit to POS -->
                <Link
                    :href="route('pos.index')"
                    class="p-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition text-xs"
                    title="Exit to POS"
                >
                    <i class="fa-solid fa-cash-register"></i>
                </Link>
            </div>
        </header>

        <!-- KDS Tickets Board (Horizontal / Multi-column Grid) -->
        <main class="flex-1 p-4 sm:p-6 overflow-x-auto overflow-y-auto">
            <div v-if="ordersList.length > 0" class="flex items-start gap-5 min-h-[calc(100vh-110px)]">
                <!-- Ticket Card -->
                <div
                    v-for="order in ordersList"
                    :key="order.id"
                    class="w-80 sm:w-96 shrink-0 bg-slate-900 rounded-2xl border flex flex-col justify-between shadow-2xl transition duration-300"
                    :class="getSlaClass(getElapsedSeconds(order.opened_at))"
                >
                    <!-- Ticket Header -->
                    <div class="p-4 border-b border-slate-800/80 bg-slate-950/40 rounded-t-2xl">
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-mono font-black text-base text-white">
                                #{{ order.order_number }}
                            </span>
                            <!-- Live SLA Timer -->
                            <div class="flex items-center gap-1.5 font-mono text-sm font-black px-2 py-0.5 rounded-lg bg-slate-900 border border-slate-700/60">
                                <i class="fa-regular fa-clock text-xs"></i>
                                <span>{{ formatElapsed(getElapsedSeconds(order.opened_at)) }}</span>
                            </div>
                        </div>

                        <!-- Destination: Table vs Room vs Walkin -->
                        <div class="flex items-center justify-between text-xs mt-2">
                            <div class="font-bold flex items-center gap-1.5">
                                <span v-if="order.table" class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 font-black">
                                    <i class="fa-solid fa-chair mr-1"></i> Table {{ order.table.label }}
                                </span>
                                <span v-else-if="order.reservation" class="px-2 py-0.5 rounded bg-blue-500/20 text-blue-300 font-black">
                                    <i class="fa-solid fa-door-open mr-1"></i> Room {{ order.reservation.room?.room_number || 'Room Service' }}
                                </span>
                                <span v-else class="px-2 py-0.5 rounded bg-slate-800 text-slate-300">
                                    {{ order.guest_name || 'Takeaway' }}
                                </span>
                            </div>

                            <span class="text-[11px] text-slate-400 font-medium">
                                {{ order.outlet?.name }}
                            </span>
                        </div>

                        <div v-if="order.notes" class="mt-2 px-2.5 py-1 rounded bg-amber-500/10 border border-amber-500/30 text-[11px] text-amber-300 font-medium">
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                            {{ order.notes }}
                        </div>
                    </div>

                    <!-- Items List -->
                    <div class="p-4 space-y-2.5 flex-1 overflow-y-auto max-h-[50vh]">
                        <div
                            v-for="item in order.items"
                            :key="item.id"
                            @click="bumpItem(item)"
                            class="p-2.5 rounded-xl border transition cursor-pointer flex items-start justify-between gap-3 select-none"
                            :class="{
                                'bg-emerald-950/40 border-emerald-800/80 text-emerald-200': item.status === 'ready',
                                'bg-amber-950/40 border-amber-800/80 text-amber-200': item.status === 'preparing',
                                'bg-slate-800/60 border-slate-700/60 text-slate-200 hover:border-slate-600': item.status === 'new' || item.status === 'acknowledged',
                            }"
                        >
                            <div class="flex items-start gap-2.5">
                                <span class="w-6 h-6 rounded-lg bg-slate-800 font-mono font-black text-xs flex items-center justify-center text-amber-400 shrink-0">
                                    {{ item.quantity }}x
                                </span>
                                <div>
                                    <h4 class="text-xs font-bold leading-snug">
                                        {{ item.menu_item?.name }}
                                    </h4>
                                    <!-- Cooking Notes -->
                                    <p v-if="item.notes" class="text-[11px] font-bold text-amber-400 mt-0.5">
                                        Note: {{ item.notes }}
                                    </p>
                                </div>
                            </div>

                            <!-- Item State Pill -->
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider shrink-0"
                                :class="{
                                    'bg-emerald-500 text-slate-950': item.status === 'ready',
                                    'bg-amber-500 text-slate-950': item.status === 'preparing',
                                    'bg-slate-700 text-slate-300': item.status === 'new' || item.status === 'acknowledged',
                                }"
                            >
                                {{ item.status }}
                            </span>
                        </div>
                    </div>

                    <!-- Bump Ticket Big Touch Footer -->
                    <div class="p-4 border-t border-slate-800 bg-slate-950/60 rounded-b-2xl">
                        <button
                            @click="bumpTicket(order)"
                            class="w-full py-3.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 active:scale-98 text-slate-950 font-black text-sm tracking-wider uppercase rounded-xl shadow-lg transition flex items-center justify-center gap-2"
                        >
                            <i class="fa-solid fa-check-double"></i>
                            <span>{{ order.status === 'ready' ? 'SERVE & BUMP TICKET' : 'BUMP TICKET (READY)' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Empty Queue State -->
            <div v-else class="h-[70vh] flex flex-col items-center justify-center text-slate-600 text-center">
                <div class="w-20 h-20 rounded-full bg-slate-900 border border-slate-800 flex items-center justify-center text-3xl mb-4 text-slate-700">
                    <i class="fa-solid fa-mug-hot"></i>
                </div>
                <h2 class="text-xl font-bold text-slate-400">All Kitchen Stations Clear</h2>
                <p class="text-xs text-slate-600 mt-1 max-w-sm">
                    No active tickets pending in the kitchen queue. Incoming food and beverage orders will appear here automatically.
                </p>
            </div>
        </main>

        <!-- MODAL / DRAWER: Recall Tickets -->
        <div v-if="isRecallDrawerOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
            <div class="bg-slate-900 rounded-2xl shadow-2xl max-w-lg w-full p-6 border border-slate-800 text-white">
                <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                    <h3 class="text-base font-bold flex items-center gap-2">
                        <i class="fa-solid fa-rotate-left text-amber-500"></i>
                        <span>Recall Recently Bumped Tickets</span>
                    </h3>
                    <button @click="isRecallDrawerOpen = false" class="text-slate-400 hover:text-white">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="mt-4 space-y-3 max-h-96 overflow-y-auto">
                    <div
                        v-for="ticket in recentlyBumped"
                        :key="ticket.id"
                        class="p-3 bg-slate-800/80 rounded-xl border border-slate-700 flex items-center justify-between gap-3"
                    >
                        <div>
                            <span class="font-mono font-bold text-xs text-amber-400">#{{ ticket.order_number }}</span>
                            <span v-if="ticket.table" class="ml-2 text-xs text-slate-300">Table {{ ticket.table.label }}</span>
                            <span v-else-if="ticket.reservation" class="ml-2 text-xs text-blue-300">Room {{ ticket.reservation.room?.room_number }}</span>
                            <div class="text-[11px] text-slate-400 mt-0.5">
                                {{ ticket.items?.length || 0 }} items • Status: {{ ticket.status }}
                            </div>
                        </div>

                        <button
                            @click="recallTicket(ticket.id)"
                            class="px-3 py-1.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-lg text-xs transition"
                        >
                            Recall Ticket
                        </button>
                    </div>

                    <div v-if="!recentlyBumped || recentlyBumped.length === 0" class="text-center py-8 text-xs text-slate-500">
                        No recently bumped tickets available to recall.
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-slate-800 flex justify-end">
                    <button
                        @click="isRecallDrawerOpen = false"
                        class="px-4 py-2 bg-slate-800 text-slate-300 hover:text-white rounded-xl text-xs font-bold"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
