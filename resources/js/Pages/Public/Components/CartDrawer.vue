<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { usePublicCart } from '@/Composables/usePublicCart';
import { formatNaira } from '@/Utils/naira';
import { useToast } from 'vue-toastification';

const props = defineProps({ hotel: { type: Object, required: true } });
const emit = defineEmits(['close']);
const toast = useToast();

const { cartItems, subtotal, updateQty, removeItem, clearCart } = usePublicCart(props.hotel.slug);

const guestName = ref('');
const phone = ref('+234');
const roomNumber = ref('');
const notes = ref('');
const submitting = ref(false);
const orderConfirmation = ref(null);

const placeOrder = async () => {
    if (!cartItems.value.length) return;
    submitting.value = true;
    try {
        const { data } = await axios.post(route('public.api.orders.store', props.hotel.slug), {
            guest_name: guestName.value,
            phone: phone.value,
            room_number: roomNumber.value || null,
            notes: notes.value || null,
            items: cartItems.value.map(i => ({ menu_item_id: i.id, quantity: i.quantity, notes: i.notes || null })),
        });
        orderConfirmation.value = data;
        clearCart();
        toast.success(data.message || 'Order sent to kitchen!');
    } catch (err) {
        toast.error(err.response?.data?.message || err.response?.data?.error || 'Could not place order.');
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
    <div class="fixed inset-0 z-50 flex justify-end bg-black/70 backdrop-blur-xs">
        <div class="bg-[#13111c] text-[#ecebf6] border-l border-white/10 w-full max-w-md h-full flex flex-col shadow-2xl">
            <div class="p-5 border-b border-white/10 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-black">Your Order Cart</h3>
                    <p class="text-[11px] text-[#9893ad]">Room Service &amp; Dining Orders — {{ hotel.name }}</p>
                </div>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/15 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div v-if="orderConfirmation" class="p-8 text-center space-y-4 my-auto">
                <div class="w-14 h-14 mx-auto rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-2xl">
                    <i class="fa-solid fa-check"></i>
                </div>
                <h4 class="text-xl font-black">Order #{{ orderConfirmation.order_number }} Sent!</h4>
                <p class="text-xs text-[#cbc8dc]">{{ orderConfirmation.message }}</p>
                <p class="font-mono font-black text-lg text-[#ff4d5a]">{{ formatNaira(orderConfirmation.total) }}</p>
                <button type="button" @click="orderConfirmation = null; emit('close')" class="px-6 py-2.5 rounded-full bg-[#b3000f] text-white font-bold text-xs">
                    Close
                </button>
            </div>

            <template v-else>
                <div class="flex-1 overflow-y-auto p-5 space-y-3 text-xs">
                    <div v-for="item in cartItems" :key="item.id" class="p-3.5 rounded-2xl bg-[#1a1726] border border-white/10 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-bold text-white truncate">{{ item.name }}</div>
                            <div class="font-mono text-[#ff4d5a] text-[11px]">{{ formatNaira(item.price) }}</div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button" @click="updateQty(item.id, -1)" class="w-7 h-7 rounded-lg bg-white/10 font-bold">-</button>
                            <span class="font-mono font-bold w-5 text-center">{{ item.quantity }}</span>
                            <button type="button" @click="updateQty(item.id, 1)" class="w-7 h-7 rounded-lg bg-white/10 font-bold">+</button>
                            <button type="button" @click="removeItem(item.id)" class="text-rose-400 ml-1"><i class="fa-solid fa-trash text-[11px]"></i></button>
                        </div>
                    </div>

                    <div v-if="cartItems.length === 0" class="text-center py-16 opacity-50">
                        <i class="fa-solid fa-bag-shopping text-3xl mb-2"></i>
                        <p>Your cart is empty. Add dishes or drinks from the menu.</p>
                    </div>
                </div>

                <form v-if="cartItems.length > 0" @submit.prevent="placeOrder" class="p-5 border-t border-white/10 bg-[#0b0a12] space-y-3 text-xs">
                    <div class="grid grid-cols-2 gap-2">
                        <input v-model="guestName" type="text" required placeholder="Your Name *" class="px-3 py-2 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                        <input v-model="phone" type="text" required placeholder="Phone (+234...) *" class="px-3 py-2 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <input v-model="roomNumber" type="text" placeholder="Room # (for Room Service)" class="px-3 py-2 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                        <input v-model="notes" type="text" placeholder="Prep notes (e.g. No pepper)" class="px-3 py-2 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                    </div>
                    <div class="flex items-center justify-between text-sm font-black pt-1">
                        <span>Total to Pay</span>
                        <span class="font-mono text-[#ff4d5a]">{{ formatNaira(subtotal) }}</span>
                    </div>
                    <button type="submit" :disabled="submitting" class="w-full py-3 rounded-full bg-[#b3000f] hover:bg-[#d10e1e] text-white font-black uppercase tracking-wider transition disabled:opacity-50">
                        {{ submitting ? 'Sending Order...' : `Place Order · ${formatNaira(subtotal)}` }}
                    </button>
                </form>
            </template>
        </div>
    </div>
</template>

