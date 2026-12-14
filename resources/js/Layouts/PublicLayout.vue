<script setup>
import { ref, onMounted, computed, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import FlashMessages from '@/Components/FlashMessages.vue';
import { usePublicCart } from '@/Composables/usePublicCart';
import { useThemeStore } from '@/Stores/themeStore';

const page = usePage();
const themeStore = useThemeStore();

watch(
    () => [
        page.props.theme_settings?.theme_primary_color,
        page.props.theme_settings?.theme_secondary_color,
        page.props.theme_settings?.theme_dark_mode_text_color,
    ],
    ([primary, secondary, darkText]) => {
        themeStore.applyBrandColors(primary, secondary, darkText);
    },
    { immediate: true }
);

const props = defineProps({
    hotel: { type: Object, required: true },
    branches: { type: Array, default: () => [] },
    isMenuPage: { type: Boolean, default: false },
});

const emit = defineEmits(['open-booking', 'open-reservation-lookup', 'open-receipt-lookup', 'open-cart']);

const { itemCount } = usePublicCart(props.hotel.slug);
const isDark = ref(true);
const showBranchMenu = ref(false);
const showMobileMenu = ref(false);
const deferredPrompt = ref(null);
const canInstallPwa = ref(false);

onMounted(() => {
    const saved = localStorage.getItem('hms_storefront_theme');
    isDark.value = saved ? saved === 'dark' : true;
    applyTheme();

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt.value = e;
        canInstallPwa.value = true;
    });
});

const installApp = async () => {
    if (!deferredPrompt.value) return;
    deferredPrompt.value.prompt();
    await deferredPrompt.value.userChoice;
    deferredPrompt.value = null;
    canInstallPwa.value = false;
};

const applyTheme = () => {
    document.documentElement.setAttribute('data-theme', isDark.value ? 'dark' : 'light');
    if (isDark.value) {
        document.documentElement.classList.add('dark');
    } else {
        document.documentElement.classList.remove('dark');
    }
};

const toggleTheme = () => {
    isDark.value = !isDark.value;
    localStorage.setItem('hms_storefront_theme', isDark.value ? 'dark' : 'light');
    applyTheme();
};

const switchBranch = (slug) => {
    showBranchMenu.value = false;
    const target = props.isMenuPage ? route('storefront.branch.menu', slug) : route('storefront.branch', slug);
    router.visit(target);
};

const whatsappNumber = computed(() => {
    const raw = props.hotel.social_links?.whatsapp || props.hotel.phone || '';
    return raw.replace(/[^0-9]/g, '');
});

const mapsUrl = computed(() => {
    if (props.hotel.social_links?.maps_url) return props.hotel.social_links.maps_url;
    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(props.hotel.name + ' ' + (props.hotel.address || ''))}`;
});

const canOrderMenu = computed(() => props.hotel.features?.online_menu_ordering !== false);
</script>

<template>
    <div :class="isDark ? 'bg-[#0b0a12] text-[#ecebf6]' : 'bg-slate-50 text-slate-900'" class="min-h-screen flex flex-col overflow-x-clip transition-colors duration-200 font-sans">
        <FlashMessages />

        <!-- Sticky Storefront Navbar -->
        <header
            :class="isDark ? 'bg-[#0b0a12]/90 border-white/10' : 'bg-white/90 border-slate-200'"
            class="sticky top-0 z-40 backdrop-blur-md border-b"
        >
            <div class="max-w-7xl mx-auto px-3.5 sm:px-6 h-16 flex items-center justify-between gap-2 sm:gap-3">
                <!-- Left: Logo + Name + Location Switcher Pill -->
                <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                    <Link :href="route('storefront.branch', hotel.slug)" class="flex items-center gap-2 shrink-0 min-w-0">
                        <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-primary text-white flex items-center justify-center font-black text-sm shadow-md overflow-hidden shrink-0">
                            <img v-if="hotel.logo_path" :src="`/storage/${hotel.logo_path}`" :alt="hotel.name" class="w-full h-full object-cover" />
                            <i v-else class="fa-solid fa-hotel"></i>
                        </div>
                        <span class="font-black tracking-tight text-xs sm:text-base uppercase truncate max-w-[115px] sm:max-w-[220px]">
                            {{ hotel.name }}
                        </span>
                    </Link>

                    <!-- Sleek Location Switcher Pill (Only when 2+ active branches exist) -->
                    <div v-if="branches.length > 1" class="relative shrink-0">
                        <button
                            type="button"
                            @click="showBranchMenu = !showBranchMenu"
                            :class="isDark ? 'bg-[#1a1726] hover:bg-[#231f33] border-white/10 text-[#ecebf6]' : 'bg-slate-100 hover:bg-slate-200 border-slate-200 text-slate-800'"
                            class="px-2.5 sm:px-3 py-1.5 rounded-full text-[11px] sm:text-xs font-bold border flex items-center gap-1.5 transition cursor-pointer"
                        >
                            <i class="fa-solid fa-location-dot text-primary text-[11px]"></i>
                            <span class="hidden md:inline max-w-[140px] truncate">{{ hotel.name }}</span>
                            <span class="md:hidden">Branches</span>
                            <i class="fa-solid fa-chevron-down text-[10px] opacity-70"></i>
                        </button>

                        <div
                            v-if="showBranchMenu"
                            :class="isDark ? 'bg-[#13111c] border-white/10 text-[#ecebf6]' : 'bg-white border-slate-200 text-slate-900'"
                            class="absolute right-0 sm:right-auto sm:left-0 mt-2 w-60 max-w-[calc(100vw-2rem)] rounded-2xl border shadow-2xl p-1.5 z-50"
                        >
                            <div class="px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider opacity-50">Select Hotel Branch</div>
                            <button
                                v-for="br in branches"
                                :key="br.id"
                                type="button"
                                @click="switchBranch(br.slug)"
                                :class="br.slug === hotel.slug ? 'bg-primary text-white' : (isDark ? 'hover:bg-white/5' : 'hover:bg-slate-100')"
                                class="w-full text-left px-3 py-2 rounded-xl text-xs font-bold transition flex items-center justify-between gap-2"
                            >
                                <div class="min-w-0">
                                    <div class="truncate">{{ br.name }}</div>
                                    <div class="text-[10px] opacity-75 truncate font-normal">{{ br.address || 'Nigeria' }}</div>
                                </div>
                                <i v-if="br.slug === hotel.slug" class="fa-solid fa-check text-[10px]"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right Desktop Links -->
                <nav class="hidden md:flex items-center gap-1.5 text-xs font-bold">
                    <Link
                        v-if="canOrderMenu"
                        :href="route('storefront.branch.menu', hotel.slug)"
                        :class="isMenuPage ? 'bg-primary text-white' : (isDark ? 'text-[#cbc8dc] hover:bg-white/5' : 'text-slate-700 hover:bg-slate-100')"
                        class="px-3.5 py-2 rounded-full transition"
                    >
                        View Menu
                    </Link>
                    <button
                        type="button"
                        @click="emit('open-booking')"
                        class="px-4 py-2 rounded-full bg-primary hover:bg-primary-dark text-white shadow-sm transition"
                    >
                        Book A Room
                    </button>
                    <button
                        type="button"
                        @click="emit('open-receipt-lookup')"
                        :class="isDark ? 'text-[#cbc8dc] hover:bg-white/5' : 'text-slate-700 hover:bg-slate-100'"
                        class="px-3 py-2 rounded-full transition"
                    >
                        Receipts
                    </button>
                    <button
                        type="button"
                        @click="emit('open-reservation-lookup')"
                        :class="isDark ? 'text-[#cbc8dc] hover:bg-white/5' : 'text-slate-700 hover:bg-slate-100'"
                        class="px-3 py-2 rounded-full transition"
                    >
                        Reservation
                    </button>
                    <button
                        v-if="canInstallPwa"
                        type="button"
                        @click="installApp"
                        :class="isDark ? 'bg-white/10 text-white hover:bg-white/20' : 'bg-slate-200 text-slate-900'"
                        class="px-3 py-1.5 rounded-full text-[11px] font-bold transition flex items-center gap-1"
                    >
                        <i class="fa-solid fa-download text-[10px]"></i> Install
                    </button>
                    <button
                        type="button"
                        @click="toggleTheme"
                        :class="isDark ? 'bg-[#1a1726] text-amber-300 border-white/10' : 'bg-slate-100 text-slate-700 border-slate-200'"
                        class="w-9 h-9 rounded-full border flex items-center justify-center transition ml-1"
                        title="Toggle Light / Dark Mode"
                    >
                        <i :class="isDark ? 'fa-solid fa-sun' : 'fa-solid fa-moon'"></i>
                    </button>
                </nav>

                <!-- Mobile Controls -->
                <div class="flex md:hidden items-center gap-2">
                    <button
                        type="button"
                        @click="toggleTheme"
                        :class="isDark ? 'bg-[#1a1726] text-amber-300 border-white/10' : 'bg-slate-100 text-slate-700 border-slate-200'"
                        class="w-9 h-9 rounded-full border flex items-center justify-center"
                    >
                        <i :class="isDark ? 'fa-solid fa-sun text-xs' : 'fa-solid fa-moon text-xs'"></i>
                    </button>
                    <button
                        type="button"
                        @click="showMobileMenu = !showMobileMenu"
                        :class="isDark ? 'bg-[#1a1726] border-white/10' : 'bg-slate-100 border-slate-200'"
                        class="w-9 h-9 rounded-full border flex items-center justify-center"
                    >
                        <i :class="showMobileMenu ? 'fa-solid fa-xmark' : 'fa-solid fa-bars'"></i>
                    </button>
                </div>
            </div>

            <!-- Mobile Drawer -->
            <div v-if="showMobileMenu" :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200'" class="md:hidden border-t px-4 py-3 space-y-2 text-xs font-bold">
                <Link v-if="canOrderMenu" :href="route('storefront.branch.menu', hotel.slug)" :class="isDark ? 'hover:bg-white/5' : 'hover:bg-slate-100'" class="block py-2 px-3 rounded-xl transition">View Menu &amp; Services</Link>
                <button type="button" @click="showMobileMenu = false; emit('open-booking')" class="w-full text-left py-2.5 px-3 rounded-xl bg-primary text-white">Book A Room</button>
                <button type="button" @click="showMobileMenu = false; emit('open-reservation-lookup')" :class="isDark ? 'hover:bg-white/5' : 'hover:bg-slate-100'" class="w-full text-left py-2 px-3 rounded-xl transition">My Reservation</button>
                <button type="button" @click="showMobileMenu = false; emit('open-receipt-lookup')" :class="isDark ? 'hover:bg-white/5' : 'hover:bg-slate-100'" class="w-full text-left py-2 px-3 rounded-xl transition">Find My Receipt</button>
            </div>
        </header>

        <!-- Main Page Content -->
        <main class="flex-1">
            <slot :isDark="isDark" />
        </main>

        <!-- Compact Storefront Visit Footer -->
        <footer :class="isDark ? 'bg-[#13111c] border-white/10' : 'bg-white border-slate-200'" class="border-t mt-12 sm:mt-16">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-8 pb-20 sm:py-10">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <div class="lg:col-span-5 space-y-3">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-xl bg-primary text-white flex items-center justify-center font-black text-lg overflow-hidden">
                                <img v-if="hotel.logo_path" :src="`/storage/${hotel.logo_path}`" :alt="hotel.name" class="w-full h-full object-cover" />
                                <i v-else class="fa-solid fa-hotel"></i>
                            </div>
                            <div>
                                <h3 class="font-black text-lg uppercase tracking-tight">{{ hotel.name }}</h3>
                                <p class="text-xs opacity-60 italic">{{ hotel.tagline }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 pt-2">
                            <a v-if="hotel.social_links?.instagram" :href="hotel.social_links.instagram" target="_blank" :class="isDark ? 'bg-[#1a1726] hover:bg-primary' : 'bg-slate-100 hover:bg-primary hover:text-white'" class="w-9 h-9 rounded-full flex items-center justify-center transition">
                                <i class="fa-brands fa-instagram"></i>
                            </a>
                            <a v-if="hotel.social_links?.tiktok" :href="hotel.social_links.tiktok" target="_blank" :class="isDark ? 'bg-[#1a1726] hover:bg-primary' : 'bg-slate-100 hover:bg-primary hover:text-white'" class="w-9 h-9 rounded-full flex items-center justify-center transition">
                                <i class="fa-brands fa-tiktok"></i>
                            </a>
                            <a v-if="whatsappNumber" :href="`https://wa.me/${whatsappNumber}`" target="_blank" :class="isDark ? 'bg-[#1a1726] hover:bg-emerald-600' : 'bg-slate-100 hover:bg-emerald-600 hover:text-white'" class="w-9 h-9 rounded-full flex items-center justify-center transition">
                                <i class="fa-brands fa-whatsapp"></i>
                            </a>
                        </div>
                    </div>

                    <!-- 2x2 Interactive Visit Contact Grid -->
                    <div class="lg:col-span-7">
                        <div class="text-[11px] font-extrabold uppercase tracking-widest opacity-50 mb-3">Visit &amp; Contact</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <a :href="mapsUrl" target="_blank" :class="isDark ? 'bg-[#1a1726] border-white/10 hover:border-primary' : 'bg-slate-50 border-slate-200 hover:border-primary'" class="p-4 rounded-2xl border flex items-center justify-between gap-3 transition">
                                <div class="min-w-0">
                                    <div class="text-[10px] uppercase font-bold opacity-50">Address</div>
                                    <div class="font-bold truncate mt-0.5">{{ hotel.address }}</div>
                                </div>
                                <span class="text-primary font-bold shrink-0">Directions &rsaquo;</span>
                            </a>
                            <a :href="`tel:${hotel.phone}`" :class="isDark ? 'bg-[#1a1726] border-white/10 hover:border-primary' : 'bg-slate-50 border-slate-200 hover:border-primary'" class="p-4 rounded-2xl border flex items-center justify-between gap-3 transition">
                                <div class="min-w-0">
                                    <div class="text-[10px] uppercase font-bold opacity-50">Phone</div>
                                    <div class="font-bold truncate mt-0.5">{{ hotel.phone }}</div>
                                </div>
                                <span class="text-primary font-bold shrink-0">Call &rsaquo;</span>
                            </a>
                            <a v-if="whatsappNumber" :href="`https://wa.me/${whatsappNumber}`" target="_blank" :class="isDark ? 'bg-[#1a1726] border-white/10 hover:border-emerald-500' : 'bg-slate-50 border-slate-200 hover:border-emerald-500'" class="p-4 rounded-2xl border flex items-center justify-between gap-3 transition">
                                <div class="min-w-0">
                                    <div class="text-[10px] uppercase font-bold opacity-50">WhatsApp Concierge</div>
                                    <div class="font-bold truncate mt-0.5">+{{ whatsappNumber }}</div>
                                </div>
                                <span :class="isDark ? 'text-emerald-400' : 'text-emerald-600'" class="font-bold shrink-0">Chat &rsaquo;</span>
                            </a>
                            <a :href="`mailto:${hotel.email}`" :class="isDark ? 'bg-[#1a1726] border-white/10 hover:border-primary' : 'bg-slate-50 border-slate-200 hover:border-primary'" class="p-4 rounded-2xl border flex items-center justify-between gap-3 transition">
                                <div class="min-w-0">
                                    <div class="text-[10px] uppercase font-bold opacity-50">Email</div>
                                    <div class="font-bold truncate mt-0.5">{{ hotel.email }}</div>
                                </div>
                                <span class="text-primary font-bold shrink-0">Email &rsaquo;</span>
                            </a>
                        </div>
                    </div>
                </div>

                <div :class="isDark ? 'border-white/10' : 'border-slate-200'" class="mt-8 pt-5 border-t flex flex-col sm:flex-row items-center justify-between gap-3 text-[11px] opacity-60">
                    <span>&copy; {{ new Date().getFullYear() }} {{ hotel.name }}. All rights reserved.</span>
                    <Link :href="route('login')" class="hover:underline font-semibold">Staff Portal Login &rarr;</Link>
                </div>
            </div>
        </footer>

        <!-- Floating Crimson Cart FAB -->
        <button
            v-if="canOrderMenu"
            type="button"
            @click="emit('open-cart')"
            class="fixed bottom-4 right-4 sm:bottom-6 sm:right-6 z-40 w-12 h-12 sm:w-14 sm:h-14 rounded-full bg-primary hover:bg-primary-dark text-white shadow-2xl flex items-center justify-center transition transform hover:scale-105 cursor-pointer"
            title="Open Order Cart"
        >
            <i class="fa-solid fa-bag-shopping text-lg"></i>
            <span
                v-if="itemCount > 0"
                class="absolute -top-1 -right-1 min-w-[22px] h-[22px] px-1 rounded-full bg-emerald-500 text-slate-950 text-[11px] font-black flex items-center justify-center shadow"
            >
                {{ itemCount }}
            </span>
        </button>
    </div>
</template>

