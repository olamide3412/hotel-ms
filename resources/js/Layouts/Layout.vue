<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import FlashMessages from '@/Components/FlashMessages.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const page = usePage();

const isAdminPage = computed(() => {
    const component = page.component;
    return (
        component.startsWith('Admin/') ||
        component.startsWith('FrontDesk/') ||
        (component.startsWith('Auth/') && component !== 'Auth/Login')
    );
});
</script>

<template>
    <AdminLayout v-if="isAdminPage">
        <slot />
    </AdminLayout>
    <div v-else class="bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-white min-h-screen">
        <slot />
        <FlashMessages />
    </div>
</template>
