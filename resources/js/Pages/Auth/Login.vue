<script setup>
import { useForm, usePage, Head } from '@inertiajs/vue3'
import { ref, onMounted } from 'vue'
import TextInput from '@/Components/Forms/TextInput.vue';
import { useToast } from 'vue-toastification';

const page = usePage();
const toast = useToast();
const flashMsg = page.props.flash?.message;

const form = useForm({
    login: 'admin@hotelms.com',
    password: 'password',
    remember: false,
    cf_turnstile_response: '',
});

const turnstileWidgetId = ref(null);
const isTurnstileLoaded = ref(false);
const turnstileError = ref('');
const turnstileSiteKey = page.props.turnstileSiteKey;

const loadTurnstile = () => {
    if (!turnstileSiteKey) return;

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
    if (window.turnstile && document.getElementById('cf-turnstile-widget') && turnstileSiteKey) {
        turnstileWidgetId.value = window.turnstile.render('#cf-turnstile-widget', {
            sitekey: turnstileSiteKey,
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
            }
        });
    }
};

const resetTurnstile = () => {
    if (window.turnstile && turnstileWidgetId.value) {
        window.turnstile.reset(turnstileWidgetId.value);
    }
};

onMounted(() => {
    loadTurnstile();
});

const handleLogin = () => {
    if (turnstileSiteKey && !form.cf_turnstile_response) {
        turnstileError.value = 'Please complete the CAPTCHA verification';
        return;
    }

    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
            resetTurnstile();
        },
        onError: (err) => {
            form.reset('password');
            toast.error(form.errors.login || 'Invalid login credentials. Please try again.');
            if (form.errors.cf_turnstile_response) {
                resetTurnstile();
                form.cf_turnstile_response = '';
            }
        },
        onSuccess: () => {
            toast.success('Welcome back!');
            if (flashMsg) {
                toast.info(flashMsg);
            }
        }
    });
};
</script>

<template>
    <Head>
        <title>Login - Hotel Management System</title>
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <div class="min-h-screen flex flex-col justify-center items-center py-12 px-4 sm:px-6 lg:px-8 bg-gradient-to-br from-slate-900 via-slate-800 to-indigo-950 text-white">
        <!-- Brand Header -->
        <div class="sm:mx-auto sm:w-full sm:max-w-md text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-amber-500/20 border border-amber-400/30 text-amber-400 shadow-xl mb-4">
                <i class="fa-solid fa-hotel text-2xl"></i>
            </div>
            <h1 class="text-3xl font-extrabold tracking-tight text-white">
                Hotel MS
            </h1>
            <p class="mt-2 text-sm text-slate-400">
                Nigerian Hotel Management & Property Operations
            </p>
        </div>

        <!-- Login Card -->
        <div class="sm:mx-auto sm:w-full sm:max-w-md">
            <div class="bg-white/10 backdrop-blur-xl border border-white/10 py-8 px-6 shadow-2xl rounded-2xl sm:px-10">
                <form @submit.prevent="handleLogin" class="space-y-6">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">
                            Email or Username
                        </label>
                        <input
                            v-model="form.login"
                            type="text"
                            required
                            autocomplete="username"
                            placeholder="admin@hotelms.com"
                            class="w-full px-4 py-3 bg-slate-900/60 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent text-sm transition"
                        />
                        <p v-if="form.errors.login" class="mt-1.5 text-xs text-rose-400 font-medium">
                            {{ form.errors.login }}
                        </p>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-semibold uppercase tracking-wider text-slate-300">
                                Password
                            </label>
                        </div>
                        <input
                            v-model="form.password"
                            type="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full px-4 py-3 bg-slate-900/60 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent text-sm transition"
                        />
                        <p v-if="form.errors.password" class="mt-1.5 text-xs text-rose-400 font-medium">
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <!-- Cloudflare Turnstile (only if configured) -->
                    <div v-if="turnstileSiteKey">
                        <div id="cf-turnstile-widget" class="flex justify-center my-3"></div>
                        <p v-if="turnstileError" class="text-xs text-rose-400 text-center mt-1">
                            {{ turnstileError }}
                        </p>
                    </div>

                    <!-- Remember me -->
                    <div class="flex items-center justify-between">
                        <label class="flex items-center space-x-2 text-xs text-slate-300 cursor-pointer">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="rounded bg-slate-800 border-slate-700 text-amber-500 focus:ring-amber-400 h-4 w-4"
                            />
                            <span>Remember this device</span>
                        </label>
                    </div>

                    <!-- Submit Button -->
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full flex justify-center items-center py-3.5 px-4 border border-transparent rounded-xl shadow-lg text-sm font-bold text-slate-950 bg-gradient-to-r from-amber-400 to-amber-500 hover:from-amber-300 hover:to-amber-400 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-amber-500 disabled:opacity-50 disabled:cursor-not-allowed transition transform active:scale-[0.98]"
                    >
                        <i v-if="form.processing" class="fa-solid fa-spinner fa-spin mr-2"></i>
                        <span v-else class="flex items-center">
                            Sign in to Property
                            <i class="fa-solid fa-arrow-right ml-2 text-xs"></i>
                        </span>
                    </button>
                </form>

                <!-- Demo Credentials Helper -->
                <div class="mt-6 pt-5 border-t border-white/10">
                    <div class="bg-slate-900/60 rounded-xl p-3 border border-slate-800/80 text-xs text-slate-300 space-y-1">
                        <div class="flex items-center justify-between text-slate-400 font-medium mb-1">
                            <span class="flex items-center">
                                <i class="fa-solid fa-key text-amber-400 mr-1.5 text-[10px]"></i>
                                Seeded Staff Credentials:
                            </span>
                            <span class="text-[10px] bg-amber-500/20 text-amber-300 px-1.5 py-0.5 rounded font-mono">Demo</span>
                        </div>
                        <div class="flex justify-between font-mono text-[11px]">
                            <span class="text-slate-400">Email:</span>
                            <span class="text-white font-semibold">admin@hotelms.com</span>
                        </div>
                        <div class="flex justify-between font-mono text-[11px]">
                            <span class="text-slate-400">Password:</span>
                            <span class="text-white font-semibold">password</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Note -->
            <p class="mt-6 text-center text-xs text-slate-500">
                &copy; {{ new Date().getFullYear() }} Hotel MS. Built for Nigerian Hospitality.
            </p>
        </div>
    </div>
</template>
