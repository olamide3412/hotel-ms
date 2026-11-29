<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useToast } from 'vue-toastification';
import AdminLayout from '@/Layouts/AdminLayout.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    tasks: {
        type: Array,
        required: true,
    },
    completedToday: {
        type: Array,
        default: () => [],
    },
    currentUser: {
        type: Object,
        default: null,
    },
});

const toast = useToast();
const isSubmitting = ref(false);

const startCleaning = (task) => {
    isSubmitting.value = true;
    router.post(route('housekeeping.tasks.status', task.id), { status: 'in_progress' }, {
        preserveScroll: true,
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};

const completeCleaning = (task) => {
    isSubmitting.value = true;
    router.post(route('housekeeping.tasks.status', task.id), { status: 'done' }, {
        preserveScroll: true,
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};

const pendingTasks = computed(() => {
    return props.tasks.filter(t => t.status === 'pending');
});

const inProgressTasks = computed(() => {
    return props.tasks.filter(t => t.status === 'in_progress');
});

const awaitingInspectionTasks = computed(() => {
    return props.tasks.filter(t => t.status === 'done');
});

const formatTime = (dateStr) => {
    if (!dateStr) return '';
    return new Date(dateStr).toLocaleTimeString('en-NG', {
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
    <Head title="My Cleaning Tasks" />

    <div class="max-w-2xl mx-auto space-y-5 pb-16">
        <!-- Top Mobile Header -->
        <div class="bg-gradient-to-r from-amber-600 to-amber-700 rounded-3xl p-5 text-white shadow-md">
            <div class="flex items-center justify-between">
                <div>
                    <span class="text-xs font-semibold text-amber-200 uppercase tracking-wider">Housekeeping Portal</span>
                    <h1 class="text-xl font-black mt-0.5">
                        {{ currentUser ? `Hello, ${currentUser.name.split(' ')[0]}` : 'My Cleaning Tasks' }}
                    </h1>
                </div>
                <div class="text-right">
                    <span class="text-3xl font-black">{{ completedToday.length }}</span>
                    <p class="text-[11px] text-amber-200">Done Today</p>
                </div>
            </div>

            <!-- Mini Progress bar -->
            <div class="mt-4 pt-3 border-t border-amber-500/40 flex items-center justify-between text-xs text-amber-100">
                <span>{{ inProgressTasks.length }} cleaning now</span>
                <span>{{ pendingTasks.length }} pending</span>
                <span>{{ awaitingInspectionTasks.length }} awaiting check</span>
            </div>
        </div>

        <!-- Section 1: In-Progress Cleaning (Top Priority) -->
        <div v-if="inProgressTasks.length > 0" class="space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 flex items-center gap-1.5">
                <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                Currently In Progress ({{ inProgressTasks.length }})
            </h2>

            <div
                v-for="task in inProgressTasks"
                :key="task.id"
                class="p-5 rounded-3xl bg-white dark:bg-gray-800 border-2 border-amber-400 dark:border-amber-600/80 shadow-md space-y-4"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <span class="text-xs font-bold text-amber-600 uppercase">Floor {{ task.room?.floor }}</span>
                        <div class="text-3xl font-black text-gray-900 dark:text-white">
                            Room {{ task.room?.room_number }}
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ task.room?.room_type?.name }}
                        </p>
                    </div>

                    <span class="px-3 py-1 text-xs font-black uppercase rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                        Cleaning
                    </span>
                </div>

                <div v-if="task.notes" class="p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/30 text-xs text-amber-900 dark:text-amber-300">
                    <span class="font-bold">Instructions:</span> {{ task.notes }}
                </div>

                <!-- Big Touch Finish Button -->
                <button
                    @click="completeCleaning(task)"
                    :disabled="isSubmitting"
                    type="button"
                    class="w-full py-4 px-4 rounded-2xl text-base font-black text-white bg-teal-600 hover:bg-teal-700 active:scale-[0.98] transition shadow-lg flex items-center justify-center gap-2"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                    </svg>
                    Finish Cleaning & Mark Done
                </button>
            </div>
        </div>

        <!-- Section 2: Pending Tasks -->
        <div class="space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                Pending Rooms to Clean ({{ pendingTasks.length }})
            </h2>

            <div v-if="pendingTasks.length === 0" class="p-6 rounded-3xl bg-white dark:bg-gray-800 text-center border border-gray-200 dark:border-gray-700">
                <p class="text-xs text-gray-500">No rooms waiting in your queue.</p>
            </div>

            <div
                v-for="task in pendingTasks"
                :key="task.id"
                class="p-4 rounded-3xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-xs space-y-3"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-xl font-black text-gray-900 dark:text-white">
                                Room {{ task.room?.room_number }}
                            </span>
                            <span
                                v-if="task.priority === 'high'"
                                class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider rounded-full bg-rose-100 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300"
                            >
                                Urgent
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            Floor {{ task.room?.floor }} &bull; {{ task.room?.room_type?.name }}
                        </p>
                    </div>

                    <span class="text-xs font-semibold text-gray-400">
                        {{ formatTime(task.created_at) }}
                    </span>
                </div>

                <p v-if="task.notes" class="text-xs text-gray-600 dark:text-gray-400 bg-gray-50 dark:bg-gray-900/50 p-2.5 rounded-xl">
                    {{ task.notes }}
                </p>

                <!-- Big Touch Start Button -->
                <button
                    @click="startCleaning(task)"
                    :disabled="isSubmitting"
                    type="button"
                    class="w-full py-3 px-4 rounded-xl text-sm font-bold text-white bg-amber-600 hover:bg-amber-700 active:scale-[0.98] transition shadow-sm flex items-center justify-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                    </svg>
                    Start Cleaning Room {{ task.room?.room_number }}
                </button>
            </div>
        </div>

        <!-- Section 3: Awaiting Inspection -->
        <div v-if="awaitingInspectionTasks.length > 0" class="space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-teal-600 dark:text-teal-400">
                Awaiting Supervisor Sign-off ({{ awaitingInspectionTasks.length }})
            </h2>

            <div
                v-for="task in awaitingInspectionTasks"
                :key="task.id"
                class="p-4 rounded-3xl bg-white dark:bg-gray-800 border border-teal-200 dark:border-teal-900/60 flex items-center justify-between"
            >
                <div>
                    <span class="text-sm font-bold text-gray-900 dark:text-white">Room {{ task.room?.room_number }}</span>
                    <p class="text-[11px] text-gray-500">Finished cleaning &bull; Awaiting supervisor inspection</p>
                </div>
                <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-teal-50 text-teal-700 dark:bg-teal-950/50 dark:text-teal-300">
                    Pending Sign-off
                </span>
            </div>
        </div>

        <!-- Bottom Link back to Board -->
        <div class="pt-4 text-center">
            <Link
                :href="route('housekeeping.board')"
                class="text-xs font-semibold text-amber-600 dark:text-amber-400 hover:underline"
            >
                &larr; Switch to Supervisor / Full Board View
            </Link>
        </div>
    </div>
</template>
