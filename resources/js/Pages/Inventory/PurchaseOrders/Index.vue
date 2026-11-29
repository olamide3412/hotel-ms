<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    purchaseOrders: {
        type: Object,
        required: true,
    },
    suppliers: {
        type: Array,
        required: true,
    },
    stats: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const toast = useToast();

const selectedStatus = ref(props.filters.status || '');
const selectedSupplier = ref(props.filters.supplier_id || '');

const applyFilters = () => {
    router.get(route('inventory.po.index'), {
        status: selectedStatus.value || undefined,
        supplier_id: selectedSupplier.value || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const receiveOrder = (po) => {
    if (!confirm(`Confirm receipt of Purchase Order #${po.po_number}? This will immediately update stock quantities for all ${po.items?.length || 0} line items.`)) {
        return;
    }

    router.post(route('inventory.po.receive', po.id), {}, {
        preserveScroll: true,
    });
};

const getStatusBadge = (status) => {
    switch (status) {
        case 'ordered':
            return { label: 'Ordered / Sent', class: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border-amber-300' };
        case 'received':
            return { label: 'Received & Restocked', class: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border-emerald-300' };
        case 'cancelled':
            return { label: 'Cancelled', class: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 border-rose-300' };
        default:
            return { label: 'Draft', class: 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-300 border-gray-300' };
    }
};

const formatDate = (dateStr) => {
    if (!dateStr) return '—';
    return new Date(dateStr).toLocaleDateString('en-NG', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};
</script>

<template>
    <Head title="Purchase Orders" />

    <div class="space-y-6 pb-12">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </span>
                    Purchase Orders & Procurement
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Generate vendor supply orders, track shipments, and automatically restock on delivery.
                </p>
            </div>

            <Link
                :href="route('inventory.po.create')"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-purple-600 hover:bg-purple-700 transition shadow-xs"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                New Purchase Order
            </Link>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Purchase Orders</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-amber-200 dark:border-amber-900/60 shadow-xs">
                <span class="text-xs font-semibold text-amber-600 dark:text-amber-400 uppercase tracking-wider">Ordered / In-Transit</span>
                <div class="text-2xl font-black text-amber-600 dark:text-amber-400 mt-1">{{ stats.ordered }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-emerald-200 dark:border-emerald-900/60 shadow-xs">
                <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider">Received & Restocked</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">{{ stats.received }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Draft POs</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.draft }}</div>
            </div>
        </div>

        <!-- Filter Controls -->
        <div class="p-3 bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <select
                    v-model="selectedStatus"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                >
                    <option value="">All Statuses</option>
                    <option value="draft">Draft</option>
                    <option value="ordered">Ordered</option>
                    <option value="received">Received</option>
                    <option value="cancelled">Cancelled</option>
                </select>

                <select
                    v-model="selectedSupplier"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-purple-500"
                >
                    <option value="">All Suppliers</option>
                    <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">{{ sup.name }}</option>
                </select>
            </div>

            <button
                @click="applyFilters"
                type="button"
                class="px-3 py-1.5 text-xs font-semibold rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 transition"
            >
                Filter
            </button>
        </div>

        <!-- Table of Purchase Orders -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-5 py-3.5">PO Number</th>
                            <th class="px-5 py-3.5">Supplier</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5">Ordered Date</th>
                            <th class="px-5 py-3.5">Ordered By</th>
                            <th class="px-5 py-3.5">Total (₦)</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-if="purchaseOrders.data.length === 0">
                            <td colspan="7" class="px-5 py-12 text-center text-xs text-gray-400">
                                No purchase orders found.
                            </td>
                        </tr>

                        <tr v-for="po in purchaseOrders.data" :key="po.id" class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition">
                            <td class="px-5 py-4">
                                <Link :href="route('inventory.po.show', po.id)" class="font-bold text-purple-600 dark:text-purple-400 hover:underline">
                                    {{ po.po_number }}
                                </Link>
                                <div class="text-xs text-gray-400">
                                    {{ po.items?.length || 0 }} line items
                                </div>
                            </td>

                            <td class="px-5 py-4 font-semibold text-gray-900 dark:text-white">
                                {{ po.supplier?.name }}
                            </td>

                            <td class="px-5 py-4">
                                <span :class="['px-2.5 py-1 rounded-full text-xs font-bold border', getStatusBadge(po.status).class]">
                                    {{ getStatusBadge(po.status).label }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-500">
                                {{ formatDate(po.ordered_at || po.created_at) }}
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-600 dark:text-gray-300">
                                {{ po.ordered_by?.name || 'Staff' }}
                            </td>

                            <td class="px-5 py-4 text-sm font-black text-gray-900 dark:text-white">
                                {{ formatNaira(po.total) }}
                            </td>

                            <td class="px-5 py-4 text-right space-x-2 whitespace-nowrap">
                                <button
                                    v-if="po.status !== 'received' && po.status !== 'cancelled'"
                                    @click="receiveOrder(po)"
                                    type="button"
                                    class="px-3 py-1.5 text-xs font-bold rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white shadow-2xs transition"
                                >
                                    Receive & Restock
                                </button>
                                <Link
                                    :href="route('inventory.po.show', po.id)"
                                    class="px-2.5 py-1.5 text-xs font-medium rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200 transition"
                                >
                                    View PO
                                </Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
