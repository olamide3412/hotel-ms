import { ref, computed } from 'vue';

const cartItems = ref([]);
const activeSlug = ref('');

export function usePublicCart(hotelSlug) {
    if (hotelSlug && activeSlug.value !== hotelSlug) {
        activeSlug.value = hotelSlug;
        try {
            const saved = localStorage.getItem(`hms_public_cart_${hotelSlug}`);
            cartItems.value = saved ? JSON.parse(saved) : [];
        } catch {
            cartItems.value = [];
        }
    }

    const persist = () => {
        if (!activeSlug.value) return;
        try {
            localStorage.setItem(`hms_public_cart_${activeSlug.value}`, JSON.stringify(cartItems.value));
        } catch {
            // ignore storage errors
        }
    };

    const addItem = (item) => {
        if (item.is_available === false) return;
        const existing = cartItems.value.find(i => i.id === item.id);
        if (existing) {
            existing.quantity += 1;
        } else {
            cartItems.value.push({
                id: item.id,
                name: item.name,
                price: Number(item.price || 0),
                quantity: 1,
                notes: '',
            });
        }
        persist();
    };

    const updateQty = (id, delta) => {
        const idx = cartItems.value.findIndex(i => i.id === id);
        if (idx === -1) return;
        const next = cartItems.value[idx].quantity + delta;
        if (next <= 0) {
            cartItems.value.splice(idx, 1);
        } else {
            cartItems.value[idx].quantity = next;
        }
        persist();
    };

    const removeItem = (id) => {
        cartItems.value = cartItems.value.filter(i => i.id !== id);
        persist();
    };

    const clearCart = () => {
        cartItems.value = [];
        persist();
    };

    const itemCount = computed(() => cartItems.value.reduce((sum, i) => sum + i.quantity, 0));
    const subtotal = computed(() => cartItems.value.reduce((sum, i) => sum + (i.price * i.quantity), 0));

    return {
        cartItems,
        itemCount,
        subtotal,
        addItem,
        updateQty,
        removeItem,
        clearCart,
    };
}

