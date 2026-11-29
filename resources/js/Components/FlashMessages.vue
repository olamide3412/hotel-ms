<script setup>
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import { useToast } from 'vue-toastification';

const toast = useToast();
const page = usePage();

// Single source of truth for backend flash messages
watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;

        if (flash.success) {
            toast.success(flash.success);
            flash.success = null;
        }

        if (flash.error) {
            toast.error(flash.error);
            flash.error = null;
        }

        if (flash.message) {
            toast.success(flash.message);
            flash.message = null;
        }
    },
    { deep: true, immediate: true }
);

// Single source of truth for backend Laravel validation errors
watch(
    () => page.props.errors,
    (errors) => {
        if (!errors) return;
        const messages = Object.values(errors).filter(Boolean);
        if (messages.length > 0) {
            const first = Array.isArray(messages[0]) ? messages[0][0] : messages[0];
            if (typeof first === 'string' && first.trim() !== '') {
                toast.error(first);
            }
        }
    },
    { deep: true }
);
</script>

<template>
    <!-- Global backend toast listener -->
</template>
