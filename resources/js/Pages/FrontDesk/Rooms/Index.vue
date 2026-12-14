<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatNaira } from '@/Utils/naira';
import { optimizeImageFile, formatBytes, MAX_IMAGE_BYTES } from '@/Utils/imageOptimizer';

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
    floors: {
        type: Array,
        default: () => [],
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
    floor_id: props.floors.length ? props.floors[0].id : '',
    floor: '',
    room_type_id: props.roomTypes.length ? props.roomTypes[0].id : '',
    status: 'available',
    notes: '',
    photos: [],
    removed_images: [],
});

// Manage Floors Modal state
const isFloorsModalOpen = ref(false);
const editingFloorId = ref(null);
const floorForm = useForm({
    name: '',
    sort_order: 0,
});

const resetFloorForm = () => {
    editingFloorId.value = null;
    floorForm.reset();
    floorForm.sort_order = props.floors.length + 1;
    floorForm.clearErrors();
};

const openFloorsModal = () => {
    resetFloorForm();
    isFloorsModalOpen.value = true;
};

const closeFloorsModal = () => {
    isFloorsModalOpen.value = false;
    resetFloorForm();
};

const startEditFloor = (fl) => {
    editingFloorId.value = fl.id;
    floorForm.name = fl.name;
    floorForm.sort_order = fl.sort_order ?? 0;
    floorForm.clearErrors();
};

const submitFloorForm = () => {
    if (editingFloorId.value) {
        floorForm.put(route('frontdesk.floors.update', editingFloorId.value), {
            preserveScroll: true,
            onSuccess: () => {
                resetFloorForm();
            },
        });
    } else {
        floorForm.post(route('frontdesk.floors.store'), {
            preserveScroll: true,
            onSuccess: () => {
                resetFloorForm();
            },
        });
    }
};

const deleteFloor = (fl) => {
    if (fl.rooms_count > 0) {
        toast.error(`Cannot delete "${fl.name}" while ${fl.rooms_count} room(s) are assigned to it.`);
        return;
    }
    if (confirm(`Delete floor "${fl.name}"?`)) {
        router.delete(route('frontdesk.floors.destroy', fl.id), {
            preserveScroll: true,
        });
    }
};

const existingImages = ref([]);
const pendingPhotos = ref([]);
const autoOptimize = ref(true);
const isOptimizing = ref(false);
const photoInputRef = ref(null);

// Expandable Photo Lightbox
const lightboxOpen = ref(false);
const lightboxTitle = ref('');
const lightboxImages = ref([]);
const lightboxIndex = ref(0);

const openLightbox = (urls, title = 'Room Photo', startIndex = 0) => {
    if (!urls || !urls.length) return;
    lightboxImages.value = urls;
    lightboxTitle.value = title;
    lightboxIndex.value = Math.max(0, Math.min(startIndex, urls.length - 1));
    lightboxOpen.value = true;
};

const getRoomDisplayImages = (room) => {
    if (Array.isArray(room.images) && room.images.length) {
        return room.images;
    }
    if (Array.isArray(room.room_type?.images) && room.room_type.images.length) {
        return room.room_type.images;
    }
    return [];
};

const openRoomLightbox = (room, startIndex = 0) => {
    const imgs = getRoomDisplayImages(room);
    if (!imgs.length) return;
    openLightbox(
        imgs.map((img) => `/storage/${img}`),
        `Room #${room.room_number} — ${room.room_type?.name || ''}`,
        startIndex
    );
};

const closeLightbox = () => {
    lightboxOpen.value = false;
};

const prevLightboxImage = () => {
    if (lightboxImages.value.length <= 1) return;
    lightboxIndex.value = (lightboxIndex.value - 1 + lightboxImages.value.length) % lightboxImages.value.length;
};

const nextLightboxImage = () => {
    if (lightboxImages.value.length <= 1) return;
    lightboxIndex.value = (lightboxIndex.value + 1) % lightboxImages.value.length;
};

const handleLightboxKeydown = (e) => {
    if (!lightboxOpen.value) return;
    if (e.key === 'Escape') closeLightbox();
    if (e.key === 'ArrowLeft') prevLightboxImage();
    if (e.key === 'ArrowRight') nextLightboxImage();
};

onMounted(() => {
    window.addEventListener('keydown', handleLightboxKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleLightboxKeydown);
});

const hasOversizedPhoto = computed(() =>
    pendingPhotos.value.some((p) => p.file.size > MAX_IMAGE_BYTES)
);

const syncFormPhotos = () => {
    form.photos = pendingPhotos.value.map((p) => p.file);
};

const clearPendingPhotos = () => {
    pendingPhotos.value.forEach((p) => {
        if (p.previewUrl) URL.revokeObjectURL(p.previewUrl);
    });
    pendingPhotos.value = [];
    form.photos = [];
    if (photoInputRef.value) photoInputRef.value.value = '';
};

const handlePhotoUpload = async (e) => {
    const files = Array.from(e.target.files || []);
    if (!files.length) return;

    const remainingSlots = Math.max(0, 6 - existingImages.value.length - pendingPhotos.value.length);
    if (remainingSlots <= 0) {
        toast.warning('Maximum 6 photos per room. Remove an existing photo first.');
        if (e.target) e.target.value = '';
        return;
    }

    const toProcess = files.slice(0, remainingSlots);
    isOptimizing.value = true;
    try {
        for (const rawFile of toProcess) {
            try {
                const originalSize = rawFile.size;
                let finalFile = rawFile;
                let wasOptimized = false;

                if (autoOptimize.value) {
                    finalFile = await optimizeImageFile(rawFile);
                    wasOptimized = finalFile.size < originalSize || finalFile.type === 'image/webp';
                }

                pendingPhotos.value.push({
                    file: finalFile,
                    previewUrl: URL.createObjectURL(finalFile),
                    originalSize,
                    optimizedSize: finalFile.size,
                    isOptimized: wasOptimized,
                });
            } catch (err) {
                toast.error(err.message || `Skipped invalid image "${rawFile.name}".`);
            }
        }
        syncFormPhotos();
    } finally {
        isOptimizing.value = false;
        if (e.target) e.target.value = '';
    }
};

const optimizePendingPhotosNow = async () => {
    if (!pendingPhotos.value.length) return;
    isOptimizing.value = true;
    try {
        for (let i = 0; i < pendingPhotos.value.length; i++) {
            const item = pendingPhotos.value[i];
            const optimized = await optimizeImageFile(item.file);
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            pendingPhotos.value[i] = {
                file: optimized,
                previewUrl: URL.createObjectURL(optimized),
                originalSize: item.originalSize,
                optimizedSize: optimized.size,
                isOptimized: true,
            };
        }
        syncFormPhotos();
        toast.success('Selected room photos optimized for web (< 2MB).');
    } catch (err) {
        toast.error(err.message || 'Could not optimize selected photos.');
    } finally {
        isOptimizing.value = false;
    }
};

const removePendingPhoto = (index) => {
    const item = pendingPhotos.value[index];
    if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
    pendingPhotos.value.splice(index, 1);
    syncFormPhotos();
};

const removeExistingImage = (imgPath) => {
    existingImages.value = existingImages.value.filter((p) => p !== imgPath);
    if (!form.removed_images.includes(imgPath)) {
        form.removed_images.push(imgPath);
    }
};

const closeModal = () => {
    isModalOpen.value = false;
    isEditMode.value = false;
    editingRoomId.value = null;
    existingImages.value = [];
    clearPendingPhotos();
    form.transform((data) => ({ ...data }));
    form.reset();
    form.clearErrors();
};

const openCreateModal = () => {
    closeModal();
    form.room_type_id = props.roomTypes.length ? props.roomTypes[0].id : '';
    form.floor_id = props.floors.length ? props.floors[0].id : '';
    form.floor = '';
    form.status = 'available';
    form.photos = [];
    form.removed_images = [];
    isModalOpen.value = true;
};

const openEditModal = (room) => {
    isEditMode.value = true;
    editingRoomId.value = room.id;
    existingImages.value = Array.isArray(room.images) ? [...room.images] : [];
    clearPendingPhotos();
    form.transform((data) => ({ ...data }));
    form.room_number = room.room_number;
    const matchedFloor = props.floors.find((f) => f.id === room.floor_id || f.name === room.floor);
    form.floor_id = matchedFloor ? matchedFloor.id : '';
    form.floor = room.floor || '';
    form.room_type_id = room.room_type_id;
    form.status = room.status;
    form.notes = room.notes || '';
    form.photos = [];
    form.removed_images = [];
    form.clearErrors();
    isModalOpen.value = true;
};

const submitRoomForm = () => {
    if (hasOversizedPhoto.value) {
        toast.error('One or more photos exceed 2 MB. Click "Optimize Images" before saving.');
        return;
    }

    syncFormPhotos();

    if (isEditMode.value) {
        form.transform((data) => ({ ...data, _method: 'put' }))
            .post(route('frontdesk.rooms.update', editingRoomId.value), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    closeModal();
                },
            });
    } else {
        form.transform((data) => ({ ...data }))
            .post(route('frontdesk.rooms.store'), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    closeModal();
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
                    Rooms Directory &amp; Configuration
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage room numbers, floor allocations, room photos, type assignments, and status configurations.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    @click="openCreateModal"
                    class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Add New Room</span>
                </button>

                <button
                    type="button"
                    @click="openFloorsModal"
                    class="px-4 py-3 bg-indigo-50 dark:bg-indigo-950/40 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-2xl font-bold text-xs sm:text-sm transition flex items-center gap-2 cursor-pointer"
                >
                    <i class="fa-solid fa-layer-group"></i>
                    <span>Manage Floors ({{ floors.length }})</span>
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
                            <th class="py-4 px-6">Photo</th>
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
                            <td class="py-3 px-6">
                                <div
                                    v-if="getRoomDisplayImages(room).length"
                                    @click="openRoomLightbox(room, 0)"
                                    class="relative w-16 h-12 rounded-xl overflow-hidden border border-gray-200 dark:border-gray-600 cursor-zoom-in group shrink-0"
                                    title="Click to expand photo"
                                >
                                    <img
                                        :src="`/storage/${getRoomDisplayImages(room)[0]}`"
                                        :alt="`Room #${room.room_number}`"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform"
                                    />
                                    <span
                                        v-if="room.images && room.images.length > 1"
                                        class="absolute bottom-0.5 right-0.5 px-1.5 py-0.2 rounded bg-black/75 text-white text-[9px] font-bold"
                                    >
                                        +{{ room.images.length - 1 }}
                                    </span>
                                    <span
                                        v-else-if="!room.images?.length"
                                        class="absolute bottom-0.5 left-0.5 px-1 rounded bg-black/70 text-amber-300 text-[8px] font-bold"
                                        title="Inherited from Room Type"
                                    >
                                        Type
                                    </span>
                                </div>
                                <div
                                    v-else
                                    class="w-16 h-12 rounded-xl bg-gray-100 dark:bg-gray-700/60 border border-dashed border-gray-300 dark:border-gray-600 flex items-center justify-center text-gray-400"
                                >
                                    <i class="fa-solid fa-image text-sm opacity-50"></i>
                                </div>
                            </td>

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
                                    class="px-3 py-1.5 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 rounded-lg font-bold text-xs transition cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    @click="deleteRoom(room)"
                                    class="px-3 py-1.5 bg-red-50 hover:bg-red-100 text-red-600 rounded-lg font-bold text-xs transition cursor-pointer"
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

        <!-- Add / Edit Room Modal (Scrollable with Fixed Header & Footer) -->
        <div
            v-if="isModalOpen"
            @click.self="closeModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[82vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <!-- Fixed Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">
                        {{ isEditMode ? 'Edit Room' : 'Add New Room' }}
                    </h3>
                    <button type="button" @click="closeModal" class="p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer">✕</button>
                </div>

                <!-- Scrollable Body -->
                <form id="roomDirectoryForm" @submit.prevent="submitRoomForm" class="flex-1 overflow-y-auto px-6 py-4 space-y-3.5 overscroll-contain">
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
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                    Floor *
                                </label>
                                <button
                                    type="button"
                                    @click="openFloorsModal"
                                    class="text-[10px] font-bold text-primary hover:underline cursor-pointer"
                                >
                                    + Manage Floors
                                </button>
                            </div>
                            <select
                                v-if="floors.length"
                                v-model="form.floor_id"
                                class="w-full px-4 py-2.5 bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                required
                            >
                                <option value="" disabled>Select Floor</option>
                                <option v-for="fl in floors" :key="fl.id" :value="fl.id">
                                    {{ fl.name }}
                                </option>
                            </select>
                            <div v-else class="text-[11px] text-amber-600 dark:text-amber-400 font-semibold py-2">
                                No floors configured yet. Click "+ Manage Floors" to add one.
                            </div>
                            <p v-if="form.errors.floor_id || form.errors.floor" class="text-[11px] text-rose-500 mt-1">
                                {{ form.errors.floor_id || form.errors.floor }}
                            </p>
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
                            Status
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

                    <!-- Room Photos Upload & Optimizer -->
                    <div class="space-y-3 pt-1">
                        <div class="flex items-center justify-between gap-2">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                Room Photos (Max 2 MB each • Up to 6)
                            </label>
                            <button
                                v-if="pendingPhotos.length > 0"
                                type="button"
                                @click="optimizePendingPhotosNow"
                                :disabled="isOptimizing"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition disabled:opacity-50 flex items-center gap-1 cursor-pointer"
                            >
                                <i class="fa-solid fa-wand-magic-sparkles"></i>
                                <span>{{ isOptimizing ? 'Optimizing...' : 'Optimize Images' }}</span>
                            </button>
                        </div>

                        <!-- Auto-Optimize Toggle -->
                        <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/20 border border-emerald-200/80 dark:border-emerald-800/40 flex items-center justify-between gap-3">
                            <div class="flex items-start gap-2">
                                <span class="text-emerald-600 dark:text-emerald-400 text-sm mt-0.5">⚡</span>
                                <div>
                                    <p class="text-xs font-bold text-gray-800 dark:text-gray-200">
                                        Auto-Optimize Images
                                    </p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-tight mt-0.5">
                                        Automatically compress room photos to modern WebP (&lt; 2 MB) before uploading.
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="autoOptimize = !autoOptimize"
                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition cursor-pointer"
                                :class="autoOptimize ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'"
                            >
                                <span
                                    class="inline-block h-3.5 w-3.5 transform rounded-full bg-white transition shadow"
                                    :class="autoOptimize ? 'translate-x-4' : 'translate-x-0.5'"
                                />
                            </button>
                        </div>

                        <input
                            ref="photoInputRef"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            @change="handlePhotoUpload"
                            class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-primary/10 file:text-primary hover:file:bg-primary/20 cursor-pointer"
                        />

                        <p v-if="isOptimizing" class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400">
                            <i class="fa-solid fa-spinner fa-spin mr-1"></i> Optimizing images for fast upload...
                        </p>

                        <!-- Newly Selected Photos Preview -->
                        <div v-if="pendingPhotos.length" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div
                                v-for="(item, idx) in pendingPhotos"
                                :key="idx"
                                class="relative rounded-xl overflow-hidden border"
                                :class="item.file.size > MAX_IMAGE_BYTES ? 'border-red-500 ring-1 ring-red-400' : 'border-emerald-300 dark:border-emerald-700'"
                            >
                                <img
                                    :src="item.previewUrl"
                                    @click="openLightbox(pendingPhotos.map((p) => p.previewUrl), `Room #${form.room_number || 'New'}`, idx)"
                                    class="w-full h-20 object-cover cursor-zoom-in"
                                    title="Click to view full size"
                                />
                                <button
                                    type="button"
                                    @click="removePendingPhoto(idx)"
                                    class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/70 text-white text-[10px] font-bold flex items-center justify-center hover:bg-red-600 cursor-pointer"
                                    title="Remove photo"
                                >
                                    ✕
                                </button>
                                <div
                                    class="px-2 py-1 text-[10px] font-bold truncate"
                                    :class="item.file.size > MAX_IMAGE_BYTES ? 'bg-red-600 text-white' : 'bg-gray-900/80 text-emerald-300'"
                                >
                                    <span v-if="item.file.size > MAX_IMAGE_BYTES">
                                        {{ formatBytes(item.file.size) }} (&gt; 2 MB!)
                                    </span>
                                    <span v-else-if="item.optimizedSize < item.originalSize">
                                        {{ formatBytes(item.optimizedSize) }} (from {{ formatBytes(item.originalSize) }})
                                    </span>
                                    <span v-else>
                                        {{ formatBytes(item.file.size) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Existing Saved Photos -->
                        <div v-if="existingImages.length" class="space-y-1">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Saved Room Photos</div>
                            <div class="flex flex-wrap gap-2">
                                <div v-for="(img, idx) in existingImages" :key="idx" class="relative group">
                                    <img
                                        :src="`/storage/${img}`"
                                        @click="openLightbox(existingImages.map((p) => `/storage/${p}`), `Room #${form.room_number}`, idx)"
                                        class="w-16 h-14 rounded-lg object-cover border border-gray-200 dark:border-gray-600 cursor-zoom-in hover:opacity-90 transition"
                                        title="Click to view full size"
                                    />
                                    <button
                                        type="button"
                                        @click="removeExistingImage(img)"
                                        class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center shadow opacity-90 hover:opacity-100 cursor-pointer"
                                        title="Remove saved photo"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Fixed Footer -->
                <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/90 flex items-center justify-end gap-3 shrink-0">
                    <button
                        type="button"
                        @click="closeModal"
                        class="px-4 py-2 border border-gray-200 dark:border-gray-600 text-xs font-bold rounded-xl text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        form="roomDirectoryForm"
                        :disabled="form.processing || isOptimizing"
                        class="px-5 py-2 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow transition disabled:opacity-50 cursor-pointer"
                    >
                        {{ form.processing ? 'Saving...' : 'Save Room' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Expandable Full-Size Photo Lightbox -->
        <div
            v-if="lightboxOpen"
            @click.self="closeLightbox"
            class="fixed inset-0 z-[60] bg-black/85 backdrop-blur-sm flex flex-col items-center justify-center p-4"
        >
            <div class="w-full max-w-5xl flex items-center justify-between text-white mb-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <h4 class="font-bold text-sm sm:text-base truncate">{{ lightboxTitle }}</h4>
                    <span class="px-2 py-0.5 rounded-full bg-white/15 text-[11px] font-bold shrink-0">
                        {{ lightboxIndex + 1 }} / {{ lightboxImages.length }}
                    </span>
                </div>
                <button
                    type="button"
                    @click="closeLightbox"
                    class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center text-lg font-bold transition cursor-pointer"
                    title="Close (Esc)"
                >
                    ✕
                </button>
            </div>

            <div class="relative w-full max-w-5xl flex items-center justify-center">
                <button
                    v-if="lightboxImages.length > 1"
                    type="button"
                    @click="prevLightboxImage"
                    class="absolute left-2 sm:left-4 z-10 w-10 h-10 rounded-full bg-black/60 hover:bg-black/80 text-white flex items-center justify-center transition cursor-pointer"
                    title="Previous (←)"
                >
                    <i class="fa-solid fa-chevron-left"></i>
                </button>

                <img
                    :src="lightboxImages[lightboxIndex]"
                    :alt="lightboxTitle"
                    class="max-h-[75vh] max-w-full rounded-2xl object-contain shadow-2xl border border-white/10"
                />

                <button
                    v-if="lightboxImages.length > 1"
                    type="button"
                    @click="nextLightboxImage"
                    class="absolute right-2 sm:right-4 z-10 w-10 h-10 rounded-full bg-black/60 hover:bg-black/80 text-white flex items-center justify-center transition cursor-pointer"
                    title="Next (→)"
                >
                    <i class="fa-solid fa-chevron-right"></i>
                </button>
            </div>

            <div v-if="lightboxImages.length > 1" class="mt-4 flex items-center gap-2 overflow-x-auto max-w-full pb-1">
                <button
                    v-for="(src, i) in lightboxImages"
                    :key="i"
                    type="button"
                    @click="lightboxIndex = i"
                    class="w-16 h-12 rounded-lg overflow-hidden border-2 shrink-0 transition cursor-pointer"
                    :class="i === lightboxIndex ? 'border-primary ring-2 ring-white/40 opacity-100' : 'border-transparent opacity-60 hover:opacity-100'"
                >
                    <img :src="src" class="w-full h-full object-cover" />
                </button>
            </div>
        </div>

        <!-- Manage Floors Modal (Compact & Scrollable) -->
        <div
            v-if="isFloorsModalOpen"
            @click.self="closeFloorsModal"
            class="fixed inset-0 z-[55] flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[82vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <!-- Fixed Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <div>
                        <h3 class="text-lg font-black text-gray-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-layer-group text-primary"></i>
                            <span>Manage Hotel Floors</span>
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400">
                            Floors configured here appear in the Floor dropdown when creating or editing rooms.
                        </p>
                    </div>
                    <button type="button" @click="closeFloorsModal" class="p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer">✕</button>
                </div>

                <!-- Scrollable Body -->
                <div class="flex-1 overflow-y-auto px-6 py-4 space-y-5 overscroll-contain">
                    <!-- Add / Edit Floor Form -->
                    <form @submit.prevent="submitFloorForm" class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-black uppercase tracking-wider text-gray-700 dark:text-gray-200">
                                {{ editingFloorId ? 'Edit Floor' : 'Add New Floor' }}
                            </span>
                            <button
                                v-if="editingFloorId"
                                type="button"
                                @click="resetFloorForm"
                                class="text-[11px] font-bold text-gray-500 hover:text-gray-700 dark:hover:text-gray-300 cursor-pointer"
                            >
                                Cancel Edit
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div class="sm:col-span-2">
                                <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Floor Name *</label>
                                <input
                                    v-model="floorForm.name"
                                    type="text"
                                    required
                                    placeholder="e.g. Ground Floor, 1st Floor, Penthouse"
                                    class="w-full px-3.5 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-gray-500 mb-1">Order</label>
                                <input
                                    v-model.number="floorForm.sort_order"
                                    type="number"
                                    min="0"
                                    max="999"
                                    class="w-full px-3 py-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-600 rounded-xl text-xs font-bold text-gray-900 dark:text-white"
                                />
                            </div>
                        </div>

                        <p v-if="floorForm.errors.name" class="text-[11px] font-semibold text-rose-500">
                            {{ floorForm.errors.name }}
                        </p>

                        <div class="flex justify-end">
                            <button
                                type="submit"
                                :disabled="floorForm.processing"
                                class="px-4 py-2 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow transition disabled:opacity-50 cursor-pointer"
                            >
                                {{ floorForm.processing ? 'Saving...' : (editingFloorId ? 'Update Floor' : 'Add Floor') }}
                            </button>
                        </div>
                    </form>

                    <!-- Existing Floors List -->
                    <div class="space-y-2">
                        <div class="text-[11px] font-black uppercase tracking-wider text-gray-400">
                            Configured Floors ({{ floors.length }})
                        </div>

                        <div v-if="floors.length" class="divide-y divide-gray-100 dark:divide-gray-700 border border-gray-200 dark:border-gray-700 rounded-2xl overflow-hidden">
                            <div
                                v-for="fl in floors"
                                :key="fl.id"
                                class="px-4 py-3 bg-white dark:bg-gray-800 flex items-center justify-between gap-3 text-xs"
                            >
                                <div class="min-w-0">
                                    <div class="font-extrabold text-gray-900 dark:text-white truncate">
                                        {{ fl.name }}
                                    </div>
                                    <div class="text-[11px] text-gray-500 dark:text-gray-400">
                                        Order #{{ fl.sort_order }} &middot; {{ fl.rooms_count || 0 }} {{ fl.rooms_count === 1 ? 'room' : 'rooms' }}
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button
                                        type="button"
                                        @click="startEditFloor(fl)"
                                        class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-200 font-bold text-[11px] transition cursor-pointer"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteFloor(fl)"
                                        :disabled="fl.rooms_count > 0"
                                        :title="fl.rooms_count > 0 ? 'Reassign rooms before deleting this floor' : 'Delete floor'"
                                        class="px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/30 hover:bg-rose-100 text-rose-600 dark:text-rose-400 font-bold text-[11px] transition disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-else class="p-6 text-center text-xs text-gray-400 border border-dashed border-gray-200 dark:border-gray-700 rounded-2xl">
                            No floors added yet. Use the form above to add your first floor.
                        </div>
                    </div>
                </div>

                <!-- Fixed Footer -->
                <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 flex justify-end shrink-0">
                    <button
                        type="button"
                        @click="closeFloorsModal"
                        class="px-5 py-2 rounded-xl border border-gray-200 dark:border-gray-600 text-xs font-bold text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition cursor-pointer"
                    >
                        Done
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
