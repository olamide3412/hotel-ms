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
        default: () => ['walk_in', 'phone', 'online', 'agent'],
    },
    idTypes: {
        type: Array,
        default: () => ['nin', 'drivers_license', 'passport', 'voters_card', 'other'],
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
    source: 'walk_in',
    special_requests: '',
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

// Submit Form
const submitReservation = () => {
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

        <form @submit.prevent="submitReservation" class="space-y-6">
            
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

                        <!-- Deposit Collected Field -->
                        <div class="pt-4 border-t border-gray-100 dark:border-gray-700">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Deposit Amount (₦)
                            </label>
                            <input 
                                v-model="form.deposit_required"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="0"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            />
                            <span class="text-[10px] text-gray-400 mt-1 block">
                                Enter deposit amount in Naira (e.g. 50000 = ₦50,000.00)
                            </span>
                        </div>

                        <!-- Actions -->
                        <div class="pt-3">
                            <button 
                                type="submit"
                                :disabled="form.processing"
                                class="w-full py-4 bg-primary hover:bg-primary-dark text-white font-extrabold text-sm rounded-2xl shadow-lg hover:shadow-xl transition flex items-center justify-center gap-2 disabled:opacity-50"
                            >
                                <span v-if="form.processing">Creating Booking...</span>
                                <span v-else>Confirm & Save Reservation</span>
                            </button>
                        </div>
                    </div>

                </div>

            </div>

        </form>

    </div>
</template>
