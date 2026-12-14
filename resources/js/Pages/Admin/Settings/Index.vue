<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useToast } from 'vue-toastification';
import { optimizeImageFile, formatBytes, MAX_IMAGE_BYTES } from '@/Utils/imageOptimizer';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    isSuperAdmin: { type: Boolean, default: false },
    canManageHotel: { type: Boolean, default: false },
    hotel: { type: Object, default: null },
    featureCatalog: { type: Array, default: () => [] },
    roomTypes: { type: Array, default: () => [] },
    promoCodes: { type: Array, default: () => [] },
});

const promoForm = useForm({
    code: '',
    room_type_id: '',
    discount_type: 'percent',
    discount_value: 10,
    min_order_amount: 0,
    max_uses: '',
    expires_at: '',
});

const submitPromoCode = () => {
    promoForm.post(route('admin.settings.promo.store'), {
        preserveScroll: true,
        onSuccess: () => promoForm.reset('code', 'room_type_id', 'max_uses', 'expires_at'),
    });
};

const deletePromoCode = (id) => {
    if (confirm('Delete this promo code?')) {
        router.delete(route('admin.settings.promo.destroy', id), { preserveScroll: true });
    }
};

defineOptions({ layout: AdminLayout });

const toast = useToast();
const activeTab = ref('features');

// 1. Per-Hotel Feature Toggles Form
const featureForm = useForm({
    features: { ...(props.hotel?.features || {}) },
});

const groupedFeatures = computed(() => {
    const groups = {};
    for (const item of props.featureCatalog) {
        if (!groups[item.category]) groups[item.category] = [];
        groups[item.category].push(item);
    }
    return groups;
});

const toggleFeature = (key) => {
    if (!props.canManageHotel) return;
    featureForm.features[key] = !featureForm.features[key];
};

const enableAllFeatures = () => {
    if (!props.canManageHotel) return;
    props.featureCatalog.forEach((f) => { featureForm.features[f.key] = true; });
};

const disableAllFeatures = () => {
    if (!props.canManageHotel) return;
    props.featureCatalog.forEach((f) => { featureForm.features[f.key] = false; });
};

const submitFeatures = () => {
    if (!props.canManageHotel) return;
    featureForm.post(route('admin.settings.features'), {
        preserveScroll: true,
    });
};

// 2. Property Branding, Storefront, Payment Gateways & SMS Form
const integrationForm = useForm({
    tagline: props.hotel?.tagline || '',
    caution_fee_amount: props.hotel?.caution_fee_amount || 0,
    max_advance_booking_days: props.hotel?.max_advance_booking_days ?? 30,
    max_online_stay_nights: props.hotel?.max_online_stay_nights ?? 30,
    check_in_time: props.hotel?.check_in_time || '14:00',
    check_out_time: props.hotel?.check_out_time || '12:00',
    booking_policy: props.hotel?.booking_policy || '',
    maps_url: props.hotel?.social_links?.maps_url || '',
    whatsapp: props.hotel?.social_links?.whatsapp || '',
    instagram: props.hotel?.social_links?.instagram || '',
    tiktok: props.hotel?.social_links?.tiktok || '',
    cover_photos: [],
    cover_video: null,
    removed_covers: [],
    invoice_prefix: props.hotel?.invoice_prefix || 'INV-',
    reservation_prefix: props.hotel?.reservation_prefix || 'RES-',
    logo: null,
    paystack_public_key: props.hotel?.payment_gateway_config?.paystack_public_key || '',
    paystack_secret_key: props.hotel?.payment_gateway_config?.paystack_secret_key || '',
    flutterwave_public_key: props.hotel?.payment_gateway_config?.flutterwave_public_key || '',
    flutterwave_secret_key: props.hotel?.payment_gateway_config?.flutterwave_secret_key || '',
    flutterwave_webhook_hash: props.hotel?.payment_gateway_config?.flutterwave_webhook_hash || '',
    sms_provider: props.hotel?.sms_config?.provider || 'log',
    sms_api_key: props.hotel?.sms_config?.api_key || '',
    sms_sender_id: props.hotel?.sms_config?.sender_id || 'HotelMS',
    sms_username: props.hotel?.sms_config?.username || '',
});

const savedCovers = ref(Array.isArray(props.hotel?.cover_images) ? [...props.hotel.cover_images] : []);
watch(() => props.hotel?.cover_images, (val) => {
    savedCovers.value = Array.isArray(val) ? [...val] : [];
});

const pendingCovers = ref([]);
const autoOptimizeCovers = ref(true);
const isOptimizingCovers = ref(false);
const pendingVideoInfo = ref(null);
const coverPhotoInputRef = ref(null);
const coverVideoInputRef = ref(null);
const lightboxImageUrl = ref(null);

const isVideoPath = (path) => /\.(mp4|webm)$/i.test(String(path || ''));

const syncPendingCovers = () => {
    integrationForm.cover_photos = pendingCovers.value.map((p) => p.file);
};

const clearPendingCovers = () => {
    pendingCovers.value.forEach((p) => {
        if (p.previewUrl) URL.revokeObjectURL(p.previewUrl);
    });
    pendingCovers.value = [];
    integrationForm.cover_photos = [];
    integrationForm.cover_video = null;
    integrationForm.removed_covers = [];
    pendingVideoInfo.value = null;
    if (coverPhotoInputRef.value) coverPhotoInputRef.value.value = '';
    if (coverVideoInputRef.value) coverVideoInputRef.value.value = '';
};

const handleLogoChange = (e) => {
    const file = e.target.files[0];
    if (file) integrationForm.logo = file;
};

const handleCoverPhotosChange = async (e) => {
    const files = Array.from(e.target.files || []);
    if (!files.length) return;

    const slotsLeft = Math.max(0, 6 - savedCovers.value.length - pendingCovers.value.length - (integrationForm.cover_video ? 1 : 0));
    if (slotsLeft <= 0) {
        toast.warning('Maximum 6 hero slides allowed. Remove an existing slide first.');
        if (e.target) e.target.value = '';
        return;
    }

    isOptimizingCovers.value = true;
    try {
        for (const rawFile of files.slice(0, slotsLeft)) {
            try {
                const originalSize = rawFile.size;
                let finalFile = rawFile;
                if (autoOptimizeCovers.value) {
                    finalFile = await optimizeImageFile(rawFile, { maxDimension: 1600, quality: 0.84 });
                }
                pendingCovers.value.push({
                    file: finalFile,
                    previewUrl: URL.createObjectURL(finalFile),
                    originalSize,
                    optimizedSize: finalFile.size,
                });
            } catch (err) {
                toast.error(err.message || `Skipped invalid image "${rawFile.name}".`);
            }
        }
        syncPendingCovers();
    } finally {
        isOptimizingCovers.value = false;
        if (e.target) e.target.value = '';
    }
};

const optimizePendingCoversNow = async () => {
    if (!pendingCovers.value.length) return;
    isOptimizingCovers.value = true;
    try {
        for (let i = 0; i < pendingCovers.value.length; i++) {
            const item = pendingCovers.value[i];
            const optimized = await optimizeImageFile(item.file, { maxDimension: 1600, quality: 0.84 });
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            pendingCovers.value[i] = {
                file: optimized,
                previewUrl: URL.createObjectURL(optimized),
                originalSize: item.originalSize,
                optimizedSize: optimized.size,
            };
        }
        syncPendingCovers();
        toast.success('Hero images optimized (< 2 MB).');
    } catch (err) {
        toast.error(err.message || 'Could not optimize hero images.');
    } finally {
        isOptimizingCovers.value = false;
    }
};

const removePendingCover = (idx) => {
    const item = pendingCovers.value[idx];
    if (item?.previewUrl) URL.revokeObjectURL(item.previewUrl);
    pendingCovers.value.splice(idx, 1);
    syncPendingCovers();
};

const removeSavedCover = (path) => {
    savedCovers.value = savedCovers.value.filter((p) => p !== path);
    if (!integrationForm.removed_covers.includes(path)) {
        integrationForm.removed_covers.push(path);
    }
};

const handleCoverVideoChange = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 15 * 1024 * 1024) {
        toast.error('Hero video must be 15 MB or smaller (MP4 or WebM).');
        if (coverVideoInputRef.value) coverVideoInputRef.value.value = '';
        return;
    }
    integrationForm.cover_video = file;
    pendingVideoInfo.value = { name: file.name, size: file.size };
};

const clearPendingVideo = () => {
    integrationForm.cover_video = null;
    pendingVideoInfo.value = null;
    if (coverVideoInputRef.value) coverVideoInputRef.value.value = '';
};

const submitIntegrations = () => {
    if (!props.canManageHotel) return;
    if (pendingCovers.value.some((p) => p.file.size > MAX_IMAGE_BYTES)) {
        toast.error('One or more hero images exceed 2 MB. Click "Optimize Images" first.');
        return;
    }
    syncPendingCovers();
    integrationForm.post(route('admin.settings.integrations'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            integrationForm.logo = null;
            clearPendingCovers();
        },
    });
};

// 3. Global System Contact Settings Form
const contactForm = useForm({
    contact_email: props.settings.contact_email || 'reservations@ekograndhotel.com',
    contact_phone: props.settings.contact_phone || '+234 1 277 8000',
    contact_whatsapp: props.settings.contact_whatsapp || '2348030001111',
    contact_address: props.settings.contact_address || 'Plot 1415, Adetokunbo Ademola Street, Victoria Island, Lagos, Nigeria',
    contact_hours: props.settings.contact_hours || '24/7 Front Desk & Concierge Operations',
    rc_number: props.settings.rc_number || 'RC 1049283',
});

const submitContact = () => {
    if (!props.isSuperAdmin) return;
    contactForm.post(route('admin.settings.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="System & Property Settings" />

    <div class="max-w-6xl mx-auto py-6 sm:px-6 lg:px-8 space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between pb-4 border-b border-gray-200 dark:border-gray-800 gap-4">
            <div>
                <h1 class="text-3xl font-extrabold text-gray-900 dark:text-white tracking-tight">
                    ⚙️ System &amp; Property Settings
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Configure per-property feature modules, payment gateways, SMS providers, and contact details
                    <span v-if="hotel" class="font-semibold text-indigo-600 dark:text-indigo-400">({{ hotel.name }})</span>.
                </p>
            </div>
            <div>
                <span v-if="isSuperAdmin" class="px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200 border border-green-200">
                    👑 Super Admin
                </span>
                <span v-else-if="canManageHotel" class="px-3 py-1 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200 border border-indigo-200">
                    🏨 Property Manager
                </span>
                <span v-else class="px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200 border border-amber-200">
                    🔒 Read-Only
                </span>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex flex-wrap gap-2 border-b border-gray-200 dark:border-gray-700 pb-2">
            <button
                type="button"
                @click="activeTab = 'features'"
                :class="activeTab === 'features' ? 'bg-primary text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition"
            >
                🎛️ Feature Toggles
            </button>
            <button
                type="button"
                @click="activeTab = 'integrations'"
                :class="activeTab === 'integrations' ? 'bg-primary text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition"
            >
                🔌 Gateways, SMS &amp; Branding
            </button>
            <button
                type="button"
                @click="activeTab = 'contact'"
                :class="activeTab === 'contact' ? 'bg-primary text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition"
            >
                📞 Global Contact Info
            </button>
        </div>

        <!-- TAB 1: Per-Hotel Feature Toggles -->
        <form v-if="activeTab === 'features'" @submit.prevent="submitFeatures" class="space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 rounded-2xl p-4 gap-3">
                <div class="text-xs text-indigo-900 dark:text-indigo-200">
                    <p class="font-bold text-sm">Per-Property Feature Control</p>
                    <p class="mt-0.5 opacity-90">Disabling a feature immediately hides its controls from the UI and blocks its backend routes for <strong>{{ hotel?.name }}</strong>.</p>
                </div>
                <div v-if="canManageHotel" class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="enableAllFeatures" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 transition">Enable All</button>
                    <button type="button" @click="disableAllFeatures" class="px-3 py-1.5 text-xs font-bold rounded-lg bg-gray-600 text-white hover:bg-gray-700 transition">Disable All</button>
                </div>
            </div>

            <div v-for="(items, category) in groupedFeatures" :key="category" class="space-y-3">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-gray-500 dark:text-gray-400 px-1">{{ category }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div
                        v-for="feat in items"
                        :key="feat.key"
                        class="bg-white dark:bg-gray-800/90 border rounded-2xl p-5 shadow-sm flex items-start justify-between gap-4 transition"
                        :class="featureForm.features[feat.key] ? 'border-emerald-300 dark:border-emerald-700/70' : 'border-gray-200 dark:border-gray-700 opacity-75'"
                    >
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <h3 class="text-sm font-extrabold text-gray-900 dark:text-white">{{ feat.label }}</h3>
                                <span
                                    :class="featureForm.features[feat.key] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-400'"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                >
                                    {{ featureForm.features[feat.key] ? 'Enabled' : 'Disabled' }}
                                </span>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400 leading-relaxed">{{ feat.description }}</p>
                        </div>

                        <button
                            type="button"
                            role="switch"
                            :aria-checked="Boolean(featureForm.features[feat.key])"
                            :disabled="!canManageHotel"
                            @click="toggleFeature(feat.key)"
                            :class="featureForm.features[feat.key] ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'"
                            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none disabled:opacity-50 disabled:cursor-not-allowed mt-0.5"
                        >
                            <span
                                :class="featureForm.features[feat.key] ? 'translate-x-5' : 'translate-x-0'"
                                class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                            />
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button
                    v-if="canManageHotel"
                    type="submit"
                    :disabled="featureForm.processing"
                    class="py-3 px-8 bg-primary hover:bg-primary-dark text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm cursor-pointer"
                >
                    {{ featureForm.processing ? 'Saving...' : 'Save Feature Toggles' }}
                </button>
            </div>
        </form>

        <!-- TAB 2: Payment Gateways, SMS & Property Branding -->
        <form v-if="activeTab === 'integrations'" @submit.prevent="submitIntegrations" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Branding & Numbering -->
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h3 class="text-base font-extrabold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">🏨 Branding &amp; Document Numbering</h3>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Invoice Prefix</label>
                            <input v-model="integrationForm.invoice_prefix" :disabled="!canManageHotel" type="text" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Reservation Prefix</label>
                            <input v-model="integrationForm.reservation_prefix" :disabled="!canManageHotel" type="text" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Hotel Logo (PNG/JPG, max 2MB)</label>
                        <input type="file" accept="image/*" :disabled="!canManageHotel" @change="handleLogoChange" class="w-full text-xs text-gray-600 dark:text-gray-300" />
                        <p v-if="hotel?.logo_path" class="text-xs text-emerald-600 mt-1">Current logo: {{ hotel.logo_path }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Storefront Tagline</label>
                        <input v-model="integrationForm.tagline" :disabled="!canManageHotel" type="text" placeholder="e.g. Experience luxury & comfort in Lagos" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Refundable Caution Fee (₦)</label>
                        <input v-model="integrationForm.caution_fee_amount" :disabled="!canManageHotel" type="number" min="0" step="1000" placeholder="0" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono" />
                    </div>

                    <!-- Online Booking Window & Stay Limits -->
                    <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                                Online Advance Booking Limit (Days Ahead)
                            </label>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400 mb-2">
                                Caps how far in advance online guests can pick a check-in date (Front Desk staff are unrestricted). Set <strong>0</strong> for unlimited.
                            </p>
                            <div class="flex flex-wrap gap-1.5 mb-2">
                                <button
                                    v-for="preset in [15, 30, 45, 60, 90, 180, 0]"
                                    :key="preset"
                                    type="button"
                                    :disabled="!canManageHotel"
                                    @click="integrationForm.max_advance_booking_days = preset"
                                    :class="Number(integrationForm.max_advance_booking_days) === preset
                                        ? 'bg-primary text-white border-primary'
                                        : 'bg-gray-50 dark:bg-gray-900 text-gray-700 dark:text-gray-300 border-gray-300 dark:border-gray-700 hover:border-primary/50'"
                                    class="px-2.5 py-1 rounded-lg border text-[11px] font-bold transition cursor-pointer disabled:opacity-50"
                                >
                                    {{ preset === 0 ? 'Unlimited' : `${preset} days` }}
                                </button>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Max Days Ahead (0 = Unlimited)</label>
                                    <input
                                        v-model.number="integrationForm.max_advance_booking_days"
                                        :disabled="!canManageHotel"
                                        type="number"
                                        min="0"
                                        max="730"
                                        class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Max Nights / Online Stay (0 = Unlimited)</label>
                                    <input
                                        v-model.number="integrationForm.max_online_stay_nights"
                                        :disabled="!canManageHotel"
                                        type="number"
                                        min="0"
                                        max="365"
                                        class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Check-In / Check-Out Times & Guest Policy Notice -->
                        <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-2.5">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">
                                Check-In / Check-Out Times &amp; Booking Policy
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Standard Check-In Time</label>
                                    <input
                                        v-model="integrationForm.check_in_time"
                                        :disabled="!canManageHotel"
                                        type="time"
                                        class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Standard Check-Out Time</label>
                                    <input
                                        v-model="integrationForm.check_out_time"
                                        :disabled="!canManageHotel"
                                        type="time"
                                        class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm font-mono"
                                    />
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Cancellation &amp; House Policy Notice (Shown on Booking Modal)</label>
                                <textarea
                                    v-model="integrationForm.booking_policy"
                                    :disabled="!canManageHotel"
                                    rows="2"
                                    placeholder="e.g. Free cancellation up to 24 hours before arrival. Caution fee refunded upon room inspection at checkout."
                                    class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-xs"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Homepage Hero Images & Video Uploader -->
                    <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">
                                Homepage Hero Media (Images &amp; Video • Up to 6)
                            </label>
                            <button
                                v-if="pendingCovers.length > 0"
                                type="button"
                                @click="optimizePendingCoversNow"
                                :disabled="isOptimizingCovers"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition disabled:opacity-50 cursor-pointer"
                            >
                                <i class="fa-solid fa-wand-magic-sparkles mr-1"></i>
                                {{ isOptimizingCovers ? 'Optimizing...' : 'Optimize Images' }}
                            </button>
                        </div>

                        <!-- Auto-Optimize Toggle -->
                        <div class="p-2.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/20 border border-emerald-200/80 dark:border-emerald-800/40 flex items-center justify-between gap-3">
                            <div class="flex items-start gap-2">
                                <span class="text-emerald-600 dark:text-emerald-400 text-xs mt-0.5">⚡</span>
                                <div>
                                    <p class="text-[11px] font-bold text-gray-800 dark:text-gray-200">Auto-Optimize Hero Images (&lt; 2 MB WebP)</p>
                                    <p class="text-[10px] text-gray-500 dark:text-gray-400">Shrinks large banner photos automatically before upload.</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="autoOptimizeCovers = !autoOptimizeCovers"
                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition cursor-pointer"
                                :class="autoOptimizeCovers ? 'bg-emerald-600' : 'bg-gray-300 dark:bg-gray-600'"
                            >
                                <span class="inline-block h-3.5 w-3.5 transform rounded-full bg-white transition shadow" :class="autoOptimizeCovers ? 'translate-x-4' : 'translate-x-0.5'" />
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-gray-600 dark:text-gray-400 mb-1">Upload Hero Images (Max 2 MB)</label>
                                <input
                                    ref="coverPhotoInputRef"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    multiple
                                    :disabled="!canManageHotel"
                                    @change="handleCoverPhotosChange"
                                    class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-primary/10 file:text-primary cursor-pointer"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-gray-600 dark:text-gray-400 mb-1">Upload Hero Video (MP4/WebM, max 15 MB)</label>
                                <input
                                    ref="coverVideoInputRef"
                                    type="file"
                                    accept="video/mp4,video/webm"
                                    :disabled="!canManageHotel"
                                    @change="handleCoverVideoChange"
                                    class="w-full text-xs text-gray-600 dark:text-gray-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-indigo-500/10 file:text-indigo-600 dark:file:text-indigo-400 cursor-pointer"
                                />
                            </div>
                        </div>

                        <!-- Pending Video Pill -->
                        <div v-if="pendingVideoInfo" class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/60 text-xs">
                            <span class="font-bold text-indigo-700 dark:text-indigo-300 truncate">
                                <i class="fa-solid fa-film mr-1.5"></i> {{ pendingVideoInfo.name }} ({{ formatBytes(pendingVideoInfo.size) }})
                            </span>
                            <button type="button" @click="clearPendingVideo" class="text-rose-500 hover:text-rose-700 font-bold cursor-pointer">✕</button>
                        </div>

                        <!-- Pending Hero Photos Preview -->
                        <div v-if="pendingCovers.length" class="grid grid-cols-3 gap-2">
                            <div
                                v-for="(item, idx) in pendingCovers"
                                :key="idx"
                                class="relative rounded-xl overflow-hidden border"
                                :class="item.file.size > MAX_IMAGE_BYTES ? 'border-red-500' : 'border-emerald-300 dark:border-emerald-700'"
                            >
                                <img :src="item.previewUrl" @click="lightboxImageUrl = item.previewUrl" class="w-full h-16 object-cover cursor-zoom-in" />
                                <button type="button" @click="removePendingCover(idx)" class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/70 text-white text-[10px] font-bold flex items-center justify-center hover:bg-red-600 cursor-pointer">✕</button>
                                <div class="px-1.5 py-0.5 text-[9px] font-bold truncate" :class="item.file.size > MAX_IMAGE_BYTES ? 'bg-red-600 text-white' : 'bg-gray-900/80 text-emerald-300'">
                                    {{ formatBytes(item.file.size) }}
                                </div>
                            </div>
                        </div>

                        <!-- Saved Hero Slides -->
                        <div v-if="savedCovers.length" class="space-y-1">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Active Homepage Hero Slides</div>
                            <div class="grid grid-cols-3 gap-2">
                                <div v-for="(path, idx) in savedCovers" :key="idx" class="relative rounded-xl overflow-hidden border border-gray-200 dark:border-gray-700 bg-black">
                                    <video v-if="isVideoPath(path)" :src="`/storage/${path}`" muted loop playsinline class="w-full h-16 object-cover"></video>
                                    <img v-else :src="`/storage/${path}`" @click="lightboxImageUrl = `/storage/${path}`" class="w-full h-16 object-cover cursor-zoom-in" />
                                    <span v-if="isVideoPath(path)" class="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-black/75 text-amber-300 text-[9px] font-bold uppercase">Video</span>
                                    <button
                                        v-if="canManageHotel"
                                        type="button"
                                        @click="removeSavedCover(path)"
                                        class="absolute top-1 right-1 w-5 h-5 rounded-full bg-red-600 text-white text-[10px] font-bold flex items-center justify-center shadow cursor-pointer"
                                        title="Remove hero slide"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">WhatsApp Concierge #</label>
                            <input v-model="integrationForm.whatsapp" :disabled="!canManageHotel" type="text" placeholder="2348030001111" class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-xs" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Google Maps Directions URL</label>
                            <input v-model="integrationForm.maps_url" :disabled="!canManageHotel" type="text" placeholder="https://maps.google.com/..." class="w-full px-3 py-2 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-xs" />
                        </div>
                    </div>
                    <p v-if="hotel?.slug" class="text-[11px] text-indigo-600 dark:text-indigo-400">
                        Direct Branch Storefront URL: <a :href="`/h/${hotel.slug}`" target="_blank" class="underline font-bold">/h/{{ hotel.slug }}</a>
                    </p>
                </div>

                <!-- SMS Provider -->
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h3 class="text-base font-extrabold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">💬 SMS Provider (Nigeria)</h3>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Provider</label>
                        <select v-model="integrationForm.sms_provider" :disabled="!canManageHotel" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm">
                            <option value="log">Local Log Driver (Testing / Offline)</option>
                            <option value="termii">Termii (Nigeria SMS)</option>
                            <option value="africastalking">Africa's Talking</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Sender ID</label>
                            <input v-model="integrationForm.sms_sender_id" :disabled="!canManageHotel" type="text" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">AT Username (optional)</label>
                            <input v-model="integrationForm.sms_username" :disabled="!canManageHotel" type="text" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">SMS API Key</label>
                        <input v-model="integrationForm.sms_api_key" :disabled="!canManageHotel" type="password" placeholder="Enter Termii or Africa's Talking API Key" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                </div>

                <!-- Paystack -->
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h3 class="text-base font-extrabold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">💳 Paystack Configuration</h3>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Public Key</label>
                        <input v-model="integrationForm.paystack_public_key" :disabled="!canManageHotel" type="text" placeholder="pk_test_... or pk_live_..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Secret Key</label>
                        <input v-model="integrationForm.paystack_secret_key" :disabled="!canManageHotel" type="password" placeholder="sk_test_... or sk_live_..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <p class="text-[11px] text-gray-500">Webhook URL: <code class="bg-gray-100 dark:bg-gray-900 px-1.5 py-0.5 rounded">/paystack/webhook</code></p>
                </div>

                <!-- Flutterwave -->
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h3 class="text-base font-extrabold text-gray-900 dark:text-white border-b border-gray-100 dark:border-gray-700 pb-2">🦋 Flutterwave Configuration</h3>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Public Key</label>
                        <input v-model="integrationForm.flutterwave_public_key" :disabled="!canManageHotel" type="text" placeholder="FLWPUBK_TEST-..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Secret Key</label>
                        <input v-model="integrationForm.flutterwave_secret_key" :disabled="!canManageHotel" type="password" placeholder="FLWSECK_TEST-..." class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">Webhook Secret Hash</label>
                        <input v-model="integrationForm.flutterwave_webhook_hash" :disabled="!canManageHotel" type="password" placeholder="verif-hash secret" class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                    </div>
                    <p class="text-[11px] text-gray-500">Webhook URL: <code class="bg-gray-100 dark:bg-gray-900 px-1.5 py-0.5 rounded">/flw-webhook</code></p>
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    v-if="canManageHotel"
                    type="submit"
                    :disabled="integrationForm.processing"
                    class="py-3 px-8 bg-primary hover:bg-primary-dark text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm cursor-pointer"
                >
                    {{ integrationForm.processing ? 'Saving...' : 'Save Integration Settings' }}
                </button>
            </div>
        </form>

        <!-- Promo / Coupon Codes Shortcut (Moved to Dedicated Page) -->
        <div v-if="activeTab === 'integrations'" class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h3 class="text-base font-extrabold text-gray-900 dark:text-white">🎟️ Online Booking Promo &amp; Coupon Codes</h3>
                <p class="text-xs text-gray-500 mt-1">
                    Manage general and room-type-specific discount codes, active status (On/Off), and redemption stats in the dedicated Promo Codes manager.
                </p>
            </div>
            <Link
                :href="route('admin.promo-codes.index')"
                class="px-5 py-2.5 bg-primary hover:bg-primary-dark text-white font-bold rounded-xl text-xs shadow transition whitespace-nowrap text-center"
            >
                Open Promo &amp; Coupon Codes &rarr;
            </Link>
        </div>

        <!-- TAB 3: Global Contact Settings -->
        <form v-if="activeTab === 'contact'" @submit.prevent="submitContact" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">Contact Email</label>
                    <input v-model="contactForm.contact_email" :disabled="!isSuperAdmin" type="email" required class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">Primary Phone</label>
                    <input v-model="contactForm.contact_phone" :disabled="!isSuperAdmin" type="text" required class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">WhatsApp Number</label>
                    <input v-model="contactForm.contact_whatsapp" :disabled="!isSuperAdmin" type="text" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">Headquarters Address</label>
                    <input v-model="contactForm.contact_address" :disabled="!isSuperAdmin" type="text" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">Business Hours</label>
                    <input v-model="contactForm.contact_hours" :disabled="!isSuperAdmin" type="text" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
                <div class="bg-white dark:bg-gray-800/90 border border-gray-200 dark:border-gray-700 rounded-2xl p-6 shadow-sm space-y-3">
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase">CAC RC Number</label>
                    <input v-model="contactForm.rc_number" :disabled="!isSuperAdmin" type="text" class="w-full px-4 py-3 bg-gray-50 dark:bg-gray-900 border border-gray-300 dark:border-gray-700 rounded-xl text-sm" />
                </div>
            </div>

            <div class="flex justify-end">
                <button
                    v-if="isSuperAdmin"
                    type="submit"
                    :disabled="contactForm.processing"
                    class="py-3 px-8 bg-primary hover:bg-primary-dark text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm cursor-pointer"
                >
                    {{ contactForm.processing ? 'Saving...' : 'Save Contact Settings' }}
                </button>
            </div>
        </form>
        <!-- Full-Size Hero Image Lightbox -->
        <div
            v-if="lightboxImageUrl"
            @click.self="lightboxImageUrl = null"
            class="fixed inset-0 z-[60] bg-black/85 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div class="relative max-w-4xl w-full flex flex-col items-center">
                <button type="button" @click="lightboxImageUrl = null" class="self-end mb-2 w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 text-white font-bold cursor-pointer">✕</button>
                <img :src="lightboxImageUrl" class="max-h-[80vh] max-w-full rounded-2xl object-contain shadow-2xl border border-white/10" />
            </div>
        </div>
    </div>
</template>
