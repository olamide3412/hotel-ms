<script setup>
import { useForm, usePage, Head } from '@inertiajs/vue3';
import { ref, computed, onMounted } from 'vue';
import Logo from '../../../images/logo.png';
import TextInput from '@/Components/Forms/TextInput.vue';
import { useThemeStore } from '@/Stores/themeStore';

const page = usePage();
const themeStore = useThemeStore();

const isDarkMode = computed(() => {
    if (themeStore.theme === 'dark') return true;
    if (themeStore.theme === 'light') return false;
    return typeof window !== 'undefined' && window.matchMedia?.('(prefers-color-scheme: dark)').matches;
});

const toggleThemeMode = () => {
    themeStore.setTheme(isDarkMode.value ? 'light' : 'dark');
};
const turnstileSiteKey = computed(() => page.props.turnstileSiteKey || '');
const isTurnstileEnabled = computed(() => Boolean(turnstileSiteKey.value));
const brandName = computed(() => page.props.brand?.name || 'Staff Portal');
const brandLogo = computed(() => (page.props.brand?.logo_path ? `/storage/${page.props.brand.logo_path}` : Logo));

const form = useForm({
    login: '',
    password: '',
    remember: false,
    cf_turnstile_response: '',
});

const turnstileWidgetId = ref(null);
const isTurnstileLoaded = ref(false);
const turnstileError = ref('');

const loadTurnstile = () => {
    if (!isTurnstileEnabled.value) return;

    if (window.turnstile) {
        renderTurnstile();
        return;
    }

    const script = document.createElement('script');
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.defer = true;

    script.onload = () => {
        isTurnstileLoaded.value = true;
        renderTurnstile();
    };

    script.onerror = () => {
        turnstileError.value = 'Failed to load CAPTCHA. Please refresh the page.';
    };

    document.head.appendChild(script);
};

const renderTurnstile = () => {
    if (window.turnstile && document.getElementById('cf-turnstile-widget') && turnstileSiteKey.value) {
        turnstileWidgetId.value = window.turnstile.render('#cf-turnstile-widget', {
            sitekey: turnstileSiteKey.value,
            callback: (token) => {
                form.cf_turnstile_response = token;
                turnstileError.value = '';
            },
            'expired-callback': () => {
                form.cf_turnstile_response = '';
                turnstileError.value = 'CAPTCHA expired. Please verify again.';
                resetTurnstile();
            },
            'error-callback': () => {
                form.cf_turnstile_response = '';
                turnstileError.value = 'CAPTCHA error. Please try again.';
                resetTurnstile();
            },
        });
    }
};

const resetTurnstile = () => {
    if (window.turnstile && turnstileWidgetId.value !== null) {
        window.turnstile.reset(turnstileWidgetId.value);
    }
};

onMounted(() => {
    if (isTurnstileEnabled.value) {
        loadTurnstile();
    }
});

const handleLogin = () => {
    if (isTurnstileEnabled.value && !form.cf_turnstile_response) {
        turnstileError.value = 'Please complete the CAPTCHA verification';
        return;
    }

    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
            if (isTurnstileEnabled.value) {
                resetTurnstile();
                form.cf_turnstile_response = '';
            }
        },
        onError: () => {
            form.reset('password');
            if (form.errors.cf_turnstile_response) {
                resetTurnstile();
                form.cf_turnstile_response = '';
            }
        },
    });
};
</script>

<template>
    <Head>
        <title>Login - {{ brandName }}</title>
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="relative min-h-screen flex flex-col items-center justify-center px-4 py-10 bg-gray-100 dark:bg-slate-950 transition-colors">
        <!-- Top Light / Dark Mode Toggle -->
        <div class="fixed top-4 right-4 z-20">
            <button
                type="button"
                @click="toggleThemeMode"
                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-white dark:bg-slate-900 border border-gray-200 dark:border-slate-700 shadow-sm text-xs font-semibold text-gray-700 dark:text-gray-200 hover:border-primary transition cursor-pointer"
                :title="isDarkMode ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
            >
                <i :class="isDarkMode ? 'fa-solid fa-sun text-amber-400' : 'fa-solid fa-moon text-indigo-500'"></i>
                <span>{{ isDarkMode ? 'Light Mode' : 'Dark Mode' }}</span>
            </button>
        </div>

        <!-- Login Card -->
        <div
            class="w-full max-w-md bg-white dark:bg-slate-900 rounded-xl shadow-lg border border-gray-200 dark:border-slate-800 p-6 sm:p-8 space-y-6"
            data-aos="zoom-out"
            data-aos-duration="500"
        >
            <!-- Logo & Heading -->
            <div class="text-center">
                <img
                    :src="brandLogo"
                    :alt="brandName"
                    class="h-12 mx-auto mb-4 object-contain"
                />
                <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Login to Your Account</h2>
                <p class="text-sm text-gray-500 dark:text-gray-300 mt-1.5">Welcome back! Please login to continue.</p>
            </div>

            <!-- Form -->
            <form @submit.prevent="handleLogin" class="space-y-5">
                <TextInput
                    name="login"
                    label="Email or Phone Number"
                    v-model="form.login"
                    type="text"
                    placeholder="user@example.com"
                    :message="form.errors.login"
                    autofocus
                    autocomplete="username"
                    :required="true"
                />

                <TextInput
                    name="password"
                    label="Password"
                    type="password"
                    v-model="form.password"
                    placeholder="••••••••"
                    :message="form.errors.password"
                    :required="true"
                    autocomplete="current-password"
                />

                <!-- Cloudflare Turnstile Widget -->
                <template v-if="isTurnstileEnabled">
                    <div class="flex justify-start">
                        <div id="cf-turnstile-widget" class="cf-turnstile"></div>
                    </div>
                    <div v-if="turnstileError" class="text-red-600 dark:text-rose-400 text-xs font-medium">
                        {{ turnstileError }}
                    </div>
                    <div v-if="form.errors.cf_turnstile_response" class="text-red-600 dark:text-rose-400 text-xs font-medium">
                        {{ form.errors.cf_turnstile_response }}
                    </div>
                </template>

                <!-- Remember Me -->
                <div class="flex items-center justify-between">
                    <label for="admin_remember" class="flex items-center cursor-pointer select-none">
                        <input
                            id="admin_remember"
                            type="checkbox"
                            class="h-4 w-4 text-primary focus:ring-primary border-gray-300 rounded cursor-pointer"
                            v-model="form.remember"
                        />
                        <span class="ml-2 text-sm text-gray-600 dark:text-gray-300">Remember me</span>
                    </label>
                </div>

                <!-- Submit Button -->
                <button
                    type="submit"
                    class="btn-primary font-semibold w-full py-2.5 rounded-lg transition-transform transform hover:scale-[1.01] disabled:opacity-50 cursor-pointer"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Signing in...' : 'Sign in' }}
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-xs text-gray-400 dark:text-slate-500">
            &copy; {{ new Date().getFullYear() }} {{ brandName }}
        </p>
    </div>
</template>
