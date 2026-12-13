<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { usePermissions } from '@/Composables/usePermissions';

defineOptions({ layout: AdminLayout });

const { can } = usePermissions();

const props = defineProps({
    outlets: { type: Array, required: true },
});
</script>

<template>
    <Head title="Point of Sale (POS) - Outlets" />

    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-xs">
            <div>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase tracking-wider bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-400 border border-amber-200 dark:border-amber-800">
                    Food & Beverage Operations
                </span>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white mt-1">
                    Point of Sale (POS) Outlets
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Select an outlet terminal to take table orders, fire to kitchen, or manage menus.
                </p>
            </div>

            <div v-if="can('pos.menu_manage')" class="flex items-center gap-3">
                <Link
                    :href="route('pos.menu.index')"
                    class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 rounded-xl text-xs font-bold transition flex items-center gap-2"
                >
                    <i class="fa-solid fa-utensils"></i>
                    <span>Menu & Outlets Admin</span>
                </Link>
            </div>
        </div>

        <!-- Outlets Grid -->
        <div v-if="outlets.length > 0" class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div
                v-for="outlet in outlets"
                :key="outlet.id"
                class="bg-white dark:bg-slate-900 rounded-2xl p-6 border border-slate-200 dark:border-slate-800 shadow-xs hover:shadow-md transition flex flex-col justify-between"
            >
                <div>
                    <div class="flex items-start justify-between">
                        <div
                            class="w-12 h-12 rounded-xl flex items-center justify-center text-xl"
                            :class="{
                                'bg-amber-100 dark:bg-amber-950/60 text-amber-600': outlet.type === 'restaurant',
                                'bg-purple-100 dark:bg-purple-950/60 text-purple-600': outlet.type === 'bar',
                                'bg-blue-100 dark:bg-blue-950/60 text-blue-600': outlet.type === 'room_service',
                                'bg-teal-100 dark:bg-teal-950/60 text-teal-600': outlet.type === 'lounge',
                            }"
                        >
                            <i :class="{
                                'fa-solid fa-bowl-food': outlet.type === 'restaurant',
                                'fa-solid fa-martini-glass-citrus': outlet.type === 'bar',
                                'fa-solid fa-bell-concierge': outlet.type === 'room_service',
                                'fa-solid fa-couch': outlet.type === 'lounge',
                            }"></i>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-400 border border-emerald-200">
                            Active
                        </span>
                    </div>

                    <h2 class="text-lg font-bold text-slate-900 dark:text-white mt-4">
                        {{ outlet.name }}
                    </h2>
                    <p class="text-xs text-slate-500 capitalize mt-0.5">
                        {{ outlet.type.replace('_', ' ') }}
                    </p>

                    <!-- Stats -->
                    <div class="grid grid-cols-2 gap-3 mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 text-xs">
                        <div>
                            <span class="text-slate-400 text-[11px] block">Dining Tables</span>
                            <span class="text-base font-black text-slate-900 dark:text-white">
                                {{ outlet.tables_count || 0 }}
                            </span>
                        </div>
                        <div>
                            <span class="text-slate-400 text-[11px] block">Active Tickets</span>
                            <span class="text-base font-black text-amber-600 dark:text-amber-400">
                                {{ outlet.orders_count || 0 }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Launch Button -->
                <div class="mt-6 pt-4">
                    <Link
                        :href="route('pos.terminal', outlet.id)"
                        class="w-full py-3 bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-400 hover:to-amber-500 text-slate-950 font-black text-xs rounded-xl shadow-sm transition flex items-center justify-center gap-2"
                    >
                        <i class="fa-solid fa-cash-register"></i>
                        <span>Launch Terminal</span>
                    </Link>
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-else
            class="bg-white dark:bg-slate-900 rounded-2xl p-12 border border-dashed border-slate-300 dark:border-slate-700 text-center space-y-4"
        >
            <div class="w-16 h-16 mx-auto rounded-2xl bg-amber-50 dark:bg-amber-950/50 text-amber-500 flex items-center justify-center text-2xl">
                <i class="fa-solid fa-utensils"></i>
            </div>
            <div>
                <h2 class="text-lg font-black text-slate-900 dark:text-white">No POS Outlets Configured Yet</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                    Set up your first restaurant, bar, lounge, or room service outlet to start taking orders and billing to guest folios.
                </p>
            </div>
            <Link
                :href="route('pos.menu.index')"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs rounded-xl shadow-sm transition"
            >
                <i class="fa-solid fa-plus"></i>
                <span>Create First Outlet &amp; Menu</span>
            </Link>
        </div>
    </div>
</template>
