<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { formatNaira } from '@/Utils/naira';
import { useToast } from 'vue-toastification';

const props = defineProps({
    hotel: { type: Object, required: true },
    roomTypes: { type: Array, default: () => [] },
    banks: { type: Array, default: () => [] },
    initialRoomTypeId: { type: [Number, String, null], default: null },
    initialArrival: { type: String, default: '' },
    initialDeparture: { type: String, default: '' },
});

const emit = defineEmits(['close']);
const toast = useToast();

const formatLocalDate = (d) => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
};

const addDaysLocal = (dateStr, days) => {
    const [y, m, d] = dateStr.split('-').map(Number);
    const dt = new Date(y, m - 1, d + days);
    return formatLocalDate(dt);
};

const today = formatLocalDate(new Date());
const tomorrow = addDaysLocal(today, 1);

const maxAdvanceDays = computed(() => Number(props.hotel?.max_advance_booking_days ?? 30));
const maxStayNights = computed(() => Number(props.hotel?.max_online_stay_nights ?? 30));
const maxCheckInDate = computed(() => (maxAdvanceDays.value > 0 ? addDaysLocal(today, maxAdvanceDays.value) : null));
const maxCheckOutDate = computed(() => {
    if (!arrivalDate.value || maxStayNights.value <= 0) return null;
    return addDaysLocal(arrivalDate.value, maxStayNights.value);
});
const isBeyondAdvanceLimit = computed(() => Boolean(maxCheckInDate.value && arrivalDate.value > maxCheckInDate.value));
const isBeyondMaxNights = computed(() => Boolean(maxStayNights.value > 0 && nightsCount.value > maxStayNights.value));

const selectedRoomTypeId = ref(props.initialRoomTypeId || props.roomTypes?.[0]?.id || null);
const roomCount = ref(1);
const availableCount = ref(null);
const nextAvailableDate = ref(null);
const stayBreakdown = ref([]);
const blockedNights = ref([]);
const availabilitySuggestions = ref(null);
const arrivalDate = ref(props.initialArrival || today);
const departureDate = ref(props.initialDeparture || tomorrow);
const pickingEndNight = ref(false);
const adults = ref(1);
const children = ref(0);

// Guest details
const guestFirstName = ref('');
const guestLastName = ref('');
const guestPhone = ref('+234');
const guestEmail = ref('');
const specialRequests = ref('');

// Caution fee + refund bank details
const includeCautionFee = ref(Number(props.hotel.caution_fee_amount || 0) > 0);
const refundBankName = ref(props.banks?.[0] || 'GTBank');
const refundAccountNumber = ref('');
const refundAccountName = ref('');

// Promo / Coupon Code
const promoCodeInput = ref('');
const appliedPromo = ref(null);
const applyingPromo = ref(false);

const applyPromoCode = async () => {
    if (!promoCodeInput.value.trim()) return;
    applyingPromo.value = true;
    try {
        const { data } = await axios.post(route('public.api.promo.validate', props.hotel.slug), {
            code: promoCodeInput.value.trim(),
            amount: roomSubtotal.value + taxesAmount.value,
            room_type_id: selectedRoomTypeId.value,
        });
        appliedPromo.value = data;
        toast.success(`Promo code ${data.code} applied (-${formatNaira(data.discount_amount)})!`);
    } catch (err) {
        appliedPromo.value = null;
        toast.error(err.response?.data?.message || 'Invalid promo code.');
    } finally {
        applyingPromo.value = false;
    }
};

// Payment method
const hasPaystack = computed(() => props.hotel.features?.paystack !== false);
const hasFlutterwave = computed(() => props.hotel.features?.flutterwave !== false);
const hasPayAtReception = computed(() => props.hotel.features?.pay_at_reception !== false);
const hasAnyPaymentOption = computed(() => hasPaystack.value || hasFlutterwave.value || hasPayAtReception.value);
const paymentOption = ref(
    hasPaystack.value
        ? 'paystack'
        : (hasFlutterwave.value ? 'flutterwave' : (hasPayAtReception.value ? 'pay_at_hotel' : ''))
);

// Calendar availability
const calendarMonth = ref(today.slice(0, 7));
const bookedDates = ref([]);
const loadingCalendar = ref(false);

const fetchBookedDates = async () => {
    if (!selectedRoomTypeId.value) return;
    loadingCalendar.value = true;
    try {
        const { data } = await axios.get(route('public.api.availability', props.hotel.slug), {
            params: {
                month: calendarMonth.value,
                room_type_id: selectedRoomTypeId.value,
                arrival_date: arrivalDate.value,
                departure_date: departureDate.value,
            },
        });
        bookedDates.value = data.booked_dates || [];
        availableCount.value = data.available_count ?? null;
        nextAvailableDate.value = data.next_available_date || null;
        stayBreakdown.value = data.stay_breakdown || [];
        blockedNights.value = data.blocked_nights || [];
        availabilitySuggestions.value = data.suggestions || null;

        if (availableCount.value !== null && availableCount.value > 0 && roomCount.value > availableCount.value) {
            roomCount.value = availableCount.value;
        }
    } catch {
        bookedDates.value = [];
    } finally {
        loadingCalendar.value = false;
    }
};

let availabilityTimer = null;
onMounted(() => {
    fetchBookedDates();
    availabilityTimer = setInterval(() => {
        if (!bookingSuccess.value && !submitting.value) {
            fetchBookedDates();
        }
    }, 30000);
});
onUnmounted(() => {
    if (availabilityTimer) clearInterval(availabilityTimer);
});
watch([selectedRoomTypeId, calendarMonth, arrivalDate, departureDate], fetchBookedDates);
watch(selectedRoomTypeId, (newRoomTypeId) => {
    if (appliedPromo.value?.room_type_id && Number(appliedPromo.value.room_type_id) !== Number(newRoomTypeId)) {
        toast.info(`Promo code ${appliedPromo.value.code} was removed because it only applies to ${appliedPromo.value.room_type_name || 'another room type'}.`);
        appliedPromo.value = null;
    }
});

const calendarDays = computed(() => {
    const [y, m] = calendarMonth.value.split('-').map(Number);
    const first = new Date(y, m - 1, 1);
    const total = new Date(y, m, 0).getDate();
    const startPad = first.getDay();
    const cells = [];
    for (let i = 0; i < startPad; i++) cells.push(null);
    for (let d = 1; d <= total; d++) {
        const dateStr = `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const isTooFar = Boolean(maxCheckInDate.value && dateStr > maxCheckInDate.value);
        cells.push({
            day: d,
            date: dateStr,
            isPast: dateStr < today,
            isTooFar,
            isBooked: bookedDates.value.includes(dateStr),
            isSelected: dateStr >= arrivalDate.value && dateStr < departureDate.value,
        });
    }
    return cells;
});

const changeMonth = (delta) => {
    const [y, m] = calendarMonth.value.split('-').map(Number);
    const next = new Date(y, m - 1 + delta, 1);
    calendarMonth.value = `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`;
};

const quickNightOptions = [1, 2, 3, 5, 7];

const applyQuickNights = (nights) => {
    const start = arrivalDate.value || today;
    arrivalDate.value = start;
    departureDate.value = addDaysLocal(start, nights);
    pickingEndNight.value = false;
};

const jumpToNextAvailable = () => {
    const win = availabilitySuggestions.value?.next_consecutive_window;
    if (win) {
        arrivalDate.value = win.arrival_date;
        departureDate.value = win.departure_date;
        calendarMonth.value = win.arrival_date.slice(0, 7);
        pickingEndNight.value = false;
        return;
    }
    if (!nextAvailableDate.value) return;
    arrivalDate.value = nextAvailableDate.value;
    departureDate.value = addDaysLocal(nextAvailableDate.value, nightsCount.value || 1);
    calendarMonth.value = nextAvailableDate.value.slice(0, 7);
    pickingEndNight.value = false;
};

const applyShortenStay = () => {
    const shorten = availabilitySuggestions.value?.shorten_stay;
    if (!shorten) return;
    arrivalDate.value = shorten.arrival_date;
    departureDate.value = shorten.departure_date;
    calendarMonth.value = shorten.arrival_date.slice(0, 7);
    pickingEndNight.value = false;
};

const switchToAlternativeRoomType = (roomTypeId) => {
    selectedRoomTypeId.value = roomTypeId;
    roomCount.value = 1;
};

const formatShortDate = (dateStr) => {
    if (!dateStr) return '';
    const [y, m, d] = dateStr.split('-').map(Number);
    const dt = new Date(y, m - 1, d);
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
};

const conflictingDates = computed(() => {
    if (blockedNights.value.length > 0) return blockedNights.value;
    if (!arrivalDate.value || !departureDate.value || !bookedDates.value.length) return [];
    const conflicts = [];
    let cursor = arrivalDate.value;
    let safety = 0;
    while (cursor < departureDate.value && safety < 60) {
        if (bookedDates.value.includes(cursor)) {
            conflicts.push(cursor);
        }
        cursor = addDaysLocal(cursor, 1);
        safety++;
    }
    return conflicts;
});

const pickCalendarDay = (cell) => {
    if (!cell || cell.isPast || cell.isBooked) return;

    if (!pickingEndNight.value || cell.date <= arrivalDate.value) {
        if (cell.isTooFar) return;
        // First click (or clicking earlier/same date): start stay on this exact night
        arrivalDate.value = cell.date;
        departureDate.value = addDaysLocal(cell.date, 1);
        pickingEndNight.value = true;
    } else {
        const nextDep = addDaysLocal(cell.date, 1);
        const proposedNights = Math.round((new Date(nextDep) - new Date(arrivalDate.value)) / 86400000);
        if (maxStayNights.value > 0 && proposedNights > maxStayNights.value) {
            toast.warning(`Online stays are limited to ${maxStayNights.value} nights max. Contact reception for longer stays.`);
            return;
        }
        // Second click: apply full selected range so the Smart Availability Advisor can highlight any mid-stay clash and suggest next steps
        departureDate.value = nextDep;
        pickingEndNight.value = false;
    }
};

// Calculations
const selectedRoomType = computed(() => props.roomTypes.find(r => r.id === selectedRoomTypeId.value) || null);
const nightsCount = computed(() => {
    if (!arrivalDate.value || !departureDate.value) return 1;
    const diff = Math.round((new Date(departureDate.value) - new Date(arrivalDate.value)) / 86400000);
    return diff > 0 ? diff : 1;
});

const maxSelectableRooms = computed(() => {
    if (availableCount.value !== null) return Math.max(1, availableCount.value);
    return Math.max(1, Number(selectedRoomType.value?.rooms_count || 1));
});

const totalGuestsCount = computed(() => Number(adults.value || 0) + Number(children.value || 0));
const maxGuestsCapacity = computed(() => Number(selectedRoomType.value?.max_occupancy || 2) * Number(roomCount.value || 1));
const exceedsGuestCapacity = computed(() => totalGuestsCount.value > maxGuestsCapacity.value);

const formatTime12h = (timeStr) => {
    if (!timeStr || !String(timeStr).includes(':')) return timeStr || '';
    const [hRaw, mRaw] = String(timeStr).split(':');
    const h = parseInt(hRaw, 10);
    const m = (mRaw || '00').slice(0, 2);
    if (Number.isNaN(h)) return timeStr;
    const suffix = h >= 12 ? 'PM' : 'AM';
    const h12 = h % 12 === 0 ? 12 : h % 12;
    return `${h12}:${m} ${suffix}`;
};

const copyReference = async (refCode) => {
    if (!refCode) return;
    try {
        await navigator.clipboard.writeText(refCode);
        toast.success(`Reference ${refCode} copied!`);
    } catch {
        toast.info(`Reference: ${refCode}`);
    }
};

const decrementRooms = () => {
    if (roomCount.value > 1) roomCount.value--;
};

const incrementRooms = () => {
    if (roomCount.value < maxSelectableRooms.value) roomCount.value++;
};

const roomSubtotal = computed(() => Number(selectedRoomType.value?.base_rate || 0) * nightsCount.value * roomCount.value);
const taxBpsTotal = computed(() => Number(props.hotel.vat_rate_bps || 0) + Number(props.hotel.service_charge_rate_bps || 0) + Number(props.hotel.consumption_tax_rate_bps || 0));
const taxesAmount = computed(() => Math.round(roomSubtotal.value * taxBpsTotal.value) / 10000);
const cautionAmount = computed(() => (includeCautionFee.value ? Number(props.hotel.caution_fee_amount || 0) : 0));
const promoDiscountAmount = computed(() => Number(appliedPromo.value?.discount_amount || 0));
const grandTotal = computed(() => Math.max(0, roomSubtotal.value + taxesAmount.value + cautionAmount.value - promoDiscountAmount.value));

// Step progress indicator
const stepStatus = computed(() => ({
    rooms: Boolean(selectedRoomTypeId.value),
    dates: Boolean(arrivalDate.value && departureDate.value && departureDate.value > arrivalDate.value),
    details: Boolean(guestFirstName.value && guestLastName.value && guestPhone.value && guestEmail.value),
}));

// Submission
const submitting = ref(false);
const bookingSuccess = ref(null);

const resetDates = () => {
    arrivalDate.value = today;
    departureDate.value = tomorrow;
    pickingEndNight.value = false;
    calendarMonth.value = today.slice(0, 7);
};

const resetBookingSelection = () => {
    selectedRoomTypeId.value = props.initialRoomTypeId || props.roomTypes?.[0]?.id || null;
    roomCount.value = 1;
    resetDates();
    adults.value = 2;
    children.value = 0;
    guestFirstName.value = '';
    guestLastName.value = '';
    guestPhone.value = '+234';
    guestEmail.value = '';
    specialRequests.value = '';
    includeCautionFee.value = Number(props.hotel.caution_fee_amount || 0) > 0;
    refundBankName.value = props.banks?.[0] || 'GTBank';
    refundAccountNumber.value = '';
    refundAccountName.value = '';
    promoCodeInput.value = '';
    appliedPromo.value = null;
    bookingError.value = '';
    toast.info('Selection reset.');
};

const bookingError = ref('');

const submitBooking = async () => {
    if (!selectedRoomTypeId.value) {
        toast.error('Please select a room type.');
        return;
    }
    bookingError.value = '';
    submitting.value = true;
    try {
        const { data } = await axios.post(route('public.api.bookings.store', props.hotel.slug), {
            room_type_id: selectedRoomTypeId.value,
            room_count: roomCount.value,
            arrival_date: arrivalDate.value,
            departure_date: departureDate.value,
            adults: adults.value,
            children: children.value,
            guest_first_name: guestFirstName.value,
            guest_last_name: guestLastName.value,
            guest_phone: guestPhone.value,
            guest_email: guestEmail.value,
            special_requests: specialRequests.value,
            include_caution_fee: includeCautionFee.value,
            refund_bank_name: includeCautionFee.value ? refundBankName.value : null,
            refund_account_number: includeCautionFee.value ? refundAccountNumber.value : null,
            refund_account_name: includeCautionFee.value ? refundAccountName.value : null,
            promo_code: appliedPromo.value?.code || null,
            payment_option: paymentOption.value,
        });

        if (data.status === 'payment_required' && data.authorization_url) {
            toast.success(`Reservation ${data.reservation_number} created! Redirecting to payment...`);
            window.location.href = data.authorization_url;
            return;
        }

        bookingSuccess.value = data;
        toast.success(data.message || `Reservation ${data.reservation_number} confirmed!`);
    } catch (err) {
        const errMsg = err.response?.data?.message || err.response?.data?.error || 'Booking failed: Could not complete reservation. Your booking was not placed.';
        bookingError.value = errMsg;
        toast.error(errMsg);
        if (err.response?.status === 422) {
            fetchBookedDates();
        }
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-950/60 dark:bg-black/75 backdrop-blur-sm">
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border-0 sm:border border-slate-200 dark:border-white/10 rounded-none sm:rounded-3xl shadow-2xl max-w-2xl w-full h-[100dvh] sm:h-auto sm:max-h-[90dvh] flex flex-col overflow-hidden">
            <!-- Modal Header + 4-Step Progress Bar -->
            <div class="px-4 py-3.5 sm:p-5 pt-[max(0.875rem,env(safe-area-inset-top))] sm:pt-5 border-b border-slate-200 dark:border-white/10 space-y-2.5 sm:space-y-3 shrink-0">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="text-base sm:text-lg font-black truncate text-slate-900 dark:text-white">Reserve Your Stay &mdash; {{ hotel.name }}</h3>
                        <p class="text-[11px] text-slate-500 dark:text-[#9893ad] truncate">Choose room, pick dates, enter guest details, and confirm.</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            v-if="!bookingSuccess"
                            type="button"
                            @click="resetBookingSelection"
                            class="px-3 py-1.5 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/15 border border-slate-200 dark:border-white/10 text-[11px] font-bold text-slate-700 hover:text-slate-900 dark:text-[#cbc8dc] dark:hover:text-white flex items-center gap-1.5 transition cursor-pointer"
                            title="Clear and reset all selections"
                        >
                            <i class="fa-solid fa-rotate-left text-[10px]"></i>
                            <span>Clear</span>
                        </button>
                        <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/15 text-slate-600 dark:text-white flex items-center justify-center text-sm cursor-pointer">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-4 gap-2 text-[10px] font-bold uppercase tracking-wider">
                    <div class="space-y-1">
                        <div :class="stepStatus.rooms ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-primary'" class="h-1.5 rounded-full"></div>
                        <span :class="stepStatus.rooms ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white'">1. Rooms</span>
                    </div>
                    <div class="space-y-1">
                        <div :class="stepStatus.dates ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-primary'" class="h-1.5 rounded-full"></div>
                        <span :class="stepStatus.dates ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white'">2. Nights</span>
                    </div>
                    <div class="space-y-1">
                        <div :class="stepStatus.details ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-slate-200 dark:bg-white/20'" class="h-1.5 rounded-full"></div>
                        <span :class="stepStatus.details ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-[#9893ad]'">3. Details</span>
                    </div>
                    <div class="space-y-1">
                        <div :class="bookingSuccess ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-slate-200 dark:bg-white/20'" class="h-1.5 rounded-full"></div>
                        <span :class="bookingSuccess ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-500 dark:text-[#9893ad]'">4. Pay</span>
                    </div>
                </div>
            </div>

            <!-- Booking Confirmed State -->
            <div v-if="bookingSuccess" class="p-8 text-center space-y-4 overflow-y-auto">
                <div class="w-16 h-16 mx-auto rounded-full bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-3xl">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <h4 class="text-2xl font-black text-slate-900 dark:text-white">Reservation Received!</h4>
                <p class="text-xs text-slate-600 dark:text-[#cbc8dc] max-w-md mx-auto">{{ bookingSuccess.message }}</p>
                <div class="bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 rounded-2xl p-4 max-w-sm mx-auto space-y-2 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 dark:opacity-60">Booking Reference:</span>
                        <div class="flex items-center gap-1.5">
                            <span class="font-mono font-black text-emerald-600 dark:text-emerald-400">{{ bookingSuccess.reservation_number }}</span>
                            <button
                                type="button"
                                @click="copyReference(bookingSuccess.reservation_number)"
                                class="px-2 py-0.5 rounded-lg bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-[10px] font-bold text-slate-800 dark:text-white transition cursor-pointer"
                                title="Copy booking reference"
                            >
                                <i class="fa-regular fa-copy"></i> Copy
                            </button>
                        </div>
                    </div>
                    <div class="flex justify-between"><span class="text-slate-500 dark:opacity-60">Folio #:</span><span class="font-mono font-bold">{{ bookingSuccess.folio_number }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500 dark:opacity-60">Total Amount:</span><span class="font-mono font-black text-primary">{{ formatNaira(bookingSuccess.total_due) }}</span></div>
                    <div v-if="bookingSuccess.email_sent && bookingSuccess.guest_email" class="pt-2 border-t border-slate-200 dark:border-white/10 text-[11px] text-emerald-700 dark:text-emerald-300/90 flex items-center justify-center gap-1.5">
                        <i class="fa-solid fa-envelope-circle-check"></i>
                        <span>Confirmation emailed to <strong>{{ bookingSuccess.guest_email }}</strong></span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-2.5 pt-1">
                    <a
                        v-if="bookingSuccess.slip_url"
                        :href="bookingSuccess.slip_url"
                        target="_blank"
                        class="px-5 py-3 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 border border-slate-200 dark:border-white/15 text-slate-800 dark:text-white font-bold text-xs flex items-center gap-2 transition"
                    >
                        <i class="fa-solid fa-file-pdf text-rose-500 dark:text-rose-400"></i>
                        <span>Download Booking Slip (PDF)</span>
                    </a>
                    <button type="button" @click="emit('close')" class="px-8 py-3 rounded-full bg-primary hover:bg-primary-dark text-white font-bold text-xs cursor-pointer">
                        Done
                    </button>
                </div>
            </div>

            <!-- Main Scrollable Form -->
            <form v-else id="publicBookingForm" @submit.prevent="submitBooking" class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 py-4 sm:p-5 space-y-5 sm:space-y-6 text-xs">
                <!-- Step 1: Room Selection (Photo Cards) -->
                <div class="space-y-2.5">
                    <div class="flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full bg-primary text-white text-[10px] font-black flex items-center justify-center">1</span>
                        <label class="text-xs font-black text-slate-900 dark:text-white">Choose a room</label>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <button
                            v-for="rt in roomTypes"
                            :key="rt.id"
                            type="button"
                            @click="selectedRoomTypeId = rt.id"
                            :class="selectedRoomTypeId === rt.id
                                ? 'border-emerald-500 dark:border-emerald-400 ring-2 ring-emerald-500/25 dark:ring-emerald-400/30 bg-white dark:bg-[#1a1726] shadow-sm'
                                : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-[#1a1726] hover:border-slate-300 dark:hover:border-white/30'"
                            class="rounded-2xl border overflow-hidden text-left transition flex flex-col group cursor-pointer"
                        >
                            <!-- Room Type Image -->
                            <div class="relative h-28 w-full bg-gradient-to-br from-slate-200 to-slate-300 dark:from-[#231e36] dark:to-[#0b0a12] overflow-hidden">
                                <img
                                    v-if="rt.images?.length"
                                    :src="`/storage/${rt.images[0]}`"
                                    :alt="rt.name"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                />
                                <div v-else class="w-full h-full flex flex-col items-center justify-center text-slate-400 dark:text-white/25">
                                    <i class="fa-solid fa-bed text-2xl"></i>
                                </div>

                                <!-- Nights Pill (Top Left when selected) -->
                                <span
                                    v-if="selectedRoomTypeId === rt.id"
                                    class="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-black/75 text-white text-[10px] font-bold backdrop-blur-xs"
                                >
                                    {{ nightsCount }} {{ nightsCount === 1 ? 'night' : 'nights' }}
                                </span>

                                <!-- Green Checkmark (Top Right when selected) -->
                                <span
                                    v-if="selectedRoomTypeId === rt.id"
                                    class="absolute top-2 right-2 w-6 h-6 rounded-full bg-emerald-500 text-white dark:text-slate-950 flex items-center justify-center text-xs font-black shadow"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                            </div>

                            <!-- Card Footer -->
                            <div class="p-3 space-y-0.5">
                                <div class="font-extrabold text-xs sm:text-sm text-slate-900 dark:text-white truncate">{{ rt.name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-[#9893ad]">{{ rt.max_occupancy }} Guests</div>
                                <div class="pt-1 flex items-baseline gap-1">
                                    <span class="font-mono font-black text-sm text-slate-900 dark:text-white">{{ formatNaira(rt.base_rate) }}</span>
                                    <span class="text-[10px] text-slate-500 dark:text-[#9893ad]">/night</span>
                                </div>
                            </div>
                        </button>
                    </div>
                    <!-- Live Availability & Room Quantity Stepper -->
                    <div class="bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 rounded-2xl p-3.5 flex flex-wrap items-center justify-between gap-3">
                        <div class="space-y-0.5">
                            <div class="text-xs font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                <span>Number of Rooms</span>
                                <span
                                    v-if="availableCount !== null && availableCount > 1"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30"
                                >
                                    {{ availableCount }} available
                                </span>
                                <span
                                    v-else-if="availableCount === 1"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-500/30"
                                >
                                    Only 1 room left!
                                </span>
                                <span
                                    v-else-if="availableCount === 0"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-500/30"
                                >
                                    Sold out for dates
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-[#9893ad]">
                                <template v-if="availableCount === 0">
                                    No available room for selected days &middot; see suggested options below
                                </template>
                                <template v-else>
                                    {{ formatNaira(selectedRoomType?.base_rate || 0) }}/night &times; {{ nightsCount }} {{ nightsCount === 1 ? 'night' : 'nights' }} &times; {{ roomCount }} {{ roomCount === 1 ? 'room' : 'rooms' }}
                                    <span class="text-emerald-600 dark:text-emerald-400/90 ml-1">&middot; Best clean room auto-assigned</span>
                                </template>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="decrementRooms"
                                :disabled="roomCount <= 1 || availableCount === 0"
                                class="w-8 h-8 rounded-xl bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-900 dark:text-white font-black text-sm flex items-center justify-center disabled:opacity-35 cursor-pointer"
                            >
                                &minus;
                            </button>
                            <span class="w-8 text-center font-mono font-black text-sm text-slate-900 dark:text-white">{{ availableCount === 0 ? 0 : roomCount }}</span>
                            <button
                                type="button"
                                @click="incrementRooms"
                                :disabled="availableCount === 0 || roomCount >= maxSelectableRooms"
                                class="w-8 h-8 rounded-xl bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-900 dark:text-white font-black text-sm flex items-center justify-center disabled:opacity-35 cursor-pointer"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Step 2: Interactive Availability Calendar + Quick-Nights + Date Inputs -->
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-[#cbc8dc]">2. Pick Dates ({{ nightsCount }} {{ nightsCount === 1 ? 'Night' : 'Nights' }})</label>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="changeMonth(-1)" class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-[#1a1726] dark:hover:bg-white/10 text-slate-700 dark:text-white cursor-pointer">&lsaquo;</button>
                            <span class="font-mono font-bold text-xs text-slate-800 dark:text-white">{{ calendarMonth }}</span>
                            <button type="button" @click="changeMonth(1)" class="w-7 h-7 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-[#1a1726] dark:hover:bg-white/10 text-slate-700 dark:text-white cursor-pointer">&rsaquo;</button>
                        </div>
                    </div>

                    <!-- Quick-Nights Selector Pills -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[10px] uppercase tracking-wider text-slate-500 dark:text-[#9893ad] font-bold mr-1">Quick Stay:</span>
                        <button
                            v-for="n in quickNightOptions"
                            :key="n"
                            type="button"
                            @click="applyQuickNights(n)"
                            :class="nightsCount === n
                                ? 'bg-primary text-white border-primary'
                                : 'bg-slate-50 dark:bg-[#1a1726] text-slate-700 dark:text-[#cbc8dc] border-slate-200 dark:border-white/10 hover:border-slate-300 dark:hover:border-white/30'"
                            class="px-2.5 py-1 rounded-full border text-[11px] font-bold transition cursor-pointer"
                        >
                            {{ n }} {{ n === 1 ? 'Night' : 'Nights' }}
                        </button>
                    </div>

                    <!-- Booking Window Info & Limit Guard -->
                    <div
                        v-if="maxAdvanceDays > 0 || maxStayNights > 0"
                        class="text-[11px] text-slate-500 dark:text-[#9893ad] flex flex-wrap items-center gap-x-2 gap-y-0.5"
                    >
                        <i class="fa-solid fa-circle-info text-primary"></i>
                        <span v-if="maxAdvanceDays > 0">
                            Online check-in open up to <strong class="text-slate-900 dark:text-white">{{ maxAdvanceDays }} days</strong> ahead (through <strong class="text-slate-900 dark:text-white">{{ formatShortDate(maxCheckInDate) }}</strong>)
                        </span>
                        <span v-if="maxAdvanceDays > 0 && maxStayNights > 0">&middot;</span>
                        <span v-if="maxStayNights > 0">
                            Max <strong class="text-slate-900 dark:text-white">{{ maxStayNights }} nights</strong> per online stay
                        </span>
                    </div>

                    <div
                        v-if="isBeyondAdvanceLimit || isBeyondMaxNights"
                        class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/60 border border-amber-300 dark:border-amber-500/40 text-amber-900 dark:text-amber-200 text-[11px] font-semibold flex items-center gap-2"
                    >
                        <i class="fa-solid fa-triangle-exclamation text-amber-600 dark:text-amber-400"></i>
                        <span v-if="isBeyondAdvanceLimit">
                            Online check-in must be on or before <strong>{{ maxCheckInDate }}</strong> ({{ maxAdvanceDays }} days ahead). Contact reception for longer-range bookings.
                        </span>
                        <span v-else>
                            Online bookings are limited to <strong>{{ maxStayNights }} nights</strong> per stay. Please shorten your stay or contact reception.
                        </span>
                    </div>

                    <!-- Smart Availability Advisor: No Available Room + Night Breakdown + Guided Next Steps -->
                    <div
                        v-if="availableCount === 0 || conflictingDates.length > 0"
                        class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/60 border border-rose-300 dark:border-rose-500/40 text-rose-900 dark:text-rose-100 space-y-3"
                    >
                        <div class="flex items-start gap-2.5">
                            <div class="w-7 h-7 rounded-xl bg-rose-500/15 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300 flex items-center justify-center shrink-0 mt-0.5">
                                <i class="fa-solid fa-calendar-xmark text-sm"></i>
                            </div>
                            <div class="space-y-0.5 min-w-0">
                                <div class="text-xs font-black text-rose-950 dark:text-white">
                                    No available {{ selectedRoomType?.name || 'room' }} for selected days
                                </div>
                                <p class="text-[11px] text-rose-800 dark:text-rose-200/95 leading-relaxed">
                                    {{ availabilitySuggestions?.reason || `Booked date(s) in your range: ${conflictingDates.join(', ')}.` }}
                                </p>
                            </div>
                        </div>

                        <!-- Visual Night-by-Night Strip -->
                        <div v-if="stayBreakdown.length > 0 && stayBreakdown.length <= 14" class="space-y-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-200/75">
                                Your {{ stayBreakdown.length }}-Night Breakdown
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <div
                                    v-for="night in stayBreakdown"
                                    :key="night.date"
                                    :class="night.is_available
                                        ? 'bg-emerald-500/15 border-emerald-500/40 text-emerald-800 dark:text-emerald-200'
                                        : 'bg-rose-500/15 dark:bg-rose-500/25 border-rose-400/50 text-rose-800 dark:text-rose-200'"
                                    class="px-2.5 py-1 rounded-lg border text-[10px] font-bold flex items-center gap-1.5"
                                >
                                    <i :class="night.is_available ? 'fa-solid fa-check text-emerald-600 dark:text-emerald-400' : 'fa-solid fa-xmark text-rose-600 dark:text-rose-400'"></i>
                                    <span>Night {{ night.night_number }} ({{ formatShortDate(night.date) }})</span>
                                    <span class="opacity-75">{{ night.is_available ? 'Open' : 'Booked' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Guided Next Steps -->
                        <div
                            v-if="availabilitySuggestions && (availabilitySuggestions.shorten_stay || availabilitySuggestions.next_consecutive_window || availabilitySuggestions.alternative_room_types?.length)"
                            class="pt-2.5 border-t border-rose-300/60 dark:border-rose-500/25 space-y-2"
                        >
                            <div class="text-[10px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-300">
                                What you can do next:
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <!-- Option 1: Shorten to consecutive open nights from arrival -->
                                <button
                                    v-if="availabilitySuggestions.shorten_stay"
                                    type="button"
                                    @click="applyShortenStay"
                                    class="px-3 py-2 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 dark:bg-emerald-500/20 dark:hover:bg-emerald-500/30 border border-emerald-500/40 dark:border-emerald-400/40 text-emerald-900 dark:text-emerald-100 text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer"
                                >
                                    <i class="fa-solid fa-scissors text-emerald-600 dark:text-emerald-300"></i>
                                    <span>
                                        Book {{ availabilitySuggestions.shorten_stay.nights }} open
                                        {{ availabilitySuggestions.shorten_stay.nights === 1 ? 'night' : 'nights' }}
                                        ({{ formatShortDate(availabilitySuggestions.shorten_stay.arrival_date) }} &rarr; {{ formatShortDate(availabilitySuggestions.shorten_stay.departure_date) }})
                                    </span>
                                </button>

                                <!-- Option 2: Shift full stay to next consecutive available window -->
                                <button
                                    v-if="availabilitySuggestions.next_consecutive_window"
                                    type="button"
                                    @click="jumpToNextAvailable"
                                    class="px-3 py-2 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 dark:bg-amber-500/20 dark:hover:bg-amber-500/30 border border-amber-500/40 dark:border-amber-400/40 text-amber-900 dark:text-amber-100 text-[11px] font-bold flex items-center gap-1.5 transition cursor-pointer"
                                >
                                    <i class="fa-solid fa-calendar-arrow-down fa-calendar-days text-amber-600 dark:text-amber-300"></i>
                                    <span>
                                        Shift {{ availabilitySuggestions.next_consecutive_window.nights }}-night stay to
                                        {{ formatShortDate(availabilitySuggestions.next_consecutive_window.arrival_date) }} &rarr; {{ formatShortDate(availabilitySuggestions.next_consecutive_window.departure_date) }}
                                    </span>
                                </button>
                            </div>

                            <!-- Option 3: Switch to an available alternative Room Type for the exact same dates -->
                            <div v-if="availabilitySuggestions.alternative_room_types?.length" class="space-y-1.5 pt-1">
                                <div class="text-[10px] text-rose-700 dark:text-rose-200/80 font-semibold">
                                    Or switch to another room type available for {{ formatShortDate(arrivalDate) }} &rarr; {{ formatShortDate(departureDate) }}:
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="alt in availabilitySuggestions.alternative_room_types"
                                        :key="alt.id"
                                        type="button"
                                        @click="switchToAlternativeRoomType(alt.id)"
                                        class="px-3 py-1.5 rounded-xl bg-white hover:bg-slate-50 dark:bg-white/10 dark:hover:bg-white/20 border border-slate-200 dark:border-white/15 text-slate-900 dark:text-white text-[11px] font-bold flex items-center gap-2 transition cursor-pointer"
                                    >
                                        <i class="fa-solid fa-repeat text-primary"></i>
                                        <span>{{ alt.name }}</span>
                                        <span class="font-mono text-emerald-700 dark:text-emerald-300">{{ formatNaira(alt.base_rate) }}/night</span>
                                        <span class="text-[10px] text-slate-500 dark:text-white/70">({{ alt.available_count }} left)</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 rounded-2xl p-3">
                        <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-bold text-slate-500 dark:text-[#ecebf6]/50 mb-2">
                            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                        </div>
                        <div class="grid grid-cols-7 gap-1 text-center text-xs">
                            <template v-for="(cell, i) in calendarDays" :key="i">
                                <div v-if="!cell" class="h-8"></div>
                                <button
                                    v-else
                                    type="button"
                                    :disabled="cell.isPast || cell.isBooked || (cell.isTooFar && !pickingEndNight)"
                                    @click="pickCalendarDay(cell)"
                                    :class="{
                                        'bg-primary text-white font-black': cell.isSelected,
                                        'bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 line-through cursor-not-allowed': cell.isBooked && !cell.isSelected,
                                        'opacity-30 cursor-not-allowed text-slate-500 dark:text-[#ecebf6]': (cell.isPast || (cell.isTooFar && !pickingEndNight)) && !cell.isBooked && !cell.isSelected,
                                        'hover:bg-slate-200 dark:hover:bg-white/10 text-slate-800 dark:text-[#ecebf6] cursor-pointer': !cell.isPast && !cell.isBooked && !(cell.isTooFar && !pickingEndNight) && !cell.isSelected,
                                    }"
                                    class="h-8 rounded-lg font-semibold transition"
                                >
                                    {{ cell.day }}
                                </button>
                            </template>
                        </div>
                        <div class="flex items-center gap-4 text-[10px] text-slate-600 dark:text-[#ecebf6]/75 mt-2.5 pt-2 border-t border-slate-200 dark:border-white/10">
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-primary"></span> Selected</span>
                            <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-rose-100 dark:bg-rose-950 border border-rose-400 dark:border-rose-500/40"></span> Booked</span>
                            <span v-if="loadingCalendar" class="italic">Syncing...</span>
                            <button
                                type="button"
                                @click="resetDates"
                                class="ml-auto text-[11px] font-bold text-amber-600 hover:text-amber-700 dark:text-amber-300 dark:hover:text-amber-200 hover:underline cursor-pointer"
                            >
                                Reset Dates
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div>
                            <label class="block text-[10px] uppercase text-slate-500 dark:text-[#ecebf6]/60 mb-1">Check-In</label>
                            <input v-model="arrivalDate" :min="today" :max="maxCheckInDate || undefined" type="date" required class="w-full px-3 py-2 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white [color-scheme:light] dark:[color-scheme:dark]" />
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase text-slate-500 dark:text-[#ecebf6]/60 mb-1">Check-Out</label>
                            <input v-model="departureDate" :min="arrivalDate" :max="maxCheckOutDate || undefined" type="date" required class="w-full px-3 py-2 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white [color-scheme:light] dark:[color-scheme:dark]" />
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase text-slate-500 dark:text-[#ecebf6]/60 mb-1">Adults</label>
                            <input v-model.number="adults" type="number" min="1" max="20" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white" />
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase text-slate-500 dark:text-[#ecebf6]/60 mb-1">Children</label>
                            <input v-model.number="children" type="number" min="0" max="20" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white" />
                        </div>
                    </div>

                    <!-- Room Occupancy / Guest Capacity Guard -->
                    <div
                        v-if="exceedsGuestCapacity"
                        class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/60 border border-amber-300 dark:border-amber-500/40 text-amber-900 dark:text-amber-200 text-[11px] flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex items-center gap-2">
                            <i class="fa-solid fa-users text-amber-600 dark:text-amber-400"></i>
                            <span>
                                {{ roomCount }} &times; {{ selectedRoomType?.name || 'Room' }} fits up to <strong>{{ maxGuestsCapacity }} guests</strong> (you entered <strong>{{ totalGuestsCount }}</strong>).
                            </span>
                        </div>
                        <button
                            v-if="roomCount < maxSelectableRooms"
                            type="button"
                            @click="incrementRooms"
                            class="px-2.5 py-1 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 dark:bg-amber-500/25 dark:hover:bg-amber-500/35 border border-amber-500/40 dark:border-amber-400/40 text-amber-900 dark:text-amber-100 text-[10px] font-black transition cursor-pointer"
                        >
                            + Add 1 Room
                        </button>
                    </div>
                </div>

                <!-- Step 3: Guest Details & Refundable Caution Fee -->
                <div class="space-y-3">
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-[#cbc8dc]">3. Guest Information</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <input v-model="guestFirstName" type="text" required placeholder="First Name *" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500" />
                        <input v-model="guestLastName" type="text" required placeholder="Last Name *" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500" />
                        <input v-model="guestPhone" type="text" required placeholder="Phone (+234 800 000 0000) *" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500" />
                        <input v-model="guestEmail" type="email" required placeholder="Email Address *" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500" />
                    </div>
                    <input v-model="specialRequests" type="text" placeholder="Special requests (e.g. Early check-in, airport pickup)..." class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500" />

                    <!-- Promo / Coupon Code -->
                    <div class="flex gap-2">
                        <input
                            v-model="promoCodeInput"
                            type="text"
                            placeholder="Referral or Promo Code (optional)"
                            class="flex-1 px-3.5 py-2.5 rounded-xl bg-white dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 dark:placeholder:text-slate-500 uppercase font-mono"
                        />
                        <button
                            type="button"
                            @click="applyPromoCode"
                            :disabled="applyingPromo"
                            class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 dark:bg-white/10 dark:hover:bg-white/20 text-slate-900 dark:text-white font-bold transition cursor-pointer"
                        >
                            {{ applyingPromo ? '...' : 'Apply' }}
                        </button>
                    </div>

                    <!-- Refundable Caution Fee (Nigerian Hospitality Standard) -->
                    <div v-if="Number(hotel.caution_fee_amount || 0) > 0" class="bg-amber-50/70 dark:bg-[#1a1726] border border-amber-300 dark:border-amber-500/30 rounded-2xl p-4 space-y-3">
                        <label class="flex items-center justify-between gap-3 cursor-pointer">
                            <div>
                                <div class="font-bold text-amber-800 dark:text-amber-300">Refundable Caution Fee ({{ formatNaira(hotel.caution_fee_amount) }})</div>
                                <div class="text-[11px] text-slate-600 dark:text-[#ecebf6]/70">Refunded automatically to your Nigerian bank account upon room inspection at checkout.</div>
                            </div>
                            <input v-model="includeCautionFee" type="checkbox" class="rounded text-primary w-4 h-4" />
                        </label>

                        <div v-if="includeCautionFee" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-2 border-t border-amber-200 dark:border-white/10">
                            <select v-model="refundBankName" class="px-3 py-2 rounded-xl bg-white dark:bg-[#0b0a12] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white">
                                <option v-for="b in banks" :key="b" :value="b">{{ b }}</option>
                            </select>
                            <input v-model="refundAccountNumber" type="text" maxlength="10" placeholder="10-Digit NUBAN" class="px-3 py-2 rounded-xl bg-white dark:bg-[#0b0a12] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 font-mono" />
                            <input v-model="refundAccountName" type="text" placeholder="Account Holder Name" class="px-3 py-2 rounded-xl bg-white dark:bg-[#0b0a12] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400" />
                        </div>
                    </div>
                </div>

                <!-- Step 4: Payment Option -->
                <div class="space-y-2.5">
                    <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-[#cbc8dc]">4. Choose Payment Option</label>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <button
                            v-if="hasPaystack"
                            type="button"
                            @click="paymentOption = 'paystack'"
                            :class="paymentOption === 'paystack'
                                ? 'border-primary bg-primary/10 dark:bg-primary/15 text-primary dark:text-white'
                                : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-[#1a1726] text-slate-700 dark:text-[#cbc8dc] hover:border-slate-300 dark:hover:border-white/25'"
                            class="p-3 rounded-xl border font-bold text-center transition cursor-pointer"
                        >
                            ðŸ’³ Pay via Paystack
                        </button>
                        <button
                            v-if="hasFlutterwave"
                            type="button"
                            @click="paymentOption = 'flutterwave'"
                            :class="paymentOption === 'flutterwave'
                                ? 'border-primary bg-primary/10 dark:bg-primary/15 text-primary dark:text-white'
                                : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-[#1a1726] text-slate-700 dark:text-[#cbc8dc] hover:border-slate-300 dark:hover:border-white/25'"
                            class="p-3 rounded-xl border font-bold text-center transition cursor-pointer"
                        >
                            âš¡ Pay via Flutterwave
                        </button>
                        <button
                            v-if="hasPayAtReception"
                            type="button"
                            @click="paymentOption = 'pay_at_hotel'"
                            :class="paymentOption === 'pay_at_hotel'
                                ? 'border-primary bg-primary/10 dark:bg-primary/15 text-primary dark:text-white'
                                : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-[#1a1726] text-slate-700 dark:text-[#cbc8dc] hover:border-slate-300 dark:hover:border-white/25'"
                            class="p-3 rounded-xl border font-bold text-center transition cursor-pointer"
                        >
                            ðŸ¨ Pay at Reception
                        </button>
                    </div>
                    <div
                        v-if="!hasAnyPaymentOption"
                        class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-500/40 text-rose-800 dark:text-rose-200 text-xs font-semibold"
                    >
                        No online payment options are currently enabled for this hotel. Please contact reception to book.
                    </div>
                </div>

                <!-- Customizable Check-In / Check-Out Times & Policy Notice -->
                <div class="bg-slate-50 dark:bg-[#1a1726]/80 border border-slate-200 dark:border-white/10 rounded-2xl p-3.5 space-y-1.5 text-[11px] text-slate-600 dark:text-[#cbc8dc]">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 font-bold text-slate-900 dark:text-white">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-regular fa-clock text-emerald-600 dark:text-emerald-400"></i>
                            Check-In: {{ formatTime12h(hotel.check_in_time || '14:00') }}
                        </span>
                        <span class="flex items-center gap-1.5">
                            <i class="fa-regular fa-clock text-amber-600 dark:text-amber-400"></i>
                            Check-Out: {{ formatTime12h(hotel.check_out_time || '12:00') }}
                        </span>
                    </div>
                    <p v-if="hotel.booking_policy" class="text-[11px] text-slate-500 dark:text-[#9893ad] leading-relaxed">
                        {{ hotel.booking_policy }}
                    </p>
                </div>

                <!-- Price Breakdown Card -->
                <div class="bg-slate-100/80 dark:bg-[#0b0a12] border border-slate-200 dark:border-white/10 rounded-2xl p-4 space-y-2">
                    <div class="flex justify-between text-slate-600 dark:text-[#cbc8dc]">
                        <span>{{ roomCount }} {{ roomCount === 1 ? 'Room' : 'Rooms' }} &times; {{ nightsCount }} {{ nightsCount === 1 ? 'night' : 'nights' }}</span>
                        <span class="font-mono text-slate-900 dark:text-[#ecebf6]">{{ formatNaira(roomSubtotal) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-600 dark:text-[#cbc8dc]">
                        <span>VAT, Service Charge &amp; Consumption Tax</span>
                        <span class="font-mono text-slate-900 dark:text-[#ecebf6]">{{ formatNaira(taxesAmount) }}</span>
                    </div>
                    <div v-if="cautionAmount > 0" class="flex justify-between text-amber-700 dark:text-amber-300">
                        <span>Refundable Caution Fee</span>
                        <span class="font-mono">{{ formatNaira(cautionAmount) }}</span>
                    </div>
                    <div v-if="promoDiscountAmount > 0" class="flex justify-between text-emerald-700 dark:text-emerald-400">
                        <span>Promo Discount ({{ appliedPromo.code }})</span>
                        <span class="font-mono">-{{ formatNaira(promoDiscountAmount) }}</span>
                    </div>
                    <div class="flex justify-between text-base font-black pt-2 border-t border-slate-200 dark:border-white/10 text-slate-900 dark:text-white">
                        <span>Total</span>
                        <span class="font-mono text-primary">{{ formatNaira(grandTotal) }}</span>
                    </div>
                </div>
            </form>

            <!-- Prominent Booking Failed Banner (always visible above footer when payment/booking fails) -->
            <div
                v-if="!bookingSuccess && bookingError"
                class="px-5 py-3 bg-rose-50 dark:bg-rose-950/90 border-t border-rose-300 dark:border-rose-500/40 text-rose-900 dark:text-rose-100 flex items-start justify-between gap-3 text-xs shrink-0"
            >
                <div class="flex items-start gap-2.5 min-w-0">
                    <i class="fa-solid fa-circle-xmark text-rose-600 dark:text-rose-400 text-base mt-0.5 shrink-0"></i>
                    <div class="space-y-0.5">
                        <div class="font-black uppercase tracking-wider text-[11px] text-rose-700 dark:text-rose-300">
                            Booking Failed &mdash; Reservation Not Placed
                        </div>
                        <p class="text-[11px] leading-relaxed text-rose-800 dark:text-rose-100/90">
                            {{ bookingError }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="bookingError = ''"
                    class="text-rose-600 hover:text-rose-900 dark:text-rose-300 dark:hover:text-white p-1 shrink-0 cursor-pointer"
                    title="Dismiss error"
                >
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <!-- Always-Visible Sticky Summary Bar -->
            <div
                v-if="!bookingSuccess"
                class="px-4 py-3 sm:px-5 sm:py-3.5 pb-[max(0.875rem,env(safe-area-inset-bottom))] bg-slate-50 dark:bg-[#0b0a12] border-t border-slate-200 dark:border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 shrink-0"
            >
                <div class="min-w-0">
                    <div class="text-xs font-extrabold text-slate-900 dark:text-white truncate">
                        {{ roomCount }} &times; {{ selectedRoomType?.name || 'Room' }} &middot; {{ nightsCount }} {{ nightsCount === 1 ? 'Night' : 'Nights' }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-[#9893ad] truncate">
                        {{ arrivalDate }} &rarr; {{ departureDate }} &middot; <span class="font-mono font-black text-slate-900 dark:text-white">{{ formatNaira(grandTotal) }}</span>
                    </div>
                </div>

                <button
                    type="submit"
                    form="publicBookingForm"
                    :disabled="submitting || !hasAnyPaymentOption || !paymentOption || availableCount === 0 || conflictingDates.length > 0 || isBeyondAdvanceLimit || isBeyondMaxNights"
                    class="w-full sm:w-auto px-6 py-3 rounded-full bg-primary hover:bg-primary-dark text-white font-black text-xs uppercase tracking-wider shadow-lg transition disabled:opacity-40 disabled:cursor-not-allowed shrink-0 cursor-pointer text-center"
                >
                    {{
                        submitting
                            ? 'Securing Room...'
                            : (availableCount === 0
                                ? 'Sold Out'
                                : (paymentOption === 'pay_at_hotel'
                                    ? `Confirm · ${formatNaira(grandTotal)}`
                                    : `Reserve & Pay · ${formatNaira(grandTotal)}`))
                    }}
                </button>
            </div>
        </div>
    </div>
</template>

