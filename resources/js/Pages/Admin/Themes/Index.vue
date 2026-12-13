<script setup>
import { ref, computed, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useThemeStore } from '@/Stores/themeStore';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    theme_settings: {
        type: Object,
        default: () => ({}),
    },
    hotel_name: {
        type: String,
        default: 'Hotel Management System',
    },
    hotel_tagline: {
        type: String,
        default: 'Hospitality Operations & Online Booking Portal',
    },
});

const themeStore = useThemeStore();

const presets = [
    {
        id: 'skynet',
        name: 'Skynet Purple',
        subtitle: 'Electric Violet + Sunset Amber',
        primary: '#7B00FF',
        secondary: '#FBA43D',
        tint: '#C084FC',
        badge: 'Default',
    },
    {
        id: 'crimson',
        name: 'Crimson Gold',
        subtitle: 'Luxury Crimson + Warm Gold',
        primary: '#b3000f',
        secondary: '#f59e0b',
        tint: '#FCA5A5',
    },
    {
        id: 'emerald',
        name: 'Emerald Mint',
        subtitle: 'Fresh Emerald + Vibrant Lime',
        primary: '#059669',
        secondary: '#84CC16',
        tint: '#6EE7B7',
    },
    {
        id: 'ocean',
        name: 'Ocean Blue',
        subtitle: 'Royal Ocean + Sky Cyan',
        primary: '#0284C7',
        secondary: '#38BDF8',
        tint: '#7DD3FC',
    },
    {
        id: 'royal',
        name: 'Royal Indigo',
        subtitle: 'Deep Indigo + Electric Blue',
        primary: '#4F46E5',
        secondary: '#60A5FA',
        tint: '#A5B4FC',
    },
    {
        id: 'violet',
        name: 'Deep Violet',
        subtitle: 'Rich Violet + Soft Pink',
        primary: '#7C3AED',
        secondary: '#EC4899',
        tint: '#DDD6FE',
    },
    {
        id: 'teal',
        name: 'Teal Breeze',
        subtitle: 'Calm Teal + Warm Coral',
        primary: '#0D9488',
        secondary: '#F97316',
        tint: '#5EEAD4',
    },
    {
        id: 'cyan',
        name: 'Cyan Pulse',
        subtitle: 'Crisp Cyan + Emerald Glow',
        primary: '#0891B2',
        secondary: '#10B981',
        tint: '#67E8F9',
    },
    {
        id: 'amber',
        name: 'Amber Gold',
        subtitle: 'Warm Gold + Deep Espresso',
        primary: '#D97706',
        secondary: '#92400E',
        tint: '#FCD34D',
    },
    {
        id: 'rose',
        name: 'Rose Blossom',
        subtitle: 'Velvet Rose + Soft Gold',
        primary: '#E11D48',
        secondary: '#F59E0B',
        tint: '#FDA4AF',
    },
];

const form = useForm({
    theme_preset: props.theme_settings.theme_preset || 'skynet',
    theme_primary_color: props.theme_settings.theme_primary_color || '#7B00FF',
    theme_secondary_color: props.theme_settings.theme_secondary_color || '#FBA43D',
    theme_dark_mode_preset: props.theme_settings.theme_dark_mode_preset || 'white',
    theme_dark_mode_text_color: props.theme_settings.theme_dark_mode_text_color || '#FFFFFF',
    theme_dark_mode_tint_color: props.theme_settings.theme_dark_mode_tint_color || '#C084FC',
});

const previewMode = ref('light');

const activePresetObj = computed(() => presets.find((p) => p.id === form.theme_preset) || null);

const selectPreset = (preset) => {
    form.theme_preset = preset.id;
    form.theme_primary_color = preset.primary;
    form.theme_secondary_color = preset.secondary;
    form.theme_dark_mode_tint_color = preset.tint;
    if (form.theme_dark_mode_preset === 'tint') {
        form.theme_dark_mode_text_color = preset.tint;
    }
};

const selectCustomPreset = () => {
    form.theme_preset = 'custom';
};

const selectDarkModePreset = (mode) => {
    form.theme_dark_mode_preset = mode;
    if (mode === 'white') {
        form.theme_dark_mode_text_color = '#FFFFFF';
    } else if (mode === 'tint') {
        form.theme_dark_mode_text_color = form.theme_dark_mode_tint_color || activePresetObj.value?.tint || '#C084FC';
    }
};

// Live preview CSS variables as user tweaks colors
watch(
    () => [form.theme_primary_color, form.theme_secondary_color, form.theme_dark_mode_text_color],
    ([primary, secondary, darkText]) => {
        if (/^#[0-9A-Fa-f]{6}$/.test(primary) && /^#[0-9A-Fa-f]{6}$/.test(secondary)) {
            themeStore.applyBrandColors(primary, secondary, darkText);
        }
    }
);

const resetToDefault = () => {
    selectPreset(presets[0]);
    selectDarkModePreset('white');
};

const submit = () => {
    form.put(route('admin.themes.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Color Themes & Brand Palette" />

    <div class="max-w-7xl mx-auto space-y-6 pb-12">
        <!-- Header Banner -->
        <div class="theme-gradient-banner rounded-2xl border p-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-start gap-4">
                <div
                    class="w-12 h-12 rounded-2xl flex items-center justify-center text-white shadow-lg shrink-0"
                    :style="{ backgroundColor: form.theme_primary_color }"
                >
                    <i class="fa-solid fa-palette text-xl"></i>
                </div>
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-gray-900 dark:text-white tracking-tight">
                        Color Themes &amp; Dual-Color Palette
                    </h1>
                    <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-300 mt-1">
                        Customize your hotel brand's primary &amp; accent colors across the Admin PMS, sidebar, buttons, loading bar, and Public Booking Storefront.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="resetToDefault"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition"
                >
                    <i class="fa-solid fa-rotate-left mr-1.5"></i> Reset Default
                </button>
                <button
                    type="button"
                    @click="submit"
                    :disabled="form.processing"
                    class="px-5 py-2.5 rounded-xl text-xs font-black text-white shadow-md hover:opacity-95 disabled:opacity-50 transition flex items-center gap-2"
                    :style="{ backgroundColor: form.theme_primary_color }"
                >
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>{{ form.processing ? 'Saving...' : 'Save Theme' }}</span>
                </button>
            </div>
        </div>

        <form @submit.prevent="submit" class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <!-- Left 2 Columns: Presets, Custom Picker, Dark Mode Legibility -->
            <div class="xl:col-span-2 space-y-6">
                <!-- Section 1: Dual-Color Palette Presets -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-base font-black text-gray-900 dark:text-white">
                                1. Choose a Dual-Color Brand Preset
                            </h2>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Click any curated palette below or switch to Custom Theme to pick exact hex colors.
                            </p>
                        </div>
                        <span
                            class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                            :style="{ backgroundColor: form.theme_primary_color + '1a', color: form.theme_primary_color }"
                        >
                            Active: {{ activePresetObj ? activePresetObj.name : 'Custom Theme' }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        <button
                            v-for="preset in presets"
                            :key="preset.id"
                            type="button"
                            @click="selectPreset(preset)"
                            class="relative text-left rounded-xl border-2 p-3.5 transition-all hover:shadow-md"
                            :class="
                                form.theme_preset === preset.id
                                    ? 'bg-gray-50 dark:bg-gray-900/60 shadow-sm'
                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'
                            "
                            :style="form.theme_preset === preset.id ? { borderColor: preset.primary } : {}"
                        >
                            <div class="flex items-center justify-between mb-2.5">
                                <div class="flex items-center -space-x-1.5">
                                    <span
                                        class="w-7 h-7 rounded-full border-2 border-white dark:border-gray-800 shadow-sm"
                                        :style="{ backgroundColor: preset.primary }"
                                        :title="`Primary: ${preset.primary}`"
                                    ></span>
                                    <span
                                        class="w-7 h-7 rounded-full border-2 border-white dark:border-gray-800 shadow-sm"
                                        :style="{ backgroundColor: preset.secondary }"
                                        :title="`Secondary: ${preset.secondary}`"
                                    ></span>
                                </div>

                                <span
                                    v-if="form.theme_preset === preset.id"
                                    class="w-5 h-5 rounded-full text-white flex items-center justify-center text-[10px]"
                                    :style="{ backgroundColor: preset.primary }"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                                <span
                                    v-else-if="preset.badge"
                                    class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300"
                                >
                                    {{ preset.badge }}
                                </span>
                            </div>

                            <div class="font-bold text-sm text-gray-900 dark:text-white leading-tight">
                                {{ preset.name }}
                            </div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                {{ preset.subtitle }}
                            </div>

                            <div class="mt-2.5 flex items-center gap-1.5 text-[10px] font-mono text-gray-400 dark:text-gray-500">
                                <span>{{ preset.primary.toUpperCase() }}</span>
                                <span>&bull;</span>
                                <span>{{ preset.secondary.toUpperCase() }}</span>
                            </div>
                        </button>

                        <!-- Custom Theme Card -->
                        <button
                            type="button"
                            @click="selectCustomPreset"
                            class="relative text-left rounded-xl border-2 border-dashed p-3.5 transition-all hover:shadow-md"
                            :class="
                                form.theme_preset === 'custom'
                                    ? 'bg-gray-50 dark:bg-gray-900/60 shadow-sm'
                                    : 'border-gray-300 dark:border-gray-600 hover:border-gray-400'
                            "
                            :style="form.theme_preset === 'custom' ? { borderColor: form.theme_primary_color } : {}"
                        >
                            <div class="flex items-center justify-between mb-2.5">
                                <div class="w-7 h-7 rounded-full bg-gradient-to-tr from-rose-500 via-amber-400 to-indigo-600 border-2 border-white dark:border-gray-800 shadow-sm flex items-center justify-center text-white text-xs">
                                    <i class="fa-solid fa-sliders"></i>
                                </div>
                                <span
                                    v-if="form.theme_preset === 'custom'"
                                    class="w-5 h-5 rounded-full text-white flex items-center justify-center text-[10px]"
                                    :style="{ backgroundColor: form.theme_primary_color }"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                            </div>
                            <div class="font-bold text-sm text-gray-900 dark:text-white leading-tight">
                                Custom Theme
                            </div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                                Pick your own Primary &amp; Secondary hex
                            </div>
                        </button>
                    </div>

                    <!-- Custom Hex Color Pickers -->
                    <div class="mt-5 pt-5 border-t border-gray-200 dark:border-gray-700 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                            <label class="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300 mb-2">
                                Primary Brand Color
                            </label>
                            <div class="flex items-center gap-3">
                                <input
                                    type="color"
                                    v-model="form.theme_primary_color"
                                    @input="form.theme_preset = 'custom'"
                                    class="w-12 h-10 rounded-lg border border-gray-300 dark:border-gray-600 cursor-pointer p-0.5 bg-white dark:bg-gray-800 shrink-0"
                                />
                                <input
                                    type="text"
                                    v-model="form.theme_primary_color"
                                    @input="form.theme_preset = 'custom'"
                                    placeholder="#b3000f"
                                    maxlength="7"
                                    class="font-mono uppercase text-sm !py-2"
                                />
                            </div>
                            <p v-if="form.errors.theme_primary_color" class="error">{{ form.errors.theme_primary_color }}</p>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1.5">
                                Used for active sidebar links, primary buttons, badges, and storefront CTAs.
                            </p>
                        </div>

                        <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                            <label class="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300 mb-2">
                                Secondary Accent Color
                            </label>
                            <div class="flex items-center gap-3">
                                <input
                                    type="color"
                                    v-model="form.theme_secondary_color"
                                    @input="form.theme_preset = 'custom'"
                                    class="w-12 h-10 rounded-lg border border-gray-300 dark:border-gray-600 cursor-pointer p-0.5 bg-white dark:bg-gray-800 shrink-0"
                                />
                                <input
                                    type="text"
                                    v-model="form.theme_secondary_color"
                                    @input="form.theme_preset = 'custom'"
                                    placeholder="#f59e0b"
                                    maxlength="7"
                                    class="font-mono uppercase text-sm !py-2"
                                />
                            </div>
                            <p v-if="form.errors.theme_secondary_color" class="error">{{ form.errors.theme_secondary_color }}</p>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1.5">
                                Used for secondary accents, highlights, and the top page loading bar.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Dark Mode Legibility -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-6 shadow-sm">
                    <div class="mb-4">
                        <h2 class="text-base font-black text-gray-900 dark:text-white">
                            2. Dark Mode Text &amp; Heading Legibility
                        </h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            Choose how emphasized headings and prices render on dark backgrounds for maximum contrast.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <!-- Pure Crisp White -->
                        <button
                            type="button"
                            @click="selectDarkModePreset('white')"
                            class="text-left rounded-xl border-2 p-4 transition-all"
                            :class="
                                form.theme_dark_mode_preset === 'white'
                                    ? 'border-primary bg-gray-50 dark:bg-gray-900/60'
                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300'
                            "
                        >
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-bold text-gray-900 dark:text-white">Pure Crisp White</span>
                                <span
                                    v-if="form.theme_dark_mode_preset === 'white'"
                                    class="w-4 h-4 rounded-full bg-primary text-white flex items-center justify-center text-[9px]"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                            </div>
                            <div class="rounded-lg bg-slate-950 p-3 border border-slate-800">
                                <div class="text-[10px] text-slate-400">Sample Room Total</div>
                                <div class="text-sm font-black text-white mt-0.5">₦24,500.00</div>
                            </div>
                        </button>

                        <!-- Brand Tint Accent -->
                        <button
                            type="button"
                            @click="selectDarkModePreset('tint')"
                            class="text-left rounded-xl border-2 p-4 transition-all"
                            :class="
                                form.theme_dark_mode_preset === 'tint'
                                    ? 'border-primary bg-gray-50 dark:bg-gray-900/60'
                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300'
                            "
                        >
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-bold text-gray-900 dark:text-white">Brand Tint Accent</span>
                                <span
                                    v-if="form.theme_dark_mode_preset === 'tint'"
                                    class="w-4 h-4 rounded-full bg-primary text-white flex items-center justify-center text-[9px]"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                            </div>
                            <div class="rounded-lg bg-slate-950 p-3 border border-slate-800">
                                <div class="text-[10px] text-slate-400">Sample Room Total</div>
                                <div
                                    class="text-sm font-black mt-0.5"
                                    :style="{ color: form.theme_dark_mode_tint_color || '#FCA5A5' }"
                                >
                                    ₦24,500.00
                                </div>
                            </div>
                        </button>

                        <!-- Custom Dark Text -->
                        <button
                            type="button"
                            @click="selectDarkModePreset('custom_dark')"
                            class="text-left rounded-xl border-2 p-4 transition-all"
                            :class="
                                form.theme_dark_mode_preset === 'custom_dark'
                                    ? 'border-primary bg-gray-50 dark:bg-gray-900/60'
                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300'
                            "
                        >
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-bold text-gray-900 dark:text-white">Custom Dark Color</span>
                                <span
                                    v-if="form.theme_dark_mode_preset === 'custom_dark'"
                                    class="w-4 h-4 rounded-full bg-primary text-white flex items-center justify-center text-[9px]"
                                >
                                    <i class="fa-solid fa-check"></i>
                                </span>
                            </div>
                            <div class="rounded-lg bg-slate-950 p-3 border border-slate-800">
                                <div class="text-[10px] text-slate-400">Sample Room Total</div>
                                <div
                                    class="text-sm font-black mt-0.5"
                                    :style="{ color: form.theme_dark_mode_text_color }"
                                >
                                    ₦24,500.00
                                </div>
                            </div>
                        </button>
                    </div>

                    <div v-if="form.theme_dark_mode_preset === 'custom_dark'" class="mt-4 p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center gap-3">
                        <label class="text-xs font-bold text-gray-700 dark:text-gray-300 shrink-0">
                            Dark Mode Heading Hex:
                        </label>
                        <div class="flex items-center gap-2.5 flex-1 max-w-xs">
                            <input
                                type="color"
                                v-model="form.theme_dark_mode_text_color"
                                class="w-11 h-9 rounded-lg border border-gray-300 dark:border-gray-600 cursor-pointer p-0.5 bg-white dark:bg-gray-800 shrink-0"
                            />
                            <input
                                type="text"
                                v-model="form.theme_dark_mode_text_color"
                                maxlength="7"
                                class="font-mono uppercase text-sm !py-1.5"
                            />
                        </div>
                        <p v-if="form.errors.theme_dark_mode_text_color" class="error">{{ form.errors.theme_dark_mode_text_color }}</p>
                    </div>
                </div>
            </div>

            <!-- Right Column: Live UI Preview Stage -->
            <div class="space-y-6">
                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-6 shadow-sm sticky top-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-base font-black text-gray-900 dark:text-white">
                                Live UI Preview
                            </h2>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                Real-time brand appearance
                            </p>
                        </div>

                        <div class="inline-flex rounded-lg border border-gray-200 dark:border-gray-700 p-0.5 bg-gray-100 dark:bg-gray-900">
                            <button
                                type="button"
                                @click="previewMode = 'light'"
                                class="px-2.5 py-1 rounded-md text-[11px] font-bold transition"
                                :class="previewMode === 'light' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 dark:text-gray-400'"
                            >
                                <i class="fa-solid fa-sun mr-1"></i> Light
                            </button>
                            <button
                                type="button"
                                @click="previewMode = 'dark'"
                                class="px-2.5 py-1 rounded-md text-[11px] font-bold transition"
                                :class="previewMode === 'dark' ? 'bg-gray-800 text-white shadow-sm' : 'text-gray-500 dark:text-gray-400'"
                            >
                                <i class="fa-solid fa-moon mr-1"></i> Dark
                            </button>
                        </div>
                    </div>

                    <!-- Preview Canvas -->
                    <div
                        class="rounded-2xl border p-5 transition-colors duration-200 space-y-4"
                        :class="
                            previewMode === 'dark'
                                ? 'bg-[#0b0a12] border-white/10 text-white'
                                : 'bg-slate-50 border-slate-200 text-slate-900'
                        "
                    >
                        <!-- Brand Header Mockup -->
                        <div class="flex items-center gap-3">
                            <div
                                class="w-10 h-10 rounded-xl flex items-center justify-center text-white font-black shadow-md shrink-0"
                                :style="{ backgroundColor: form.theme_primary_color }"
                            >
                                <i class="fa-solid fa-hotel"></i>
                            </div>
                            <div class="min-w-0">
                                <div
                                    class="font-black text-sm truncate"
                                    :style="previewMode === 'dark' ? { color: form.theme_dark_mode_text_color } : {}"
                                >
                                    {{ hotel_name }}
                                </div>
                                <div class="text-[11px] opacity-65 truncate">
                                    {{ hotel_tagline }}
                                </div>
                            </div>
                        </div>

                        <!-- Sample Room Card -->
                        <div
                            class="rounded-xl border p-4 space-y-3"
                            :class="previewMode === 'dark' ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200'"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold">Executive King Suite</span>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                    :style="{
                                        backgroundColor: form.theme_secondary_color + '22',
                                        color: form.theme_secondary_color,
                                    }"
                                >
                                    Available
                                </span>
                            </div>

                            <div class="flex items-baseline justify-between">
                                <span class="text-[11px] opacity-60">Nightly Rate</span>
                                <span
                                    class="text-lg font-black"
                                    :style="
                                        previewMode === 'dark'
                                            ? { color: form.theme_dark_mode_text_color }
                                            : { color: form.theme_primary_color }
                                    "
                                >
                                    ₦75,000
                                </span>
                            </div>

                            <div class="flex flex-wrap gap-2 pt-1">
                                <span
                                    class="px-2.5 py-1 rounded-full text-[10px] font-bold border"
                                    :style="{
                                        borderColor: form.theme_primary_color + '55',
                                        color: form.theme_primary_color,
                                        backgroundColor: form.theme_primary_color + '14',
                                    }"
                                >
                                    Primary Badge
                                </span>
                                <span
                                    class="px-2.5 py-1 rounded-full text-[10px] font-bold border"
                                    :style="{
                                        borderColor: form.theme_secondary_color + '55',
                                        color: form.theme_secondary_color,
                                        backgroundColor: form.theme_secondary_color + '14',
                                    }"
                                >
                                    Secondary Chip
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 pt-2">
                                <button
                                    type="button"
                                    class="py-2 px-3 rounded-xl text-xs font-bold text-white shadow-sm"
                                    :style="{ backgroundColor: form.theme_primary_color }"
                                >
                                    Book A Room
                                </button>
                                <button
                                    type="button"
                                    class="py-2 px-3 rounded-xl text-xs font-bold text-white shadow-sm"
                                    :style="{ backgroundColor: form.theme_secondary_color }"
                                >
                                    View Menu
                                </button>
                            </div>
                        </div>

                        <!-- Progress Bar Sample -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-[10px] opacity-65">
                                <span>Page Loading Bar Accent</span>
                                <span class="font-mono">{{ form.theme_secondary_color.toUpperCase() }}</span>
                            </div>
                            <div class="h-1.5 rounded-full overflow-hidden bg-gray-500/20">
                                <div
                                    class="h-full w-2/3 rounded-full"
                                    :style="{ backgroundColor: form.theme_secondary_color }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="mt-5 w-full py-3 rounded-xl text-sm font-black text-white shadow-md hover:opacity-95 disabled:opacity-50 transition flex items-center justify-center gap-2"
                        :style="{ backgroundColor: form.theme_primary_color }"
                    >
                        <i class="fa-solid fa-check-circle"></i>
                        <span>{{ form.processing ? 'Applying Theme...' : 'Save & Apply Color Theme' }}</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</template>
