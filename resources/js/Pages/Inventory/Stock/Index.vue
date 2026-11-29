<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    stockItems: {
        type: Array,
        required: true,
    },
    categories: {
        type: Array,
        required: true,
    },
    recentAdjustments: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        required: true,
    },
    units: {
        type: Array,
        required: true,
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const toast = useToast();

const selectedCategory = ref(props.filters.category_id || '');
const showOnlyLowStock = ref(props.filters.low_stock ? true : false);
const searchQuery = ref(props.filters.search || '');

// Modals
const isItemModalOpen = ref(false);
const isCategoryModalOpen = ref(false);
const isAdjustModalOpen = ref(false);
const isEditModalOpen = ref(false);

const activeItemToAdjust = ref(null);
const activeItemToEdit = ref(null);

const itemForm = ref({
    stock_category_id: '',
    name: '',
    sku: '',
    unit: 'pcs',
    reorder_level: 10,
    current_quantity: 0,
    cost_per_unit: 0,
});

const categoryForm = ref({
    name: '',
    description: '',
});

const adjustForm = ref({
    type: 'wastage',
    quantity: '',
    reason: '',
});

const editForm = ref({
    stock_category_id: '',
    name: '',
    sku: '',
    unit: 'pcs',
    reorder_level: 0,
    cost_per_unit: 0,
});

const applyFilters = () => {
    router.get(route('inventory.stock.index'), {
        category_id: selectedCategory.value || undefined,
        low_stock: showOnlyLowStock.value ? 1 : undefined,
        search: searchQuery.value || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const openCreateItemModal = () => {
    itemForm.value = {
        stock_category_id: props.categories[0]?.id || '',
        name: '',
        sku: '',
        unit: 'pcs',
        reorder_level: 10,
        current_quantity: 0,
        cost_per_unit: 0,
    };
    isItemModalOpen.value = true;
};

const submitCreateItem = () => {
    router.post(route('inventory.stock.store'), itemForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isItemModalOpen.value = false;
        },
    });
};

const submitCreateCategory = () => {
    router.post(route('inventory.categories.store'), categoryForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isCategoryModalOpen.value = false;
            categoryForm.value = { name: '', description: '' };
        },
    });
};

const openAdjustModal = (item) => {
    activeItemToAdjust.value = item;
    adjustForm.value = {
        type: 'wastage',
        quantity: '',
        reason: '',
    };
    isAdjustModalOpen.value = true;
};

const submitAdjust = () => {
    if (!activeItemToAdjust.value) return;

    router.post(route('inventory.stock.adjust', activeItemToAdjust.value.id), adjustForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isAdjustModalOpen.value = false;
        },
    });
};

const openEditModal = (item) => {
    activeItemToEdit.value = item;
    editForm.value = {
        stock_category_id: item.stock_category_id,
        name: item.name,
        sku: item.sku || '',
        unit: item.unit,
        reorder_level: item.reorder_level,
        cost_per_unit: Number(item.cost_per_unit || 0),
    };
    isEditModalOpen.value = true;
};

const submitEdit = () => {
    if (!activeItemToEdit.value) return;

    router.put(route('inventory.stock.update', activeItemToEdit.value.id), editForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            isEditModalOpen.value = false;
        },
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return 'N/A';
    return new Date(dateStr).toLocaleString('en-NG', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head title="Inventory & Stock Management" />

    <div class="space-y-6 pb-12">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </span>
                    Inventory & Stock Catalog
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage food & beverage ingredients, guest amenities, housekeeping linens, and maintenance parts.
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                <button
                    @click="isCategoryModalOpen = true"
                    type="button"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-xs"
                >
                    + New Category
                </button>
                <button
                    @click="openCreateItemModal"
                    type="button"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Add Stock Item
                </button>
            </div>
        </div>

        <!-- Metrics Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Tracked Items</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.total_items }}</div>
            </div>

            <div
                class="p-4 rounded-2xl bg-white dark:bg-gray-800 border shadow-xs"
                :class="stats.low_stock_count > 0 ? 'border-rose-300 dark:border-rose-900/60 ring-1 ring-rose-500/20' : 'border-gray-100 dark:border-gray-700'"
            >
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Low Stock Warnings</span>
                    <span v-if="stats.low_stock_count > 0" class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse"></span>
                </div>
                <div
                    class="text-2xl font-black mt-1"
                    :class="stats.low_stock_count > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-white'"
                >
                    {{ stats.low_stock_count }}
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Active Categories</span>
                <div class="text-2xl font-black text-gray-900 dark:text-white mt-1">{{ stats.categories_count }}</div>
            </div>

            <div class="p-4 rounded-2xl bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 shadow-xs">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wider">Total Value (Est.)</span>
                <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400 mt-1">
                    {{ formatNaira(stats.total_stock_value) }}
                </div>
            </div>
        </div>

        <!-- Low Stock Alert Banner -->
        <div
            v-if="stats.low_stock_count > 0"
            class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900/60 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-rose-900 dark:text-rose-300"
        >
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <h4 class="text-sm font-bold">Stock Reorder Alert</h4>
                    <p class="text-xs text-rose-700 dark:text-rose-400">
                        {{ stats.low_stock_count }} item(s) are at or below their minimum reorder threshold. Create a Purchase Order to restock.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button
                    @click="showOnlyLowStock = !showOnlyLowStock; applyFilters()"
                    type="button"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-rose-600 hover:bg-rose-700 text-white transition shadow-xs"
                >
                    {{ showOnlyLowStock ? 'Show All Items' : 'Filter Low Stock Only' }}
                </button>
                <Link
                    :href="route('inventory.po.create')"
                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200 border border-gray-200 dark:border-gray-700 hover:bg-gray-50 transition"
                >
                    Create PO &rarr;
                </Link>
            </div>
        </div>

        <!-- Filter Controls -->
        <div class="p-3 bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative min-w-[220px]">
                    <input
                        v-model="searchQuery"
                        @keyup.enter="applyFilters"
                        type="text"
                        placeholder="Search by name or SKU..."
                        class="w-full pl-9 pr-3 py-1.5 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                    <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>

                <select
                    v-model="selectedCategory"
                    @change="applyFilters"
                    class="py-1.5 px-3 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                    <option value="">All Categories</option>
                    <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                        {{ cat.name }} ({{ cat.stock_items_count }})
                    </option>
                </select>

                <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                    <input
                        type="checkbox"
                        v-model="showOnlyLowStock"
                        @change="applyFilters"
                        class="rounded text-rose-600 focus:ring-rose-500"
                    />
                    Low Stock Only
                </label>
            </div>

            <button
                @click="applyFilters"
                type="button"
                class="px-3 py-1.5 text-xs font-semibold rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 hover:bg-gray-200 transition"
            >
                Refresh
            </button>
        </div>

        <!-- Stock Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-5 py-3.5">Item / SKU</th>
                            <th class="px-5 py-3.5">Category</th>
                            <th class="px-5 py-3.5">Unit</th>
                            <th class="px-5 py-3.5">On Hand</th>
                            <th class="px-5 py-3.5">Reorder Level</th>
                            <th class="px-5 py-3.5">Cost / Unit</th>
                            <th class="px-5 py-3.5">Total Value</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-if="stockItems.length === 0">
                            <td colspan="8" class="px-5 py-12 text-center text-xs text-gray-400">
                                No stock items found matching your criteria.
                            </td>
                        </tr>

                        <tr
                            v-for="item in stockItems"
                            :key="item.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition"
                            :class="item.current_quantity <= item.reorder_level ? 'bg-rose-50/20 dark:bg-rose-950/10' : ''"
                        >
                            <td class="px-5 py-4">
                                <div class="font-bold text-gray-900 dark:text-white flex items-center gap-2">
                                    {{ item.name }}
                                    <span
                                        v-if="item.current_quantity <= item.reorder_level"
                                        class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider rounded-full bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300 animate-pulse"
                                    >
                                        Low Stock
                                    </span>
                                </div>
                                <span v-if="item.sku" class="text-xs font-mono text-gray-400">
                                    {{ item.sku }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-600 dark:text-gray-400">
                                {{ item.category?.name || 'Uncategorized' }}
                            </td>

                            <td class="px-5 py-4 text-xs font-semibold text-gray-500 uppercase">
                                {{ item.unit }}
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="text-base font-black"
                                    :class="item.current_quantity <= item.reorder_level ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                                >
                                    {{ Number(item.current_quantity).toLocaleString() }}
                                </span>
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-500">
                                {{ Number(item.reorder_level).toLocaleString() }}
                            </td>

                            <td class="px-5 py-4 text-xs text-gray-700 dark:text-gray-300">
                                {{ formatNaira(item.cost_per_unit) }}
                            </td>

                            <td class="px-5 py-4 text-xs font-semibold text-gray-900 dark:text-white">
                                {{ formatNaira(Number(item.current_quantity || 0) * Number(item.cost_per_unit || 0)) }}
                            </td>

                            <td class="px-5 py-4 text-right space-x-1.5 whitespace-nowrap">
                                <button
                                    @click="openAdjustModal(item)"
                                    type="button"
                                    class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-amber-500 hover:bg-amber-600 text-white transition shadow-2xs"
                                >
                                    Adjust
                                </button>
                                <button
                                    @click="openEditModal(item)"
                                    type="button"
                                    class="px-2.5 py-1.5 text-xs font-medium rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200 transition"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Movements Audit Log -->
        <div v-if="recentAdjustments.length > 0" class="space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                Recent Stock Movements & Adjustments Audit
            </h3>

            <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 dark:bg-gray-900/50 text-gray-500 uppercase border-b border-gray-200 dark:border-gray-700">
                        <tr>
                            <th class="px-4 py-2.5">Date</th>
                            <th class="px-4 py-2.5">Item</th>
                            <th class="px-4 py-2.5">Type</th>
                            <th class="px-4 py-2.5">Qty</th>
                            <th class="px-4 py-2.5">Reason / Source</th>
                            <th class="px-4 py-2.5">Adjusted By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60 font-medium">
                        <tr v-for="adj in recentAdjustments" :key="adj.id">
                            <td class="px-4 py-2.5 text-gray-500">{{ formatDate(adj.created_at) }}</td>
                            <td class="px-4 py-2.5 font-bold text-gray-900 dark:text-white">{{ adj.stock_item?.name }}</td>
                            <td class="px-4 py-2.5 capitalize">
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full font-bold uppercase text-[10px]',
                                        adj.type === 'in' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' :
                                        adj.type === 'wastage' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' :
                                        'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300'
                                    ]"
                                >
                                    {{ adj.type.replace('_', ' ') }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 font-semibold">{{ Number(adj.quantity).toLocaleString() }}</td>
                            <td class="px-4 py-2.5 text-gray-600 dark:text-gray-300">{{ adj.reason }}</td>
                            <td class="px-4 py-2.5 text-gray-500">{{ adj.adjusted_by?.name || 'System' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal: Add Stock Item -->
    <div v-if="isItemModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Add New Stock Item</h3>

            <form @submit.prevent="submitCreateItem" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Item Name *</label>
                    <input
                        v-model="itemForm.name"
                        type="text"
                        required
                        placeholder="e.g. Parboiled Rice (50kg), Fresh Catfish, Bleach 5L"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Category *</label>
                        <select
                            v-model="itemForm.stock_category_id"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option value="" disabled>Select category</option>
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Unit of Measure *</label>
                        <select
                            v-model="itemForm.unit"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option v-for="u in units" :key="u.value" :value="u.value">{{ u.label }}</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">SKU / Code</label>
                        <input
                            v-model="itemForm.sku"
                            type="text"
                            placeholder="e.g. FOOD-RICE-01"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Reorder Level *</label>
                        <input
                            v-model.number="itemForm.reorder_level"
                            type="number"
                            step="any"
                            min="0"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Initial Quantity</label>
                        <input
                            v-model.number="itemForm.current_quantity"
                            type="number"
                            step="any"
                            min="0"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Cost / Unit (₦)</label>
                        <input
                            v-model.number="itemForm.cost_per_unit"
                            type="number"
                            min="0"
                            step="any"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isItemModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs"
                    >
                        Save Item
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add Category -->
    <div v-if="isCategoryModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-sm shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">New Stock Category</h3>

            <form @submit.prevent="submitCreateCategory" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Category Name *</label>
                    <input
                        v-model="categoryForm.name"
                        type="text"
                        required
                        placeholder="e.g. Food & Dry Provisions, Beverages"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Description (Optional)</label>
                    <textarea
                        v-model="categoryForm.description"
                        rows="2"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isCategoryModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs"
                    >
                        Save Category
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Adjust Stock -->
    <div v-if="isAdjustModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                    Adjust Stock: {{ activeItemToAdjust?.name }}
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Current balance: <strong>{{ activeItemToAdjust?.current_quantity }} {{ activeItemToAdjust?.unit }}</strong>
                </p>
            </div>

            <form @submit.prevent="submitAdjust" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Adjustment Type *</label>
                    <select
                        v-model="adjustForm.type"
                        required
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    >
                        <option value="in">Stock In / Manual Intake (+)</option>
                        <option value="out">Stock Out / Department Issue (-)</option>
                        <option value="wastage">Wastage / Spoilage / Expired (-)</option>
                        <option value="count_correction">Physical Count Correction (Set New Total)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">
                        {{ adjustForm.type === 'count_correction' ? 'New Actual Count *' : 'Quantity to Adjust *' }}
                    </label>
                    <div class="relative">
                        <input
                            v-model.number="adjustForm.quantity"
                            type="number"
                            step="any"
                            min="0.01"
                            required
                            placeholder="e.g. 5"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                        <span class="absolute right-3 top-2 text-xs font-bold text-gray-400 uppercase">
                            {{ activeItemToAdjust?.unit }}
                        </span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Reason / Notes *</label>
                    <input
                        v-model="adjustForm.reason"
                        type="text"
                        required
                        placeholder="e.g. Spoiled due to freezer outage, broken bottle, inventory audit"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isAdjustModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs"
                    >
                        Apply Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Item -->
    <div v-if="isEditModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Edit Stock Item</h3>

            <form @submit.prevent="submitEdit" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Item Name *</label>
                    <input
                        v-model="editForm.name"
                        type="text"
                        required
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Category *</label>
                        <select
                            v-model="editForm.stock_category_id"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Unit of Measure *</label>
                        <select
                            v-model="editForm.unit"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        >
                            <option v-for="u in units" :key="u.value" :value="u.value">{{ u.label }}</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">SKU</label>
                        <input
                            v-model="editForm.sku"
                            type="text"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Reorder Level</label>
                        <input
                            v-model.number="editForm.reorder_level"
                            type="number"
                            step="any"
                            min="0"
                            required
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Cost / Unit (₦)</label>
                    <input
                        v-model.number="editForm.cost_per_unit"
                        type="number"
                        min="0"
                        step="any"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isEditModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition shadow-xs"
                    >
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
