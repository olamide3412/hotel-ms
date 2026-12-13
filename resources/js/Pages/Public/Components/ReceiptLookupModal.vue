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
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
        <div class="bg-[#13111c] text-[#ecebf6] border border-white/10 rounded-3xl shadow-2xl max-w-lg w-full p-6 space-y-5">
            <div class="flex items-center justify-between pb-3 border-b border-white/10">
                <div>
                    <h3 class="text-base font-black">Find My Receipt</h3>
                    <p class="text-[11px] text-[#9893ad]">Enter your booking email to download past PDF tax invoices &amp; receipts.</p>
                </div>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/15 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="lookup" class="flex gap-2 text-xs">
                <input v-model="email" type="email" required placeholder="Enter your email address..." class="flex-1 px-4 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <button type="submit" :disabled="loading" class="px-5 py-2.5 rounded-xl bg-[#b3000f] hover:bg-[#d10e1e] text-white font-bold">
                    {{ loading ? '...' : 'Search' }}
                </button>
            </form>

            <div v-if="receipts !== null" class="space-y-2 max-h-72 overflow-y-auto text-xs">
                <div v-for="r in receipts" :key="r.invoice_number" class="p-3.5 rounded-2xl bg-[#1a1726] border border-white/10 flex items-center justify-between gap-3">
                    <div>
                        <div class="font-mono font-bold text-white">{{ r.invoice_number }}</div>
                        <div class="text-[11px] opacity-60">{{ r.room_type }} · {{ r.issued_at }}</div>
                        <div class="font-mono font-bold text-[#ff4d5a] mt-0.5">{{ formatNaira(r.total) }}</div>
                    </div>
                    <a :href="r.pdf_url" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold shrink-0">
                        PDF
                    </a>
                </div>
                <p v-if="receipts.length === 0" class="text-center opacity-50 py-6">No issued receipts found for this email.</p>
            </div>
        </div>
    </div>
</template>

