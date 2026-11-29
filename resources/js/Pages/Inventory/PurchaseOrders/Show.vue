<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    purchaseOrder: {
        type: Object,
        required: true,
    },
});

const toast = useToast();

const receiveOrder = () => {
    if (!confirm(`Confirm receipt of PO #${props.purchaseOrder.po_number}? This will immediately update inventory levels.`)) {
        return;
    }

    router.post(route('inventory.po.receive', props.purchaseOrder.id));
};

const printPO = () => {
    window.print();
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleString('en-NG', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head :title="`PO #${purchaseOrder.po_number}`" />

    <div class="max-w-4xl mx-auto space-y-6 pb-16">
        <!-- Actions Strip (Hidden when printing) -->
        <div class="flex items-center justify-between print:hidden">
            <Link :href="route('inventory.po.index')" class="text-sm font-semibold text-purple-600 dark:text-purple-400 hover:underline flex items-center gap-1.5">
                &larr; Back to Purchase Orders
            </Link>

            <div class="flex items-center gap-2.5">
                <button
                    v-if="purchaseOrder.status !== 'received' && purchaseOrder.status !== 'cancelled'"
                    @click="receiveOrder"
                    type="button"
                    class="px-4 py-2 text-sm font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-xs"
                >
                    Receive & Restock Inventory
                </button>

                <button
                    @click="printPO"
                    type="button"
                    class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition shadow-xs flex items-center gap-1.5"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    Print Order Form
                </button>
            </div>
        </div>

        <!-- Official Purchase Order Document (A4 Styling) -->
        <div class="p-8 sm:p-12 rounded-3xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-lg space-y-8 print:shadow-none print:border-none print:p-0">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-white">
                        {{ purchaseOrder.hotel?.name || 'Eko Grand Hotel & Suites' }}
                    </h1>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 max-w-sm">
                        {{ purchaseOrder.hotel?.address }}
                    </p>
                    <p class="text-xs text-gray-500 mt-0.5">
                        TIN: {{ purchaseOrder.hotel?.tax_id || 'TIN-10492837-0001' }} &bull; {{ purchaseOrder.hotel?.phone }}
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <span class="text-xs font-bold uppercase tracking-wider text-purple-600 dark:text-purple-400">Official Purchase Order</span>
                    <div class="text-xl font-mono font-black text-gray-900 dark:text-white mt-0.5">
                        {{ purchaseOrder.po_number }}
                    </div>
                    <div class="mt-2 inline-block px-3 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200">
                        Status: {{ purchaseOrder.status }}
                    </div>
                </div>
            </div>

            <!-- Vendor / Order Details Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-sm">
                <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/60 space-y-1">
                    <span class="text-xs font-bold uppercase tracking-wider text-gray-400">Vendor / Supplier</span>
                    <h3 class="font-black text-gray-900 dark:text-white text-base">{{ purchaseOrder.supplier?.name }}</h3>
                    <p v-if="purchaseOrder.supplier?.contact_person" class="text-xs text-gray-600 dark:text-gray-400">
                        Attn: {{ purchaseOrder.supplier.contact_person }}
                    </p>
                    <p class="text-xs text-gray-600 dark:text-gray-400">{{ purchaseOrder.supplier?.phone }}</p>
                    <p v-if="purchaseOrder.supplier?.email" class="text-xs text-gray-600 dark:text-gray-400">{{ purchaseOrder.supplier.email }}</p>
                    <p v-if="purchaseOrder.supplier?.address" class="text-xs text-gray-500">{{ purchaseOrder.supplier.address }}</p>
                </div>

                <div class="p-4 rounded-2xl bg-gray-50 dark:bg-gray-900/50 border border-gray-100 dark:border-gray-700/60 space-y-1">
                    <span class="text-xs font-bold uppercase tracking-wider text-gray-400">Order Dates & Audit</span>
                    <div class="text-xs text-gray-600 dark:text-gray-400 flex justify-between py-0.5">
                        <span>Date Ordered:</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ formatDate(purchaseOrder.ordered_at || purchaseOrder.created_at) }}</span>
                    </div>
                    <div class="text-xs text-gray-600 dark:text-gray-400 flex justify-between py-0.5">
                        <span>Ordered By:</span>
                        <span class="font-bold text-gray-900 dark:text-white">{{ purchaseOrder.ordered_by?.name || 'Authorized Staff' }}</span>
                    </div>
                    <div v-if="purchaseOrder.received_at" class="text-xs text-emerald-600 dark:text-emerald-400 flex justify-between py-0.5">
                        <span>Received At:</span>
                        <span class="font-bold">{{ formatDate(purchaseOrder.received_at) }}</span>
                    </div>
                    <div v-if="purchaseOrder.received_by" class="text-xs text-emerald-600 dark:text-emerald-400 flex justify-between py-0.5">
                        <span>Received By:</span>
                        <span class="font-bold">{{ purchaseOrder.received_by?.name }}</span>
                    </div>
                </div>
            </div>

            <!-- Items Table -->
            <div class="space-y-2">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="py-3 px-4">#</th>
                            <th class="py-3 px-4">Description</th>
                            <th class="py-3 px-4">Category</th>
                            <th class="py-3 px-4 text-center">Qty / Unit</th>
                            <th class="py-3 px-4 text-right">Unit Price</th>
                            <th class="py-3 px-4 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-for="(item, idx) in purchaseOrder.items" :key="item.id">
                            <td class="py-3 px-4 text-xs text-gray-400">{{ idx + 1 }}</td>
                            <td class="py-3 px-4 font-bold text-gray-900 dark:text-white">
                                {{ item.stock_item?.name }}
                            </td>
                            <td class="py-3 px-4 text-xs text-gray-500">
                                {{ item.stock_item?.category?.name || '—' }}
                            </td>
                            <td class="py-3 px-4 text-center text-xs font-semibold">
                                {{ Number(item.quantity).toLocaleString() }} {{ item.stock_item?.unit }}
                            </td>
                            <td class="py-3 px-4 text-right text-xs text-gray-600 dark:text-gray-300">
                                {{ formatNaira(item.unit_cost) }}
                            </td>
                            <td class="py-3 px-4 text-right font-black text-gray-900 dark:text-white">
                                {{ formatNaira(item.subtotal) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Totals & Sign-off Footer -->
            <div class="pt-4 border-t border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row justify-between items-start sm:items-end gap-6">
                <div class="max-w-md space-y-1">
                    <p v-if="purchaseOrder.notes" class="text-xs text-gray-500">
                        <strong>Special Instructions:</strong> {{ purchaseOrder.notes }}
                    </p>
                    <p class="text-[11px] text-gray-400 italic">
                        This is an official procurement order authorized by {{ purchaseOrder.hotel?.name }}. Goods must be inspected upon delivery.
                    </p>
                </div>

                <div class="w-full sm:w-64 space-y-2 text-sm text-right">
                    <div class="flex justify-between font-black text-lg text-purple-700 dark:text-purple-400 border-t border-b border-gray-200 dark:border-gray-700 py-2">
                        <span>Total Payable:</span>
                        <span>{{ formatNaira(purchaseOrder.total) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
