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
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/75 backdrop-blur-sm">
        <div class="bg-[#13111c] text-[#ecebf6] border border-white/10 rounded-3xl shadow-2xl max-w-lg w-full p-6 space-y-5">
            <div class="flex items-center justify-between pb-3 border-b border-white/10">
                <div>
                    <h3 class="text-base font-black">My Reservation</h3>
                    <p class="text-[11px] text-[#9893ad]">View your booking status and live folio without logging in.</p>
                </div>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/15 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <form @submit.prevent="lookup" class="space-y-3 text-xs">
                <input v-model="reservationNumber" type="text" required placeholder="Booking Reference (e.g. RES-261129-ABCD)" class="w-full px-4 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white font-mono" />
                <input v-model="contact" type="text" required placeholder="Email or Phone used during booking" class="w-full px-4 py-2.5 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <button type="submit" :disabled="loading" class="w-full py-2.5 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] text-white font-bold transition disabled:opacity-50">
                    {{ loading ? 'Searching...' : 'Find My Reservation' }}
                </button>
            </form>

            <div v-if="result" class="bg-[#1a1726] border border-white/10 rounded-2xl p-4 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <span class="font-mono font-black text-emerald-400">{{ result.reservation_number }}</span>
                    <span class="px-2.5 py-0.5 rounded-full bg-white/10 uppercase text-[10px] font-bold">{{ result.status }}</span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-[11px]">
                    <div><span class="opacity-50 block">Guest</span><strong>{{ result.guest_name }}</strong></div>
                    <div><span class="opacity-50 block">Room</span><strong>{{ result.room_type }} {{ result.room_number ? `(#${result.room_number})` : '' }}</strong></div>
                    <div><span class="opacity-50 block">Check-In</span><strong>{{ formatDate(result.arrival_date) }}</strong></div>
                    <div><span class="opacity-50 block">Check-Out</span><strong>{{ formatDate(result.departure_date) }}</strong></div>
                </div>
                <div v-if="result.folio" class="pt-2 border-t border-white/10 space-y-1">
                    <div class="flex justify-between"><span class="opacity-60">Total Charges:</span><span class="font-mono">{{ formatNaira(result.folio.total_charges) }}</span></div>
                    <div class="flex justify-between"><span class="opacity-60">Paid:</span><span class="font-mono text-emerald-400">{{ formatNaira(result.folio.total_payments) }}</span></div>
                    <div class="flex justify-between font-black text-sm"><span>Balance:</span><span class="font-mono text-[#ff4d5a]">{{ formatNaira(result.folio.balance) }}</span></div>
                </div>
                <a v-if="result.invoice_pdf_url" :href="result.invoice_pdf_url" class="block text-center py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold">
                    Download Official PDF Receipt
                </a>
            </div>
        </div>
    </div>
</template>

