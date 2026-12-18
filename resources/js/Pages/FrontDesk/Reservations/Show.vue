<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { formatDate } from '@/Utils/date';
import { useHotelFeatures } from '@/Composables/useHotelFeatures';
import { usePermissions } from '@/Composables/usePermissions';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    reservation: {
        type: Object,
        required: true,
    },
    availableRooms: {
        type: Array,
        default: () => [],
    },
    moveCandidates: {
        type: Array,
        default: () => [],
    },
    moveWindow: {
        type: Object,
        default: () => ({ from: '', to: '' }),
    },
    folioSummary: {
        type: Object,
        default: null,
    },
    idTypes: {
        type: Array,
        default: () => [],
    },
    canCancel: {
        type: Boolean,
        default: true,
    },
    canOverrideUnpaidCheckout: {
        type: Boolean,
        default: false,
    },
    isOverdueCheckout: {
        type: Boolean,
        default: false,
    },
    overdueDays: {
        type: Number,
        default: 0,
    },
    checkoutDueLabel: {
        type: String,
        default: '',
    },
});

const toast = useToast();
const { hasFeature } = useHotelFeatures();
const { can } = usePermissions();

// Modals
const isCheckInModalOpen = ref(false);
const selectedRoomId = ref(props.reservation.room_id || (props.availableRooms.length ? props.availableRooms[0].id : ''));
const checkInIdType = ref(props.reservation.guest?.id_type || '');
const checkInIdNumber = ref(props.reservation.guest?.id_number || '');
const allowUncleanRoom = ref(false);
const checkingIn = ref(false);

const selectedCheckInRoom = computed(() => {
    return props.availableRooms.find((r) => Number(r.id) === Number(selectedRoomId.value)) || null;
});

const isSelectedRoomUnclean = computed(() => {
    const st = selectedCheckInRoom.value?.status;
    return Boolean(st && st !== 'available');
});

const isCancelModalOpen = ref(false);
const cancelReason = ref('');

const isExtendModalOpen = ref(false);
const newDepartureDate = ref(props.reservation.departure_date?.slice(0, 10) || '');
const extendReason = ref('');

// Move Room Modal State
const isMoveModalOpen = ref(false);
const moveNewRoomId = ref('');
const moveOldRoomStatus = ref('maintenance');
const moveReason = ref('');
const moveSubmitting = ref(false);
const quickMoveReasons = ['AC not cooling', 'Plumbing / water issue', 'Guest requested quieter room', 'Complimentary room upgrade'];

const freeMoveRooms = computed(() => props.moveCandidates.filter((r) => r.is_free_for_stay));
const clashingMoveRooms = computed(() => props.moveCandidates.filter((r) => !r.is_free_for_stay));

const openMoveModal = () => {
    moveNewRoomId.value = freeMoveRooms.value.length ? freeMoveRooms.value[0].id : '';
    moveOldRoomStatus.value = props.reservation.status === 'checked_in' ? 'maintenance' : 'available';
    moveReason.value = '';
    isMoveModalOpen.value = true;
};

const performMoveRoom = () => {
    if (!moveNewRoomId.value) {
        toast.error('Please select a free target room.');
        return;
    }
    if (!moveReason.value.trim()) {
        toast.error('Please enter a reason for moving the room.');
        return;
    }

    moveSubmitting.value = true;
    router.post(route('frontdesk.reservations.move-room', props.reservation.id), {
        new_room_id: moveNewRoomId.value,
        old_room_status: moveOldRoomStatus.value,
        reason: moveReason.value.trim(),
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isMoveModalOpen.value = false;
        },
        onFinish: () => {
            moveSubmitting.value = false;
        },
    });
};

const performExtendStay = () => {
    router.post(route('frontdesk.reservations.extend', props.reservation.id), {
        new_departure_date: newDepartureDate.value,
        reason: extendReason.value,
    }, {
        onSuccess: () => {
            isExtendModalOpen.value = false;
        },
    });
};

const performEarlyCheckout = () => {
    const reason = prompt('Reason for early checkout credit (optional):');
    if (reason === null) return;
    router.post(route('frontdesk.reservations.early-checkout', props.reservation.id), {
        reason,
    });
};

const sendConfirmationSms = () => {
    router.post(route('frontdesk.reservations.sms', props.reservation.id));
};

// Check In Action
const performCheckIn = () => {
    if (!selectedRoomId.value) {
        toast.error('Please select a room to check in.');
        return;
    }

    checkingIn.value = true;
    router.post(route('frontdesk.reservations.checkin', props.reservation.id), {
        room_id: selectedRoomId.value,
        id_type: checkInIdType.value || null,
        id_number: checkInIdNumber.value?.trim() || null,
        allow_unclean_room: allowUncleanRoom.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isCheckInModalOpen.value = false;
            allowUncleanRoom.value = false;
        },
        onFinish: () => {
            checkingIn.value = false;
        },
    });
};

// Check Out Action (Modal with Overdue Checkout & Unpaid Balance Guards + Manager/SuperAdmin Override)
const isCheckOutModalOpen = ref(false);
const checkOutAllowUnpaid = ref(false);
const checkOutAllowOverdue = ref(false);
const checkOutOverrideReason = ref('');
const checkingOut = ref(false);

const hasUnpaidBalance = computed(() => Number(props.folioSummary?.balance || 0) > 0.01);
const requiresCheckoutOverride = computed(() => props.isOverdueCheckout || hasUnpaidBalance.value);
const isCheckoutOverrideSatisfied = computed(() => {
    if (!requiresCheckoutOverride.value) return true;
    if (!props.canOverrideUnpaidCheckout) return false;
    if (props.isOverdueCheckout && !checkOutAllowOverdue.value) return false;
    if (hasUnpaidBalance.value && !checkOutAllowUnpaid.value) return false;
    return checkOutOverrideReason.value.trim().length > 0;
});

const todayLocalDate = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

const isFutureArrival = computed(() => {
    const arr = String(props.reservation?.arrival_date || '').slice(0, 10);
    return Boolean(arr && arr > todayLocalDate());
});

const nightsCount = computed(() => {
    if (props.reservation?.nights_count) return Number(props.reservation.nights_count);
    const arr = String(props.reservation?.arrival_date || '').slice(0, 10);
    const dep = String(props.reservation?.departure_date || '').slice(0, 10);
    if (!arr || !dep) return 1;
    const diff = Math.round((new Date(`${dep}T00:00:00`) - new Date(`${arr}T00:00:00`)) / 86400000);
    return diff > 0 ? diff : 1;
});

const openCheckOutModal = () => {
    checkOutAllowUnpaid.value = false;
    checkOutAllowOverdue.value = false;
    checkOutOverrideReason.value = '';
    isCheckOutModalOpen.value = true;
};

const openExtendStayToToday = () => {
    isCheckOutModalOpen.value = false;
    newDepartureDate.value = todayLocalDate();
    if (!extendReason.value.trim()) {
        extendReason.value = 'Overdue checkout extension';
    }
    isExtendModalOpen.value = true;
};

const performCheckOut = () => {
    checkingOut.value = true;
    router.post(route('frontdesk.reservations.checkout', props.reservation.id), {
        allow_unpaid: checkOutAllowUnpaid.value,
        allow_overdue: checkOutAllowOverdue.value,
        override_reason: checkOutOverrideReason.value.trim() || null,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isCheckOutModalOpen.value = false;
        },
        onFinish: () => {
            checkingOut.value = false;
        },
    });
};

// Cancel Action
const cancelling = ref(false);
const performCancel = () => {
    cancelling.value = true;
    router.post(route('frontdesk.reservations.cancel', props.reservation.id), {
        reason: cancelReason.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            isCancelModalOpen.value = false;
            cancelReason.value = '';
        },
        onFinish: () => {
            cancelling.value = false;
        },
    });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'checked_in':
            return { bg: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20', label: 'Checked In (In-House)' };
        case 'confirmed':
            return { bg: 'bg-blue-500/10 text-blue-600 dark:text-blue-400 border-blue-500/20', label: 'Confirmed' };
        case 'tentative':
            return { bg: 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20', label: 'Tentative' };
        case 'checked_out':
            return { bg: 'bg-gray-500/10 text-gray-600 dark:text-gray-400 border-gray-500/20', label: 'Checked Out' };
        case 'cancelled':
            return { bg: 'bg-red-500/10 text-red-600 dark:text-red-400 border-red-500/20', label: 'Cancelled' };
        default:
            return { bg: 'bg-gray-100 text-gray-600 border-gray-200', label: status };
    }
};
</script>

<template>
    <Head :title="`Reservation ${reservation.reservation_number}`" />

    <div class="max-w-5xl mx-auto space-y-6">
        
        <!-- Header Banner & Operational Actions -->
        <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-5">
            <!-- Row 1: Identity & Back -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 text-xs font-bold text-primary dark:text-secondary-200 uppercase tracking-wider">
                        <Link :href="route('frontdesk.reservations.index')" class="hover:underline">Reservations</Link>
                        <span>/</span>
                        <span class="truncate">Folio #{{ reservation.reservation_number }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 mt-1.5">
                        <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white tracking-tight whitespace-nowrap">
                            {{ reservation.reservation_number }}
                        </h1>
                        <span
                            class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider border whitespace-nowrap"
                            :class="getStatusBadge(reservation.status).bg"
                        >
                            {{ getStatusBadge(reservation.status).label }}
                        </span>
                        <span
                            v-if="isOverdueCheckout"
                            class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider border whitespace-nowrap bg-rose-100 text-rose-800 border-rose-300 dark:bg-rose-950/60 dark:text-rose-200 dark:border-rose-700"
                        >
                            <i class="fa-solid fa-clock mr-1"></i>
                            Overdue {{ overdueDays }} {{ overdueDays === 1 ? 'Day' : 'Days' }}
                        </span>
                    </div>
                </div>

                <Link
                    :href="route('frontdesk.reservations.index')"
                    class="px-4 py-2.5 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-xl font-bold text-xs inline-flex items-center gap-2 whitespace-nowrap self-start sm:self-center transition shrink-0"
                >
                    <i class="fa-solid fa-arrow-left text-[11px]"></i>
                    <span>Back</span>
                </Link>
            </div>

            <!-- Overdue Checkout Alert Banner -->
            <div
                v-if="isOverdueCheckout"
                class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
            >
                <div class="flex items-start gap-2.5 text-amber-900 dark:text-amber-200">
                    <i class="fa-solid fa-clock text-amber-600 dark:text-amber-400 text-base mt-0.5 shrink-0"></i>
                    <div class="space-y-0.5">
                        <div class="font-black uppercase tracking-wider text-[11px]">
                            Checkout Overdue ({{ overdueDays }} {{ overdueDays === 1 ? 'Day' : 'Days' }} Past Due)
                        </div>
                        <p class="text-[11px] leading-relaxed">
                            Scheduled checkout was due on <strong>{{ checkoutDueLabel }}</strong>.
                            Extend the stay to today and collect payment for the extra night(s) before checking out &mdash; only a <strong>Hotel Manager</strong> or <strong>Super Admin</strong> can override overdue checkout.
                        </p>
                    </div>
                </div>
                <button
                    v-if="hasFeature('stay_modifications')"
                    type="button"
                    @click="openExtendStayToToday"
                    class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white font-bold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-1.5 whitespace-nowrap self-start sm:self-center shrink-0 cursor-pointer"
                >
                    <i class="fa-solid fa-calendar-plus"></i>
                    <span>Extend Stay to Today</span>
                </button>
            </div>

            <!-- Row 2: Clean Spaced Action Toolbar -->
            <div class="pt-4 border-t border-gray-100 dark:border-gray-700/80 flex flex-wrap items-center gap-2.5">
                <!-- Primary: Check In -->
                <button
                    v-if="(reservation.status === 'confirmed' || reservation.status === 'tentative') && !isFutureArrival"
                    @click="isCheckInModalOpen = true"
                    class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm hover:shadow transition inline-flex items-center gap-2 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-check"></i>
                    <span>Check In Guest</span>
                </button>
                <span
                    v-else-if="(reservation.status === 'confirmed' || reservation.status === 'tentative') && isFutureArrival"
                    class="px-3.5 py-2.5 bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60 font-bold text-xs rounded-xl inline-flex items-center gap-1.5 whitespace-nowrap"
                    :title="`Check-in opens on ${formatDate(reservation.arrival_date)}`"
                >
                    <i class="fa-regular fa-calendar-clock"></i>
                    <span>Check-In Opens {{ formatDate(reservation.arrival_date) }}</span>
                </span>

                <!-- Primary: Check Out -->
                <button
                    v-if="reservation.status === 'checked_in'"
                    @click="openCheckOutModal"
                    class="px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-sm hover:shadow transition inline-flex items-center gap-2 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span>Check Out</span>
                </button>

                <!-- Primary: Guest Folio & Billing -->
                <Link
                    v-if="reservation.folio"
                    :href="route('billing.folios.show', reservation.folio.id)"
                    class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-xl shadow-sm hover:shadow transition inline-flex items-center gap-2 whitespace-nowrap"
                >
                    <i class="fa-solid fa-file-invoice-dollar"></i>
                    <span>Folio &amp; Billing</span>
                </Link>

                <!-- Secondary: Move Room / Transfer -->
                <button
                    v-if="can('reservations.move_room') && ['confirmed', 'tentative', 'checked_in'].includes(reservation.status)"
                    @click="openMoveModal"
                    class="px-4 py-2.5 bg-purple-50 hover:bg-purple-100 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300 border border-purple-200/70 dark:border-purple-800/50 font-bold text-xs rounded-xl transition inline-flex items-center gap-2 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-right-left"></i>
                    <span>Move Room</span>
                </button>

                <!-- Secondary: Extend Stay -->
                <button
                    v-if="hasFeature('stay_modifications') && ['confirmed', 'tentative', 'checked_in'].includes(reservation.status)"
                    @click="isExtendModalOpen = true"
                    class="px-4 py-2.5 bg-sky-50 hover:bg-sky-100 text-sky-700 dark:bg-sky-950/40 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50 font-bold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-calendar-plus"></i>
                    <span>Extend Stay</span>
                </button>

                <!-- Secondary: Early Checkout -->
                <button
                    v-if="hasFeature('stay_modifications') && reservation.status === 'checked_in' && !isOverdueCheckout"
                    @click="performEarlyCheckout"
                    class="px-4 py-2.5 bg-orange-50 hover:bg-orange-100 text-orange-700 dark:bg-orange-950/40 dark:text-orange-300 border border-orange-200/70 dark:border-orange-800/50 font-bold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Early Checkout</span>
                </button>

                <!-- Utility: Registration Card -->
                <a
                    v-if="hasFeature('stay_modifications')"
                    :href="route('frontdesk.reservations.registration-card', reservation.id)"
                    target="_blank"
                    class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-200 font-bold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap"
                >
                    <i class="fa-solid fa-id-card"></i>
                    <span>Reg. Card</span>
                </a>

                <!-- Utility: Send SMS -->
                <button
                    v-if="hasFeature('sms_notifications')"
                    @click="sendConfirmationSms"
                    class="px-4 py-2.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/50 font-bold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-comment-sms"></i>
                    <span>Send SMS</span>
                </button>

                <!-- Destructive: Cancel Booking (hidden once a checked-in guest has passed check-in day) -->
                <button
                    v-if="canCancel"
                    @click="isCancelModalOpen = true"
                    class="sm:ml-auto px-4 py-2.5 bg-red-50 hover:bg-red-100 text-red-600 dark:bg-red-950/30 dark:text-red-400 border border-red-200/70 dark:border-red-900/50 font-bold text-xs rounded-xl transition inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                >
                    <i class="fa-solid fa-ban"></i>
                    <span>Cancel</span>
                </button>
            </div>
        </div>

        <!-- 2 Column Details Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            
            <!-- Guest Profile Card -->
            <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2">
                    <span>👤 Guest Information</span>
                </h2>

                <div class="space-y-3 text-xs">
                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Full Name:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white text-sm">
                            {{ reservation.guest?.full_name }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Phone Number:</span>
                        <span class="font-bold text-gray-900 dark:text-white">
                            📞 {{ reservation.guest?.phone }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Email Address:</span>
                        <span class="font-semibold text-gray-700 dark:text-gray-300">
                            {{ reservation.guest?.email || 'N/A' }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">ID Document:</span>
                        <span class="font-bold text-gray-900 dark:text-white">
                            {{ (reservation.guest?.id_type || 'NIN').toUpperCase() }}: {{ reservation.guest?.id_number || 'N/A' }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Nationality:</span>
                        <span class="font-semibold text-gray-700 dark:text-gray-300">
                            {{ reservation.guest?.nationality || 'Nigerian' }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Address:</span>
                        <span class="font-semibold text-gray-700 dark:text-gray-300 text-right max-w-xs">
                            {{ reservation.guest?.address || 'N/A' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Stay & Rate Information Card -->
            <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2">
                    <span>🏨 Stay & Billing Details</span>
                </h2>

                <div class="space-y-3 text-xs">
                    <div class="flex justify-between items-center">
                        <span class="text-gray-400 font-bold">Room Assigned:</span>
                        <span v-if="reservation.room" class="font-black text-emerald-600 dark:text-emerald-400 text-base">
                            Room #{{ reservation.room.room_number }} (Floor {{ reservation.room.floor }})
                        </span>
                        <span v-else class="text-amber-500 font-bold italic">
                            Unassigned (Select at Check-in)
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Room Type:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">
                            {{ reservation.room_type?.name }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Check-In Date:</span>
                        <span class="font-bold text-gray-900 dark:text-white">
                            {{ formatDate(reservation.arrival_date) }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Check-Out Date:</span>
                        <span class="font-bold text-gray-900 dark:text-white">
                            {{ formatDate(reservation.departure_date) }}
                        </span>
                    </div>

                    <div class="flex justify-between items-center">
                        <span class="text-gray-400 font-bold">Duration:</span>
                        <span class="px-2.5 py-0.5 rounded-full bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200 font-black text-xs">
                            {{ nightsCount }} {{ nightsCount === 1 ? 'Night' : 'Nights' }}
                        </span>
                    </div>

                    <div class="flex justify-between">
                        <span class="text-gray-400 font-bold">Guests:</span>
                        <span class="font-semibold text-gray-700 dark:text-gray-300">
                            {{ reservation.adults }} Adult(s), {{ reservation.children }} Children
                        </span>
                    </div>

                    <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex justify-between">
                        <span class="text-gray-400 font-bold">Nightly Rate:</span>
                        <span class="font-extrabold text-gray-900 dark:text-white">
                            {{ formatNaira(reservation.rate_applied) }}
                        </span>
                    </div>

                    <div class="flex justify-between items-baseline pt-1">
                        <span class="font-black text-gray-900 dark:text-white uppercase tracking-wider">
                            Total Stay Estimate ({{ nightsCount }} {{ nightsCount === 1 ? 'Night' : 'Nights' }}):
                        </span>
                        <span class="text-xl font-black text-primary dark:text-secondary-200">
                            {{ formatNaira(Number(reservation.rate_applied || 0) * nightsCount) }}
                        </span>
                    </div>
                </div>
            </div>

        </div>

        <!-- Status History & Audit Timeline Card -->
        <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700 flex items-center gap-2">
                <span>📜 Status History & Operational Timeline</span>
            </h2>

            <div class="space-y-4 pl-4 border-l-2 border-gray-100 dark:border-gray-700">
                <div 
                    v-for="log in reservation.status_history" 
                    :key="log.id"
                    class="relative pl-4 text-xs"
                >
                    <div class="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full bg-primary ring-4 ring-white dark:ring-gray-800"></div>
                    <div class="flex items-center gap-2">
                        <span class="font-extrabold text-gray-900 dark:text-white">
                            {{ log.note }}
                        </span>
                        <span class="text-[10px] text-gray-400">
                            ({{ log.created_at ? new Date(log.created_at).toLocaleString() : 'Recently' }})
                        </span>
                    </div>
                    <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                        Status changed to <strong class="uppercase">{{ log.to_status }}</strong> by {{ log.user?.name || 'System / Staff' }}
                    </div>
                </div>

                <div v-if="!reservation.status_history || !reservation.status_history.length" class="text-xs text-gray-400 italic">
                    No status history records found.
                </div>
            </div>
        </div>

        <!-- Check-in Modal with Optional Reception Verification (Payment, Room Readiness, Guest ID) -->
        <div v-if="isCheckInModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[82vh] flex flex-col overflow-hidden shadow-2xl border border-gray-200 dark:border-gray-700 animate-in fade-in zoom-in-95">
                <!-- Fixed Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div>
                        <h3 class="text-lg font-black text-gray-900 dark:text-white">
                            Check In Guest
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400">
                            {{ reservation.guest?.full_name }} &middot; <span class="font-mono font-bold">{{ reservation.reservation_number }}</span>
                        </p>
                    </div>
                    <button @click="isCheckInModalOpen = false" class="p-1.5 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer">✕</button>
                </div>

                <!-- Scrollable Body -->
                <div class="p-6 overflow-y-auto space-y-4 text-xs">
                    <!-- 1. Payment & Caution Fee Status (Informational / Optional) -->
                    <div
                        v-if="folioSummary"
                        :class="folioSummary.is_paid
                            ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/60'
                            : 'bg-amber-50 dark:bg-amber-950/30 border-amber-300 dark:border-amber-800/60'"
                        class="p-3.5 rounded-2xl border space-y-1.5"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                :class="folioSummary.is_paid ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-800 dark:text-amber-200'"
                                class="font-black flex items-center gap-1.5"
                            >
                                <i :class="folioSummary.is_paid ? 'fa-solid fa-circle-check' : 'fa-solid fa-wallet'"></i>
                                <span>{{ folioSummary.is_paid ? 'Paid in Full' : `Balance Due: ${formatNaira(folioSummary.balance)}` }}</span>
                            </span>
                            <Link
                                v-if="!folioSummary.is_paid && folioSummary.folio_id && can('folio.manage')"
                                :href="route('billing.folios.show', folioSummary.folio_id)"
                                class="px-2.5 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[10px] font-bold transition"
                            >
                                Collect Payment &rarr;
                            </Link>
                        </div>
                        <div class="text-[11px] text-gray-600 dark:text-gray-300 flex flex-wrap gap-x-3 gap-y-0.5">
                            <span>Charges: <strong class="font-mono">{{ formatNaira(folioSummary.total_charges) }}</strong></span>
                            <span>Paid: <strong class="font-mono">{{ formatNaira(folioSummary.total_paid) }}</strong></span>
                            <span v-if="folioSummary.caution_fee_amount > 0">Caution Fee: <strong class="font-mono">{{ formatNaira(folioSummary.caution_fee_amount) }}</strong></span>
                        </div>
                        <p v-if="!folioSummary.is_paid" class="text-[10px] text-amber-700 dark:text-amber-300/90">
                            Optional: You may collect payment now or proceed with check-in and settle at checkout.
                        </p>
                    </div>

                    <!-- 2. Room Selection & Readiness Indicator -->
                    <div class="space-y-2">
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                            Select / Confirm Room
                        </label>
                        <select
                            v-model="selectedRoomId"
                            @change="allowUncleanRoom = false"
                            class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            required
                        >
                            <option v-for="room in availableRooms" :key="room.id" :value="room.id">
                                Room #{{ room.room_number }} (Floor {{ room.floor }}) — {{ room.status === 'available' ? 'Clean & Ready' : room.status.toUpperCase() }}
                            </option>
                        </select>

                        <!-- Room Readiness Warning (with Optional Override) -->
                        <div
                            v-if="isSelectedRoomUnclean"
                            class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800/60 space-y-2"
                        >
                            <div class="text-[11px] font-bold text-rose-800 dark:text-rose-200">
                                <i class="fa-solid fa-triangle-exclamation mr-1"></i>
                                Room #{{ selectedCheckInRoom?.room_number }} is currently marked <strong class="uppercase">{{ selectedCheckInRoom?.status }}</strong>.
                            </div>
                            <label class="flex items-center gap-2 text-[11px] text-rose-700 dark:text-rose-300 cursor-pointer select-none">
                                <input v-model="allowUncleanRoom" type="checkbox" class="rounded text-rose-600 focus:ring-rose-500" />
                                <span>Proceed anyway (override room readiness check)</span>
                            </label>
                        </div>
                    </div>

                    <!-- 3. Optional Guest ID Verification -->
                    <div class="p-3.5 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-gray-700 dark:text-gray-200">
                                Guest ID Verification
                            </span>
                            <span class="px-2 py-0.5 rounded-full bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-[10px] font-bold">
                                Optional
                            </span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">ID Type</label>
                                <select
                                    v-model="checkInIdType"
                                    class="w-full px-3 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-semibold text-gray-900 dark:text-white"
                                >
                                    <option value="">-- Skip / Not Provided --</option>
                                    <option v-for="t in idTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">ID Number</label>
                                <input
                                    v-model="checkInIdNumber"
                                    type="text"
                                    placeholder="e.g. NIN / Passport #"
                                    class="w-full px-3 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-mono text-gray-900 dark:text-white"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Fixed Footer -->
                <div class="px-6 py-4 flex items-center justify-end gap-3 border-t border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 shrink-0">
                    <button
                        type="button"
                        @click="isCheckInModalOpen = false"
                        class="px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-600 dark:text-gray-300 cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="performCheckIn"
                        :disabled="checkingIn || (isSelectedRoomUnclean && !allowUncleanRoom)"
                        class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-xs font-bold rounded-xl shadow transition cursor-pointer"
                    >
                        {{ checkingIn ? 'Checking In...' : 'Confirm Check-In' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Check Out Modal (with Overdue Checkout & Unpaid Balance Guards + Manager/SuperAdmin Override) -->
        <div
            v-if="isCheckOutModalOpen"
            @click.self="isCheckOutModalOpen = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full max-h-[82vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white flex items-center gap-2">
                        <i class="fa-solid fa-right-from-bracket text-amber-500"></i>
                        <span>Check Out Guest</span>
                    </h3>
                    <button type="button" @click="isCheckOutModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4 text-xs">
                    <p class="text-gray-600 dark:text-gray-300">
                        Check out <strong>{{ reservation.guest?.full_name }}</strong> from
                        <strong>Room #{{ reservation.room?.room_number || 'N/A' }}</strong> and mark the room Dirty for housekeeping?
                    </p>

                    <!-- Overdue Checkout Warning -->
                    <div
                        v-if="isOverdueCheckout"
                        class="p-4 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 space-y-3"
                    >
                        <div class="flex items-start gap-2.5 text-amber-900 dark:text-amber-200">
                            <i class="fa-solid fa-clock text-amber-600 dark:text-amber-400 text-base mt-0.5 shrink-0"></i>
                            <div class="space-y-1">
                                <div class="font-black uppercase tracking-wider text-[11px]">
                                    Overdue Checkout &mdash; {{ overdueDays }} {{ overdueDays === 1 ? 'Day' : 'Days' }} Past Due
                                </div>
                                <p class="text-[11px] leading-relaxed">
                                    Checkout was due on <strong>{{ checkoutDueLabel }}</strong>.
                                    Please <strong>Extend Stay</strong> to today and collect payment for the extra night(s), or ask a <strong>Hotel Manager / Super Admin</strong> to override checkout.
                                </p>
                            </div>
                        </div>

                        <button
                            v-if="hasFeature('stay_modifications')"
                            type="button"
                            @click="openExtendStayToToday"
                            class="w-full py-2.5 px-4 bg-sky-600 hover:bg-sky-700 text-white rounded-xl font-bold text-xs transition flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <i class="fa-solid fa-calendar-plus"></i>
                            <span>Extend Stay to Today &amp; Bill Extra Night(s)</span>
                        </button>
                    </div>

                    <!-- Unpaid Balance Warning -->
                    <div
                        v-if="hasUnpaidBalance"
                        class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 space-y-3"
                    >
                        <div class="flex items-start gap-2.5 text-rose-800 dark:text-rose-200">
                            <i class="fa-solid fa-triangle-exclamation text-rose-500 text-base mt-0.5 shrink-0"></i>
                            <div class="space-y-1">
                                <div class="font-black uppercase tracking-wider text-[11px]">
                                    Outstanding Balance: {{ formatNaira(folioSummary.balance) }}
                                </div>
                                <p class="text-[11px] leading-relaxed">
                                    This guest has not completed payment (Total Charges: {{ formatNaira(folioSummary.total_charges) }}, Paid: {{ formatNaira(folioSummary.total_paid) }}).
                                    Please collect payment in <strong>Folio &amp; Billing</strong> before checking out.
                                </p>
                            </div>
                        </div>

                        <Link
                            v-if="reservation.folio"
                            :href="route('billing.folios.show', reservation.folio.id)"
                            class="w-full py-2.5 px-4 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs transition flex items-center justify-center gap-2"
                        >
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                            <span>Open Folio &amp; Collect Payment</span>
                        </Link>
                    </div>

                    <!-- Unified Manager / Super Admin Override Panel -->
                    <div
                        v-if="requiresCheckoutOverride"
                        class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-2.5"
                    >
                        <template v-if="canOverrideUnpaidCheckout">
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                Manager / Super Admin Override
                            </div>
                            <label v-if="isOverdueCheckout" class="flex items-center gap-2 font-bold text-amber-800 dark:text-amber-200 cursor-pointer select-none">
                                <input v-model="checkOutAllowOverdue" type="checkbox" class="rounded text-amber-600 focus:ring-amber-500" />
                                <span>Allow overdue checkout without extending stay</span>
                            </label>
                            <label v-if="hasUnpaidBalance" class="flex items-center gap-2 font-bold text-rose-800 dark:text-rose-200 cursor-pointer select-none">
                                <input v-model="checkOutAllowUnpaid" type="checkbox" class="rounded text-rose-600 focus:ring-rose-500" />
                                <span>Allow unpaid checkout (balance {{ formatNaira(folioSummary.balance) }})</span>
                            </label>
                            <div v-if="(isOverdueCheckout && checkOutAllowOverdue) || (hasUnpaidBalance && checkOutAllowUnpaid)">
                                <label class="block text-[10px] font-bold uppercase text-gray-600 dark:text-gray-300 mb-1">
                                    Override Reason *
                                </label>
                                <input
                                    v-model="checkOutOverrideReason"
                                    type="text"
                                    placeholder="e.g. Complimentary late checkout approved by Manager"
                                    class="w-full px-3 py-2 bg-white dark:bg-gray-900 border border-gray-300 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                                />
                            </div>
                        </template>
                        <p v-else class="text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                            Only a <strong>Hotel Manager</strong> or <strong>Super Administrator</strong> can override
                            {{ isOverdueCheckout && hasUnpaidBalance ? 'an overdue & unpaid checkout' : (isOverdueCheckout ? 'an overdue checkout' : 'an unpaid checkout') }}.
                        </p>
                    </div>

                    <!-- Settled & On-Time Confirmation -->
                    <div
                        v-else
                        class="p-3.5 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 flex items-center gap-2.5"
                    >
                        <i class="fa-solid fa-circle-check text-emerald-500 text-base shrink-0"></i>
                        <div class="text-[11px]">
                            <strong>Folio Settled (₦0.00 balance).</strong> Checking out will automatically close the folio and create a housekeeping cleaning task.
                        </div>
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 flex items-center justify-end gap-2 shrink-0">
                    <button
                        type="button"
                        @click="isCheckOutModalOpen = false"
                        :disabled="checkingOut"
                        class="px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-600 dark:text-gray-300 cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="performCheckOut"
                        :disabled="checkingOut || !isCheckoutOverrideSatisfied"
                        class="px-5 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold rounded-xl shadow transition cursor-pointer"
                    >
                        {{ checkingOut ? 'Checking Out...' : (requiresCheckoutOverride ? 'Override & Check Out' : 'Confirm Check-Out') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Cancel Booking Modal -->
        <div v-if="isCancelModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-5 animate-in fade-in zoom-in-95">
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-black text-red-600">
                        Cancel Reservation
                    </h3>
                    <button @click="isCancelModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600">✕</button>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Are you sure you want to cancel reservation <strong>{{ reservation.reservation_number }}</strong>?
                    The room dates will be released immediately for new bookings.
                </p>

                <div
                    v-if="folioSummary && folioSummary.total_paid > 0"
                    class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-200 space-y-1"
                >
                    <div class="font-extrabold flex items-center gap-1.5">
                        <i class="fa-solid fa-rotate-left"></i>
                        <span>Paid Amount Will Be Reversed ({{ formatNaira(folioSummary.total_paid) }})</span>
                    </div>
                    <p class="text-[11px] leading-relaxed">
                        All folio charges will be voided and a matching cancellation reversal of
                        <strong>{{ formatNaira(folioSummary.total_paid) }}</strong> will be logged so this cancelled booking is
                        <strong>not counted</strong> in Daily Revenue, Cashier, or P&amp;L reports.
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                        Cancellation Reason
                    </label>
                    <input 
                        v-model="cancelReason"
                        type="text" 
                        placeholder="e.g. Guest requested refund / upgrading to another room"
                        class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                    />
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-200 dark:border-gray-700">
                    <button 
                        type="button" 
                        @click="isCancelModalOpen = false"
                        :disabled="cancelling"
                        class="px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-600 dark:text-gray-300 cursor-pointer disabled:opacity-50"
                    >
                        Keep Reservation
                    </button>
                    <button 
                        type="button"
                        @click="performCancel"
                        :disabled="cancelling"
                        class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl shadow transition cursor-pointer disabled:opacity-50"
                    >
                        {{ cancelling ? 'Cancelling...' : 'Confirm Cancellation' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Extend Stay Modal -->
        <div v-if="isExtendModalOpen && hasFeature('stay_modifications')" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">Extend Guest Stay</h3>
                    <button @click="isExtendModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600">✕</button>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">New Departure Date</label>
                        <input v-model="newDepartureDate" type="date" required class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Reason / Notes (Optional)</label>
                        <input v-model="extendReason" type="text" placeholder="e.g. Guest requested 2 extra nights" class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-sm" />
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-gray-200 dark:border-gray-700">
                    <button type="button" @click="isExtendModalOpen = false" class="px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold">Cancel</button>
                    <button type="button" @click="performExtendStay" class="px-5 py-2 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold rounded-xl shadow">Confirm Extension</button>
                </div>
            </div>
        </div>

        <!-- Move Room Modal (Compact Scrollable with Date-Clash Visibility) -->
        <div
            v-if="isMoveModalOpen"
            @click.self="isMoveModalOpen = false"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[82vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <!-- Fixed Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div>
                        <h3 class="text-lg font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-right-left text-primary"></i>
                            Move Guest to Another Room
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                            Current: <strong>{{ reservation.room ? `Room #${reservation.room.room_number}` : 'Unassigned' }}</strong>
                            &middot; Checking stay window: <span class="font-mono font-bold">{{ moveWindow.from }} &rarr; {{ moveWindow.to }}</span>
                        </p>
                    </div>
                    <button type="button" @click="isMoveModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600 cursor-pointer">✕</button>
                </div>

                <!-- Scrollable Body -->
                <div class="flex-1 overflow-y-auto px-6 py-4 space-y-4 overscroll-contain text-xs">
                    <!-- Free Rooms List -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300">
                                Available Rooms (Zero Date Clash)
                            </label>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300">
                                {{ freeMoveRooms.length }} free
                            </span>
                        </div>

                        <div v-if="freeMoveRooms.length" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button
                                v-for="room in freeMoveRooms"
                                :key="room.id"
                                type="button"
                                @click="moveNewRoomId = room.id"
                                class="text-left p-3 rounded-xl border-2 transition cursor-pointer"
                                :class="moveNewRoomId === room.id
                                    ? 'border-primary bg-primary-soft'
                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'"
                            >
                                <div class="flex items-center justify-between gap-1">
                                    <span class="font-black text-sm text-gray-900 dark:text-white">Room #{{ room.room_number }}</span>
                                    <span
                                        class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase"
                                        :class="room.is_same_type
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                            : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'"
                                    >
                                        {{ room.is_same_type ? 'Same Type' : 'Other Type' }}
                                    </span>
                                </div>
                                <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 truncate mt-0.5">
                                    {{ room.room_type_name }} &middot; Floor {{ room.floor }}
                                </div>
                                <div class="text-[10px] text-gray-400 mt-0.5 flex items-center justify-between">
                                    <span>{{ formatNaira(room.base_rate) }}/night</span>
                                    <span class="uppercase font-bold" :class="room.status === 'available' ? 'text-emerald-600' : 'text-amber-500'">{{ room.status }}</span>
                                </div>
                            </button>
                        </div>

                        <div v-else class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 font-semibold">
                            No rooms are completely free for {{ moveWindow.from }} &rarr; {{ moveWindow.to }}. See detected date clashes below.
                        </div>
                    </div>

                    <!-- Old Room Status (when checked in) -->
                    <div v-if="reservation.status === 'checked_in'" class="space-y-1.5">
                        <label class="block font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300">
                            Mark Previous Room (#{{ reservation.room?.room_number }}) As
                        </label>
                        <select
                            v-model="moveOldRoomStatus"
                            class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                        >
                            <option value="maintenance">Maintenance (Faulty AC / Plumbing — creates High-Priority Maintenance Task)</option>
                            <option value="dirty">Dirty (Needs Cleaning — creates High-Priority Housekeeping Task)</option>
                            <option value="available">Available (Room was untouched)</option>
                        </select>
                    </div>

                    <!-- Reason Input + Quick Chips -->
                    <div class="space-y-1.5">
                        <label class="block font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300">
                            Reason for Move *
                        </label>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="preset in quickMoveReasons"
                                :key="preset"
                                type="button"
                                @click="moveReason = preset"
                                class="px-2 py-1 rounded-lg text-[10px] font-bold border border-gray-200 dark:border-gray-600 hover:border-primary hover:text-primary transition cursor-pointer"
                            >
                                {{ preset }}
                            </button>
                        </div>
                        <input
                            v-model="moveReason"
                            type="text"
                            required
                            placeholder="e.g. AC not cooling, guest moved to Room #204"
                            class="w-full px-3.5 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                        />
                    </div>

                    <!-- Detected Date Clashes Transparency Panel -->
                    <div v-if="clashingMoveRooms.length" class="space-y-1.5 pt-2 border-t border-gray-100 dark:border-gray-700">
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500 flex items-center gap-1.5">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>Unavailable Rooms &amp; Detected Date Clashes ({{ clashingMoveRooms.length }})</span>
                        </div>
                        <div class="space-y-1.5 max-h-36 overflow-y-auto pr-1">
                            <div
                                v-for="room in clashingMoveRooms"
                                :key="room.id"
                                class="p-2.5 rounded-xl bg-rose-50/70 dark:bg-rose-950/20 border border-rose-200/80 dark:border-rose-900/50 flex flex-col gap-0.5"
                            >
                                <div class="flex items-center justify-between font-bold text-gray-800 dark:text-gray-200">
                                    <span>Room #{{ room.room_number }} ({{ room.room_type_name }})</span>
                                    <span class="text-[10px] text-rose-600 dark:text-rose-400 uppercase font-extrabold">Blocked</span>
                                </div>
                                <div class="text-[11px] text-rose-700 dark:text-rose-300">
                                    {{ room.conflict_summary }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Fixed Footer -->
                <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/90 flex items-center justify-end gap-2 shrink-0">
                    <button
                        type="button"
                        @click="isMoveModalOpen = false"
                        class="px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="performMoveRoom"
                        :disabled="moveSubmitting || !moveNewRoomId || !moveReason.trim()"
                        class="px-5 py-2 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow disabled:opacity-40 cursor-pointer"
                    >
                        {{ moveSubmitting ? 'Moving...' : 'Confirm Room Move' }}
                    </button>
                </div>
            </div>
        </div>

    </div>
</template>
