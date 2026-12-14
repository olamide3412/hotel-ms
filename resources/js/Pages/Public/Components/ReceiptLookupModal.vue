<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { formatNaira } from '@/Utils/naira';
import { useToast } from 'vue-toastification';

const props = defineProps({ hotel: { type: Object, required: true } });
const emit = defineEmits(['close']);
const toast = useToast();

const email = ref('');
const loading = ref(false);
const receipts = ref(null);

const lookup = async () => {
    loading.value = true;
    try {
        const { data } = await axios.post(route('public.api.lookup.receipts', props.hotel.slug), { email: email.value });
        receipts.value = data.receipts || [];
    } catch (err) {
        toast.error(err.response?.data?.message || 'Unable to look up receipts.');
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-black/75 backdrop-blur-sm">
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-lg w-full p-6 space-y-5">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                <div>
                    <h3 class="text-base font-black text-slate-900 dark:text-white">Find My Receipt</h3>
                    <p class="text-[11px] text-slate-500 dark:text-[#9893ad]">Enter your booking email to download past PDF tax invoices &amp; receipts.</p>
                </div>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/15 text-slate-600 dark:text-white flex items-center justify-center cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="lookup" class="flex gap-2 text-xs">
                <input v-model="email" type="email" required placeholder="Enter your email address..." class="flex-1 px-4 py-2.5 rounded-xl bg-slate-50 dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400" />
                <button type="submit" :disabled="loading" class="px-5 py-2.5 rounded-xl bg-primary hover:bg-primary-dark text-white font-bold cursor-pointer">
                    {{ loading ? '...' : 'Search' }}
                </button>
            </form>

            <div v-if="receipts !== null" class="space-y-2 max-h-72 overflow-y-auto text-xs">
                <div v-for="r in receipts" :key="r.invoice_number" class="p-3.5 rounded-2xl bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 flex items-center justify-between gap-3">
                    <div>
                        <div class="font-mono font-bold text-slate-900 dark:text-white">{{ r.invoice_number }}</div>
                        <div class="text-[11px] text-slate-500 dark:opacity-60">{{ r.room_type }} &middot; {{ r.issued_at }}</div>
                        <div class="font-mono font-bold text-primary mt-0.5">{{ formatNaira(r.total) }}</div>
                    </div>
                    <a :href="r.pdf_url" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shrink-0">
                        PDF
                    </a>
                </div>
                <p v-if="receipts.length === 0" class="text-center text-slate-500 dark:opacity-50 py-6">No issued receipts found for this email.</p>
            </div>
        </div>
    </div>
</template>

