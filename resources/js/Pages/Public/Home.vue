<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import BookingModal from '@/Pages/Public/Components/BookingModal.vue';
import ReservationLookupModal from '@/Pages/Public/Components/ReservationLookupModal.vue';
import ReceiptLookupModal from '@/Pages/Public/Components/ReceiptLookupModal.vue';
import CartDrawer from '@/Pages/Public/Components/CartDrawer.vue';
import QrScannerModal from '@/Pages/Public/Components/QrScannerModal.vue';
import { usePublicCart } from '@/Composables/usePublicCart';
import { formatNaira } from '@/Utils/naira';
import { useToast } from 'vue-toastification';

const props = defineProps({
    hotel: { type: Object, required: true },
    branches: { type: Array, default: () => [] },
    roomTypes: { type: Array, default: () => [] },
    outlets: { type: Array, default: () => [] },
    featuredItems: { type: Array, default: () => [] },
    banks: { type: Array, default: () => [] },
});

const toast = useToast();
const { addItem } = usePublicCart(props.hotel.slug);

// Hero Carousel
const defaultCovers = [
    { gradient: 'from-[#1f0a10] via-[#13111c] to-[#0b0a12]', headline: 'Comfort Designed Around You', sub: 'Thoughtfully styled suites, warm hospitality, and effortless check-in.' },
    { gradient: 'from-[#0e1b2a] via-[#13111c] to-[#0b0a12]', headline: 'Freshly Prepared Dining & Drinks', sub: 'Enjoy chef-crafted meals, chilled cocktails, and prompt room delivery.' },
    { gradient: 'from-[#1a1329] via-[#13111c] to-[#0b0a12]', headline: 'Book Direct with Instant Confirmation', sub: 'Transparent nightly rates, secure online checkout, and 24/7 front desk support.' },
];
const currentSlide = ref(0);
const isVideoSlide = (path) => /\.(mp4|webm)$/i.test(String(path || ''));
const activeCoverPath = computed(() => {
    if (!props.hotel.cover_images?.length) return null;
    return props.hotel.cover_images[currentSlide.value % props.hotel.cover_images.length];
});
const heroPosterUrl = computed(() => {
    const firstImg = (props.hotel.cover_images || []).find((p) => !isVideoSlide(p));
    if (firstImg) return `/storage/${firstImg}`;
    const rtImg = (props.roomTypes || []).find((rt) => rt.images?.length)?.images?.[0];
    return rtImg ? `/storage/${rtImg}` : undefined;
});
let slideTimer = null;

onMounted(() => {
    slideTimer = setInterval(() => {
        const count = props.hotel.cover_images?.length || defaultCovers.length;
        if (count > 1) {
            currentSlide.value = (currentSlide.value + 1) % count;
        }
    }, 5500);

    // Detect Paystack / Flutterwave callback (?booked=RES-...&reference=PSK-... or tx_ref=FLW-...&transaction_id=...)
    const params = new URLSearchParams(window.location.search);
    const bookedRef = (params.get('booked') || '').trim();
    const gatewayStatus = (params.get('status') || '').toLowerCase();
    const payRef = params.get('reference') || params.get('trxref') || params.get('tx_ref') || '';
    const txId = params.get('transaction_id') || '';

    if (bookedRef) {
        params.delete('booked');
        params.delete('trxref');
        params.delete('reference');
        params.delete('tx_ref');
        params.delete('status');
        params.delete('transaction_id');
        const cleanQuery = params.toString();
        const cleanUrl = window.location.pathname + (cleanQuery ? `?${cleanQuery}` : '');

        // Preserve Inertia's history.state while updating its URL so Inertia never restores ?booked=... on refresh
        try {
            const nextState = window.history.state && typeof window.history.state === 'object'
                ? { ...window.history.state, url: cleanUrl }
                : {};
            window.history.replaceState(nextState, '', cleanUrl);
        } catch {
            window.history.replaceState({}, '', cleanUrl);
        }

        // Prevent re-showing the confirmation popup if the user refreshes or revisits an old ?booked= URL
        const ACK_KEY = 'hotelms_ack_booked_refs';
        let ackedRefs = [];
        try {
            ackedRefs = JSON.parse(window.localStorage.getItem(ACK_KEY) || '[]');
            if (!Array.isArray(ackedRefs)) ackedRefs = [];
        } catch {
            ackedRefs = [];
        }

        const alreadyShown = ackedRefs.includes(bookedRef);
        const markRefShown = () => {
            try {
                const updated = [...new Set([...ackedRefs, bookedRef])].slice(-25);
                window.localStorage.setItem(ACK_KEY, JSON.stringify(updated));
            } catch {
                // Ignore storage errors
            }
        };

        if (!alreadyShown) {
            if (['cancelled', 'failed', 'error'].includes(gatewayStatus)) {
                markRefShown();
                returnedBookingFailed.value = bookedRef;
                returnedBookingFailedMsg.value = 'Your online payment was cancelled or failed, so your booking is not confirmed.';
            } else if (payRef || txId) {
                // Verify payment directly with Paystack / Flutterwave server-to-server and record it immediately
                verifyingPayment.value = true;
                axios.post(route('public.api.bookings.verify-payment', props.hotel.slug), {
                    reference: payRef || null,
                    transaction_id: txId || null,
                })
                    .then(({ data }) => {
                        markRefShown();
                        returnedBookingRef.value = data.reservation_number || bookedRef;
                        returnedBookingAmount.value = data.amount_paid ?? null;
                        toast.success(data.message || 'Payment verified and booking confirmed!');
                    })
                    .catch((err) => {
                        markRefShown();
                        returnedBookingFailed.value = bookedRef;
                        returnedBookingFailedMsg.value = err.response?.data?.message || 'We could not verify your online payment. If you were debited, please contact reception with your receipt.';
                    })
                    .finally(() => {
                        verifyingPayment.value = false;
                    });
            } else {
                markRefShown();
                returnedBookingRef.value = bookedRef;
            }
        }
    }
});
onUnmounted(() => {
    if (slideTimer) clearInterval(slideTimer);
});

// Room card photo slide state
const roomSlideIndex = ref({});
const nextRoomSlide = (rtId, len) => {
    roomSlideIndex.value[rtId] = ((roomSlideIndex.value[rtId] || 0) + 1) % len;
};

// Search bar
const searchQuery = ref('');
const submitSearch = () => {
    if (!searchQuery.value.trim()) return;
    router.visit(route('storefront.branch.menu', { hotel: props.hotel.slug, q: searchQuery.value.trim() }));
};

// Availability filter
const formatLocalDate = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDaysLocal = (dateStr, days) => {
    const [y, m, d] = dateStr.split('-').map(Number);
    return formatLocalDate(new Date(y, m - 1, d + days));
};
const todayDate = new Date();
const today = formatLocalDate(todayDate);
const tomorrow = addDaysLocal(today, 1);
const maxAdvanceDays = computed(() => Number(props.hotel?.max_advance_booking_days ?? 30));
const maxStayNights = computed(() => Number(props.hotel?.max_online_stay_nights ?? 30));
const maxCheckInDate = computed(() => (maxAdvanceDays.value > 0 ? addDaysLocal(today, maxAdvanceDays.value) : null));
const maxCheckOutDate = computed(() => (filterArrival.value && maxStayNights.value > 0 ? addDaysLocal(filterArrival.value, maxStayNights.value) : null));

const filterArrival = ref(today);
const filterDeparture = ref(tomorrow);
const filterGuests = ref(2);
const availabilityMap = ref(null);
const checkingAvailability = ref(false);
const returnedBookingRef = ref('');
const returnedBookingAmount = ref(null);
const returnedBookingFailed = ref('');
const returnedBookingFailedMsg = ref('');
const verifyingPayment = ref(false);

const copyReturnedRef = async () => {
    if (!returnedBookingRef.value) return;
    try {
        await navigator.clipboard.writeText(returnedBookingRef.value);
        toast.success(`Reference ${returnedBookingRef.value} copied!`);
    } catch {
        toast.info(`Reference: ${returnedBookingRef.value}`);
    }
};

const checkDatesAvailability = async () => {
    if (!filterArrival.value || !filterDeparture.value || filterArrival.value >= filterDeparture.value) {
        toast.error('Departure date must be after arrival date.');
        return;
    }
    if (maxCheckInDate.value && filterArrival.value > maxCheckInDate.value) {
        toast.error(`Online check-in is open up to ${maxAdvanceDays.value} days ahead (through ${maxCheckInDate.value}).`);
        return;
    }
    const nights = Math.round((new Date(filterDeparture.value) - new Date(filterArrival.value)) / 86400000);
    if (maxStayNights.value > 0 && nights > maxStayNights.value) {
        toast.error(`Online bookings are limited to ${maxStayNights.value} nights per stay.`);
        return;
    }
    checkingAvailability.value = true;
    try {
        const { data } = await axios.get(route('public.api.availability', props.hotel.slug), {
            params: { arrival_date: filterArrival.value, departure_date: filterDeparture.value },
        });
        availabilityMap.value = data.room_type_availability || {};
    } catch {
        toast.error('Unable to check live availability right now.');
    } finally {
        checkingAvailability.value = false;
    }
};

const filteredRoomTypes = computed(() => {
    return props.roomTypes.filter((rt) => Number(rt.max_occupancy || 1) >= Number(filterGuests.value || 1));
});

const canScanQr = computed(() => props.hotel?.features?.qr_code_scanner !== false);

// Modals
const showBookingModal = ref(false);
const preselectedRoomTypeId = ref(null);
const showReservationLookup = ref(false);
const showReceiptLookup = ref(false);
const showCartDrawer = ref(false);
const showQrScanner = ref(false);

const onQrScanned = (code) => {
    showQrScanner.value = false;
    router.visit(route('storefront.branch.menu', { hotel: props.hotel.slug, q: code }));
};

const openBookingForRoom = (roomTypeId = null) => {
    preselectedRoomTypeId.value = roomTypeId;
    showBookingModal.value = true;
};

const quickAddProduct = (item) => {
    addItem(item);
    toast.success(`Added ${item.name} to cart.`);
};

const whatsappNumber = computed(() => (props.hotel.social_links?.whatsapp || props.hotel.phone || '').replace(/[^0-9]/g, ''));
const mapsUrl = computed(() => props.hotel.social_links?.maps_url || `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(props.hotel.name + ' ' + (props.hotel.address || ''))}`);
const canOrderMenu = computed(() => props.hotel.features?.online_menu_ordering !== false);

const shareStorefront = () => {
    if (navigator.share) {
        navigator.share({ title: props.hotel.name, url: window.location.href });
    } else if (navigator.clipboard) {
        navigator.clipboard.writeText(window.location.href);
        toast.info('Hotel link copied to clipboard!');
    }
};
</script>

<template>
    <Head :title="`${hotel.name} â€” Book Rooms, Dining & Services`" />

    <PublicLayout
        :hotel="hotel"
        :branches="branches"
        @open-booking="openBookingForRoom()"
        @open-reservation-lookup="showReservationLookup = true"
        @open-receipt-lookup="showReceiptLookup = true"
        @open-cart="showCartDrawer = true"
    >
        <template #default="{ isDark }">
            <div class="max-w-7xl mx-auto px-3.5 sm:px-6 pt-4 sm:pt-6 space-y-10 sm:space-y-14">

                <!-- 1. HERO CARD -->
                <section :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200 shadow-lg'" class="rounded-2xl sm:rounded-3xl border overflow-hidden">
                    <!-- Top Carousel Banner -->
                    <div class="relative h-52 sm:h-72 md:h-80 overflow-hidden">
                        <template v-if="activeCoverPath">
                            <video
                                v-if="isVideoSlide(activeCoverPath)"
                                :key="activeCoverPath"
                                :src="`/storage/${activeCoverPath}`"
                                :poster="heroPosterUrl"
                                preload="metadata"
                                autoplay
                                muted
                                loop
                                playsinline
                                class="w-full h-full object-cover"
                            ></video>
                            <img
                                v-else
                                :src="`/storage/${activeCoverPath}`"
                                :alt="hotel.name"
                                fetchpriority="high"
                                decoding="async"
                                class="w-full h-full object-cover transition-all duration-700"
                            />
                            <div class="absolute inset-0 bg-gradient-to-t from-[#0b0a12] via-[#0b0a12]/30 to-transparent pointer-events-none"></div>
                        </template>
                        <template v-else>
                            <div :class="`bg-gradient-to-br ${defaultCovers[currentSlide % defaultCovers.length].gradient}`" class="w-full h-full flex flex-col items-center justify-center text-center px-6 text-white">
                                <span class="text-[11px] font-bold uppercase tracking-[0.25em] text-primary mb-2">Welcome to {{ hotel.name }}</span>
                                <h2 class="text-3xl sm:text-5xl font-serif italic font-bold tracking-tight">
                                    {{ defaultCovers[currentSlide % defaultCovers.length].headline }}
                                </h2>
                                <p class="text-xs sm:text-sm text-[#cbc8dc] mt-2 max-w-lg">
                                    {{ defaultCovers[currentSlide % defaultCovers.length].sub }}
                                </p>
                            </div>
                        </template>

                        <!-- Slide Dots -->
                        <div class="absolute bottom-4 right-5 flex items-center gap-1.5">
                            <button
                                v-for="idx in (hotel.cover_images?.length || defaultCovers.length)"
                                :key="idx"
                                type="button"
                                @click="currentSlide = idx - 1"
                                :class="currentSlide === idx - 1 ? 'w-6 bg-primary' : 'w-2 bg-white/40'"
                                class="h-2 rounded-full transition-all"
                            />
                        </div>
                    </div>

                    <!-- Bottom 2-Column Identity & CTAs -->
                    <div class="p-4 sm:p-8 grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6 items-center">
                        <div class="lg:col-span-7 space-y-2.5 sm:space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-xl sm:text-3xl font-black uppercase tracking-tight leading-tight">{{ hotel.name }}</h1>
                                <span
                                    :class="isDark ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' : 'bg-emerald-50 text-emerald-700 border-emerald-200'"
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border"
                                >
                                    Best Rate Guarantee Â· Instant Booking
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 text-xs opacity-80">
                                <i class="fa-solid fa-location-dot text-primary"></i>
                                <span>{{ hotel.address }}</span>
                                <a :href="mapsUrl" target="_blank" :class="isDark ? 'bg-[#1a1726] border-white/10 hover:border-primary' : 'bg-slate-100 border-slate-200'" class="px-2.5 py-1 rounded-full border text-[11px] font-bold transition">
                                    Directions
                                </a>
                            </div>

                            <p class="border-l-2 border-primary pl-3 italic font-serif text-sm sm:text-base opacity-85">
                                {{ hotel.tagline }}
                            </p>
                        </div>

                        <div class="lg:col-span-5 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    v-if="canOrderMenu"
                                    :href="route('storefront.branch.menu', hotel.slug)"
                                    class="flex-1 sm:flex-none text-center px-4 sm:px-5 py-2.5 rounded-full bg-primary hover:bg-primary-dark text-white text-xs font-extrabold shadow-md transition whitespace-nowrap"
                                >
                                    View Menu
                                </Link>
                                <button
                                    type="button"
                                    @click="openBookingForRoom()"
                                    :class="isDark ? 'bg-[#1a1726] hover:bg-[#242034] border-white/15 text-white' : 'bg-slate-900 hover:bg-slate-800 text-white border-slate-900'"
                                    class="flex-1 sm:flex-none text-center px-4 sm:px-5 py-2.5 rounded-full border text-xs font-extrabold transition whitespace-nowrap cursor-pointer"
                                >
                                    Book A Room
                                </button>
                                <div class="flex items-center gap-1.5">
                                    <a :href="`tel:${hotel.phone}`" :class="isDark ? 'bg-[#1a1726] border-white/10' : 'bg-slate-100 border-slate-200'" class="w-9 h-9 rounded-full border flex items-center justify-center hover:text-primary transition shrink-0" title="Call">
                                        <i class="fa-solid fa-phone text-xs"></i>
                                    </a>
                                    <a v-if="whatsappNumber" :href="`https://wa.me/${whatsappNumber}`" target="_blank" :class="isDark ? 'bg-[#1a1726] border-white/10' : 'bg-slate-100 border-slate-200'" class="w-9 h-9 rounded-full border flex items-center justify-center hover:text-emerald-400 transition shrink-0" title="WhatsApp">
                                        <i class="fa-brands fa-whatsapp text-sm"></i>
                                    </a>
                                    <button type="button" @click="shareStorefront" :class="isDark ? 'bg-[#1a1726] border-white/10' : 'bg-slate-100 border-slate-200'" class="w-9 h-9 rounded-full border flex items-center justify-center hover:text-primary transition shrink-0 cursor-pointer" title="Share">
                                        <i class="fa-solid fa-share-nodes text-xs"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Live Search + QR Scan Bar -->
                            <form v-if="canOrderMenu" @submit.prevent="submitSearch" class="flex items-center gap-2">
                                <div class="relative flex-1">
                                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-3 text-xs opacity-50"></i>
                                    <input
                                        v-model="searchQuery"
                                        type="text"
                                        placeholder="Search dishes, drinks, or hotel services..."
                                        :class="isDark ? 'bg-[#0b0a12] border-white/10 text-white placeholder-white/40' : 'bg-slate-50 border-slate-300 text-slate-900 placeholder-slate-400'"
                                        class="w-full pl-9 pr-16 py-2.5 rounded-full border text-xs focus:outline-none focus:ring-2 focus:ring-primary"
                                    />
                                    <button type="submit" class="absolute right-1.5 top-1.5 px-3 py-1 rounded-full bg-primary text-white text-[11px] font-bold">
                                        Go
                                    </button>
                                </div>
                                <button
                                    v-if="canScanQr"
                                    type="button"
                                    @click="showQrScanner = true"
                                    :class="isDark ? 'bg-[#1a1726] border-white/10 text-white' : 'bg-slate-100 border-slate-200 text-slate-800'"
                                    class="px-3.5 py-2.5 rounded-full border text-xs font-bold flex items-center gap-1.5 hover:border-primary transition shrink-0"
                                    title="Scan QR / Barcode"
                                >
                                    <i class="fa-solid fa-qrcode text-primary"></i>
                                    <span>Scan</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </section>

                <!-- 2. AVAILABLE ROOMS SECTION (#rooms) -->
                <section id="rooms" class="space-y-6">
                    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                        <div>
                            <span class="text-[11px] font-black uppercase tracking-[0.2em] text-primary">Accommodations</span>
                            <h2 class="text-2xl sm:text-3xl font-black mt-0.5">Suites &amp; Guest Rooms</h2>
                        </div>

                        <!-- Compact Live Availability Filter Bar (Clean 2x2 grid on mobile, inline bar on sm+) -->
                        <div
                            :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200 shadow-xs'"
                            class="w-full md:w-auto p-3 sm:p-2.5 rounded-2xl border grid grid-cols-2 sm:flex sm:flex-wrap sm:items-center gap-2 text-xs"
                        >
                            <div class="min-w-0">
                                <span class="block sm:hidden text-[10px] font-bold uppercase opacity-55 mb-0.5">Check-In</span>
                                <input
                                    v-model="filterArrival"
                                    :min="today"
                                    :max="maxCheckInDate || undefined"
                                    type="date"
                                    :style="{ colorScheme: isDark ? 'dark' : 'light' }"
                                    :class="isDark ? 'bg-[#1a1726] border-white/10 text-white' : 'bg-slate-50 border-slate-300 text-slate-900'"
                                    class="w-full sm:w-auto px-2.5 py-2 sm:py-1.5 rounded-xl border text-xs font-medium"
                                />
                            </div>
                            <span :class="isDark ? 'text-white/40' : 'text-slate-400'" class="hidden sm:inline">&rarr;</span>
                            <div class="min-w-0">
                                <span class="block sm:hidden text-[10px] font-bold uppercase opacity-55 mb-0.5">Check-Out</span>
                                <input
                                    v-model="filterDeparture"
                                    :min="filterArrival"
                                    :max="maxCheckOutDate || undefined"
                                    type="date"
                                    :style="{ colorScheme: isDark ? 'dark' : 'light' }"
                                    :class="isDark ? 'bg-[#1a1726] border-white/10 text-white' : 'bg-slate-50 border-slate-300 text-slate-900'"
                                    class="w-full sm:w-auto px-2.5 py-2 sm:py-1.5 rounded-xl border text-xs font-medium"
                                />
                            </div>
                            <select
                                v-model.number="filterGuests"
                                :class="isDark ? 'bg-[#1a1726] border-white/10 text-white' : 'bg-slate-50 border-slate-300 text-slate-900'"
                                class="w-full sm:w-auto px-2.5 py-2 sm:py-1.5 rounded-xl border text-xs font-medium"
                            >
                                <option v-for="g in 10" :key="g" :value="g">{{ g }} {{ g === 1 ? 'Guest' : 'Guests' }}</option>
                            </select>
                            <button
                                type="button"
                                @click="checkDatesAvailability"
                                :disabled="checkingAvailability"
                                class="w-full sm:w-auto px-4 py-2 sm:py-1.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold transition disabled:opacity-50 cursor-pointer whitespace-nowrap"
                            >
                                {{ checkingAvailability ? 'Checking...' : 'Check Availability' }}
                            </button>
                        </div>
                    </div>

                    <!-- 4-Column Room Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                        <div
                            v-for="rt in filteredRoomTypes"
                            :key="rt.id"
                            :class="isDark ? 'bg-[#13111c] border-white/10 hover:border-primary/60' : 'bg-white border-slate-200 hover:border-primary shadow-sm'"
                            class="rounded-3xl border overflow-hidden flex flex-col justify-between transition group"
                        >
                            <!-- In-Card Swipeable Photo Carousel -->
                            <div>
                                <div class="relative h-48 bg-gradient-to-br from-[#1f1b2e] to-[#0b0a12] overflow-hidden">
                                    <img
                                        v-if="rt.images?.length"
                                        :src="`/storage/${rt.images[roomSlideIndex[rt.id] || 0]}`"
                                        :alt="rt.name"
                                        loading="lazy"
                                        decoding="async"
                                        class="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                                    />
                                    <div v-else class="w-full h-full flex flex-col items-center justify-center text-white/30">
                                        <i class="fa-solid fa-bed text-4xl mb-2"></i>
                                        <span class="text-[11px] uppercase tracking-widest">{{ rt.name }}</span>
                                    </div>

                                    <!-- Live Availability Badge -->
                                    <span
                                        v-if="availabilityMap && availabilityMap[rt.id] !== undefined"
                                        :class="availabilityMap[rt.id] > 0 ? 'bg-emerald-500 text-slate-950' : 'bg-rose-600 text-white'"
                                        class="absolute top-3 left-3 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase"
                                    >
                                        {{ availabilityMap[rt.id] > 0 ? `${availabilityMap[rt.id]} Left` : 'Sold Out' }}
                                    </span>

                                    <!-- Next Photo Button if multiple photos -->
                                    <button
                                        v-if="rt.images?.length > 1"
                                        type="button"
                                        @click.stop="nextRoomSlide(rt.id, rt.images.length)"
                                        class="absolute bottom-3 right-3 w-7 h-7 rounded-full bg-black/60 text-white text-xs flex items-center justify-center hover:bg-primary transition"
                                    >
                                        <i class="fa-solid fa-chevron-right"></i>
                                    </button>
                                </div>

                                <div class="p-5 space-y-2.5">
                                    <div class="flex items-center justify-between text-[11px] opacity-60 font-bold">
                                        <span><i class="fa-solid fa-user-group mr-1"></i> Up to {{ rt.max_occupancy }} Guests</span>
                                        <span>{{ rt.rooms_count || 0 }} Units</span>
                                    </div>
                                    <h3 class="text-lg font-black leading-snug">{{ rt.name }}</h3>
                                    <p class="text-xs opacity-65 line-clamp-2">{{ rt.description || 'Well-appointed suite with modern Nigerian hospitality amenities.' }}</p>

                                    <div v-if="rt.amenities?.length" class="flex flex-wrap gap-1 pt-1">
                                        <span
                                            v-for="am in rt.amenities.slice(0, 3)"
                                            :key="am"
                                            :class="isDark ? 'bg-white/5 text-[#cbc8dc]' : 'bg-slate-100 text-slate-600'"
                                            class="px-2 py-0.5 rounded-md text-[10px] font-semibold"
                                        >
                                            {{ am }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="px-5 pb-5 pt-2 space-y-3">
                                <div class="flex items-baseline justify-between">
                                    <span class="text-xl font-black text-primary">{{ formatNaira(rt.base_rate) }}</span>
                                    <span class="text-[11px] opacity-50 font-semibold">/ night</span>
                                </div>
                                <button
                                    type="button"
                                    :disabled="availabilityMap && availabilityMap[rt.id] === 0"
                                    @click="openBookingForRoom(rt.id)"
                                    :class="isDark ? 'bg-[#1a1726] hover:bg-primary border-white/10 text-white' : 'bg-slate-900 hover:bg-primary text-white border-slate-900'"
                                    class="w-full py-2.5 rounded-full border text-xs font-extrabold transition disabled:opacity-40 disabled:cursor-not-allowed"
                                >
                                    {{ availabilityMap && availabilityMap[rt.id] === 0 ? 'Sold Out for Dates' : 'Book This Room' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="text-center pt-2">
                        <button
                            type="button"
                            @click="openBookingForRoom()"
                            class="px-8 py-3 rounded-full bg-primary hover:bg-primary-dark text-white font-black text-xs uppercase tracking-wider shadow-lg transition cursor-pointer"
                        >
                            Reserve a Room
                        </button>
                    </div>
                </section>

                <!-- 3. OUR SERVICES / DEPARTMENTS -->
                <section v-if="outlets.length > 0 && canOrderMenu" class="space-y-5">
                    <div>
                        <span class="text-[11px] font-black uppercase tracking-[0.2em] text-primary">Hospitality &amp; Dining</span>
                        <h2 class="text-2xl sm:text-3xl font-black mt-0.5">Explore Our Outlets &amp; Services</h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                        <Link
                            v-for="outlet in outlets"
                            :key="outlet.id"
                            :href="route('storefront.branch.menu', { hotel: hotel.slug, outlet: outlet.id })"
                            :class="isDark ? 'bg-[#13111c]/90 border-white/10 hover:border-primary/70' : 'bg-white border-slate-200 hover:border-primary shadow-sm'"
                            class="rounded-3xl border overflow-hidden flex flex-col justify-between transition group backdrop-blur-md"
                        >
                            <!-- Top Cover Photo Banner (180px) with Gradient/Icon Fallback -->
                            <div class="relative h-44 w-full bg-gradient-to-br from-[#231e36] via-[#171326] to-[#0b0a12] overflow-hidden shrink-0">
                                <img
                                    v-if="outlet.cover_image"
                                    :src="`/storage/${outlet.cover_image}`"
                                    :alt="outlet.name"
                                    loading="lazy"
                                    decoding="async"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                                />
                                <div v-else class="w-full h-full flex flex-col items-center justify-center text-white/35 group-hover:text-primary transition">
                                    <i
                                        class="text-4xl"
                                        :class="{
                                            'fa-solid fa-bowl-food': outlet.type === 'restaurant',
                                            'fa-solid fa-martini-glass-citrus': outlet.type === 'bar',
                                            'fa-solid fa-bell-concierge': outlet.type === 'room_service' || outlet.type === 'reception',
                                            'fa-solid fa-couch': outlet.type === 'lounge',
                                            'fa-solid fa-spa': outlet.type === 'services',
                                            'fa-solid fa-utensils': !['restaurant', 'bar', 'room_service', 'lounge', 'services', 'reception'].includes(outlet.type),
                                        }"
                                    ></i>
                                </div>
                                <div class="absolute inset-0 bg-gradient-to-t from-black/55 via-transparent to-transparent pointer-events-none"></div>
                                <span class="absolute bottom-2.5 left-3 px-2.5 py-0.5 rounded-full bg-black/65 text-white text-[10px] font-black uppercase tracking-wider backdrop-blur-xs">
                                    {{ outlet.type.replace('_', ' ') }}
                                </span>
                            </div>

                            <!-- Card Body -->
                            <div class="p-5 flex-1 flex flex-col justify-between gap-3">
                                <div>
                                    <h3 class="text-base font-black uppercase tracking-wide group-hover:text-primary transition">{{ outlet.name }}</h3>
                                    <p class="text-xs opacity-65 mt-1.5 line-clamp-2 leading-relaxed">
                                        {{ outlet.description || `Explore ${outlet.categories_count || 0} curated categories and services.` }}
                                    </p>
                                </div>
                                <div
                                    :class="isDark ? 'border-white/10' : 'border-slate-100'"
                                    class="text-[11px] font-bold text-primary flex items-center justify-between pt-2 border-t"
                                >
                                    <span>{{ outlet.categories_count || 0 }} {{ outlet.categories_count === 1 ? 'Category' : 'Categories' }}</span>
                                    <span class="group-hover:translate-x-0.5 transition">Explore &rarr;</span>
                                </div>
                            </div>
                        </Link>
                    </div>
                </section>

                <!-- 4. FEATURED MENU HIGHLIGHTS -->
                <section v-if="featuredItems.length > 0 && canOrderMenu" class="space-y-5">
                    <div class="flex items-end justify-between">
                        <div>
                            <span class="text-[11px] font-black uppercase tracking-[0.2em] text-primary">Chef's Selection</span>
                            <h2 class="text-2xl sm:text-3xl font-black mt-0.5">Popular Menu Highlights</h2>
                        </div>
                        <Link :href="route('storefront.branch.menu', hotel.slug)" class="text-xs font-bold text-primary hover:underline">
                            See Full Menu &rarr;
                        </Link>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
                        <div
                            v-for="item in featuredItems"
                            :key="item.id"
                            :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200 shadow-xs'"
                            class="p-3 sm:p-4 rounded-2xl border flex flex-col justify-between gap-2.5 sm:gap-3 min-w-0"
                        >
                            <div class="min-w-0">
                                <span class="text-[10px] font-bold uppercase tracking-wider opacity-50 block truncate">
                                    {{ item.category?.name || 'Menu' }}
                                </span>
                                <h3 class="text-xs sm:text-sm font-extrabold mt-0.5 leading-snug line-clamp-2">{{ item.name }}</h3>
                            </div>
                            <div class="flex items-center justify-between gap-1 pt-2">
                                <span class="text-xs sm:text-sm font-black text-primary font-mono truncate">{{ formatNaira(item.price) }}</span>
                                <button
                                    type="button"
                                    @click="quickAddProduct(item)"
                                    class="w-7 h-7 sm:w-8 sm:h-8 rounded-full bg-primary hover:bg-primary-dark text-white flex items-center justify-center text-xs shadow transition shrink-0 cursor-pointer"
                                    title="Add to cart"
                                >
                                    <i class="fa-solid fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="text-center pt-2">
                        <Link
                            :href="route('storefront.branch.menu', hotel.slug)"
                            class="inline-block px-7 py-3 rounded-full bg-primary hover:bg-primary-dark text-white font-black text-xs uppercase tracking-wider shadow-lg transition"
                        >
                            Explore Full Menu
                        </Link>
                    </div>
                </section>
            </div>
        </template>
    </PublicLayout>

    <!-- Modals -->
    <BookingModal
        v-if="showBookingModal"
        :hotel="hotel"
        :room-types="roomTypes"
        :banks="banks"
        :initial-room-type-id="preselectedRoomTypeId"
        :initial-arrival="filterArrival"
        :initial-departure="filterDeparture"
        @close="showBookingModal = false"
    />

    <ReservationLookupModal
        v-if="showReservationLookup"
        :hotel="hotel"
        @close="showReservationLookup = false"
    />

    <ReceiptLookupModal
        v-if="showReceiptLookup"
        :hotel="hotel"
        @close="showReceiptLookup = false"
    />

    <CartDrawer
        v-if="showCartDrawer"
        :hotel="hotel"
        @close="showCartDrawer = false"
    />

    <QrScannerModal
        v-if="canScanQr && showQrScanner"
        @close="showQrScanner = false"
        @scanned="onQrScanned"
    />

    <!-- Verifying Online Payment Spinner Modal -->
    <div
        v-if="verifyingPayment"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-black/75 backdrop-blur-sm"
    >
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border border-slate-200 dark:border-white/10 rounded-3xl max-w-sm w-full p-6 text-center space-y-3 shadow-2xl">
            <div class="w-14 h-14 mx-auto rounded-full bg-primary/15 dark:bg-primary/20 text-primary flex items-center justify-center text-2xl">
                <i class="fa-solid fa-spinner fa-spin"></i>
            </div>
            <h3 class="text-lg font-black text-slate-900 dark:text-white">Verifying Payment...</h3>
            <p class="text-xs text-slate-600 dark:text-[#cbc8dc]">
                Please wait while we confirm your payment and update your reservation.
            </p>
        </div>
    </div>

    <!-- Payment Gateway Return Confirmation Modal (?booked=RES-...) -->
    <div
        v-if="returnedBookingRef"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-black/75 backdrop-blur-sm"
        @click.self="returnedBookingRef = ''"
    >
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border border-emerald-500/30 rounded-3xl max-w-md w-full p-6 text-center space-y-4 shadow-2xl">
            <div class="w-16 h-16 mx-auto rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-3xl">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <div class="space-y-1">
                <h3 class="text-xl font-black text-slate-900 dark:text-white">Booking Confirmed!</h3>
                <p class="text-xs text-slate-600 dark:text-[#cbc8dc]">
                    Thank you for booking with <strong>{{ hotel.name }}</strong>.
                    <span v-if="returnedBookingAmount">Your payment of <strong class="text-emerald-600 dark:text-emerald-400">{{ formatNaira(returnedBookingAmount) }}</strong> has been recorded.</span>
                    Keep your reference below to check in smoothly at reception.
                </p>
            </div>
            <div class="bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 rounded-2xl p-4 flex items-center justify-between gap-2 text-xs">
                <span class="text-slate-500 dark:text-[#9893ad]">Booking Reference</span>
                <div class="flex items-center gap-2">
                    <span class="font-mono font-black text-sm text-emerald-600 dark:text-emerald-400">{{ returnedBookingRef }}</span>
                    <button
                        type="button"
                        @click="copyReturnedRef"
                        class="px-2.5 py-1 rounded-lg bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-800 dark:text-white text-[10px] font-bold transition cursor-pointer"
                    >
                        <i class="fa-regular fa-copy"></i> Copy
                    </button>
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-2.5 pt-1">
                <button
                    type="button"
                    @click="returnedBookingRef = ''; showReservationLookup = true"
                    class="px-4 py-2.5 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 border border-slate-200 dark:border-white/15 text-slate-800 dark:text-white text-xs font-bold transition cursor-pointer"
                >
                    <i class="fa-solid fa-magnifying-glass mr-1"></i> Lookup / Receipt
                </button>
                <button
                    type="button"
                    @click="returnedBookingRef = ''"
                    class="px-6 py-2.5 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black transition cursor-pointer"
                >
                    Done
                </button>
            </div>
        </div>
    </div>

    <!-- Payment Gateway Failed / Cancelled Return Modal -->
    <div
        v-if="returnedBookingFailed"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-black/75 backdrop-blur-sm"
        @click.self="returnedBookingFailed = ''"
    >
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border border-rose-500/40 rounded-3xl max-w-md w-full p-6 text-center space-y-4 shadow-2xl">
            <div class="w-16 h-16 mx-auto rounded-full bg-rose-500/15 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center text-3xl">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>
            <div class="space-y-1">
                <h3 class="text-xl font-black text-slate-900 dark:text-white">Payment Not Completed</h3>
                <p class="text-xs text-slate-600 dark:text-[#cbc8dc]">
                    {{ returnedBookingFailedMsg || 'Your online payment was cancelled or failed, so your booking is not confirmed. Unpaid holds are automatically released if not completed.' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-2.5 pt-1">
                <button
                    type="button"
                    @click="returnedBookingFailed = ''; openBookingForRoom()"
                    class="px-5 py-2.5 rounded-full bg-primary hover:bg-primary-dark text-white text-xs font-black transition cursor-pointer"
                >
                    Try Booking Again
                </button>
                <button
                    type="button"
                    @click="returnedBookingFailed = ''"
                    class="px-5 py-2.5 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 border border-slate-200 dark:border-white/15 text-slate-800 dark:text-white text-xs font-bold transition cursor-pointer"
                >
                    Close
                </button>
            </div>
        </div>
    </div>
</template>

