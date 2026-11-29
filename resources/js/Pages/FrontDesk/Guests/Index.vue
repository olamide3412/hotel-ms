<script setup>
import { ref, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    guests: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({ search: '' }),
    },
    idTypes: {
        type: Array,
        default: () => ['nin', 'drivers_license', 'passport', 'voters_card', 'other'],
    },
});

const toast = useToast();
const search = ref(props.filters.search || '');

const applyFilters = () => {
    router.get(
        route('frontdesk.guests.index'),
        { search: search.value },
        { preserveState: true, replace: true }
    );
};

let searchTimeout;
watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(applyFilters, 400);
});

// Modal State
const isModalOpen = ref(false);
const isEditMode = ref(false);
const editingGuestId = ref(null);

const form = useForm({
    first_name: '',
    last_name: '',
    phone: '',
    email: '',
    id_type: 'nin',
    id_number: '',
    address: '',
    nationality: 'Nigerian',
    notes: '',
});

const openCreateModal = () => {
    isEditMode.value = false;
    editingGuestId.value = null;
    form.reset();
    form.clearErrors();
    isModalOpen.value = true;
};

const openEditModal = (guest) => {
    isEditMode.value = true;
    editingGuestId.value = guest.id;
    form.first_name = guest.first_name;
    form.last_name = guest.last_name;
    form.phone = guest.phone;
    form.email = guest.email || '';
    form.id_type = guest.id_type || 'nin';
    form.id_number = guest.id_number || '';
    form.address = guest.address || '';
    form.nationality = guest.nationality || 'Nigerian';
    form.notes = guest.notes || '';
    form.clearErrors();
    isModalOpen.value = true;
};

const submitGuestForm = () => {
    if (isEditMode.value) {
        form.put(route('frontdesk.guests.update', editingGuestId.value), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post(route('frontdesk.guests.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
                form.reset();
            },
        });
    }
};
</script>

<template>
    <Head title="Guest Directory - Front Desk" />

    <div class="space-y-6">
        
        <!-- Header Banner -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                    👥 Guest CRM & Directory
                </span>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-2 tracking-tight">
                    Guest Directory
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage guest profiles, contact numbers, identification documents (NIN/Passport), and stay histories.
                </p>
            </div>

            <button 
                @click="openCreateModal"
                class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>Register New Guest</span>
            </button>
        </div>

        <!-- Search Bar -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4 shadow-xs">
            <div class="relative w-full sm:w-96">
                <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input 
                    v-model="search"
                    type="text" 
                    placeholder="Search by name, phone, NIN, or email..." 
                    class="w-full pl-10 pr-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-semibold text-gray-900 dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent"
                />
            </div>
        </div>

        <!-- Guests Table -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-gray-700/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-black uppercase tracking-wider text-gray-400">
                            <th class="py-4 px-6">Guest Name</th>
                            <th class="py-4 px-6">Phone Number</th>
                            <th class="py-4 px-6">Identification</th>
                            <th class="py-4 px-6">Nationality / Address</th>
                            <th class="py-4 px-6">Total Stays</th>
                            <th class="py-4 px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-xs">
                        <tr 
                            v-for="guest in guests.data" 
                            :key="guest.id"
                            class="hover:bg-gray-50/80 dark:hover:bg-gray-700/30 transition duration-150"
                        >
                            <td class="py-4 px-6">
                                <div class="font-extrabold text-gray-900 dark:text-white">
                                    {{ guest.first_name }} {{ guest.last_name }}
                                </div>
                                <div class="text-[11px] text-gray-400 mt-0.5">
                                    {{ guest.email || 'No email on file' }}
                                </div>
                            </td>

                            <td class="py-4 px-6 font-bold text-gray-800 dark:text-gray-200">
                                📞 {{ guest.phone }}
                            </td>

                            <td class="py-4 px-6">
                                <span class="font-bold text-gray-900 dark:text-white uppercase text-[10px] bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded-md">
                                    {{ guest.id_type || 'NIN' }}
                                </span>
                                <span class="block text-gray-600 dark:text-gray-300 font-semibold mt-1">
                                    {{ guest.id_number || 'Not provided' }}
                                </span>
                            </td>

                            <td class="py-4 px-6">
                                <div class="font-semibold text-gray-800 dark:text-gray-200">
                                    {{ guest.nationality || 'Nigerian' }}
                                </div>
                                <div class="text-[11px] text-gray-400 truncate max-w-xs">
                                    {{ guest.address || '—' }}
                                </div>
                            </td>

                            <td class="py-4 px-6">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-black bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                                    {{ guest.reservations_count }} Stay(s)
                                </span>
                            </td>

                            <td class="py-4 px-6 text-right space-x-2 whitespace-nowrap">
                                <button
                                    @click="openEditModal(guest)"
                                    class="px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 rounded-lg font-bold text-xs transition"
                                >
                                    Edit
                                </button>
                                <Link
                                    :href="route('frontdesk.reservations.create', { guest_id: guest.id })"
                                    class="px-3 py-1.5 bg-primary hover:bg-primary-dark text-white rounded-lg font-bold text-xs transition inline-block"
                                >
                                    Book Room
                                </Link>
                            </td>
                        </tr>

                        <tr v-if="!guests.data || !guests.data.length">
                            <td colspan="6" class="py-12 text-center text-gray-400">
                                No guest records found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="guests.links && guests.links.length > 3" class="p-4 border-t border-gray-100 dark:border-gray-700 flex justify-center">
                <Pagination :links="guests.links" />
            </div>
        </div>

        <!-- Create / Edit Guest Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-5 animate-in fade-in zoom-in-95">
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">
                        {{ isEditMode ? 'Edit Guest Profile' : 'Register New Guest' }}
                    </h3>
                    <button @click="isModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600">✕</button>
                </div>

                <form @submit.prevent="submitGuestForm" class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                First Name *
                            </label>
                            <input 
                                v-model="form.first_name"
                                type="text"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Last Name *
                            </label>
                            <input 
                                v-model="form.last_name"
                                type="text"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Phone Number *
                            </label>
                            <input 
                                v-model="form.phone"
                                type="tel"
                                placeholder="08031234567"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Email Address
                            </label>
                            <input 
                                v-model="form.email"
                                type="email"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                ID Type
                            </label>
                            <select 
                                v-model="form.id_type"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            >
                                <option v-for="t in idTypes" :key="t" :value="t">{{ t.toUpperCase().replace('_', ' ') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                ID Number
                            </label>
                            <input 
                                v-model="form.id_number"
                                type="text"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Address
                        </label>
                        <input 
                            v-model="form.address"
                            type="text"
                            class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-200 dark:border-gray-700">
                        <button 
                            type="button" 
                            @click="isModalOpen = false"
                            class="px-4 py-2.5 border border-gray-200 dark:border-gray-600 text-xs font-bold rounded-xl text-gray-600 dark:text-gray-300"
                        >
                            Cancel
                        </button>
                        <button 
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow transition"
                        >
                            Save Guest
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</template>
