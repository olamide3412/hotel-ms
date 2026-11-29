<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    suppliers: {
        type: Array,
        required: true,
    },
});

const toast = useToast();

const isModalOpen = ref(false);
const isEditMode = ref(false);
const editingSupplierId = ref(null);

const form = ref({
    name: '',
    contact_person: '',
    phone: '',
    email: '',
    address: '',
    payment_terms: 'Net 30 Days',
    is_active: true,
});

const openCreateModal = () => {
    isEditMode.value = false;
    editingSupplierId.value = null;
    form.value = {
        name: '',
        contact_person: '',
        phone: '',
        email: '',
        address: '',
        payment_terms: 'Net 30 Days',
        is_active: true,
    };
    isModalOpen.value = true;
};

const openEditModal = (supplier) => {
    isEditMode.value = true;
    editingSupplierId.value = supplier.id;
    form.value = {
        name: supplier.name,
        contact_person: supplier.contact_person || '',
        phone: supplier.phone,
        email: supplier.email || '',
        address: supplier.address || '',
        payment_terms: supplier.payment_terms || 'Net 30 Days',
        is_active: supplier.is_active,
    };
    isModalOpen.value = true;
};

const submitForm = () => {
    if (isEditMode.value) {
        router.put(route('inventory.suppliers.update', editingSupplierId.value), form.value, {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        router.post(route('inventory.suppliers.store'), form.value, {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    }
};
</script>

<template>
    <Head title="Supplier Directory" />

    <div class="space-y-6 pb-12">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </span>
                    Supplier Directory
                </h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Manage food & beverage vendors, amenity contractors, and procurement contacts.
                </p>
            </div>

            <button
                @click="openCreateModal"
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Register Supplier
            </button>
        </div>

        <!-- Supplier Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div
                v-for="supplier in suppliers"
                :key="supplier.id"
                class="p-5 rounded-3xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xs flex flex-col justify-between space-y-4"
            >
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="font-bold text-base text-gray-900 dark:text-white">
                                {{ supplier.name }}
                            </h3>
                            <span v-if="supplier.contact_person" class="text-xs text-gray-500 dark:text-gray-400">
                                Contact: {{ supplier.contact_person }}
                            </span>
                        </div>
                        <span
                            :class="[
                                'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase',
                                supplier.is_active ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-gray-100 text-gray-600'
                            ]"
                        >
                            {{ supplier.is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>

                    <div class="mt-4 space-y-2 text-xs text-gray-600 dark:text-gray-300">
                        <div class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                            </svg>
                            <span>{{ supplier.phone }}</span>
                        </div>

                        <div v-if="supplier.email" class="flex items-center gap-2">
                            <svg class="w-4 h-4 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                            <span class="truncate">{{ supplier.email }}</span>
                        </div>

                        <div v-if="supplier.address" class="flex items-start gap-2">
                            <svg class="w-4 h-4 text-gray-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="line-clamp-2">{{ supplier.address }}</span>
                        </div>

                        <div v-if="supplier.payment_terms" class="pt-1 text-[11px] text-gray-400">
                            Terms: <span class="font-semibold text-gray-600 dark:text-gray-300">{{ supplier.payment_terms }}</span>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-gray-100 dark:border-gray-700/60 flex items-center justify-between">
                    <span class="text-xs font-semibold text-gray-500">
                        {{ supplier.purchase_orders_count }} Purchase Orders
                    </span>

                    <button
                        @click="openEditModal(supplier)"
                        type="button"
                        class="px-3 py-1 text-xs font-semibold rounded-lg bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200 transition"
                    >
                        Edit Details
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Register / Edit Supplier -->
    <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
        <div class="bg-white dark:bg-gray-800 rounded-3xl p-6 w-full max-w-md shadow-2xl border border-gray-200 dark:border-gray-700 space-y-4">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                {{ isEditMode ? 'Edit Supplier' : 'Register New Supplier' }}
            </h3>

            <form @submit.prevent="submitForm" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Company / Vendor Name *</label>
                    <input
                        v-model="form.name"
                        type="text"
                        required
                        placeholder="e.g. Lagos Wholesale Foods Ltd"
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Contact Person</label>
                        <input
                            v-model="form.contact_person"
                            type="text"
                            placeholder="e.g. Mr. Chinedu"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Phone Number *</label>
                        <input
                            v-model="form.phone"
                            type="text"
                            required
                            placeholder="+234803..."
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Email Address</label>
                        <input
                            v-model="form.email"
                            type="email"
                            placeholder="orders@vendor.ng"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Payment Terms</label>
                        <input
                            v-model="form.payment_terms"
                            type="text"
                            placeholder="e.g. Net 15 Days, Cash on Delivery"
                            class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-500 mb-1">Physical Address</label>
                    <textarea
                        v-model="form.address"
                        rows="2"
                        placeholder="Warehouse or office address in Lagos..."
                        class="w-full px-3 py-2 text-sm rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        @click="isModalOpen = false"
                        type="button"
                        class="px-4 py-2 text-sm font-semibold rounded-xl text-gray-700 dark:text-gray-300 bg-gray-100 hover:bg-gray-200 dark:bg-gray-700 transition"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2 text-sm font-bold rounded-xl text-white bg-blue-600 hover:bg-blue-700 transition shadow-xs"
                    >
                        {{ isEditMode ? 'Update Supplier' : 'Save Supplier' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
