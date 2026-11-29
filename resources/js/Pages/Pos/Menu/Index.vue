<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    outlets: { type: Array, required: true },
    outletTypes: { type: Array, required: true },
    kitchenStations: { type: Array, default: () => [] },
});

const selectedOutletId = ref(props.outlets?.[0]?.id || null);
const selectedOutlet = computed(() => props.outlets.find(o => o.id === selectedOutletId.value) || props.outlets?.[0] || null);

// Modals
const showOutletModal = ref(false);
const editingOutlet = ref(null);
const showTableModal = ref(false);
const showCategoryModal = ref(false);
const editingCategory = ref(null);
const showItemModal = ref(false);
const editingItem = ref(null);
const selectedCategoryForItem = ref(null);

// Forms
const outletForm = useForm({ name: '', type: 'restaurant', is_active: true });
const tableForm = useForm({ label: '', capacity: 4 });
const categoryForm = useForm({ name: '', sort_order: 0 });
const itemForm = useForm({
    name: '',
    description: '',
    price: '',
    is_taxable: true,
    is_service_chargeable: true,
    is_available: true,
    station_ids: [],
});

// Outlet CRUD
const openCreateOutlet = () => {
    editingOutlet.value = null;
    outletForm.reset();
    outletForm.type = 'restaurant';
    outletForm.is_active = true;
    showOutletModal.value = true;
};

const openEditOutlet = (outlet) => {
    editingOutlet.value = outlet;
    outletForm.name = outlet.name;
    outletForm.type = outlet.type;
    outletForm.is_active = Boolean(outlet.is_active);
    showOutletModal.value = true;
};

const submitOutlet = () => {
    if (editingOutlet.value) {
        outletForm.put(route('pos.outlets.update', editingOutlet.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showOutletModal.value = false;
                editingOutlet.value = null;
            },
        });
    } else {
        outletForm.post(route('pos.outlets.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showOutletModal.value = false;
                outletForm.reset();
            },
        });
    }
};

const deleteOutlet = (outlet) => {
    if (confirm(`Delete outlet "${outlet.name}" and all its tables/menus?`)) {
        router.delete(route('pos.outlets.destroy', outlet.id), { preserveScroll: true });
    }
};

// Table CRUD
const submitTable = () => {
    if (!selectedOutlet.value) return;
    tableForm.post(route('pos.outlets.tables.store', selectedOutlet.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showTableModal.value = false;
            tableForm.reset();
            tableForm.capacity = 4;
        },
    });
};

const deleteTable = (tbl) => {
    if (confirm(`Remove table "${tbl.label}"?`)) {
        router.delete(route('pos.tables.destroy', tbl.id), { preserveScroll: true });
    }
};

// Category CRUD
const openCreateCategory = () => {
    editingCategory.value = null;
    categoryForm.reset();
    categoryForm.sort_order = 0;
    showCategoryModal.value = true;
};

const openEditCategory = (cat) => {
    editingCategory.value = cat;
    categoryForm.name = cat.name;
    categoryForm.sort_order = cat.sort_order ?? 0;
    showCategoryModal.value = true;
};

const submitCategory = () => {
    if (editingCategory.value) {
        categoryForm.put(route('pos.categories.update', editingCategory.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showCategoryModal.value = false;
                editingCategory.value = null;
            },
        });
    } else if (selectedOutlet.value) {
        categoryForm.post(route('pos.categories.store', selectedOutlet.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showCategoryModal.value = false;
                categoryForm.reset();
            },
        });
    }
};

const deleteCategory = (cat) => {
    if (confirm(`Delete category "${cat.name}" and its items?`)) {
        router.delete(route('pos.categories.destroy', cat.id), { preserveScroll: true });
    }
};

// Menu Item CRUD
const openAddItemModal = (cat) => {
    editingItem.value = null;
    selectedCategoryForItem.value = cat;
    itemForm.reset();
    itemForm.is_taxable = true;
    itemForm.is_service_chargeable = true;
    itemForm.is_available = true;
    itemForm.station_ids = [];
    showItemModal.value = true;
};

const openEditItemModal = (item) => {
    editingItem.value = item;
    selectedCategoryForItem.value = null;
    itemForm.name = item.name;
    itemForm.description = item.description || '';
    itemForm.price = Number(item.price || 0);
    itemForm.is_taxable = Boolean(item.is_taxable);
    itemForm.is_service_chargeable = Boolean(item.is_service_chargeable);
    itemForm.is_available = Boolean(item.is_available);
    itemForm.station_ids = (item.stations || []).map(s => s.id);
    showItemModal.value = true;
};

const submitMenuItem = () => {
    if (editingItem.value) {
        itemForm.put(route('pos.menu-items.update', editingItem.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showItemModal.value = false;
                editingItem.value = null;
            },
        });
    } else if (selectedCategoryForItem.value) {
        itemForm.post(route('pos.menu-items.store', selectedCategoryForItem.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showItemModal.value = false;
                itemForm.reset();
            },
        });
    }
};

const deleteMenuItem = (item) => {
    if (confirm(`Delete menu item "${item.name}"?`)) {
        router.delete(route('pos.menu-items.destroy', item.id), { preserveScroll: true });
    }
};

const toggleAvailability = (item) => {
    router.post(route('pos.items.toggle-availability', item.id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="F&B Outlets & Menu Administration" />

    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs">
            <div>
                <Link :href="route('pos.index')" class="text-xs text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 transition">
                    <i class="fa-solid fa-arrow-left mr-1"></i> POS Outlets
                </Link>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white mt-1">
                    F&amp;B Outlets &amp; Menu Administration
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Manage dining outlets, floor tables, categories, dishes, Naira prices, and KDS station routing.
                </p>
            </div>

            <button
                @click="openCreateOutlet"
                class="px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl text-xs transition flex items-center gap-2"
            >
                <i class="fa-solid fa-plus"></i>
                <span>New Outlet</span>
            </button>
        </div>

        <!-- Outlet Switcher Tabs -->
        <div v-if="outlets.length > 0" class="flex items-center gap-2 overflow-x-auto pb-1">
            <button
                v-for="outlet in outlets"
                :key="outlet.id"
                @click="selectedOutletId = outlet.id"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 whitespace-nowrap"
                :class="selectedOutlet?.id === outlet.id ? 'bg-slate-900 text-white dark:bg-amber-500 dark:text-slate-950 shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-50'"
            >
                <i class="fa-solid fa-utensils text-xs"></i>
                <span>{{ outlet.name }}</span>
            </button>
        </div>

        <!-- Selected Outlet Content -->
        <div v-if="selectedOutlet" class="space-y-6">
            <!-- Outlet Quick Actions -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900 px-6 py-4 rounded-2xl border border-slate-200 dark:border-slate-800 text-xs">
                <div>
                    <span class="font-black text-slate-900 dark:text-white text-sm">{{ selectedOutlet.name }}</span>
                    <span class="ml-2 px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 capitalize font-semibold">
                        {{ selectedOutlet.type.replace('_', ' ') }}
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <Link :href="route('pos.terminal', selectedOutlet.id)" class="px-3 py-1.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-lg transition">
                        Launch Terminal
                    </Link>
                    <button @click="openEditOutlet(selectedOutlet)" class="px-3 py-1.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 font-bold rounded-lg transition">
                        Edit Outlet
                    </button>
                    <button @click="deleteOutlet(selectedOutlet)" class="px-3 py-1.5 bg-rose-50 dark:bg-rose-950/40 text-rose-600 hover:bg-rose-100 font-bold rounded-lg transition">
                        Delete Outlet
                    </button>
                </div>
            </div>

            <!-- Tables Bar -->
            <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800 mb-4">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-chair text-amber-500"></i>
                            <span>Floor Tables ({{ selectedOutlet.tables?.length || 0 }})</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Tables mapped to {{ selectedOutlet.name }}</p>
                    </div>
                    <button
                        @click="showTableModal = true"
                        class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 rounded-lg text-xs font-semibold transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>Add Table</span>
                    </button>
                </div>

                <div v-if="selectedOutlet.tables?.length" class="flex flex-wrap gap-2.5">
                    <div
                        v-for="tbl in selectedOutlet.tables"
                        :key="tbl.id"
                        class="px-3 py-2 bg-slate-50 dark:bg-slate-800/60 rounded-xl border border-slate-200 dark:border-slate-700 text-xs flex items-center gap-2"
                    >
                        <span class="font-bold text-slate-900 dark:text-white">{{ tbl.label }}</span>
                        <span class="text-[10px] text-slate-400">({{ tbl.capacity }} seats)</span>
                        <span class="w-2 h-2 rounded-full" :class="tbl.status === 'occupied' ? 'bg-rose-500' : 'bg-emerald-500'"></span>
                        <button
                            v-if="tbl.status !== 'occupied'"
                            @click="deleteTable(tbl)"
                            class="text-slate-400 hover:text-rose-500 ml-1"
                            title="Remove table"
                        >
                            <i class="fa-solid fa-xmark text-[10px]"></i>
                        </button>
                    </div>
                </div>
                <div v-else class="text-xs text-slate-400 italic">
                    No physical tables configured for this outlet (e.g. room service or direct counter).
                </div>
            </div>

            <!-- Categories and Menu Items -->
            <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100 dark:border-slate-800">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i class="fa-solid fa-book-open text-indigo-500"></i>
                            <span>Menu Categories &amp; Dishes</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Manage food, drinks, Naira prices, KDS stations, and 86-list availability</p>
                    </div>
                    <button
                        @click="openCreateCategory"
                        class="px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 rounded-lg text-xs font-semibold transition flex items-center gap-1.5"
                    >
                        <i class="fa-solid fa-plus text-[10px]"></i>
                        <span>New Category</span>
                    </button>
                </div>

                <div v-for="cat in selectedOutlet.categories" :key="cat.id" class="p-4 rounded-xl border border-slate-200 dark:border-slate-800 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-200 flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            <span>{{ cat.name }} ({{ cat.items?.length || 0 }} items)</span>
                        </h3>
                        <div class="flex items-center gap-3 text-xs">
                            <button @click="openAddItemModal(cat)" class="font-bold text-amber-600 dark:text-amber-400 hover:underline">
                                + Add Dish / Item
                            </button>
                            <button @click="openEditCategory(cat)" class="font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-white">
                                Rename
                            </button>
                            <button @click="deleteCategory(cat)" class="font-semibold text-rose-500 hover:text-rose-700">
                                Delete
                            </button>
                        </div>
                    </div>

                    <div v-if="cat.items?.length" class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="text-[10px] font-bold uppercase text-slate-400 border-b border-slate-100 dark:border-slate-800">
                                    <th class="py-2">Item Name</th>
                                    <th class="py-2">KDS Stations</th>
                                    <th class="py-2 text-right">Price (₦)</th>
                                    <th class="py-2 text-center">Status</th>
                                    <th class="py-2 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                                <tr v-for="item in cat.items" :key="item.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                    <td class="py-2.5">
                                        <div class="font-bold text-slate-900 dark:text-white">{{ item.name }}</div>
                                        <div v-if="item.description" class="text-[11px] text-slate-400 truncate max-w-xs">{{ item.description }}</div>
                                    </td>
                                    <td class="py-2.5">
                                        <div v-if="item.stations?.length" class="flex flex-wrap gap-1">
                                            <span v-for="st in item.stations" :key="st.id" class="px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 text-[10px] font-semibold">
                                                {{ st.name }}
                                            </span>
                                        </div>
                                        <span v-else class="text-slate-400 text-[11px]">Unassigned</span>
                                    </td>
                                    <td class="py-2.5 text-right font-mono font-bold text-slate-900 dark:text-white">
                                        {{ formatNaira(item.price) }}
                                    </td>
                                    <td class="py-2.5 text-center">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase" :class="item.is_available ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'">
                                            {{ item.is_available ? 'Available' : '86\'d' }}
                                        </span>
                                    </td>
                                    <td class="py-2.5 text-right space-x-1.5 whitespace-nowrap">
                                        <button
                                            @click="openEditItemModal(item)"
                                            class="px-2.5 py-1 rounded text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 transition"
                                        >
                                            Edit
                                        </button>
                                        <button
                                            @click="toggleAvailability(item)"
                                            class="px-2.5 py-1 rounded text-[11px] font-semibold transition"
                                            :class="item.is_available ? 'bg-amber-50 text-amber-700 hover:bg-amber-100' : 'bg-emerald-50 text-emerald-600 hover:bg-emerald-100'"
                                        >
                                            {{ item.is_available ? 'Mark 86' : 'Restore' }}
                                        </button>
                                        <button
                                            @click="deleteMenuItem(item)"
                                            class="px-2.5 py-1 rounded text-[11px] font-semibold bg-rose-50 text-rose-600 hover:bg-rose-100 transition"
                                        >
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="text-xs text-slate-400 italic py-2">
                        No dishes or drinks added to this category yet.
                    </div>
                </div>
            </div>
        </div>

        <div v-else class="bg-white dark:bg-slate-900 p-10 rounded-2xl border border-dashed border-slate-300 dark:border-slate-700 text-center text-xs text-slate-500">
            Click <strong>New Outlet</strong> above to create your first POS outlet.
        </div>
    </div>

    <!-- MODAL: Outlet Create / Edit -->
    <div v-if="showOutletModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ editingOutlet ? 'Edit Outlet' : 'New F&B Outlet' }}</h3>
                <button @click="showOutletModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="submitOutlet" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Outlet Name *</label>
                    <input v-model="outletForm.name" type="text" required placeholder="e.g. Main Restaurant" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
                </div>
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Outlet Type *</label>
                    <select v-model="outletForm.type" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl">
                        <option v-for="t in outletTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showOutletModal = false" class="px-4 py-2 font-semibold text-slate-500">Cancel</button>
                    <button type="submit" :disabled="outletForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl">Save Outlet</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Add Table -->
    <div v-if="showTableModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Add Floor Table</h3>
                <button @click="showTableModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="submitTable" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Table Label *</label>
                    <input v-model="tableForm.label" type="text" required placeholder="e.g. T-10 or VIP 2" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
                </div>
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Seating Capacity *</label>
                    <input v-model.number="tableForm.capacity" type="number" min="1" required class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showTableModal = false" class="px-4 py-2 font-semibold text-slate-500">Cancel</button>
                    <button type="submit" :disabled="tableForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl">Add Table</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Category Create / Edit -->
    <div v-if="showCategoryModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ editingCategory ? 'Rename Category' : 'New Menu Category' }}</h3>
                <button @click="showCategoryModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="submitCategory" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Category Name *</label>
                    <input v-model="categoryForm.name" type="text" required placeholder="e.g. Nigerian Grills & Suya" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showCategoryModal = false" class="px-4 py-2 font-semibold text-slate-500">Cancel</button>
                    <button type="submit" :disabled="categoryForm.processing" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl">Save Category</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: Menu Item Create / Edit -->
    <div v-if="showItemModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl max-w-md w-full p-6 border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ editingItem ? 'Edit Menu Item' : 'Add Dish / Drink' }}</h3>
                <button @click="showItemModal = false" class="text-slate-400 hover:text-slate-600"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form @submit.prevent="submitMenuItem" class="mt-4 space-y-4 text-xs">
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Item Name *</label>
                    <input v-model="itemForm.name" type="text" required placeholder="e.g. Party Jollof & Grilled Chicken" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl" />
                </div>
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Price in Naira (₦) *</label>
                    <input v-model="itemForm.price" type="number" step="0.01" min="0" required placeholder="8500" class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl font-mono font-bold" />
                </div>
                <div>
                    <label class="block font-bold uppercase text-slate-500 mb-1">Description</label>
                    <textarea v-model="itemForm.description" rows="2" placeholder="Optional ingredients or portion notes..." class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl"></textarea>
                </div>
                <div v-if="kitchenStations.length > 0">
                    <label class="block font-bold uppercase text-slate-500 mb-1.5">Route to Kitchen Display (KDS) Stations</label>
                    <div class="flex flex-wrap gap-2">
                        <label
                            v-for="st in kitchenStations"
                            :key="st.id"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 cursor-pointer"
                        >
                            <input type="checkbox" :value="st.id" v-model="itemForm.station_ids" class="rounded text-indigo-600" />
                            <span class="font-semibold">{{ st.name }}</span>
                        </label>
                    </div>
                </div>
                <div class="flex items-center gap-4">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" v-model="itemForm.is_taxable" class="rounded text-amber-500" />
                        <span>Taxable (VAT)</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" v-model="itemForm.is_service_chargeable" class="rounded text-amber-500" />
                        <span>Service Charge</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="showItemModal = false" class="px-4 py-2 font-semibold text-slate-500">Cancel</button>
                    <button type="submit" :disabled="itemForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold rounded-xl">
                        {{ editingItem ? 'Update Item' : 'Add Item' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
