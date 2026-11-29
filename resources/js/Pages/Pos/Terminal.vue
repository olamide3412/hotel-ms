<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { formatNaira } from '@/Utils/naira';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';
import FlashMessages from '@/Components/FlashMessages.vue';
import { useToast } from 'vue-toastification';

const props = defineProps({
    outlet: { type: Object, required: true },
    occupiedRooms: { type: Array, default: () => [] },
    activeOrder: { type: Object, default: null },
    openOrders: { type: Array, default: () => [] },
    settlementMethods: { type: Array, required: true },
});

const toast = useToast();
const { hasFeature } = useHotelFeatures();

// Category filter & search
const selectedCategory = ref(props.outlet.categories?.[0]?.id || null);
const searchQuery = ref('');

// Modals
const showOpenOrderModal = ref(false);
const showSettleModal = ref(false);
const showSplitModal = ref(false);
const showItemNoteModal = ref(false);
const selectedItemForNote = ref(null);
const currentItemNote = ref('');

const splitForm = useForm({
    mode: 'guests',
    guest_count: 2,
    method: 'cash',
    reservation_id: '',
    reference: '',
    item_ids: [],
});

const openSplitModal = () => {
    if (!props.activeOrder) return;
    splitForm.reset();
    splitForm.mode = 'guests';
    splitForm.guest_count = 2;
    splitForm.method = 'cash';
    splitForm.item_ids = [];
    showSplitModal.value = true;
};

const submitSplitSettlement = () => {
    splitForm.post(route('pos.orders.split-settle', props.activeOrder.id), {
        onSuccess: () => {
            showSplitModal.value = false;
        },
    });
};

// Forms
const openOrderForm = useForm({
    pos_table_id: '',
    reservation_id: '',
    guest_name: '',
    notes: '',
});

const settleForm = useForm({
    method: 'cash',
    amount: '',
    reservation_id: '',
    reference: '',
    bank_name: '',
});

// Filtered Menu Items
const displayedItems = computed(() => {
    let items = [];
    if (selectedCategory.value) {
        const cat = props.outlet.categories?.find(c => c.id === selectedCategory.value);
        items = cat?.items || [];
    } else {
        props.outlet.categories?.forEach(c => {
            items.push(...(c.items || []));
        });
    }

    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase();
        items = items.filter(i => i.name.toLowerCase().includes(q) || (i.description && i.description.toLowerCase().includes(q)));
    }

    return items;
});

// Methods
const openTableOrder = (table) => {
    if (table.active_order) {
        router.get(route('pos.terminal', {
            outlet: props.outlet.id,
            order_id: table.active_order.id,
        }));
    } else {
        openOrderForm.pos_table_id = table.id;
        openOrderForm.guest_name = `Table ${table.label}`;
        showOpenOrderModal.value = true;
    }
};

const submitOpenOrder = () => {
    openOrderForm.post(route('pos.orders.open', props.outlet.id), {
        onSuccess: () => {
            showOpenOrderModal.value = false;
            openOrderForm.reset();
        },
    });
};

const addItemToTicket = (menuItem) => {
    if (!props.activeOrder) {
        toast.info('Please select a dining table or open an order first.');
        showOpenOrderModal.value = true;
        return;
    }

    if (!menuItem.is_available) {
        toast.error(`${menuItem.name} is currently 86'd (unavailable).`);
        return;
    }

    router.post(route('pos.orders.items.add', props.activeOrder.id), {
        menu_item_id: menuItem.id,
        quantity: 1,
    }, {
        preserveScroll: true,
    });
};

const updateQuantity = (item, delta) => {
    const newQty = item.quantity + delta;
    router.patch(route('pos.orders.items.update', [props.activeOrder.id, item.id]), {
        quantity: newQty,
    }, { preserveScroll: true });
};

const removeItem = (item) => {
    if (item.status === 'new') {
        router.delete(route('pos.orders.items.remove', [props.activeOrder.id, item.id]), {
            preserveScroll: true,
        });
    } else {
        const reason = prompt('Enter reason for voiding this kitchen item:');
        if (reason) {
            router.delete(route('pos.orders.items.remove', [props.activeOrder.id, item.id]), {
                data: { void_reason: reason },
                preserveScroll: true,
            });
        }
    }
};

const fireToKitchen = () => {
    if (!props.activeOrder) return;

    router.post(route('pos.orders.fire', props.activeOrder.id));
};

const openSettleModal = () => {
    if (!props.activeOrder) return;
    settleForm.amount = (props.activeOrder.items?.reduce((sum, i) => sum + (i.status !== 'voided' ? Number(i.total_price || 0) : 0), 0) - (props.activeOrder.settlements?.reduce((sum, s) => sum + Number(s.amount || 0), 0) || 0)).toFixed(2);
    showSettleModal.value = true;
};

const submitSettlement = () => {
    settleForm.post(route('pos.orders.settle', props.activeOrder.id), {
        onSuccess: () => {
            showSettleModal.value = false;
            settleForm.reset();
        },
    });
};

const toggleItemAvailability = (item) => {
    router.post(route('pos.items.toggle-availability', item.id), {}, {
        preserveScroll: true,
    });
};

const printTicket = () => {
    window.print();
};

const selectOpenOrder = (order) => {
    router.get(route('pos.terminal', props.outlet.id), { order_id: order.id }, { preserveScroll: true });
};

const cancelActiveOrder = () => {
    if (!props.activeOrder) return;
    const reason = prompt(`Cancel / void Order #${props.activeOrder.order_number}? Enter reason (optional):`);
    if (reason === null) return;
    router.post(route('pos.orders.void', props.activeOrder.id), { reason });
};

const openItemNoteModal = (item) => {
    selectedItemForNote.value = item;
    currentItemNote.value = item.notes || '';
    showItemNoteModal.value = true;
};

const saveItemNote = () => {
    if (!selectedItemForNote.value || !props.activeOrder) return;
    router.patch(route('pos.orders.items.update', [props.activeOrder.id, selectedItemForNote.value.id]), {
        notes: currentItemNote.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showItemNoteModal.value = false;
            selectedItemForNote.value = null;
        },
    });
};
</script>

<template>
    <Head :title="`${outlet.name} - POS Terminal`" />
    <FlashMessages />

    <div class="min-h-screen bg-slate-950 text-slate-100 flex flex-col font-sans">
        <!-- Top POS Bar -->
        <header class="h-16 bg-slate-900 border-b border-slate-800 px-4 sm:px-6 flex items-center justify-between gap-4 select-none print:hidden">
            <div class="flex items-center gap-4">
                <Link
                    :href="route('pos.index')"
                    class="w-10 h-10 rounded-xl bg-slate-800 hover:bg-slate-700 flex items-center justify-center text-slate-300 hover:text-white transition"
                    title="Exit to Outlets"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                </Link>

                <div>
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h1 class="text-base font-black text-white leading-none">
                            {{ outlet.name }}
                        </h1>
                    </div>
                    <span class="text-[10px] text-amber-400 font-mono uppercase tracking-wider">
                        Terminal Active • {{ outlet.type }}
                    </span>
                </div>
            </div>

            <!-- Tables Bar / Direct Order -->
            <div class="flex items-center gap-2 overflow-x-auto py-1 max-w-xl">
                <button
                    v-for="table in outlet.tables"
                    :key="table.id"
                    @click="openTableOrder(table)"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 whitespace-nowrap"
                    :class="{
                        'bg-amber-500 text-slate-950 ring-2 ring-amber-400': activeOrder && activeOrder.pos_table_id === table.id,
                        'bg-rose-950/80 text-rose-300 border border-rose-800/60': table.status === 'occupied' && (!activeOrder || activeOrder.pos_table_id !== table.id),
                        'bg-slate-800 text-slate-300 hover:bg-slate-700 border border-slate-700': table.status === 'free',
                    }"
                >
                    <i class="fa-solid fa-chair text-[10px]"></i>
                    <span>{{ table.label }}</span>
                </button>

                <button
                    @click="openOrderForm.pos_table_id = ''; showOpenOrderModal = true"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 text-white transition flex items-center gap-1.5 whitespace-nowrap shadow-sm"
                >
                    <i class="fa-solid fa-plus text-[10px]"></i>
                    <span>Room Service / Walk-in</span>
                </button>
            </div>

            <div class="flex items-center gap-3">
                <Link
                    :href="route('dashboard')"
                    class="text-xs text-slate-400 hover:text-white transition flex items-center gap-1.5"
                >
                    <i class="fa-solid fa-hotel"></i>
                    <span>Back to PMS</span>
                </Link>
            </div>
        </header>

        <!-- Open Tickets Bar (Walk-in / Room Service / Active Orders Switcher) -->
        <div
            v-if="openOrders.length > 0"
            class="bg-slate-900/70 border-b border-slate-800 px-4 sm:px-6 py-2 flex items-center gap-2 overflow-x-auto print:hidden"
        >
            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 shrink-0">
                Open Tickets ({{ openOrders.length }}):
            </span>
            <button
                v-for="ord in openOrders"
                :key="ord.id"
                @click="selectOpenOrder(ord)"
                class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition whitespace-nowrap flex items-center gap-1.5"
                :class="activeOrder && activeOrder.id === ord.id ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'"
            >
                <span>#{{ ord.order_number }}</span>
                <span class="opacity-80">
                    • {{ ord.table ? `Table ${ord.table.label}` : (ord.reservation?.room ? `Rm ${ord.reservation.room.room_number}` : (ord.guest_name || 'Walk-in')) }}
                </span>
            </button>
        </div>

        <!-- Main POS Body (Split: Left Menu & Right Ticket Cart) -->
        <div class="flex-1 flex overflow-hidden">
            <!-- Left: Categories & Items Grid -->
            <div class="flex-1 flex flex-col overflow-hidden border-r border-slate-800 bg-slate-900/40">
                <!-- Search & Category Tabs -->
                <div class="p-4 border-b border-slate-800 bg-slate-900/80 flex flex-col sm:flex-row items-center gap-3 print:hidden">
                    <!-- Search Input -->
                    <div class="relative w-full sm:w-64">
                        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-slate-500 text-xs"></i>
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search dishes or drinks..."
                            class="w-full pl-9 pr-4 py-2 bg-slate-800 border border-slate-700 rounded-xl text-xs text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>

                    <!-- Category Pills -->
                    <div class="flex items-center gap-2 overflow-x-auto w-full pb-1">
                        <button
                            @click="selectedCategory = null"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap"
                            :class="selectedCategory === null ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                        >
                            All Items
                        </button>
                        <button
                            v-for="cat in outlet.categories"
                            :key="cat.id"
                            @click="selectedCategory = cat.id"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap"
                            :class="selectedCategory === cat.id ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-400 hover:bg-slate-700 hover:text-white'"
                        >
                            {{ cat.name }}
                        </button>
                    </div>
                </div>

                <!-- Menu Items Grid -->
                <div class="flex-1 overflow-y-auto p-4 sm:p-6">
                    <div v-if="displayedItems.length > 0" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
                        <div
                            v-for="item in displayedItems"
                            :key="item.id"
                            @click="addItemToTicket(item)"
                            class="group relative bg-slate-900 rounded-2xl p-4 border transition flex flex-col justify-between cursor-pointer select-none"
                            :class="item.is_available ? 'border-slate-800 hover:border-amber-500/70 hover:shadow-lg hover:shadow-amber-500/5 active:scale-98' : 'border-rose-950 bg-rose-950/10 opacity-60'"
                        >
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="text-xs font-bold text-white group-hover:text-amber-400 transition leading-snug">
                                        {{ item.name }}
                                    </h3>
                                    <!-- 86 Toggle button -->
                                    <button
                                        @click.stop="toggleItemAvailability(item)"
                                        class="text-[10px] px-1.5 py-0.5 rounded font-mono font-bold transition"
                                        :class="item.is_available ? 'bg-slate-800 text-slate-400 hover:text-rose-400' : 'bg-rose-900 text-rose-200'"
                                        :title="item.is_available ? 'Click to 86 (mark unavailable)' : 'Click to restore item'"
                                    >
                                        {{ item.is_available ? '86' : '86\'D' }}
                                    </button>
                                </div>

                                <p v-if="item.description" class="text-[11px] text-slate-500 mt-1 line-clamp-2 leading-relaxed">
                                    {{ item.description }}
                                </p>
                            </div>

                            <div class="mt-4 pt-3 border-t border-slate-800/80 flex items-center justify-between">
                                <span class="text-sm font-black font-mono text-amber-400">
                                    {{ formatNaira(item.price) }}
                                </span>
                                <span class="w-6 h-6 rounded-lg bg-slate-800 group-hover:bg-amber-500 group-hover:text-slate-950 flex items-center justify-center text-xs text-slate-400 transition">
                                    <i class="fa-solid fa-plus"></i>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="h-64 flex flex-col items-center justify-center text-slate-500">
                        <i class="fa-solid fa-utensils text-3xl mb-3 text-slate-700"></i>
                        <p class="text-sm">No menu items found in this category.</p>
                    </div>
                </div>
            </div>

            <!-- Right: Order Ticket Cart Panel -->
            <div class="w-full sm:w-96 lg:w-[420px] bg-slate-900 flex flex-col border-l border-slate-800">
                <!-- Ticket Header -->
                <div class="p-4 border-b border-slate-800 bg-slate-900/90 flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-black uppercase text-amber-400">
                                {{ activeOrder ? `Ticket #${activeOrder.order_number}` : 'No Active Ticket' }}
                            </span>
                            <span
                                v-if="activeOrder"
                                class="px-2 py-0.5 rounded text-[10px] font-bold uppercase"
                                :class="{
                                    'bg-amber-950 text-amber-300': activeOrder.status === 'open',
                                    'bg-blue-950 text-blue-300': activeOrder.status === 'sent_to_kitchen',
                                    'bg-emerald-950 text-emerald-300': activeOrder.status === 'settled',
                                }"
                            >
                                {{ activeOrder.status }}
                            </span>
                        </div>
                        <div class="text-[11px] text-slate-400 mt-0.5">
                            <span v-if="activeOrder?.table">Table {{ activeOrder.table.label }}</span>
                            <span v-else-if="activeOrder?.reservation">
                                Room {{ activeOrder.reservation.room?.room_number }} ({{ activeOrder.reservation.guest?.full_name }})
                            </span>
                            <span v-else>{{ activeOrder?.guest_name || 'Select table to begin' }}</span>
                        </div>
                    </div>

                    <div v-if="activeOrder" class="flex items-center gap-1.5">
                        <button
                            v-if="activeOrder.status !== 'settled'"
                            @click="cancelActiveOrder"
                            class="p-2 rounded-lg bg-rose-950/70 hover:bg-rose-900 text-rose-300 hover:text-white text-xs transition"
                            title="Cancel / Void Order"
                        >
                            <i class="fa-solid fa-ban"></i>
                        </button>
                        <button
                            @click="printTicket"
                            class="p-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs transition"
                            title="Print Kitchen Ticket"
                        >
                            <i class="fa-solid fa-print"></i>
                        </button>
                    </div>
                </div>

                <!-- Ticket Line Items List -->
                <div class="flex-1 overflow-y-auto p-4 space-y-3">
                    <template v-if="activeOrder && activeOrder.items && activeOrder.items.length > 0">
                        <div
                            v-for="item in activeOrder.items"
                            :key="item.id"
                            class="p-3 rounded-xl border transition flex flex-col gap-2"
                            :class="item.status === 'voided' ? 'bg-slate-950/40 border-slate-800/40 opacity-40 line-through' : 'bg-slate-800/60 border-slate-700/60'"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-bold text-white">
                                        {{ item.menu_item?.name }}
                                    </h4>
                                    <div class="text-[10px] text-slate-400 font-mono mt-0.5">
                                        {{ formatNaira(item.unit_price) }} each
                                    </div>
                                    <p v-if="item.notes" class="text-[11px] text-amber-300 italic mt-0.5">
                                        Note: {{ item.notes }}
                                    </p>
                                </div>

                                <div class="text-right">
                                    <div class="text-xs font-bold font-mono text-white">
                                        {{ formatNaira(item.total_price) }}
                                    </div>
                                    <span
                                        class="inline-block px-1.5 py-0.2 rounded text-[9px] font-bold uppercase mt-1"
                                        :class="item.status === 'new' ? 'bg-amber-500/20 text-amber-300' : 'bg-blue-500/20 text-blue-300'"
                                    >
                                        {{ item.status }}
                                    </span>
                                </div>
                            </div>

                            <!-- Stepper & Actions (if not settled) -->
                            <div v-if="activeOrder.status !== 'settled' && item.status !== 'voided'" class="flex items-center justify-between pt-2 border-t border-slate-700/40 text-xs">
                                <div class="flex items-center gap-2">
                                    <button
                                        @click="updateQuantity(item, -1)"
                                        class="w-6 h-6 rounded bg-slate-700 hover:bg-slate-600 text-white flex items-center justify-center text-[10px] font-bold"
                                    >
                                        <i class="fa-solid fa-minus"></i>
                                    </button>
                                    <span class="font-mono font-bold text-white w-6 text-center">
                                        {{ item.quantity }}
                                    </span>
                                    <button
                                        @click="updateQuantity(item, 1)"
                                        class="w-6 h-6 rounded bg-slate-700 hover:bg-slate-600 text-white flex items-center justify-center text-[10px] font-bold"
                                    >
                                        <i class="fa-solid fa-plus"></i>
                                    </button>
                                </div>

                                <div class="flex items-center gap-3">
                                    <button
                                        @click="openItemNoteModal(item)"
                                        class="text-amber-400 hover:text-amber-300 text-[11px] font-semibold"
                                        title="Add kitchen prep note"
                                    >
                                        <i class="fa-solid fa-note-sticky mr-1"></i>{{ item.notes ? 'Edit Note' : 'Note' }}
                                    </button>
                                    <button
                                        @click="removeItem(item)"
                                        class="text-rose-400 hover:text-rose-300 text-[11px] font-semibold"
                                    >
                                        {{ item.status === 'new' ? 'Remove' : 'Void Item' }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <div v-else class="h-64 flex flex-col items-center justify-center text-slate-500 text-center px-4">
                        <i class="fa-solid fa-ticket text-3xl mb-3 text-slate-700"></i>
                        <p class="text-xs font-medium">Ticket is empty.</p>
                        <p class="text-[11px] text-slate-600 mt-1">Select dishes or beverages on the left to add items.</p>
                    </div>
                </div>

                <!-- Ticket Financial Summary & Action Buttons -->
                <div v-if="activeOrder" class="p-4 border-t border-slate-800 bg-slate-900/95 space-y-3 print:hidden">
                    <div class="space-y-1.5 text-xs text-slate-400 font-mono">
                        <div class="flex justify-between">
                            <span>Subtotal:</span>
                            <span class="text-white font-bold">{{ formatNaira(activeOrder.items?.reduce((s, i) => s + (i.status !== 'voided' ? Number(i.total_price || 0) : 0), 0) || 0) }}</span>
                        </div>
                        <div v-if="activeOrder.settlements && activeOrder.settlements.length > 0" class="flex justify-between text-emerald-400">
                            <span>Settled / Paid:</span>
                            <span>{{ formatNaira(activeOrder.settlements.reduce((s, p) => s + Number(p.amount || 0), 0)) }}</span>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="grid grid-cols-2 gap-2 pt-2">
                        <!-- Fire to Kitchen Button -->
                        <button
                            v-if="activeOrder.status !== 'settled'"
                            @click="fireToKitchen"
                            class="py-3 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5 shadow-sm"
                        >
                            <i class="fa-solid fa-fire text-amber-300"></i>
                            <span>Fire to Kitchen</span>
                        </button>

                        <!-- Settle Bill Button -->
                        <button
                            v-if="activeOrder.status !== 'settled'"
                            @click="openSettleModal"
                            class="py-3 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 font-black rounded-xl text-xs transition flex items-center justify-center gap-1.5 shadow-md"
                        >
                            <i class="fa-solid fa-money-bill-wave"></i>
                            <span>Settle Bill</span>
                        </button>

                        <!-- Split Bill Button -->
                        <button
                            v-if="activeOrder.status !== 'settled' && hasFeature('pos_split_bill')"
                            @click="openSplitModal"
                            class="col-span-2 py-2.5 bg-amber-500/20 hover:bg-amber-500/30 border border-amber-500/40 text-amber-300 font-bold rounded-xl text-xs transition flex items-center justify-center gap-1.5"
                        >
                            <i class="fa-solid fa-scissors"></i>
                            <span>Split Bill (By Guest / By Item)</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: Open New Order -->
    <div v-if="showOpenOrderModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
        <div class="bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-800 text-white">
            <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                <h3 class="text-base font-bold flex items-center gap-2">
                    <i class="fa-solid fa-receipt text-amber-500"></i>
                    <span>Open POS Order Ticket</span>
                </h3>
                <button @click="showOpenOrderModal = false" class="text-slate-400 hover:text-white">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitOpenOrder" class="mt-4 space-y-4 text-xs">
                <!-- Dining Table Selection -->
                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Dining Table (Optional)</label>
                    <select
                        v-model="openOrderForm.pos_table_id"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    >
                        <option value="">No Table (Direct Bar / Takeaway / Room Delivery)</option>
                        <option v-for="table in outlet.tables" :key="table.id" :value="table.id">
                            Table {{ table.label }} (Capacity: {{ table.capacity }}) - {{ table.status }}
                        </option>
                    </select>
                </div>

                <!-- In-house Guest Room Link (for Room Service) -->
                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">In-House Guest Room (Room Service)</label>
                    <select
                        v-model="openOrderForm.reservation_id"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    >
                        <option value="">None (Non-resident / Walk-in Guest)</option>
                        <option v-for="room in occupiedRooms" :key="room.reservation_id" :value="room.reservation_id">
                            Room {{ room.room_number }} — {{ room.guest_name }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Guest / Ticket Identifier</label>
                    <input
                        v-model="openOrderForm.guest_name"
                        type="text"
                        placeholder="e.g. Table 4 / Mr. Johnson"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    />
                </div>

                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Order Notes (Optional)</label>
                    <input
                        v-model="openOrderForm.notes"
                        type="text"
                        placeholder="e.g. Rush order / birthday table"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    />
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-slate-800">
                    <button
                        type="button"
                        @click="showOpenOrderModal = false"
                        class="px-4 py-2 font-semibold text-slate-400 hover:text-white"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="openOrderForm.processing"
                        class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl shadow-sm transition"
                    >
                        Open Order
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Settle Bill -->
    <div v-if="showSettleModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
        <div class="bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-800 text-white">
            <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                <h3 class="text-base font-bold flex items-center gap-2">
                    <i class="fa-solid fa-money-bill-wave text-emerald-500"></i>
                    <span>Settle POS Order #{{ activeOrder?.order_number }}</span>
                </h3>
                <button @click="showSettleModal = false" class="text-slate-400 hover:text-white">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitSettlement" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Payment Method</label>
                    <select
                        v-model="settleForm.method"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs font-semibold"
                    >
                        <option v-for="m in settlementMethods" :key="m.value" :value="m.value">
                            {{ m.label }}
                        </option>
                    </select>
                </div>

                <!-- Bill to Room Dropdown -->
                <div v-if="settleForm.method === 'room_charge'">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Select Active Stay Guest Room *</label>
                    <select
                        v-model="settleForm.reservation_id"
                        required
                        class="w-full px-3 py-2 bg-slate-800 border border-amber-500 rounded-xl text-white text-xs font-bold"
                    >
                        <option value="">-- Select Occupied Room --</option>
                        <option v-for="room in occupiedRooms" :key="room.reservation_id" :value="room.reservation_id">
                            Room {{ room.room_number }} — {{ room.guest_name }}
                        </option>
                    </select>
                    <p class="text-[11px] text-amber-400 mt-1">
                        <i class="fa-solid fa-circle-info mr-1"></i>
                        Charge will post directly to the guest's folio with itemized Nigerian taxes.
                    </p>
                </div>

                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Settlement Amount (₦)</label>
                    <input
                        v-model="settleForm.amount"
                        type="number"
                        step="0.01"
                        min="1"
                        required
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-sm font-mono font-bold"
                    />
                </div>

                <div v-if="settleForm.method === 'bank_transfer'">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Receiving Bank</label>
                    <input
                        v-model="settleForm.bank_name"
                        type="text"
                        placeholder="e.g. Zenith Bank"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    />
                </div>

                <div v-if="['card_terminal', 'bank_transfer'].includes(settleForm.method)">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">
                        {{ settleForm.method === 'card_terminal' ? 'POS Terminal Slip STAN / RRN' : 'Bank Transfer Reference / Session ID' }}
                    </label>
                    <input
                        v-model="settleForm.reference"
                        type="text"
                        placeholder="e.g. 0001928374"
                        class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs font-mono"
                    />
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-slate-800">
                    <button
                        type="button"
                        @click="showSettleModal = false"
                        class="px-4 py-2 font-semibold text-slate-400 hover:text-white"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="settleForm.processing"
                        class="px-5 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 font-black rounded-xl shadow-md transition"
                    >
                        Complete Settlement
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Split Bill -->
    <div v-if="showSplitModal && hasFeature('pos_split_bill')" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
        <div class="bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-800 text-white">
            <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                <h3 class="text-base font-bold flex items-center gap-2">
                    <i class="fa-solid fa-scissors text-amber-400"></i>
                    <span>Split Bill — Order #{{ activeOrder?.order_number }}</span>
                </h3>
                <button @click="showSplitModal = false" class="text-slate-400 hover:text-white">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="submitSplitSettlement" class="mt-4 space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" @click="splitForm.mode = 'guests'" :class="splitForm.mode === 'guests' ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-300'" class="py-2 rounded-xl font-bold transition">
                        By Guest Count
                    </button>
                    <button type="button" @click="splitForm.mode = 'items'" :class="splitForm.mode === 'items' ? 'bg-amber-500 text-slate-950' : 'bg-slate-800 text-slate-300'" class="py-2 rounded-xl font-bold transition">
                        By Specific Items
                    </button>
                </div>

                <div v-if="splitForm.mode === 'guests'">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Number of Guests Splitting</label>
                    <input v-model.number="splitForm.guest_count" type="number" min="2" max="20" required class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-sm font-bold" />
                </div>

                <div v-if="splitForm.mode === 'items'" class="space-y-1.5 max-h-40 overflow-y-auto">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Select Items to Pay Now</label>
                    <label
                        v-for="item in (activeOrder?.items || []).filter(i => i.status !== 'voided')"
                        :key="item.id"
                        class="flex items-center justify-between p-2 rounded-lg bg-slate-800 border border-slate-700 cursor-pointer"
                    >
                        <span class="flex items-center gap-2">
                            <input type="checkbox" :value="item.id" v-model="splitForm.item_ids" class="rounded text-amber-500" />
                            <span>{{ item.quantity }}x {{ item.menu_item?.name }}</span>
                        </span>
                        <span class="font-mono text-amber-300">{{ formatNaira(item.total_price) }}</span>
                    </label>
                </div>

                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Payment Method</label>
                    <select v-model="splitForm.method" class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs font-semibold">
                        <option v-for="m in settlementMethods" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </select>
                </div>

                <div v-if="splitForm.method === 'room_charge'">
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Guest Room</label>
                    <select v-model="splitForm.reservation_id" required class="w-full px-3 py-2 bg-slate-800 border border-amber-500 rounded-xl text-white text-xs font-bold">
                        <option value="">-- Select Occupied Room --</option>
                        <option v-for="room in occupiedRooms" :key="room.reservation_id" :value="room.reservation_id">
                            Room {{ room.room_number }} — {{ room.guest_name }}
                        </option>
                    </select>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="showSplitModal = false" class="px-4 py-2 font-semibold text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" :disabled="splitForm.processing" class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl transition">
                        Record Split Payment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Item Kitchen Prep Note / Modifier -->
    <div v-if="showItemNoteModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-xs">
        <div class="bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-800 text-white">
            <div class="flex items-center justify-between pb-3 border-b border-slate-800">
                <h3 class="text-sm font-bold flex items-center gap-2">
                    <i class="fa-solid fa-note-sticky text-amber-400"></i>
                    <span>Kitchen Note — {{ selectedItemForNote?.menu_item?.name }}</span>
                </h3>
                <button @click="showItemNoteModal = false" class="text-slate-400 hover:text-white"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="saveItemNote" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-semibold uppercase text-slate-400 mb-1">Preparation Instructions / Modifiers</label>
                    <input
                        v-model="currentItemNote"
                        type="text"
                        placeholder="e.g. No pepper, extra plantain, well done, no ice"
                        class="w-full px-3 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white text-xs"
                    />
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                    <button type="button" @click="showItemNoteModal = false" class="px-4 py-2 font-semibold text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl">Save Note</button>
                </div>
            </form>
        </div>
    </div>
</template>
