<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import axios from 'axios';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    roomTypes: {
        type: Array,
        required: true,
    },
    availableRooms: {
        type: Array,
        required: true,
    },
    sources: {
        type: Array,
        default: () => ['walk_in', 'phone', 'agent'],
    },
    idTypes: {
        type: Array,
        default: () => ['nin', 'drivers_license', 'passport', 'voters_card', 'other'],
    },
    paymentMethods: {
        type: Array,
        default: () => [
            { value: 'cash', label: 'Cash' },
            { value: 'card_terminal', label: 'Card Terminal (POS)' },
            { value: 'bank_transfer', label: 'Bank Transfer' },
        ],
    },
    requireDeposit: {
        type: Boolean,
        default: false,
    },
    defaultArrival: {
        type: String,
        required: true,
    },
    defaultDeparture: {
        type: String,
        required: true,
    },
});

const toast = useToast();

const form = useForm({
    guest_id: null,
    guest_first_name: '',
    guest_last_name: '',
    guest_phone: '',
    guest_email: '',
    guest_id_type: 'nin',
    guest_id_number: '',
    guest_address: '',
    guest_nationality: 'Nigerian',
    room_type_id: props.roomTypes.length ? props.roomTypes[0].id : '',
    room_id: '',
    arrival_date: props.defaultArrival,
    departure_date: props.defaultDeparture,
    adults: 1,
    children: 0,
    rate_applied: props.roomTypes.length ? Number(props.roomTypes[0].base_rate || 0) : 0,
    deposit_required: 0,
    deposit_paid: 0,
    payment_method: 'cash',
    bank_name: '',
    payment_reference: '',
    payments: [],
    source: 'walk_in',
    special_requests: '',
    check_in_now: false,
});

// Guest Phone Search / Autocomplete
const guestSearchQuery = ref('');
const searchedGuests = ref([]);
const isSearchingGuest = ref(false);

const searchExistingGuests = async (term) => {
    if (!term || term.length < 3) {
        searchedGuests.value = [];
        return;
    }
    isSearchingGuest.value = true;
    try {
        const res = await axios.get(route('frontdesk.guests.search'), { params: { q: term } });
        searchedGuests.value = res.data;
    } catch (e) {
        console.error(e);
    } finally {
        isSearchingGuest.value = false;
    }
};

let searchDebounce;
const onGuestPhoneInput = () => {
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        searchExistingGuests(form.guest_phone);
    }, 300);
};

const selectExistingGuest = (guest) => {
    form.guest_id = guest.id;
    form.guest_first_name = guest.first_name;
    form.guest_last_name = guest.last_name;
    form.guest_phone = guest.phone;
    form.guest_email = guest.email || '';
    form.guest_id_type = guest.id_type || 'nin';
    form.guest_id_number = guest.id_number || '';
    form.guest_address = guest.address || '';
    form.guest_nationality = guest.nationality || 'Nigerian';
    searchedGuests.value = [];
    toast.info(`Selected returning guest: ${guest.first_name} ${guest.last_name}`);
};

const clearSelectedGuest = () => {
    form.guest_id = null;
    form.guest_first_name = '';
    form.guest_last_name = '';
    form.guest_phone = '';
    form.guest_email = '';
    form.guest_id_number = '';
    form.guest_address = '';
};

// Available rooms filtered by selected room type
const filteredRooms = computed(() => {
    if (!form.room_type_id) return props.availableRooms;
    return props.availableRooms.filter(r => r.room_type_id == form.room_type_id);
});

// Update default rate when room type changes
watch(() => form.room_type_id, (newTypeId) => {
    const selectedType = props.roomTypes.find(t => t.id == newTypeId);
    if (selectedType) {
        form.rate_applied = Number(selectedType.base_rate || 0);
        // Reset room_id if selected room does not match new type
        if (form.room_id) {
            const r = props.availableRooms.find(room => room.id == form.room_id);
            if (r && r.room_type_id != newTypeId) {
                form.room_id = '';
            }
        }
    }
});

// Nights Calculation
const nightsCount = computed(() => {
    if (!form.arrival_date || !form.departure_date) return 1;
    const start = new Date(form.arrival_date);
    const end = new Date(form.departure_date);
    const diffTime = end - start;
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    return diffDays > 0 ? diffDays : 1;
});

// Total Cost
const totalEstimatedCost = computed(() => {
    return (Number(form.rate_applied) || 0) * nightsCount.value;
});

// Split Payment Mode (supports 2 or all 3 methods dynamically like Skynet POS)
const splitMode = ref(false);
const splitRows = ref([]);

const nextUnusedMethod = () => {
    const used = new Set(splitRows.value.map((r) => r.method));
    const available = props.paymentMethods.map((m) => m.value);
    return available.find((m) => !used.has(m)) || available[0] || 'cash';
};

const totalCollected = computed(() => {
    if (!splitMode.value) {
        return Number(form.deposit_paid || 0);
    }
    return splitRows.value.reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
});

const remainingToCollect = computed(() => {
    return Math.max(0, Number((totalEstimatedCost.value - totalCollected.value).toFixed(2)));
});

const isDepositShort = computed(() => {
    return props.requireDeposit && (totalCollected.value + 0.001 < totalEstimatedCost.value);
});

const enableSplitMode = () => {
    const firstAmt = Number(form.deposit_paid || 0);
    splitRows.value = [
        {
            method: form.payment_method || 'cash',
            amount: firstAmt,
            bank_name: form.bank_name || '',
            reference: form.payment_reference || '',
        },
    ];
    const rem = Math.max(0, Number((totalEstimatedCost.value - firstAmt).toFixed(2)));
    splitRows.value.push({
        method: nextUnusedMethod(),
        amount: rem,
        bank_name: '',
        reference: '',
    });
    splitMode.value = true;
};

const addSplitRow = () => {
    if (splitRows.value.length >= 5) return;
    splitRows.value.push({
        method: nextUnusedMethod(),
        amount: remainingToCollect.value,
        bank_name: '',
        reference: '',
    });
};

const removeSplitRow = (index) => {
    splitRows.value.splice(index, 1);
    if (splitRows.value.length <= 1) {
        const last = splitRows.value[0];
        form.payment_method = last?.method || 'cash';
        form.deposit_paid = Number(last?.amount || 0);
        form.bank_name = last?.bank_name || '';
        form.payment_reference = last?.reference || '';
        splitRows.value = [];
        splitMode.value = false;
    }
};

const isFutureArrival = computed(() => {
    if (!form.arrival_date) return false;
    return String(form.arrival_date).slice(0, 10) > String(props.defaultArrival).slice(0, 10);
});

const fillFullStayDeposit = () => {
    if (splitMode.value && splitRows.value.length > 0) {
        const lastIdx = splitRows.value.length - 1;
        splitRows.value[lastIdx].amount = Number(((Number(splitRows.value[lastIdx].amount) || 0) + remainingToCollect.value).toFixed(2));
        return;
    }
    form.deposit_paid = Number(totalEstimatedCost.value.toFixed(2));
};

// Auto-fill Deposit Paid with the calculated stay cost whenever Require Deposit is enabled
watch(totalEstimatedCost, (newTotal) => {
    if (props.requireDeposit && !splitMode.value) {
        form.deposit_paid = Number((Number(newTotal) || 0).toFixed(2));
    }
}, { immediate: true });

// Submit Form (optionally checking in immediately when a specific room is assigned)
const submitReservation = (checkInNow = false) => {
    if (isDepositShort.value) {
        toast.error(`Deposit of at least ${formatNaira(totalEstimatedCost.value)} is required before saving.`);
        return;
    }
    const collected = Number(totalCollected.value.toFixed(2));
    form.deposit_paid = collected;
    form.deposit_required = collected;
    if (!splitMode.value) {
        if (form.payment_method !== 'bank_transfer') form.bank_name = '';
        if (form.payment_method === 'cash') form.payment_reference = '';
    }
    form.payments = splitMode.value
        ? splitRows.value
            .filter((r) => Number(r.amount) > 0)
            .map((r) => ({
                method: r.method,
                amount: Number(Number(r.amount).toFixed(2)),
                bank_name: r.method === 'bank_transfer' ? (r.bank_name?.trim() || null) : null,
                reference: r.reference?.trim() || null,
            }))
        : [];
    form.check_in_now = checkInNow === true && Boolean(form.room_id);
    form.post(route('frontdesk.reservations.store'));
};
</script>

<template>
    <Head title="Create New Reservation - Front Desk" />

    <div class="max-w-5xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex items-center justify-between bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <div class="flex items-center gap-2 text-xs font-bold text-primary dark:text-secondary-200 uppercase tracking-wider">
                    <Link :href="route('frontdesk.reservations.index')" class="hover:underline">Reservations</Link>
                    <span>/</span>
                    <span>New Booking</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-1">
                    Create Guest Reservation
                </h1>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Fast booking registration for walk-in or advance guests with automated rate estimation.
                </p>
            </div>

            <Link 
                :href="route('frontdesk.reservations.index')"
                class="px-4 py-2.5 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 rounded-xl text-xs font-bold hover:bg-gray-200 transition"
            >
                Back to List
            </Link>
        </div>

        <form @submit.prevent="submitReservation(false)" class="space-y-6">
            
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                
                <!-- Left Column (2 Cols): Guest & Stay Information -->
                <div class="lg:col-span-2 space-y-6">
                    
                    <!-- Guest Profile Card -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100 dark:border-gray-700">
                            <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white flex items-center gap-2">
                                <span>👤 Guest Identification & Profile</span>
                            </h2>
                            <button 
                                v-if="form.guest_id" 
                                type="button" 
                                @click="clearSelectedGuest"
                                class="text-xs font-bold text-red-500 hover:underline"
                            >
                                Clear Selected Guest
                            </button>
                        </div>

                        <!-- Phone Search with Autocomplete Dropdown -->
                        <div class="relative">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Phone Number (Search returning guest or enter new) *
                            </label>
                            <input 
                                v-model="form.guest_phone"
                                @input="onGuestPhoneInput"
                                type="tel" 
                                placeholder="e.g. 08031234567 or +234..." 
                                class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                            <span v-if="form.errors.guest_phone" class="text-xs text-red-500 mt-1 block">
                                {{ form.errors.guest_phone }}
                            </span>

                            <!-- Autocomplete Suggestions List -->
                            <div 
                                v-if="searchedGuests.length" 
                                class="absolute left-0 right-0 top-full mt-1 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl shadow-xl z-50 overflow-hidden"
                            >
                                <div class="px-4 py-2 bg-gray-50 dark:bg-gray-700/50 text-[10px] font-extrabold uppercase tracking-wider text-gray-400">
                                    Found Returning Guests (Click to Autofill)
                                </div>
                                <div 
                                    v-for="g in searchedGuests" 
                                    :key="g.id"
                                    @click="selectExistingGuest(g)"
                                    class="px-4 py-3 hover:bg-primary/10 cursor-pointer transition border-b border-gray-100 dark:border-gray-700/60 last:border-b-0 flex items-center justify-between"
                                >
                                    <div>
                                        <div class="font-extrabold text-xs text-gray-900 dark:text-white">
                                            {{ g.first_name }} {{ g.last_name }}
                                        </div>
                                        <div class="text-[10px] text-gray-500 dark:text-gray-400">
                                            📞 {{ g.phone }} • {{ g.email || 'No email' }}
                                        </div>
                                    </div>
                                    <span class="px-2 py-0.5 bg-primary/10 text-primary text-[10px] font-bold rounded-full">
                                        Select
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Name Fields -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    First Name *
                                </label>
                                <input 
                                    v-model="form.guest_first_name"
                                    type="text" 
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    required
                                />
                                <span v-if="form.errors.guest_first_name" class="text-xs text-red-500 mt-1 block">
                                    {{ form.errors.guest_first_name }}
                                </span>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Last Name *
                                </label>
                                <input 
                                    v-model="form.guest_last_name"
                                    type="text" 
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    required
                                />
                                <span v-if="form.errors.guest_last_name" class="text-xs text-red-500 mt-1 block">
                                    {{ form.errors.guest_last_name }}
                                </span>
                            </div>
                        </div>

                        <!-- Email & Nationality -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Email Address
                                </label>
                                <input 
                                    v-model="form.guest_email"
                                    type="email" 
                                    placeholder="guest@example.ng"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Nationality
                                </label>
                                <input 
                                    v-model="form.guest_nationality"
                                    type="text" 
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>
                        </div>

                        <!-- ID Type & ID Number (NIN / Passport / etc.) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    ID Type
                                </label>
                                <select 
                                    v-model="form.guest_id_type"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                >
                                    <option v-for="idType in idTypes" :key="idType" :value="idType">
                                        {{ idType.toUpperCase().replace('_', ' ') }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    ID / NIN Number
                                </label>
                                <input 
                                    v-model="form.guest_id_number"
                                    type="text" 
                                    placeholder="e.g. 10293847561"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Address / State
                            </label>
                            <input 
                                v-model="form.guest_address"
                                type="text" 
                                placeholder="e.g. Victoria Island, Lagos"
                                class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            />
                        </div>

                    </div>

                    <!-- Stay Details Card -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                        <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                            🏨 Room Assignment & Stay Dates
                        </h2>

                        <!-- Dates -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Check-In Date *
                                </label>
                                <input 
                                    v-model="form.arrival_date"
                                    type="date" 
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    required
                                />
                                <span v-if="form.errors.arrival_date" class="text-xs text-red-500 mt-1 block">
                                    {{ form.errors.arrival_date }}
                                </span>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Check-Out Date *
                                </label>
                                <input 
                                    v-model="form.departure_date"
                                    type="date" 
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    required
                                />
                                <span v-if="form.errors.departure_date" class="text-xs text-red-500 mt-1 block">
                                    {{ form.errors.departure_date }}
                                </span>
                            </div>
                        </div>

                        <!-- Room Type & Room Selection -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Room Type *
                                </label>
                                <select 
                                    v-model="form.room_type_id"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    required
                                >
                                    <option v-for="type in roomTypes" :key="type.id" :value="type.id">
                                        {{ type.name }} ({{ formatNaira(type.base_rate) }}/night)
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Assign Specific Room
                                </label>
                                <select 
                                    v-model="form.room_id"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                >
                                    <option value="">Leave Unassigned (Assign at Check-in)</option>
                                    <option v-for="room in filteredRooms" :key="room.id" :value="room.id">
                                        Room #{{ room.room_number }} (Floor {{ room.floor }})
                                    </option>
                                </select>
                                <span v-if="form.errors.room_id" class="text-xs text-red-500 mt-1 block">
                                    {{ form.errors.room_id }}
                                </span>
                            </div>
                        </div>

                        <!-- Adults / Children / Booking Source -->
                        <div class="grid grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Adults
                                </label>
                                <input 
                                    v-model="form.adults"
                                    type="number" 
                                    min="1"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Children
                                </label>
                                <input 
                                    v-model="form.children"
                                    type="number" 
                                    min="0"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                    Source
                                </label>
                                <select 
                                    v-model="form.source"
                                    class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                >
                                    <option v-for="s in sources" :key="s" :value="s">
                                        {{ s.toUpperCase().replace('_', ' ') }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Special Requests -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Special Requests / Notes
                            </label>
                            <textarea 
                                v-model="form.special_requests"
                                rows="2"
                                placeholder="e.g. Late checkout, extra pillows, airport pickup request..."
                                class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                            ></textarea>
                        </div>

                    </div>

                </div>

                <!-- Right Column (1 Col): Rate Summary & Confirmation -->
                <div class="space-y-6">
                    
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs space-y-5 sticky top-6">
                        <h2 class="text-sm font-black uppercase tracking-wider text-gray-900 dark:text-white pb-3 border-b border-gray-100 dark:border-gray-700">
                            💳 Rate & Stay Summary
                        </h2>

                        <!-- Breakdown Table -->
                        <div class="space-y-3 text-xs">
                            <div class="flex justify-between text-gray-500 dark:text-gray-400">
                                <span>Duration:</span>
                                <span class="font-extrabold text-gray-900 dark:text-white">{{ nightsCount }} Night(s)</span>
                            </div>

                            <div class="flex justify-between text-gray-500 dark:text-gray-400">
                                <span>Rate Applied:</span>
                                <span class="font-extrabold text-gray-900 dark:text-white">{{ formatNaira(form.rate_applied) }}</span>
                            </div>

                            <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex justify-between items-baseline">
                                <span class="font-black text-gray-900 dark:text-white uppercase tracking-wider text-xs">
                                    Total Stay Cost:
                                </span>
                                <span class="text-2xl font-black text-primary dark:text-secondary-200">
                                    {{ formatNaira(totalEstimatedCost) }}
                                </span>
                            </div>
                        </div>

                        <!-- Deposit Collected Field (Single or Split Payment) -->
                        <div class="pt-4 border-t border-gray-100 dark:border-gray-700 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                    Deposit Paid (₦) <span v-if="requireDeposit" class="text-rose-500">*</span>
                                </label>
                                <div class="flex items-center gap-2.5">
                                    <button
                                        v-if="!splitMode"
                                        type="button"
                                        @click="enableSplitMode"
                                        class="text-[11px] font-extrabold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                                    >
                                        + Split Payment
                                    </button>
                                    <button
                                        type="button"
                                        @click="fillFullStayDeposit"
                                        class="text-[11px] font-extrabold text-primary hover:underline cursor-pointer"
                                    >
                                        {{ splitMode ? 'Fill Balance' : `Fill Full (${formatNaira(totalEstimatedCost)})` }}
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="requireDeposit"
                                class="px-3 py-2 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-[11px] text-amber-800 dark:text-amber-200 font-semibold"
                            >
                                <i class="fa-solid fa-shield-halved mr-1"></i>
                                Property policy requires at least <strong>{{ formatNaira(totalEstimatedCost) }}</strong> deposit before saving.
                            </div>

                            <!-- Single Payment Mode -->
                            <template v-if="!splitMode">
                                <input
                                    v-model.number="form.deposit_paid"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :required="requireDeposit"
                                    placeholder="0"
                                    class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                    :class="isDepositShort || form.errors.deposit_paid ? 'border-rose-400 dark:border-rose-500' : 'border-gray-200 dark:border-gray-600'"
                                />

                                <!-- Payment Method & Reference when deposit is collected or required -->
                                <div v-if="requireDeposit || Number(form.deposit_paid) > 0" class="grid grid-cols-1 gap-2.5 pt-1">
                                    <div>
                                        <label class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider mb-1">
                                            Payment Method *
                                        </label>
                                        <select
                                            v-model="form.payment_method"
                                            class="w-full px-3.5 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                        >
                                            <option v-for="pm in paymentMethods" :key="pm.value" :value="pm.value">
                                                {{ pm.label }}
                                            </option>
                                        </select>
                                        <p v-if="form.errors.payment_method" class="text-[11px] font-semibold text-rose-500 mt-1">
                                            {{ form.errors.payment_method }}
                                        </p>
                                    </div>
                                    <div v-if="form.payment_method === 'bank_transfer'">
                                        <label class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider mb-1">
                                            Bank Name (Optional)
                                        </label>
                                        <input
                                            v-model="form.bank_name"
                                            type="text"
                                            placeholder="e.g. GTBank, Access, Zenith"
                                            class="w-full px-3.5 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                                        />
                                    </div>
                                    <div v-if="form.payment_method !== 'cash'">
                                        <label class="block text-[10px] font-bold text-gray-500 uppercase tracking-wider mb-1">
                                            {{ form.payment_method === 'card_terminal' ? 'POS Slip STAN / RRN (Optional)' : 'Transfer Reference (Optional)' }}
                                        </label>
                                        <input
                                            v-model="form.payment_reference"
                                            type="text"
                                            placeholder="e.g. POS-12345 or Bank Ref"
                                            class="w-full px-3.5 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                                        />
                                    </div>
                                </div>
                            </template>

                            <!-- Split Payment Mode (2–5 rows across Cash / POS / Bank Transfer) -->
                            <div v-else class="space-y-2.5">
                                <div
                                    v-for="(row, idx) in splitRows"
                                    :key="idx"
                                    class="p-3 rounded-2xl bg-gray-50 dark:bg-gray-700/60 border border-gray-200 dark:border-gray-600 space-y-2"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-gray-300">
                                            Payment #{{ idx + 1 }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="removeSplitRow(idx)"
                                            class="text-[10px] font-bold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <select
                                            v-model="row.method"
                                            class="px-2.5 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-[11px] font-bold text-gray-900 dark:text-white"
                                        >
                                            <option v-for="pm in paymentMethods" :key="pm.value" :value="pm.value">
                                                {{ pm.label }}
                                            </option>
                                        </select>
                                        <input
                                            v-model.number="row.amount"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            placeholder="Amount (₦)"
                                            class="px-2.5 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-[11px] font-mono font-bold text-gray-900 dark:text-white"
                                        />
                                    </div>
                                    <input
                                        v-if="row.method === 'bank_transfer'"
                                        v-model="row.bank_name"
                                        type="text"
                                        placeholder="Bank Name (e.g. GTBank)"
                                        class="w-full px-2.5 py-1.5 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-lg text-[11px] text-gray-900 dark:text-white"
                                    />
                                    <input
                                        v-if="row.method !== 'cash'"
                                        v-model="row.reference"
                                        type="text"
                                        :placeholder="row.method === 'card_terminal' ? 'POS Slip STAN / RRN (Optional)' : 'Transfer Reference (Optional)'"
                                        class="w-full px-2.5 py-1.5 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-lg text-[11px] text-gray-900 dark:text-white"
                                    />
                                </div>

                                <div class="flex items-center justify-between pt-1">
                                    <button
                                        v-if="splitRows.length < 5"
                                        type="button"
                                        @click="addSplitRow"
                                        class="text-[11px] font-extrabold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                                    >
                                        + Add Another Method
                                    </button>
                                    <span v-else></span>
                                    <span class="text-xs font-black text-gray-900 dark:text-white">
                                        Total: <span class="font-mono text-emerald-600 dark:text-emerald-400">{{ formatNaira(totalCollected) }}</span>
                                    </span>
                                </div>
                            </div>

                            <p v-if="form.errors.deposit_paid" class="text-[11px] font-semibold text-rose-500">
                                {{ form.errors.deposit_paid }}
                            </p>
                            <p v-else-if="isDepositShort" class="text-[11px] font-semibold text-rose-500">
                                Collect {{ formatNaira(remainingToCollect) }} more to meet the calculated stay cost.
                            </p>
                            <span v-else class="text-[10px] text-gray-400 block">
                                {{ splitMode ? 'Each split row is posted as its own payment record on the guest folio.' : 'Any amount entered here is automatically posted as a payment on the guest folio.' }}
                            </span>
                        </div>

                        <!-- Actions -->
                        <div class="pt-3 space-y-2.5">
                            <button
                                v-if="form.room_id && !isFutureArrival"
                                type="button"
                                @click="submitReservation(true)"
                                :disabled="form.processing || isDepositShort"
                                class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-sm rounded-2xl shadow-lg hover:shadow-xl transition flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <i class="fa-solid fa-key"></i>
                                <span v-if="form.processing && form.check_in_now">Saving &amp; Checking In...</span>
                                <span v-else>Confirm, Save &amp; Check In Now</span>
                            </button>

                            <button
                                type="button"
                                @click="submitReservation(false)"
                                :disabled="form.processing || isDepositShort"
                                class="w-full py-3.5 bg-primary hover:bg-primary-dark text-white font-extrabold text-sm rounded-2xl shadow-lg hover:shadow-xl transition flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <span v-if="form.processing && !form.check_in_now">Creating Booking...</span>
                                <span v-else>Confirm &amp; Save Reservation</span>
                            </button>

                            <p v-if="!form.room_id" class="text-[11px] text-center text-gray-400">
                                Assign a specific room to enable instant <strong>Save &amp; Check In</strong>.
                            </p>
                            <p v-else-if="isFutureArrival" class="text-[11px] text-center text-amber-600 dark:text-amber-400">
                                Instant Check-In is only available for arrivals starting today.
                            </p>
                        </div>
                    </div>

                </div>

            </div>

        </form>

    </div>
</template>
