<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { formatNaira } from '@/Utils/naira';
import { formatDate } from '@/Utils/date';
import { useToast } from 'vue-toastification';

const props = defineProps({ hotel: { type: Object, required: true } });
const emit = defineEmits(['close']);
const toast = useToast();

const reservationNumber = ref('');
const contact = ref('');
const loading = ref(false);
const result = ref(null);

const lookup = async () => {
    loading.value = true;
    result.value = null;
    try {
        const { data } = await axios.post(route('public.api.lookup.reservation', props.hotel.slug), {
            reservation_number: reservationNumber.value,
            contact: contact.value,
        });
        result.value = data.reservation;
    } catch (err) {
        toast.error(err.response?.data?.message || 'Reservation not found.');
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
                    <h3 class="text-base font-black text-slate-900 dark:text-white">My Reservation</h3>
                    <p class="text-[11px] text-slate-500 dark:text-[#9893ad]">View your booking status and live folio without logging in.</p>
                </div>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/15 text-slate-600 dark:text-white flex items-center justify-center cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="lookup" class="space-y-3 text-xs">
                <input v-model="reservationNumber" type="text" required placeholder="Booking Reference (e.g. RES-261129-ABCD)" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400 font-mono" />
                <input v-model="contact" type="text" required placeholder="Email or Phone used during booking" class="w-full px-4 py-2.5 rounded-xl bg-slate-50 dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400" />
                <button type="submit" :disabled="loading" class="w-full py-2.5 rounded-full bg-primary hover:bg-primary-dark text-white font-bold transition disabled:opacity-50 cursor-pointer">
                    {{ loading ? 'Searching...' : 'Find My Reservation' }}
                </button>
            </form>

            <div v-if="result" class="bg-slate-50 dark:bg-[#1a1726] border border-slate-200 dark:border-white/10 rounded-2xl p-4 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <span class="font-mono font-black text-emerald-600 dark:text-emerald-400">{{ result.reservation_number }}</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-white uppercase text-[10px] font-bold">{{ result.status }}</span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-[11px]">
                    <div><span class="text-slate-500 dark:opacity-50 block">Guest</span><strong>{{ result.guest_name }}</strong></div>
                    <div><span class="text-slate-500 dark:opacity-50 block">Room</span><strong>{{ result.room_type }} {{ result.room_number ? `(#${result.room_number})` : '' }}</strong></div>
                    <div><span class="text-slate-500 dark:opacity-50 block">Check-In</span><strong>{{ formatDate(result.arrival_date) }}</strong></div>
                    <div><span class="text-slate-500 dark:opacity-50 block">Check-Out</span><strong>{{ formatDate(result.departure_date) }}</strong></div>
                </div>
                <div v-if="result.folio" class="pt-2 border-t border-slate-200 dark:border-white/10 space-y-1">
                    <div class="flex justify-between"><span class="text-slate-500 dark:opacity-60">Total Charges:</span><span class="font-mono">{{ formatNaira(result.folio.total_charges) }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500 dark:opacity-60">Paid:</span><span class="font-mono text-emerald-600 dark:text-emerald-400">{{ formatNaira(result.folio.total_payments) }}</span></div>
                    <div class="flex justify-between font-black text-sm"><span>Balance:</span><span class="font-mono text-primary">{{ formatNaira(result.folio.balance) }}</span></div>
                </div>
                <a v-if="result.invoice_pdf_url" :href="result.invoice_pdf_url" class="block text-center py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">
                    Download Official PDF Receipt
                </a>
            </div>
        </div>
    </div>
</template>

