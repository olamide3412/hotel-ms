<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';
import { optimizeImageFile, formatBytes, MAX_IMAGE_BYTES } from '@/Utils/imageOptimizer';
import { usePermissions } from '@/Composables/usePermissions';

defineOptions({ layout: AdminLayout });

const { can } = usePermissions();
const canManageRoomTypes = computed(() => can('room_types.manage'));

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
    photos: [],
    removed_images: [],
});

const existingImages = ref([]);
const pendingPhotos = ref([]); // [{ file, previewUrl, originalSize, optimizedSize, isOptimized }]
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

const openRoomTypeLightbox = (type, startIndex = 0) => {
    if (!type?.images?.length) return;
    openLightbox(
        type.images.map((img) => `/storage/${img}`),
        type.name,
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
        toast.warning('Maximum 6 photos per room type. Remove an existing photo first.');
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
    editingTypeId.value = null;
    amenityInput.value = '';
    existingImages.value = [];
    clearPendingPhotos();
    form.transform((data) => ({ ...data }));
    form.reset();
    form.clearErrors();
};

const openCreateModal = () => {
    closeModal();
    form.base_rate = 35000;
    form.max_occupancy = 2;
    form.amenities = ['Air Conditioning', 'High-Speed Wi-Fi', 'Smart TV'];
    form.photos = [];
    form.removed_images = [];
    isModalOpen.value = true;
};

const openEditModal = (type) => {
    isEditMode.value = true;
    editingTypeId.value = type.id;
    amenityInput.value = '';
    existingImages.value = Array.isArray(type.images) ? [...type.images] : [];
    clearPendingPhotos();
    form.transform((data) => ({ ...data }));
    form.name = type.name;
    form.description = type.description || '';
    form.base_rate = Number(type.base_rate ?? 0);
    form.max_occupancy = type.max_occupancy;
    form.amenities = Array.isArray(type.amenities) ? [...type.amenities] : [];
    form.is_active = type.is_active;
    form.photos = [];
    form.removed_images = [];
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
    if (hasOversizedPhoto.value) {
        toast.error('One or more photos exceed 2 MB. Click "Optimize Images" before saving.');
        return;
    }

    syncFormPhotos();

    if (isEditMode.value) {
        form.transform((data) => ({ ...data, _method: 'put' }))
            .post(route('frontdesk.room-types.update', editingTypeId.value), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    closeModal();
                },
            });
    } else {
        form.transform((data) => ({ ...data }))
            .post(route('frontdesk.room-types.store'), {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    closeModal();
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
                v-if="canManageRoomTypes"
                @click="openCreateModal"
                class="px-5 py-3 bg-primary hover:bg-primary-dark text-white font-bold text-xs sm:text-sm rounded-2xl shadow-md hover:shadow-lg transition flex items-center justify-center gap-2 cursor-pointer"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                <span>Add Room Type</span>
            </button>
            <span
                v-else
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-xs font-bold text-gray-500 dark:text-gray-400 self-start sm:self-center"
            >
                <i class="fa-solid fa-eye"></i>
                <span>Read-Only Access</span>
            </span>
        </div>

        <!-- Room Types Grid (2 per row on medium/laptop screens, 3 per row on wide xl screens) -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
            <div 
                v-for="type in roomTypes" 
                :key="type.id"
                class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-3xl overflow-hidden shadow-xs hover:shadow-md transition flex flex-col justify-between"
            >
                <div>
                    <!-- Room Type Cover Photo (Click to Expand) -->
                    <div
                        class="relative h-44 bg-gray-100 dark:bg-gray-900 overflow-hidden group"
                        :class="type.images && type.images.length ? 'cursor-zoom-in' : ''"
                        @click="type.images && type.images.length ? openRoomTypeLightbox(type, 0) : null"
                    >
                        <img
                            v-if="type.images && type.images.length"
                            :src="`/storage/${type.images[0]}`"
                            :alt="type.name"
                            class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105"
                        />
                        <div v-else class="w-full h-full flex flex-col items-center justify-center text-gray-400 text-xs gap-1">
                            <i class="fa-solid fa-image text-2xl opacity-40"></i>
                            <span>No photo uploaded yet</span>
                        </div>
                        <span
                            v-if="type.images && type.images.length"
                            class="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full bg-black/65 text-white text-[10px] font-bold flex items-center gap-1 opacity-0 group-hover:opacity-100 transition"
                        >
                            <i class="fa-solid fa-expand"></i> Expand
                        </span>
                        <span v-if="type.images && type.images.length > 1" class="absolute bottom-2 right-2 px-2 py-0.5 rounded-full bg-black/70 text-white text-[10px] font-bold">
                            +{{ type.images.length - 1 }} photos
                        </span>
                    </div>

                    <div class="p-6 pb-0 space-y-3">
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
                </div>

                <!-- Rate & Action Footer -->
                <div class="p-6 pt-5 mt-5 border-t border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-[10px] uppercase font-bold text-gray-400">Nightly Rate</div>
                        <div class="text-xl font-black text-primary dark:text-secondary-200 whitespace-nowrap">
                            {{ formatNaira(type.base_rate) }}
                        </div>
                    </div>

                    <button
                        v-if="canManageRoomTypes"
                        @click="openEditModal(type)"
                        class="px-4 py-2 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 text-gray-700 dark:text-gray-200 rounded-xl font-bold text-xs transition whitespace-nowrap shrink-0 cursor-pointer"
                    >
                        Edit Rate &amp; Photos
                    </button>
                    <span
                        v-else
                        class="px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-gray-700/60 text-gray-500 dark:text-gray-400 font-bold text-[11px] whitespace-nowrap shrink-0"
                    >
                        Read Only
                    </span>
                </div>
            </div>
        </div>

        <!-- Create / Edit Room Type Modal -->
        <div
            v-if="isModalOpen"
            @click.self="closeModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-gray-800 rounded-3xl max-w-lg w-full max-h-[82vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <!-- Fixed Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 shrink-0">
                    <h3 class="text-lg font-black text-gray-900 dark:text-white">
                        {{ isEditMode ? 'Edit Room Type' : 'Create Room Type' }}
                    </h3>
                    <button type="button" @click="closeModal" class="p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 cursor-pointer">✕</button>
                </div>

                <!-- Scrollable Body -->
                <form id="roomTypeForm" @submit.prevent="submitRoomTypeForm" class="flex-1 overflow-y-auto px-6 py-4 space-y-3.5 overscroll-contain">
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

                    <!-- Room Type Photos Upload & Optimizer -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider">
                                Room Photos (Max 2 MB each • Up to 6)
                            </label>
                            <button
                                v-if="pendingPhotos.length > 0"
                                type="button"
                                @click="optimizePendingPhotosNow"
                                :disabled="isOptimizing"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition disabled:opacity-50 flex items-center gap-1"
                            >
                                <i class="fa-solid fa-wand-magic-sparkles"></i>
                                <span>{{ isOptimizing ? 'Optimizing...' : 'Optimize Images' }}</span>
                            </button>
                        </div>

                        <!-- Auto-Compress Images Toggle (On by Default) -->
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
                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition"
                                :class="autoOptimize ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'"
                                :title="autoOptimize ? 'Auto-optimization enabled' : 'Auto-optimization disabled'"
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
                                    @click="openLightbox(pendingPhotos.map((p) => p.previewUrl), form.name || 'New Room Photo', idx)"
                                    class="w-full h-20 object-cover cursor-zoom-in"
                                    title="Click to view full size"
                                />
                                <button
                                    type="button"
                                    @click="removePendingPhoto(idx)"
                                    class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/70 text-white text-[10px] font-bold flex items-center justify-center hover:bg-red-600"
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
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Saved Photos</div>
                            <div class="flex flex-wrap gap-2">
                                <div v-for="(img, idx) in existingImages" :key="idx" class="relative group">
                                    <img
                                        :src="`/storage/${img}`"
                                        @click="openLightbox(existingImages.map((p) => `/storage/${p}`), form.name || 'Saved Room Photo', idx)"
                                        class="w-16 h-14 rounded-lg object-cover border border-gray-200 dark:border-gray-600 cursor-zoom-in hover:opacity-90 transition"
                                        title="Click to view full size"
                                    />
                                    <button
                                        type="button"
                                        @click="removeExistingImage(img)"
                                        class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center shadow opacity-90 hover:opacity-100"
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
                        form="roomTypeForm"
                        :disabled="form.processing || isOptimizing"
                        class="px-5 py-2 bg-primary hover:bg-primary-dark text-white text-xs font-bold rounded-xl shadow transition disabled:opacity-50 cursor-pointer"
                    >
                        {{ form.processing ? 'Saving...' : 'Save Room Type' }}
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
            <!-- Top Bar -->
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

            <!-- Main Image Stage -->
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

            <!-- Thumbnail Strip -->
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

    </div>
</template>
