<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import BookingModal from '@/Pages/Public/Components/BookingModal.vue';
import CartDrawer from '@/Pages/Public/Components/CartDrawer.vue';
import ReservationLookupModal from '@/Pages/Public/Components/ReservationLookupModal.vue';
import ReceiptLookupModal from '@/Pages/Public/Components/ReceiptLookupModal.vue';
import QrScannerModal from '@/Pages/Public/Components/QrScannerModal.vue';
import { usePublicCart } from '@/Composables/usePublicCart';
import { formatNaira } from '@/Utils/naira';
import { useToast } from 'vue-toastification';

const props = defineProps({
    hotel: { type: Object, required: true },
    branches: { type: Array, default: () => [] },
    outlets: { type: Array, default: () => [] },
    roomTypes: { type: Array, default: () => [] },
    banks: { type: Array, default: () => [] },
    initialOutlet: { type: [String, Number, null], default: null },
    initialQuery: { type: String, default: '' },
    initialItem: { type: [String, Number, null], default: null },
});

const toast = useToast();
const { addItem, itemCount } = usePublicCart(props.hotel.slug);

const selectedOutletId = ref(props.initialOutlet ? Number(props.initialOutlet) : null);
const selectedCategoryId = ref(null);
const search = ref(props.initialQuery || '');
const showCartDrawer = ref(false);
const showReservationLookup = ref(false);
const showReceiptLookup = ref(false);
const showQrScanner = ref(false);
const showBookingModal = ref(false);
const bookingRoomTypeId = ref(null);
const canScanQr = computed(() => props.hotel?.features?.qr_code_scanner !== false);
const canBookOnline = computed(() => props.hotel?.features?.online_booking !== false);

const activeOutlet = computed(() => props.outlets.find(o => o.id === selectedOutletId.value) || null);

const openBookingForRoom = (roomTypeId = null) => {
    bookingRoomTypeId.value = roomTypeId;
    showBookingModal.value = true;
};

const copyItemLink = async (item) => {
    if (!item) return;
    const url = `${window.location.origin}${window.location.pathname}?item=${item.id}`;
    try {
        await navigator.clipboard.writeText(url);
        toast.success(`Link for "${item.name}" copied!`);
    } catch {
        toast.info(url);
    }
};

onMounted(() => {
    if (props.initialItem) {
        const targetId = Number(props.initialItem);
        for (const o of props.outlets) {
            for (const c of (o.categories || [])) {
                const match = (c.items || []).find(i => Number(i.id) === targetId);
                if (match) {
                    openItemDetails(match);
                    return;
                }
            }
        }
    }
});

// Item Details Quick-View Modal
const detailItem = ref(null);
const detailQty = ref(1);
const detailNote = ref('');

const openItemDetails = (item) => {
    detailItem.value = item;
    detailQty.value = 1;
    detailNote.value = '';
};

const addDetailToCart = () => {
    if (!detailItem.value || !detailItem.value.is_available) return;
    for (let i = 0; i < detailQty.value; i++) {
        addItem({ ...detailItem.value, notes: detailNote.value });
    }
    toast.success(`Added ${detailQty.value}× ${detailItem.value.name} to cart.`);
    detailItem.value = null;
};

// Call Attendant Modal (Quick-Dock)
const showAttendantModal = ref(false);
const attendantLocation = ref('');
const attendantName = ref('');
const attendantNote = ref('');
const callingAttendant = ref(false);

const submitAttendantCall = async () => {
    if (!attendantLocation.value.trim()) return;
    callingAttendant.value = true;
    try {
        const { data } = await axios.post(route('public.api.call-attendant', props.hotel.slug), {
            location_label: attendantLocation.value,
            guest_name: attendantName.value || null,
            request_note: attendantNote.value || 'Assistance requested',
        });
        toast.success(data.message || 'Attendant notified!');
        showAttendantModal.value = false;
        attendantLocation.value = '';
        attendantNote.value = '';
    } catch {
        toast.error('Could not reach attendant right now.');
    } finally {
        callingAttendant.value = false;
    }
};

const jumpToOutletType = (type) => {
    const match = props.outlets.find(o => o.type === type);
    selectedOutletId.value = match ? match.id : null;
    selectedCategoryId.value = null;
};

const onQrScanned = (value) => {
    showQrScanner.value = false;
    search.value = value;
    toast.info(`Scanned: ${value}`);
};

const allCategories = computed(() => {
    const list = [];
    for (const o of props.outlets) {
        if (selectedOutletId.value && o.id !== selectedOutletId.value) continue;
        for (const c of (o.categories || [])) {
            list.push({ ...c, outlet_name: o.name });
        }
    }
    return list;
});

const filteredCategories = computed(() => {
    const q = search.value.trim().toLowerCase();
    return allCategories.value
        .filter(c => !selectedCategoryId.value || c.id === selectedCategoryId.value)
        .map(c => ({
            ...c,
            items: (c.items || []).filter(i => !q || i.name.toLowerCase().includes(q) || (i.description || '').toLowerCase().includes(q)),
        }))
        .filter(c => c.items.length > 0);
});

const addToCart = (item) => {
    if (!item.is_available) {
        toast.error(`${item.name} is currently sold out.`);
        return;
    }
    addItem(item);
    toast.success(`Added ${item.name} to cart.`);
};
</script>

<template>
    <Head :title="`Menu & Services — ${hotel.name}`" />

    <PublicLayout
        :hotel="hotel"
        :branches="branches"
        :is-menu-page="true"
        @open-booking="$inertia.visit(route('storefront.branch', hotel.slug) + '#rooms')"
        @open-reservation-lookup="showReservationLookup = true"
        @open-receipt-lookup="showReceiptLookup = true"
        @open-cart="showCartDrawer = true"
    >
        <template #default="{ isDark }">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 pb-24 space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <Link :href="route('storefront.branch', hotel.slug)" class="text-xs font-bold opacity-60 hover:opacity-100">
                            &larr; Back to {{ hotel.name }}
                        </Link>
                        <h1 class="text-2xl sm:text-3xl font-black mt-1">Dining, Bar &amp; Services Menu</h1>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <div class="relative flex-1 sm:w-72">
                            <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-xs opacity-50"></i>
                            <input
                                v-model="search"
                                type="text"
                                placeholder="Search menu items..."
                                :class="isDark ? 'bg-[#13111c] border-white/10 text-white' : 'bg-white border-slate-200 text-slate-900'"
                                class="w-full pl-9 pr-4 py-2.5 rounded-full border text-xs focus:outline-none focus:ring-2 focus:ring-[#b3000f]"
                            />
                        </div>
                        <button
                            v-if="canScanQr"
                            type="button"
                            @click="showQrScanner = true"
                            :class="isDark ? 'bg-[#1a1726] border-white/10 text-white' : 'bg-white border-slate-200 text-slate-800'"
                            class="px-3.5 py-2.5 rounded-full border text-xs font-bold flex items-center gap-1.5 hover:border-[#b3000f] transition shrink-0"
                            title="Scan QR / Barcode"
                        >
                            <i class="fa-solid fa-qrcode text-[#d10e1e]"></i>
                            <span class="hidden sm:inline">Scan</span>
                        </button>
                    </div>
                </div>

                <!-- Outlet Filter Pills -->
                <div class="flex items-center gap-2 overflow-x-auto pb-1 text-xs font-bold">
                    <button
                        type="button"
                        @click="selectedOutletId = null; selectedCategoryId = null"
                        :class="!selectedOutletId && !selectedCategoryId ? 'bg-[#b3000f] text-white' : (isDark ? 'bg-[#1a1726] text-[#cbc8dc]' : 'bg-white border border-slate-200 text-slate-700')"
                        class="px-4 py-2 rounded-full whitespace-nowrap transition"
                    >
                        All
                    </button>
                    <button
                        v-for="o in outlets"
                        :key="o.id"
                        type="button"
                        @click="selectedOutletId = o.id; selectedCategoryId = null"
                        :class="selectedOutletId === o.id ? 'bg-[#b3000f] text-white' : (isDark ? 'bg-[#1a1726] text-[#cbc8dc]' : 'bg-white border border-slate-200 text-slate-700')"
                        class="px-4 py-2 rounded-full whitespace-nowrap transition"
                    >
                        {{ o.name }}
                    </button>
                </div>

                <!-- Active Department Filter Banner -->
                <div
                    v-if="activeOutlet"
                    :class="isDark ? 'bg-[#1a1726] border-white/10 text-[#ecebf6]' : 'bg-slate-100 border-slate-200 text-slate-800'"
                    class="px-4 py-3 rounded-2xl border flex flex-wrap items-center justify-between gap-2 text-xs"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="px-2 py-0.5 rounded-full bg-primary/15 text-primary text-[10px] font-black uppercase">
                            {{ activeOutlet.type.replace('_', ' ') }}
                        </span>
                        <span class="font-bold">Showing <strong>{{ activeOutlet.name }}</strong> only</span>
                        <span v-if="activeOutlet.description" class="hidden sm:inline opacity-65 truncate">&mdash; {{ activeOutlet.description }}</span>
                    </div>
                    <button
                        type="button"
                        @click="selectedOutletId = null; selectedCategoryId = null"
                        class="px-3 py-1 rounded-full bg-primary hover:bg-primary-dark text-white text-[11px] font-bold transition shrink-0 cursor-pointer"
                    >
                        Show everything
                    </button>
                </div>

                <!-- Grouped Product Grid with Photos & Details -->
                <div v-for="cat in filteredCategories" :key="cat.id" class="space-y-4">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-[#d10e1e]"></span>
                        <h2 class="text-xs font-black uppercase tracking-[0.2em]">{{ cat.name }}</h2>
                        <span class="text-[11px] opacity-50">({{ cat.outlet_name }})</span>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                        <div
                            v-for="item in cat.items"
                            :key="item.id"
                            :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200 shadow-xs'"
                            class="relative rounded-2xl border overflow-hidden flex flex-col justify-between"
                        >
                            <!-- Square Product Photo -->
                            <div class="relative h-36 bg-gradient-to-br from-[#1f1b2e] to-[#0b0a12] overflow-hidden cursor-pointer" @click="openItemDetails(item)">
                                <img
                                    v-if="item.image_path"
                                    :src="`/storage/${item.image_path}`"
                                    :alt="item.name"
                                    loading="lazy"
                                    decoding="async"
                                    :class="{ 'opacity-35 grayscale': !item.is_available }"
                                    class="w-full h-full object-cover hover:scale-105 transition duration-300"
                                />
                                <div v-else class="w-full h-full flex items-center justify-center text-white/20 text-3xl">
                                    <i class="fa-solid fa-utensils"></i>
                                </div>
                                <div
                                    v-if="!item.is_available"
                                    class="absolute inset-0 flex items-center justify-center bg-black/50"
                                >
                                    <span class="px-3 py-1 rounded bg-rose-600 text-white text-[10px] font-black uppercase tracking-widest -rotate-6 shadow">
                                        SOLD OUT
                                    </span>
                                </div>
                            </div>

                            <div class="p-3.5 flex-1 flex flex-col justify-between gap-2.5">
                                <div>
                                    <h3 class="text-xs sm:text-sm font-extrabold leading-snug line-clamp-2">{{ item.name }}</h3>
                                    <div class="text-sm font-black font-mono text-[#e11d2e] mt-1">{{ formatNaira(item.price) }}</div>
                                </div>

                                <div class="flex items-center gap-1.5 pt-1">
                                    <button
                                        type="button"
                                        @click="openItemDetails(item)"
                                        :class="isDark ? 'bg-white/5 hover:bg-white/15 text-[#cbc8dc]' : 'bg-slate-100 hover:bg-slate-200 text-slate-700'"
                                        class="flex-1 py-1.5 rounded-full text-[11px] font-bold transition"
                                    >
                                        Details
                                    </button>
                                    <button
                                        type="button"
                                        :disabled="!item.is_available"
                                        @click="addToCart(item)"
                                        class="px-3 py-1.5 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] text-white text-[11px] font-bold transition disabled:opacity-35"
                                    >
                                        +
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="filteredCategories.length === 0" class="text-center py-20 opacity-50 text-sm">
                    No matching menu or service items found.
                </div>

                <!-- Rooms Strip: Book a Stay with Your Order -->
                <section v-if="canBookOnline && roomTypes.length > 0" class="pt-6 border-t border-white/10 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-[0.2em] text-primary">Accommodation</span>
                            <h2 class="text-lg font-black">Book a Stay at {{ hotel.name }}</h2>
                        </div>
                        <button
                            type="button"
                            @click="openBookingForRoom()"
                            class="px-4 py-2 rounded-full bg-primary hover:bg-primary-dark text-white text-xs font-bold transition cursor-pointer"
                        >
                            Reserve a Room
                        </button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div
                            v-for="rt in roomTypes.slice(0, 4)"
                            :key="rt.id"
                            :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200 shadow-xs'"
                            class="rounded-2xl border overflow-hidden flex flex-col justify-between"
                        >
                            <div class="h-32 bg-[#1a1726] overflow-hidden">
                                <img
                                    v-if="rt.images?.length"
                                    :src="`/storage/${rt.images[0]}`"
                                    :alt="rt.name"
                                    loading="lazy"
                                    class="w-full h-full object-cover"
                                />
                                <div v-else class="w-full h-full flex items-center justify-center text-white/25 text-3xl">
                                    <i class="fa-solid fa-bed"></i>
                                </div>
                            </div>
                            <div class="p-3.5 space-y-2">
                                <div class="font-extrabold text-xs truncate">{{ rt.name }}</div>
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-black text-sm text-[#e11d2e]">{{ formatNaira(rt.base_rate) }}<span class="text-[10px] opacity-60 font-normal">/night</span></span>
                                    <button
                                        type="button"
                                        @click="openBookingForRoom(rt.id)"
                                        class="px-3 py-1 rounded-full bg-primary hover:bg-primary-dark text-white text-[10px] font-bold transition cursor-pointer"
                                    >
                                        Book
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Floating Bottom Quick-Dock (with Book Now) -->
            <div class="fixed bottom-5 left-1/2 -translate-x-1/2 z-30 flex items-center gap-2 px-3 py-2 rounded-full bg-[#13111c]/95 border border-white/15 shadow-2xl backdrop-blur-md text-white">
                <button type="button" @click="jumpToOutletType('bar')" class="w-10 h-10 rounded-full hover:bg-white/10 flex items-center justify-center text-sm cursor-pointer" title="Bar & Drinks">
                    <i class="fa-solid fa-martini-glass-citrus text-amber-400"></i>
                </button>
                <button type="button" @click="jumpToOutletType('restaurant')" class="w-10 h-10 rounded-full hover:bg-white/10 flex items-center justify-center text-sm cursor-pointer" title="Kitchen & Food">
                    <i class="fa-solid fa-bowl-food text-emerald-400"></i>
                </button>
                <button type="button" @click="showAttendantModal = true" class="w-10 h-10 rounded-full hover:bg-white/10 flex items-center justify-center text-sm cursor-pointer" title="Call Attendant">
                    <i class="fa-solid fa-bell-concierge text-sky-400"></i>
                </button>
                <button
                    v-if="canBookOnline"
                    type="button"
                    @click="openBookingForRoom()"
                    class="px-3.5 h-10 rounded-full bg-primary hover:bg-primary-dark text-white text-[11px] font-black flex items-center gap-1.5 transition cursor-pointer"
                    title="Book a Room"
                >
                    <i class="fa-solid fa-bed"></i>
                    <span class="hidden sm:inline">Book Room</span>
                </button>
                <button type="button" @click="showCartDrawer = true" class="relative w-10 h-10 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] flex items-center justify-center text-sm cursor-pointer" title="Open Cart">
                    <i class="fa-solid fa-bag-shopping"></i>
                    <span v-if="itemCount > 0" class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-emerald-400 text-slate-950 text-[10px] font-black flex items-center justify-center">
                        {{ itemCount }}
                    </span>
                </button>
            </div>
        </template>
    </PublicLayout>

    <!-- Quick-View Item Details Modal -->
    <div v-if="detailItem" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
        <div class="bg-[#13111c] text-[#ecebf6] border border-white/10 rounded-3xl max-w-md w-full overflow-hidden shadow-2xl">
            <div class="relative h-52 bg-[#1a1726]">
                <img v-if="detailItem.image_path" :src="`/storage/${detailItem.image_path}`" :alt="detailItem.name" class="w-full h-full object-cover" />
                <div v-else class="w-full h-full flex items-center justify-center text-white/20 text-5xl"><i class="fa-solid fa-utensils"></i></div>
                <button type="button" @click="copyItemLink(detailItem)" class="absolute top-3 left-3 px-2.5 py-1.5 rounded-full bg-black/65 hover:bg-black/85 text-white text-[10px] font-bold flex items-center gap-1 cursor-pointer">
                    <i class="fa-solid fa-link"></i> Copy Link
                </button>
                <button type="button" @click="detailItem = null" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-black/60 text-white flex items-center justify-center cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-6 space-y-4 text-xs">
                <div>
                    <h3 class="text-lg font-black">{{ detailItem.name }}</h3>
                    <div class="text-lg font-black font-mono text-[#ff4d5a] mt-0.5">{{ formatNaira(detailItem.price) }}</div>
                    <p class="text-[#cbc8dc] mt-2 leading-relaxed">{{ detailItem.description || 'Prepared fresh by our culinary team.' }}</p>
                </div>
                <input v-model="detailNote" type="text" placeholder="Optional prep note (e.g. No pepper, extra plantain)" class="w-full px-3.5 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2 bg-[#1a1726] rounded-full px-2 py-1 border border-white/10">
                        <button type="button" @click="detailQty = Math.max(1, detailQty - 1)" class="w-7 h-7 rounded-full hover:bg-white/10 font-bold">-</button>
                        <span class="font-mono font-bold w-6 text-center">{{ detailQty }}</span>
                        <button type="button" @click="detailQty++" class="w-7 h-7 rounded-full hover:bg-white/10 font-bold">+</button>
                    </div>
                    <button
                        type="button"
                        :disabled="!detailItem.is_available"
                        @click="addDetailToCart"
                        class="flex-1 py-2.5 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] text-white font-black transition disabled:opacity-40"
                    >
                        {{ detailItem.is_available ? `Add · ${formatNaira(Number(detailItem.price) * detailQty)}` : 'Sold Out' }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Call Attendant Modal -->
    <div v-if="showAttendantModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
        <div class="bg-[#13111c] text-[#ecebf6] border border-white/10 rounded-3xl max-w-md w-full p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-white/10">
                <h3 class="text-base font-black flex items-center gap-2">
                    <i class="fa-solid fa-bell-concierge text-sky-400"></i>
                    <span>Call an Attendant</span>
                </h3>
                <button type="button" @click="showAttendantModal = false" class="w-8 h-8 rounded-full bg-white/5 flex items-center justify-center"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="submitAttendantCall" class="space-y-3">
                <input v-model="attendantLocation" type="text" required placeholder="Your Room # or Table # (e.g. Room 204 or Table T-3) *" class="w-full px-3.5 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <input v-model="attendantName" type="text" placeholder="Your Name (optional)" class="w-full px-3.5 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <input v-model="attendantNote" type="text" placeholder="How can we help? (e.g. Need ice, bill please, extra towels)" class="w-full px-3.5 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <button type="submit" :disabled="callingAttendant" class="w-full py-3 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] text-white font-black uppercase tracking-wider transition">
                    {{ callingAttendant ? 'Notifying Staff...' : 'Send Request Now' }}
                </button>
            </form>
        </div>
    </div>

    <BookingModal
        v-if="showBookingModal"
        :hotel="hotel"
        :room-types="roomTypes"
        :banks="banks"
        :initial-room-type-id="bookingRoomTypeId"
        @close="showBookingModal = false"
    />
    <QrScannerModal v-if="canScanQr && showQrScanner" @close="showQrScanner = false" @scanned="onQrScanned" />
    <CartDrawer v-if="showCartDrawer" :hotel="hotel" @close="showCartDrawer = false" />
    <ReservationLookupModal v-if="showReservationLookup" :hotel="hotel" @close="showReservationLookup = false" />
    <ReceiptLookupModal v-if="showReceiptLookup" :hotel="hotel" @close="showReceiptLookup = false" />
</template>
