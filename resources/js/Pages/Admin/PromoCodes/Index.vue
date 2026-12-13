<script setup>
import { ref, watch } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import { formatNaira } from '@/Utils/naira';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    promoCodes: { type: Object, required: true },
    roomTypes: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({ search: '', status: '', room_type_id: '' }) },
    stats: { type: Object, default: () => ({ total: 0, active: 0, total_used: 0 }) },
});

const showForm = ref(false);
const isEditing = ref(false);
const editId = ref(null);

const search = ref(props.filters.search || '');
const status = ref(props.filters.status || '');
const roomTypeFilter = ref(props.filters.room_type_id || '');

const form = useForm({
    code: '',
    room_type_id: '',
    discount_type: 'percent',
    discount_value: 10,
    min_order_amount: 0,
    max_uses: '',
    expires_at: '',
    is_active: true,
});

const openCreateForm = () => {
    isEditing.value = false;
    editId.value = null;
    form.reset();
    form.room_type_id = '';
    form.discount_type = 'percent';
    form.discount_value = 10;
    form.min_order_amount = 0;
    form.is_active = true;
    form.clearErrors();
    showForm.value = true;
};

const openEditForm = (promo) => {
    isEditing.value = true;
    editId.value = promo.id;
    form.clearErrors();
    form.code = promo.code;
    form.room_type_id = promo.room_type_id || '';
    form.discount_type = promo.discount_type;
    form.discount_value = Number(promo.discount_value);
    form.min_order_amount = Number(promo.min_order_amount || 0);
    form.max_uses = promo.max_uses || '';
    form.expires_at = promo.expires_at ? promo.expires_at.substring(0, 10) : '';
    form.is_active = Boolean(promo.is_active);
    showForm.value = true;
};

const save = () => {
    if (isEditing.value) {
        form.put(route('admin.promo-codes.update', editId.value), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    } else {
        form.post(route('admin.promo-codes.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showForm.value = false;
                form.reset();
            },
        });
    }
};

const toggleStatus = (promo) => {
    router.patch(route('admin.promo-codes.toggle-status', promo.id), {}, { preserveScroll: true });
};

const deletePromo = (promo) => {
    if (confirm(`Are you sure you want to delete promo code '${promo.code}'?`)) {
        router.delete(route('admin.promo-codes.destroy', promo.id), { preserveScroll: true });
    }
};

const applyFilter = () => {
    router.get(
        route('admin.promo-codes.index'),
        {
            search: search.value,
            status: status.value,
            room_type_id: roomTypeFilter.value,
        },
        { preserveState: true, replace: true }
    );
};

let searchTimer;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilter, 450);
});

watch([status, roomTypeFilter], () => {
    clearTimeout(searchTimer);
    applyFilter();
});
</script>

<template>
    <Head title="Promo & Coupon Codes" />

    <div class="space-y-6 max-w-7xl mx-auto">
        <!-- Header & Action -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">
                    Promo &amp; Coupon Codes
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Create general or room-type-specific promotional discount codes for online bookings.
                </p>
            </div>
            <button
                type="button"
                @click="openCreateForm"
                class="inline-flex items-center gap-2 bg-primary hover:bg-primary-dark text-white px-4 py-2.5 rounded-xl text-sm font-bold shadow-sm transition cursor-pointer"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Create Promo Code
            </button>
        </div>

        <!-- Stats Overview Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-primary-soft text-primary flex items-center justify-center font-bold text-xl">
                    🎟️
                </div>
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500 tracking-wider">Total Promo Codes</p>
                    <p class="text-2xl font-black text-gray-900 dark:text-white">{{ stats.total }}</p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 flex items-center justify-center font-bold text-xl">
                    ✓
                </div>
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500 tracking-wider">Active Codes</p>
                    <p class="text-2xl font-black text-emerald-600 dark:text-emerald-400">{{ stats.active }}</p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 p-5 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400 flex items-center justify-center font-bold text-xl">
                    🏷️
                </div>
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500 tracking-wider">Times Redeemed</p>
                    <p class="text-2xl font-black text-blue-600 dark:text-blue-400">{{ stats.total_used }}</p>
                </div>
            </div>
        </div>

        <!-- Slide-Down Create / Edit Form Card -->
        <div v-if="showForm" class="bg-white dark:bg-gray-800 p-6 rounded-2xl border-2 border-primary shadow-lg transition">
            <div class="flex items-center justify-between pb-4 border-b dark:border-gray-700 mb-5">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{ isEditing ? 'Edit Promo Code' : 'Create New Promo Code' }}
                </h2>
                <button type="button" @click="showForm = false" class="text-gray-400 hover:text-gray-600 text-sm font-bold cursor-pointer">
                    ✕ Close
                </button>
            </div>

            <form @submit.prevent="save" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Promo Code *
                        </label>
                        <input
                            type="text"
                            v-model="form.code"
                            required
                            placeholder="e.g. WEEKEND20"
                            class="w-full uppercase font-mono rounded-xl text-sm !py-2 !px-3"
                        />
                        <p v-if="form.errors.code" class="text-red-500 text-xs mt-1">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Applies To
                        </label>
                        <select
                            v-model="form.room_type_id"
                            class="w-full rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2"
                        >
                            <option value="">General (All Room Types)</option>
                            <option v-for="rt in roomTypes" :key="rt.id" :value="rt.id">{{ rt.name }}</option>
                        </select>
                        <p v-if="form.errors.room_type_id" class="text-red-500 text-xs mt-1">{{ form.errors.room_type_id }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Discount Type *
                        </label>
                        <select
                            v-model="form.discount_type"
                            class="w-full rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2"
                        >
                            <option value="percent">Percentage (%)</option>
                            <option value="fixed">Fixed Amount (₦)</option>
                        </select>
                        <p v-if="form.errors.discount_type" class="text-red-500 text-xs mt-1">{{ form.errors.discount_type }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Discount Value * ({{ form.discount_type === 'percent' ? '%' : '₦' }})
                        </label>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            v-model="form.discount_value"
                            required
                            placeholder="e.g. 15 or 5000"
                            class="w-full rounded-xl text-sm !py-2 !px-3"
                        />
                        <p v-if="form.errors.discount_value" class="text-red-500 text-xs mt-1">{{ form.errors.discount_value }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Min. Booking Amount (₦)
                        </label>
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            v-model="form.min_order_amount"
                            placeholder="0 = no minimum"
                            class="w-full rounded-xl text-sm !py-2 !px-3"
                        />
                        <p v-if="form.errors.min_order_amount" class="text-red-500 text-xs mt-1">{{ form.errors.min_order_amount }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Max Total Uses
                        </label>
                        <input
                            type="number"
                            min="1"
                            v-model="form.max_uses"
                            placeholder="Leave empty for unlimited"
                            class="w-full rounded-xl text-sm !py-2 !px-3"
                        />
                        <p v-if="form.errors.max_uses" class="text-red-500 text-xs mt-1">{{ form.errors.max_uses }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase mb-1">
                            Expiry Date
                        </label>
                        <input
                            type="date"
                            v-model="form.expires_at"
                            class="w-full rounded-xl text-sm !py-2 !px-3"
                        />
                        <p v-if="form.errors.expires_at" class="text-red-500 text-xs mt-1">{{ form.errors.expires_at }}</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t dark:border-gray-700">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="w-4 h-4 text-primary rounded" />
                        <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                            Active and ready for online booking checkout
                        </span>
                    </label>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="showForm = false"
                            class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-xl text-sm font-semibold hover:bg-gray-100 dark:hover:bg-gray-700 transition cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded-xl text-sm font-bold shadow-sm transition disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Saving...' : (isEditing ? 'Update Promo Code' : 'Create Promo Code') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Filters Bar -->
        <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row gap-3">
            <div class="flex-1 relative">
                <input
                    type="text"
                    v-model="search"
                    placeholder="Search promo code..."
                    class="w-full rounded-xl text-sm !pl-9 !pr-3 !py-2"
                />
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </div>
            <select
                v-model="roomTypeFilter"
                class="rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2"
            >
                <option value="">All Scopes</option>
                <option value="general">General (All Room Types)</option>
                <option v-for="rt in roomTypes" :key="rt.id" :value="rt.id">{{ rt.name }}</option>
            </select>
            <select
                v-model="status"
                class="rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-sm px-3 py-2"
            >
                <option value="">All Statuses</option>
                <option value="active">Active Only</option>
                <option value="inactive">Inactive Only</option>
            </select>
        </div>

        <!-- Promo Codes Table -->
        <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-700 dark:text-gray-300">
                    <thead class="bg-gray-50 dark:bg-gray-900/60 text-xs font-bold uppercase text-gray-500 border-b dark:border-gray-700">
                        <tr>
                            <th class="px-5 py-3.5">Code</th>
                            <th class="px-5 py-3.5">Applies To</th>
                            <th class="px-5 py-3.5">Discount</th>
                            <th class="px-5 py-3.5">Min. Spend</th>
                            <th class="px-5 py-3.5">Usage</th>
                            <th class="px-5 py-3.5">Expires</th>
                            <th class="px-5 py-3.5 text-center">Active Status</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y dark:divide-gray-700">
                        <tr v-if="!promoCodes.data || promoCodes.data.length === 0">
                            <td colspan="8" class="px-5 py-10 text-center text-gray-500">
                                No promo codes found. Click "Create Promo Code" to add your first promotion.
                            </td>
                        </tr>
                        <tr
                            v-for="promo in promoCodes.data"
                            :key="promo.id"
                            class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition"
                        >
                            <td class="px-5 py-4 font-mono font-black text-primary text-base">
                                {{ promo.code }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="px-2.5 py-1 rounded-full text-[11px] font-bold inline-block"
                                    :class="promo.room_type
                                        ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/60'
                                        : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60'"
                                >
                                    {{ promo.room_type ? promo.room_type.name : 'General (All Rooms)' }}
                                </span>
                            </td>
                            <td class="px-5 py-4 font-bold text-gray-900 dark:text-white whitespace-nowrap">
                                <span v-if="promo.discount_type === 'percent'" class="text-amber-600 dark:text-amber-400 font-extrabold">
                                    {{ parseFloat(promo.discount_value) }}% OFF
                                </span>
                                <span v-else class="text-emerald-600 dark:text-emerald-400 font-extrabold">
                                    {{ formatNaira(promo.discount_value) }} OFF
                                </span>
                            </td>
                            <td class="px-5 py-4 text-gray-600 dark:text-gray-400 whitespace-nowrap">
                                {{ parseFloat(promo.min_order_amount) > 0 ? formatNaira(promo.min_order_amount) : 'None' }}
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="font-bold text-gray-900 dark:text-white">{{ promo.used_count }}</span>
                                <span class="text-gray-400 text-xs"> / {{ promo.max_uses ? promo.max_uses : '∞' }}</span>
                            </td>
                            <td class="px-5 py-4 text-xs text-gray-500 whitespace-nowrap">
                                <span v-if="promo.expires_at">{{ new Date(promo.expires_at).toLocaleDateString() }}</span>
                                <span v-else class="text-gray-400">No expiration</span>
                            </td>
                            <td class="px-5 py-4 text-center">
                                <button
                                    type="button"
                                    @click="toggleStatus(promo)"
                                    class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full text-xs font-bold transition cursor-pointer"
                                    :class="promo.is_active
                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 hover:opacity-85'
                                        : 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-400 hover:opacity-85'"
                                    :title="promo.is_active ? 'Click to turn OFF' : 'Click to turn ON'"
                                >
                                    <span
                                        class="w-2 h-2 rounded-full"
                                        :class="promo.is_active ? 'bg-emerald-500' : 'bg-gray-400'"
                                    ></span>
                                    <span>{{ promo.is_active ? 'ON' : 'OFF' }}</span>
                                </button>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEditForm(promo)"
                                        class="p-1.5 text-blue-600 hover:text-blue-800 dark:hover:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-900/30 rounded-lg transition cursor-pointer"
                                        title="Edit Promo Code"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        @click="deletePromo(promo)"
                                        class="p-1.5 text-red-500 hover:text-red-700 hover:bg-red-50 dark:hover:bg-red-900/30 rounded-lg transition cursor-pointer"
                                        title="Delete Promo Code"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="promoCodes.links && promoCodes.links.length > 3" class="p-4 border-t dark:border-gray-700 flex justify-center">
                <Pagination :links="promoCodes.links" />
            </div>
        </div>
    </div>
</template>
