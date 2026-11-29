<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    suppliers: {
        type: Array,
        required: true,
    },
    stockItems: {
        type: Array,
        required: true,
    },
});

const toast = useToast();

const form = ref({
    supplier_id: props.suppliers[0]?.id || '',
    notes: '',
    mark_ordered: true,
    items: [
        {
            stock_item_id: props.stockItems[0]?.id || '',
            quantity: 1,
            unit_cost: Number(props.stockItems[0]?.cost_per_unit || 0),
        },
    ],
});

const onStockItemChange = (index) => {
    const selectedId = form.value.items[index].stock_item_id;
    const item = props.stockItems.find(i => i.id == selectedId);
    if (item) {
        form.value.items[index].unit_cost = Number(item.cost_per_unit || 0);
    }
};

const addLineItem = () => {
    form.value.items.push({
        stock_item_id: props.stockItems[0]?.id || '',
        quantity: 1,
        unit_cost: Number(props.stockItems[0]?.cost_per_unit || 0),
    });
};

const removeLineItem = (index) => {
    if (form.value.items.length > 1) {
        form.value.items.splice(index, 1);
    }
};

const calculateSubtotal = (item) => {
    return (Number(item.quantity) || 0) * (Number(item.unit_cost) || 0);
};

const totalOrder = computed(() => {
    return form.value.items.reduce((sum, item) => sum + calculateSubtotal(item), 0);
});

const submitOrder = () => {
    if (!form.value.supplier_id) {
        toast.error('Please select a supplier.');
        return;
    }

    if (form.value.items.length === 0) {
        toast.error('Please add at least one line item.');
        return;
    }

    router.post(route('inventory.po.store'), form.value);
};
</script>

<template>
    <Head title="Create Purchase Order" />

    <div class="max-w-4xl mx-auto space-y-6 pb-16">
        <!-- Header -->
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2">
                    <Link :href="route('inventory.po.index')" class="text-gray-400 hover:text-gray-600 dark:hover:text-white">
                        &larr;
                    </Link>
                    New Purchase Order
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                    Prepare a replenishment order for hospitality supplies and inventory items.
                </p>
            </div>

            <div class="text-right">
                <span class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Estimated Total</span>
                <div class="text-2xl font-black text-purple-600 dark:text-purple-400">
                    {{ formatNaira(totalOrder) }}
                </div>
            </div>
        </div>

        <form @submit.prevent="submitOrder" class="space-y-6">
            <!-- Supplier Card -->
            <div class="p-6 rounded-3xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                <h2 class="text-sm font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    Vendor & Order Information
                </h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Select Supplier *</label>
                        <select
                            v-model="form.supplier_id"
                            required
                            class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                        >
                            <option value="" disabled>Choose vendor...</option>
                            <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">
                                {{ sup.name }} ({{ sup.phone }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Notes / Instructions</label>
                        <input
                            v-model="form.notes"
                            type="text"
                            placeholder="e.g. Deliver before 10 AM, Gate 2 loading bay"
                            class="w-full px-3.5 py-2.5 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                        />
                    </div>
                </div>

                <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 dark:text-gray-300 cursor-pointer pt-1">
                    <input type="checkbox" v-model="form.mark_ordered" class="rounded text-purple-600 focus:ring-purple-500" />
                    Mark status as Ordered / Sent immediately (otherwise Save as Draft)
                </label>
            </div>

            <!-- Line Items Table -->
            <div class="p-6 rounded-3xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xs space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        Order Line Items ({{ form.items.length }})
                    </h2>

                    <button
                        @click="addLineItem"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold rounded-xl text-purple-600 dark:text-purple-400 bg-purple-50 dark:bg-purple-950/50 hover:bg-purple-100 transition"
                    >
                        + Add Line Item
                    </button>
                </div>

                <div class="space-y-3">
                    <div
                        v-for="(item, idx) in form.items"
                        :key="idx"
                        class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row items-start sm:items-center gap-3 justify-between"
                    >
                        <div class="flex-1 min-w-[200px] w-full">
                            <label class="block text-[11px] font-bold uppercase text-gray-400 mb-1">Stock Item *</label>
                            <select
                                v-model="item.stock_item_id"
                                @change="onStockItemChange(idx)"
                                required
                                class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                            >
                                <option v-for="stock in stockItems" :key="stock.id" :value="stock.id">
                                    {{ stock.name }} ({{ stock.unit }}) - Balance: {{ stock.current_quantity }}
                                </option>
                            </select>
                        </div>

                        <div class="w-full sm:w-28">
                            <label class="block text-[11px] font-bold uppercase text-gray-400 mb-1">Quantity *</label>
                            <input
                                v-model.number="item.quantity"
                                type="number"
                                step="any"
                                min="0.01"
                                required
                                class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                            />
                        </div>

                        <div class="w-full sm:w-36">
                            <label class="block text-[11px] font-bold uppercase text-gray-400 mb-1">Unit Cost (₦) *</label>
                            <input
                                v-model.number="item.unit_cost"
                                type="number"
                                step="any"
                                min="0"
                                required
                                class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                            />
                        </div>

                        <div class="w-full sm:w-36 text-right">
                            <span class="block text-[11px] font-bold uppercase text-gray-400 mb-1">Subtotal</span>
                            <span class="text-sm font-black text-gray-900 dark:text-white">
                                {{ formatNaira(calculateSubtotal(item)) }}
                            </span>
                        </div>

                        <button
                            v-if="form.items.length > 1"
                            @click="removeLineItem(idx)"
                            type="button"
                            class="text-gray-400 hover:text-rose-500 transition p-1"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Submit Section -->
            <div class="flex items-center justify-end gap-3">
                <Link
                    :href="route('inventory.po.index')"
                    class="px-5 py-2.5 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                >
                    Cancel
                </Link>

                <button
                    type="submit"
                    class="px-6 py-2.5 text-sm font-black rounded-xl text-white bg-purple-600 hover:bg-purple-700 transition shadow-md"
                >
                    Submit Purchase Order ({{ formatNaira(totalOrder) }})
                </button>
            </div>
        </form>
    </div>
</template>
