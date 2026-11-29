<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    rooms: {
        type: Object,
        required: true,
    },
    roomTypes: {
        type: Array,
        required: true,
    },
    statuses: {
        type: Array,
        default: () => [],
    },
});

const toast = useToast();

const isModalOpen = ref(false);
const isEditMode = ref(false);
const editingRoomId = ref(null);

const form = useForm({
    room_number: '',
    floor: '1',
    room_type_id: props.roomTypes.length ? props.roomTypes[0].id : '',
    status: 'available',
    notes: '',
});

const openCreateModal = () => {
    isEditMode.value = false;
    editingRoomId.value = null;
    form.reset();
    form.room_type_id = props.roomTypes.length ? props.roomTypes[0].id : '';
    form.status = 'available';
    form.clearErrors();
    isModalOpen.value = true;
};

const openEditModal = (room) => {
    isEditMode.value = true;
    editingRoomId.value = room.id;
    form.room_number = room.room_number;
    form.floor = room.floor;
    form.room_type_id = room.room_type_id;
    form.status = room.status;
    form.notes = room.notes || '';
    form.clearErrors();
    isModalOpen.value = true;
};

const submitRoomForm = () => {
    if (isEditMode.value) {
        form.put(route('frontdesk.rooms.update', editingRoomId.value), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post(route('frontdesk.rooms.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
                form.reset();
            },
        });
    }
};

const deleteRoom = (room) => {
    if (confirm(`Are you sure you want to delete Room #${room.room_number}?`)) {
        router.delete(route('frontdesk.rooms.destroy', room.id), {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <Head title="Manage Rooms Inventory - Front Desk" />

    <div class="space-y-6">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white dark:bg-gray-800 p-6 rounded-3xl border border-gray-200 dark:border-gray-700 shadow-xs">
            <div>
                <span class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider bg-primary/10 text-primary dark:bg-secondary/20 dark:text-secondary-200">
                    🏢 Physical Inventory
                </span>
                <h1 class="text-2xl sm:text-3xl font-black text-gray-900 dark:text-white mt-2 tracking-tight">
                    Rooms Directory & Configuration
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage room numbers, floor allocations, room type assignments, and status configurations.
                </p>
            </div>

            <div class="flex items-center gap-3">
                <button 
                    @click="openCreateModal"
                    class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Add New Room</span>
                </button>

                <Link
                    :href="route('frontdesk.rooms.index')"
                    class="px-4 py-3 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 rounded-2xl font-bold text-xs sm:text-sm transition"
                >
                    View Room Board
                </Link>
            </div>
        </div>

        <!-- Rooms Table -->
        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl overflow-hidden shadow-xs">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 dark:bg-gray-700/50 border-b border-gray-200 dark:border-gray-700 text-[11px] font-black uppercase tracking-wider text-gray-400">
                            <th class="py-4 px-6">Room #</th>
                            <th class="py-4 px-6">Floor</th>
                            <th class="py-4 px-6">Room Type</th>
                            <th class="py-4 px-6">Base Rate</th>
                            <th class="py-4 px-6">Current Status</th>
                            <th class="py-4 px-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 text-xs">
                        <tr 
                            v-for="room in rooms.data" 
                            :key="room.id"
                            class="hover:bg-gray-50/80 dark:hover:bg-gray-700/30 transition duration-150"
                        >
                            <td class="py-4 px-6 font-black text-gray-900 dark:text-white text-base">
                                #{{ room.room_number }}
                            </td>

                            <td class="py-4 px-6 font-bold text-gray-700 dark:text-gray-300">
                                Floor {{ room.floor }}
                            </td>

                            <td class="py-4 px-6 font-bold text-gray-900 dark:text-white">
                                {{ room.room_type?.name }}
                            </td>

                            <td class="py-4 px-6 font-semibold text-gray-700 dark:text-gray-300">
                                {{ formatNaira(room.room_type?.base_rate) }}
                            </td>

                            <td class="py-4 px-6">
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                                    {{ room.status }}
                                </span>
                            </td>

                            <td class="py-4 px-6 text-right space-x-2 whitespace-nowrap">
                                <button
                                    @click="openEditModal(room)"
                                    class="px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 rounded-lg font-bold text-xs transition"
                                >
                                    Edit
                                </button>
                                <button
                                    @click="deleteRoom(room)"
                                    class="px-3 py-1.5 bg-red-50 hover:bg-red-100 text-red-600 rounded-lg font-bold text-xs transition"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="rooms.links && rooms.links.length > 3" class="p-4 border-t border-gray-100 dark:border-gray-700 flex justify-center">
                <Pagination :links="rooms.links" />
            </div>
        </div>

        <!-- Add / Edit Room Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-200 dark:border-gray-700 space-y-5 animate-in fade-in zoom-in-95">
                <div class="flex items-center justify-between pb-3 border-b border-gray-200 dark:border-gray-700">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">
                        {{ isEditMode ? 'Edit Room' : 'Add New Room' }}
                    </h3>
                    <button @click="isModalOpen = false" class="p-1 text-gray-400 hover:text-gray-600">✕</button>
                </div>

                <form @submit.prevent="submitRoomForm" class="space-y-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Room Number *
                            </label>
                            <input 
                                v-model="form.room_number"
                                type="text"
                                placeholder="e.g. 101"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                                Floor *
                            </label>
                            <input 
                                v-model="form.floor"
                                type="text"
                                placeholder="e.g. 1"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Room Type *
                        </label>
                        <select 
                            v-model="form.room_type_id"
                            class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                            required
                        >
                            <option v-for="t in roomTypes" :key="t.id" :value="t.id">
                                {{ t.name }} ({{ formatNaira(t.base_rate) }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Initial Status
                        </label>
                        <select 
                            v-model="form.status"
                            class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                        >
                            <option v-for="s in statuses" :key="s" :value="s">{{ s.toUpperCase() }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">
                            Notes
                        </label>
                        <input 
                            v-model="form.notes"
                            type="text"
                            placeholder="Optional notes"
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
                            Save Room
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</template>
