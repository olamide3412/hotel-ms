<script setup>
import { ref, computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useToast } from 'vue-toastification';

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    isSuperAdmin: { type: Boolean, default: false },
    canManageHotel: { type: Boolean, default: false },
    hotel: { type: Object, default: null },
    featureCatalog: { type: Array, default: () => [] },
});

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

// 2. Property Branding, Payment Gateways & SMS Form
const integrationForm = useForm({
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

const handleLogoChange = (e) => {
    const file = e.target.files[0];
    if (file) integrationForm.logo = file;
};

const submitIntegrations = () => {
    if (!props.canManageHotel) return;
    integrationForm.post(route('admin.settings.integrations'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            integrationForm.logo = null;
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
                :class="activeTab === 'features' ? 'bg-indigo-600 text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition"
            >
                🎛️ Feature Toggles
            </button>
            <button
                type="button"
                @click="activeTab = 'integrations'"
                :class="activeTab === 'integrations' ? 'bg-indigo-600 text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
                class="px-4 py-2 rounded-xl text-sm font-bold transition"
            >
                🔌 Gateways, SMS &amp; Branding
            </button>
            <button
                type="button"
                @click="activeTab = 'contact'"
                :class="activeTab === 'contact' ? 'bg-indigo-600 text-white shadow' : 'bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700'"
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
                    class="py-3 px-8 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm"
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
                    class="py-3 px-8 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm"
                >
                    {{ integrationForm.processing ? 'Saving...' : 'Save Integration Settings' }}
                </button>
            </div>
        </form>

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
                    class="py-3 px-8 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-lg transition disabled:opacity-50 text-sm"
                >
                    {{ contactForm.processing ? 'Saving...' : 'Save Contact Settings' }}
                </button>
            </div>
        </form>
    </div>
</template>
