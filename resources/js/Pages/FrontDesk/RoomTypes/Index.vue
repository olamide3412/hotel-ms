<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    roomTypes: {
        type: Array,
        required: true,
    },
});

const toast = useToast();

const isModalOpen = ref(false);
const isEditMode = ref(false);
const editingTypeId = ref(null);
const amenityInput = ref('');

const form = useForm({
    name: '',
    description: '',
    base_rate: 35000,
    max_occupancy: 2,
    amenities: [],
    is_active: true,
});

const openCreateModal = () => {
    isEditMode.value = false;
    editingTypeId.value = null;
    form.reset();
    form.base_rate = 35000;
    form.max_occupancy = 2;
    form.amenities = ['Air Conditioning', 'High-Speed Wi-Fi', 'Smart TV'];
    form.clearErrors();
    isModalOpen.value = true;
};

const openEditModal = (type) => {
    isEditMode.value = true;
    editingTypeId.value = type.id;
    form.name = type.name;
    form.description = type.description || '';
    form.base_rate = Number(type.base_rate ?? 0);
    form.max_occupancy = type.max_occupancy;
    form.amenities = Array.isArray(type.amenities) ? [...type.amenities] : [];
    form.is_active = type.is_active;
    form.clearErrors();
    isModalOpen.value = true;
};

const addAmenity = () => {
    if (amenityInput.value.trim()) {
        form.amenities.push(amenityInput.value.trim());
        amenityInput.value = '';
    }
};

const removeAmenity = (index) => {
    form.amenities.splice(index, 1);
};

const submitRoomTypeForm = () => {
    if (isEditMode.value) {
        form.put(route('frontdesk.room-types.update', editingTypeId.value), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post(route('frontdesk.room-types.store'), {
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
    <Head title="Room Types & Rates - Front Desk" />

    <div class="space-y-6">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                    🏷️ Pricing & Inventory Categories
                </span>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-2 tracking-tight">
                    Room Types & Standard Rates
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Define tier categories, nightly standard base rates in Naira, occupancy capacities, and amenities.
                </p>
            </div>

            <button 
                @click="openCreateModal"
                class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Room Type</span>
            </button>
        </div>

        <!-- Room Types Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <div 
                v-for="type in roomTypes" 
                :key="type.id"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl p-6 shadow-xs hover:shadow-md transition flex flex-col justify-between"
            >
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                            {{ type.rooms_count || 0 }} Rooms
                        </span>
                        <span class="text-xs font-bold text-gray-400">
                            Max {{ type.max_occupancy }} Guest(s)
                        </span>
                    </div>

                    <h3 class="text-xl font-black text-gray-900 dark:text-white">
                        {{ type.name }}
                    </h3>

                    <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed line-clamp-2">
                        {{ type.description || 'No description provided.' }}
                    </p>

                    <!-- Amenities Tags -->
                    <div v-if="type.amenities && type.amenities.length" class="flex flex-wrap gap-1.5 pt-2">
                        <span 
                            v-for="amenity in type.amenities" 
                            :key="amenity"
                            class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-[10px] font-bold text-gray-600 dark:text-gray-300 rounded-lg"
                        >
                            ✓ {{ amenity }}
                        </span>
                    </div>
                </div>

                <!-- Rate & Action Footer -->
                <div class="pt-5 mt-5 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <div>
                        <div class="text-[10px] uppercase font-bold text-gray-400">Nightly Rate</div>
                        <div class="text-xl font-black text-primary dark:text-secondary-200">
                            {{ formatNaira(type.base_rate) }}
                        </div>
                    </div>

                    <button
                        @click="openEditModal(type)"
                        class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 rounded-xl font-bold text-xs transition"
                    >
                        Edit Rate
                    </button>
                </div>
            </div>
        </div>

        <!-- Create / Edit Room Type Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-5 animate-in fade-in zoom-in-95">
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">
                        {{ isEditMode ? 'Edit Room Type' : 'Create Room Type' }}
                    </h3>
                    <button @click="isModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600">✕</button>
                </div>

                <form @submit.prevent="submitRoomTypeForm" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Type Name *
                        </label>
                        <input 
                            v-model="form.name"
                            type="text"
                            placeholder="e.g. Deluxe Room"
                            class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            required
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Base Rate in Naira (₦) *
                            </label>
                            <input 
                                v-model="form.base_rate"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="55000"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                            <span class="text-[10px] text-primary dark:text-secondary-200 font-bold mt-0.5 block">
                                {{ formatNaira(form.base_rate) }}
                            </span>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Max Occupancy *
                            </label>
                            <input 
                                v-model="form.max_occupancy"
                                type="number"
                                min="1"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Description
                        </label>
                        <textarea 
                            v-model="form.description"
                            rows="2"
                            class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                        ></textarea>
                    </div>

                    <!-- Amenities list input -->
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Included Amenities
                        </label>
                        <div class="flex gap-2 mb-2">
                            <input 
                                v-model="amenityInput"
                                @keydown.enter.prevent="addAmenity"
                                type="text"
                                placeholder="Type amenity and hit Enter or click Add"
                                class="w-full px-4 py-2 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs text-gray-900 dark:text-white"
                            />
                            <button 
                                type="button" 
                                @click="addAmenity"
                                class="px-4 py-2 bg-gray-200 dark:bg-gray-600 text-xs font-bold rounded-xl"
                            >
                                Add
                            </button>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <span 
                                v-for="(am, idx) in form.amenities" 
                                :key="idx"
                                class="px-2 py-0.5 bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200 text-xs font-semibold rounded-lg flex items-center gap-1"
                            >
                                <span>{{ am }}</span>
                                <button type="button" @click="removeAmenity(idx)" class="text-red-500 font-bold ml-1">✕</button>
                            </span>
                        </div>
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
                            Save Room Type
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</template>
