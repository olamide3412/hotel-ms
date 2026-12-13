<script setup>
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { ref, computed } from 'vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    roles: {
        type: Array,
        required: true,
    },
    permissionModules: {
        type: Object,
        required: true,
    },
    defaultRoleTemplates: {
        type: Object,
        default: () => ({}),
    },
});

// View Mode: 'cards' | 'matrix'
const viewMode = ref('cards');
const matrixSearch = ref('');

// Inspect (Read-only) Modal
const inspectingRole = ref(null);
const inspectSearch = ref('');

// Create / Edit Modal
const showModal = ref(false);
const isEditing = ref(false);
const editingRoleId = ref(null);
const editingRoleIsSystem = ref(false);
const roleName = ref('');
const roleDescription = ref('');
const selectedPermissions = ref([]);
const isSubmitting = ref(false);
const searchPermission = ref('');

const allPermissionNames = computed(() => {
    const list = [];
    Object.values(props.permissionModules || {}).forEach((perms) => {
        Object.keys(perms || {}).forEach((p) => list.push(p));
    });
    return list;
});

const getRolePermissionSet = (role) => {
    if (role?.slug === 'super administrator') {
        return new Set(allPermissionNames.value);
    }
    return new Set((role?.permissions || []).map((p) => p.name));
};

const getRolePermissionCount = (role) => {
    if (role?.slug === 'super administrator') {
        return allPermissionNames.value.length;
    }
    return role?.permissions?.length || 0;
};

const getRoleModuleSummary = (role) => {
    const permSet = getRolePermissionSet(role);
    const summary = [];
    Object.entries(props.permissionModules || {}).forEach(([moduleName, perms]) => {
        const entries = Object.entries(perms || {});
        const grantedList = entries
            .filter(([key]) => permSet.has(key))
            .map(([name, label]) => ({ name, label }));
        if (grantedList.length > 0) {
            summary.push({
                moduleName,
                grantedCount: grantedList.length,
                totalCount: entries.length,
                grantedList,
            });
        }
    });
    return summary;
};

const filterModulesByQuery = (queryStr) => {
    const q = queryStr.trim().toLowerCase();
    const result = {};
    Object.entries(props.permissionModules || {}).forEach(([moduleName, perms]) => {
        if (!q) {
            result[moduleName] = perms;
            return;
        }
        const moduleMatches = moduleName.toLowerCase().includes(q);
        const matched = {};
        Object.entries(perms || {}).forEach(([permName, label]) => {
            if (moduleMatches || permName.toLowerCase().includes(q) || String(label).toLowerCase().includes(q)) {
                matched[permName] = label;
            }
        });
        if (Object.keys(matched).length > 0) {
            result[moduleName] = matched;
        }
    });
    return result;
};

const filteredModalModules = computed(() => filterModulesByQuery(searchPermission.value));
const filteredMatrixModules = computed(() => filterModulesByQuery(matrixSearch.value));

const inspectingRoleModules = computed(() => {
    if (!inspectingRole.value) return [];
    const summary = getRoleModuleSummary(inspectingRole.value);
    const q = inspectSearch.value.trim().toLowerCase();
    if (!q) return summary;
    return summary
        .map((mod) => ({
            ...mod,
            grantedList: mod.grantedList.filter(
                (p) =>
                    mod.moduleName.toLowerCase().includes(q) ||
                    p.name.toLowerCase().includes(q) ||
                    p.label.toLowerCase().includes(q)
            ),
        }))
        .filter((mod) => mod.grantedList.length > 0);
});

const openInspectModal = (role) => {
    inspectingRole.value = role;
    inspectSearch.value = '';
};

const openCreateModal = () => {
    isEditing.value = false;
    editingRoleId.value = null;
    editingRoleIsSystem.value = false;
    roleName.value = '';
    roleDescription.value = '';
    selectedPermissions.value = ['dashboard.view'];
    searchPermission.value = '';
    showModal.value = true;
};

const openEditModal = (role) => {
    if (role.slug === 'super administrator') return;
    inspectingRole.value = null;
    isEditing.value = true;
    editingRoleId.value = role.id;
    editingRoleIsSystem.value = Boolean(role.is_system);
    roleName.value = role.name;
    roleDescription.value = role.description || props.defaultRoleTemplates[role.name]?.description || '';
    selectedPermissions.value = (role.permissions || []).map((p) => p.name);
    searchPermission.value = '';
    showModal.value = true;
};

const applyTemplate = (templateName) => {
    const template = props.defaultRoleTemplates[templateName];
    if (!template) return;
    if (!isEditing.value) {
        roleName.value = templateName;
        roleDescription.value = template.description || '';
    }
    selectedPermissions.value = [...template.permissions];
};

const togglePermission = (permName) => {
    const idx = selectedPermissions.value.indexOf(permName);
    if (idx > -1) {
        selectedPermissions.value.splice(idx, 1);
    } else {
        selectedPermissions.value.push(permName);
    }
};

const toggleModuleAll = (modulePerms) => {
    const permKeys = Object.keys(modulePerms);
    const allSelected = permKeys.every((k) => selectedPermissions.value.includes(k));
    if (allSelected) {
        selectedPermissions.value = selectedPermissions.value.filter((k) => !permKeys.includes(k));
    } else {
        permKeys.forEach((k) => {
            if (!selectedPermissions.value.includes(k)) {
                selectedPermissions.value.push(k);
            }
        });
    }
};

const isModuleAllSelected = (modulePerms) => {
    const permKeys = Object.keys(modulePerms);
    return permKeys.length > 0 && permKeys.every((k) => selectedPermissions.value.includes(k));
};

const getModuleSelectedCount = (modulePerms) => {
    return Object.keys(modulePerms).filter((k) => selectedPermissions.value.includes(k)).length;
};

const selectAllGlobal = () => {
    selectedPermissions.value = [...allPermissionNames.value];
};

const clearAllGlobal = () => {
    selectedPermissions.value = ['dashboard.view'];
};

const submitForm = () => {
    if (!roleName.value.trim()) return;
    isSubmitting.value = true;

    const payload = {
        name: roleName.value,
        description: roleDescription.value,
        permissions: selectedPermissions.value,
    };

    if (isEditing.value) {
        router.put(route('admin.roles.update', editingRoleId.value), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        });
    } else {
        router.post(route('admin.roles.store'), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
            },
            onFinish: () => {
                isSubmitting.value = false;
            },
        });
    }
};

const deleteRole = (role) => {
    if (!confirm(`Are you sure you want to permanently delete the role "${role.name}"?`)) return;
    router.delete(route('admin.roles.destroy', role.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Roles & Permissions Management" />

    <div class="container mx-auto px-4 py-6 max-w-7xl">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300">
                        <i class="fa-solid fa-shield-halved mr-1"></i> Role-Based Access Control
                    </span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 dark:text-white mt-1">
                    Roles &amp; Permissions
                </h1>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                    Inspect what each hotel role can access in plain English, compare roles side-by-side, or customize permissions.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <!-- View Mode Switcher -->
                <div class="inline-flex items-center p-1 rounded-xl bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                    <button
                        type="button"
                        @click="viewMode = 'cards'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="viewMode === 'cards'
                            ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
                    >
                        Role Cards
                    </button>
                    <button
                        type="button"
                        @click="viewMode = 'matrix'"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer"
                        :class="viewMode === 'matrix'
                            ? 'bg-white dark:bg-gray-700 text-gray-900 dark:text-white shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200'"
                    >
                        Compare Matrix
                    </button>
                </div>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="px-4 py-2 bg-primary hover:bg-primary-dark text-white rounded-xl text-xs font-bold shadow-xs flex items-center gap-2 transition cursor-pointer"
                >
                    <i class="fa-solid fa-plus"></i> Create New Role
                </button>
            </div>
        </div>

        <!-- VIEW 1: Role Cards Grid -->
        <div v-if="viewMode === 'cards'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 mb-8">
            <div
                v-for="role in roles"
                :key="role.id"
                class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 p-5 shadow-xs flex flex-col justify-between hover:border-primary/50 transition"
            >
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-primary">
                            {{ getRolePermissionCount(role) }} / {{ allPermissionNames.length }} Permissions
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300">
                            {{ role.users_count }} staff {{ role.users_count === 1 ? 'member' : 'members' }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 mb-1">
                        <h3 class="text-lg font-black text-gray-900 dark:text-white">
                            {{ role.name }}
                        </h3>
                        <span
                            v-if="role.is_system"
                            class="px-2 py-0.5 rounded-md text-[9px] font-extrabold uppercase bg-amber-100 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300"
                        >
                            Core
                        </span>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400 mb-3.5 leading-relaxed">
                        {{ role.description || defaultRoleTemplates[role.name]?.description || 'Custom hotel staff role template.' }}
                    </p>

                    <!-- Module Coverage Badges -->
                    <div v-if="getRoleModuleSummary(role).length" class="space-y-1.5 mb-4">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">
                            Access Areas
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <span
                                v-for="mod in getRoleModuleSummary(role)"
                                :key="mod.moduleName"
                                class="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1 rounded-lg border"
                                :class="mod.grantedCount === mod.totalCount
                                    ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800/60'
                                    : 'bg-gray-50 dark:bg-gray-700/60 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-600'"
                                :title="mod.grantedList.map((p) => p.label).join(' • ')"
                            >
                                <span>{{ mod.moduleName }}</span>
                                <span class="text-[10px] font-bold opacity-75">({{ mod.grantedCount }}/{{ mod.totalCount }})</span>
                            </span>
                        </div>
                    </div>
                    <div v-else class="text-xs text-gray-400 italic mb-4">
                        No permissions assigned yet.
                    </div>
                </div>

                <div class="pt-3 border-t border-gray-100 dark:border-gray-700 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        @click="openInspectModal(role)"
                        class="text-xs font-bold text-primary hover:underline transition cursor-pointer flex items-center gap-1"
                    >
                        <span>View All Permissions</span>
                        <span>&rarr;</span>
                    </button>
                    <div class="flex items-center gap-1.5">
                        <button
                            v-if="role.slug !== 'super administrator'"
                            type="button"
                            @click="openEditModal(role)"
                            class="px-3 py-1.5 rounded-lg bg-gray-100 dark:bg-gray-700 hover:bg-primary hover:text-white text-gray-700 dark:text-gray-300 text-xs font-bold transition cursor-pointer"
                        >
                            Edit
                        </button>
                        <span
                            v-else
                            class="px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-gray-700/60 text-gray-400 text-[10px] font-bold"
                            title="Super Administrator always has unrestricted access"
                        >
                            Full Access
                        </span>
                        <button
                            v-if="!role.is_system"
                            type="button"
                            @click="deleteRole(role)"
                            class="px-2.5 py-1.5 rounded-lg bg-red-50 dark:bg-red-950/40 hover:bg-red-600 hover:text-white text-red-600 text-xs font-bold transition cursor-pointer"
                            title="Delete custom role"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- VIEW 2: Compare Roles Matrix Table -->
        <div v-else class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-xs overflow-hidden mb-8">
            <div class="p-4 border-b border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-gray-50/70 dark:bg-gray-900/40">
                <div>
                    <h2 class="text-sm font-bold text-gray-900 dark:text-white">Role Permissions Comparison Matrix</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Compare every hotel capability across all roles side-by-side. Click any role header to edit its permissions.
                    </p>
                </div>
                <div class="relative w-full sm:w-64">
                    <input
                        v-model="matrixSearch"
                        type="text"
                        placeholder="Filter permissions (e.g. room, POS, payroll)..."
                        class="w-full text-xs rounded-xl !py-2 !pl-3 !pr-7"
                    />
                    <button
                        v-if="matrixSearch"
                        type="button"
                        @click="matrixSearch = ''"
                        class="absolute right-2.5 top-2 text-gray-400 hover:text-gray-600 text-xs cursor-pointer"
                    >
                        ✕
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/60">
                            <th class="py-3 px-4 font-bold text-gray-600 dark:text-gray-300 sticky left-0 bg-gray-50 dark:bg-gray-900 z-10 min-w-[240px]">
                                Capability / Permission
                            </th>
                            <th
                                v-for="role in roles"
                                :key="role.id"
                                class="py-3 px-3 text-center font-bold text-gray-800 dark:text-gray-100 min-w-[115px]"
                            >
                                <button
                                    type="button"
                                    @click="openEditModal(role)"
                                    class="hover:text-primary transition inline-flex flex-col items-center"
                                    :class="role.slug === 'super administrator' ? 'cursor-default' : 'cursor-pointer'"
                                    :title="role.slug === 'super administrator' ? 'Full Access' : `Click to edit ${role.name}`"
                                >
                                    <span class="leading-tight">{{ role.name }}</span>
                                    <span class="text-[10px] font-semibold text-gray-400 mt-0.5">
                                        {{ getRolePermissionCount(role) }}/{{ allPermissionNames.length }}
                                    </span>
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700/60">
                        <template v-for="(perms, moduleName) in filteredMatrixModules" :key="moduleName">
                            <tr class="bg-gray-100/80 dark:bg-gray-900/80">
                                <td :colspan="roles.length + 1" class="py-2 px-4 text-[11px] font-extrabold uppercase tracking-wider text-gray-700 dark:text-gray-300">
                                    {{ moduleName }}
                                </td>
                            </tr>
                            <tr
                                v-for="(label, permName) in perms"
                                :key="permName"
                                class="hover:bg-gray-50/70 dark:hover:bg-gray-700/30 transition"
                            >
                                <td class="py-2.5 px-4 sticky left-0 bg-white dark:bg-gray-800 z-10 border-r border-gray-100 dark:border-gray-700/60">
                                    <div class="font-semibold text-gray-900 dark:text-white leading-snug">{{ label }}</div>
                                    <div class="text-[10px] font-mono text-gray-400">{{ permName }}</div>
                                </td>
                                <td
                                    v-for="role in roles"
                                    :key="role.id"
                                    class="py-2.5 px-3 text-center"
                                >
                                    <span
                                        v-if="getRolePermissionSet(role).has(permName)"
                                        class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 font-bold text-xs"
                                        title="Granted"
                                    >
                                        ✓
                                    </span>
                                    <span v-else class="text-gray-300 dark:text-gray-600 font-bold">—</span>
                                </td>
                            </tr>
                        </template>
                        <tr v-if="Object.keys(filteredMatrixModules).length === 0">
                            <td :colspan="roles.length + 1" class="py-10 text-center text-gray-400">
                                No permissions match "{{ matrixSearch }}".
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal 1: Read-Only "View All Permissions" Inspector -->
    <div
        v-if="inspectingRole"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        @click.self="inspectingRole = null"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-2xl w-full max-h-[86vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between shrink-0">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-lg font-extrabold text-gray-900 dark:text-white">
                            {{ inspectingRole.name }}
                        </h3>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-primary-soft text-primary">
                            {{ getRolePermissionCount(inspectingRole) }} / {{ allPermissionNames.length }} granted
                        </span>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        {{ inspectingRole.description || defaultRoleTemplates[inspectingRole.name]?.description || 'Custom hotel staff role template.' }}
                    </p>
                </div>
                <button
                    type="button"
                    @click="inspectingRole = null"
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xl font-bold p-1 cursor-pointer"
                >
                    ✕
                </button>
            </div>

            <div class="px-6 py-3 border-b border-gray-100 dark:border-gray-700/70 bg-gray-50/60 dark:bg-gray-900/40 shrink-0">
                <input
                    v-model="inspectSearch"
                    type="text"
                    placeholder="Search this role's permissions (e.g. folio, POS, stock)..."
                    class="w-full text-xs rounded-xl !py-2 !px-3"
                />
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-4 overscroll-contain">
                <div
                    v-for="mod in inspectingRoleModules"
                    :key="mod.moduleName"
                    class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-900/30"
                >
                    <div class="flex items-center justify-between mb-2.5 pb-2 border-b border-gray-200 dark:border-gray-700">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-gray-800 dark:text-gray-200">
                            {{ mod.moduleName }}
                        </span>
                        <span class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                            {{ mod.grantedCount }} of {{ mod.totalCount }} enabled
                        </span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div
                            v-for="perm in mod.grantedList"
                            :key="perm.name"
                            class="flex items-start gap-2 p-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700/70"
                        >
                            <span class="text-emerald-500 font-bold text-xs mt-0.5 shrink-0">✓</span>
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-gray-900 dark:text-white leading-snug">
                                    {{ perm.label }}
                                </div>
                                <div class="text-[10px] font-mono text-gray-400 truncate">
                                    {{ perm.name }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="inspectingRoleModules.length === 0" class="py-10 text-center text-xs text-gray-400">
                    {{ inspectSearch ? `No permissions match "${inspectSearch}".` : 'This role has no permissions assigned.' }}
                </div>
            </div>

            <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/90 flex items-center justify-between shrink-0">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Assigned to <strong>{{ inspectingRole.users_count }}</strong> staff {{ inspectingRole.users_count === 1 ? 'member' : 'members' }}
                </span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="inspectingRole = null"
                        class="px-4 py-2 text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-xl transition cursor-pointer"
                    >
                        Close
                    </button>
                    <button
                        v-if="inspectingRole.slug !== 'super administrator'"
                        type="button"
                        @click="openEditModal(inspectingRole)"
                        class="px-4 py-2 text-xs font-bold text-white bg-primary hover:bg-primary-dark rounded-xl shadow-xs transition cursor-pointer"
                    >
                        Edit Permissions
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal 2: Create / Edit Role -->
    <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-black/60 backdrop-blur-xs"
        @click.self="showModal = false"
    >
        <div class="bg-white dark:bg-gray-800 rounded-2xl max-w-3xl w-full max-h-[88vh] flex flex-col shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between shrink-0 bg-white dark:bg-gray-800">
                <div>
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white flex items-center gap-2">
                        <i class="fa-solid fa-shield-halved text-primary"></i>
                        {{ isEditing ? 'Edit Role Capabilities' : 'Create Custom Role' }}
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Check the capabilities this role should grant to assigned hotel staff members.
                    </p>
                </div>
                <button
                    type="button"
                    @click="showModal = false"
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xl font-bold p-1 cursor-pointer"
                >
                    ✕
                </button>
            </div>

            <form id="rolePermissionForm" @submit.prevent="submitForm" class="flex-1 overflow-y-auto p-6 space-y-5 overscroll-contain">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-400 mb-1">
                            Role Name *
                        </label>
                        <input
                            v-model="roleName"
                            type="text"
                            placeholder="e.g. Night Auditor or Duty Manager"
                            :disabled="editingRoleIsSystem"
                            required
                            class="w-full text-xs rounded-xl !py-2.5 !px-3 font-semibold disabled:opacity-60"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-400 mb-1">
                            Short Description
                        </label>
                        <input
                            v-model="roleDescription"
                            type="text"
                            placeholder="Brief summary of responsibilities..."
                            class="w-full text-xs rounded-xl !py-2.5 !px-3"
                        />
                    </div>
                </div>

                <!-- Quick Preset Templates -->
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-gray-500 mb-1.5">
                        Load Capabilities from Template
                    </label>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="(tpl, name) in defaultRoleTemplates"
                            :key="name"
                            type="button"
                            @click="applyTemplate(name)"
                            class="px-2.5 py-1 rounded-lg text-[10px] font-bold border border-gray-300 dark:border-gray-600 hover:border-primary hover:text-primary transition cursor-pointer"
                        >
                            {{ name }}
                        </button>
                    </div>
                </div>

                <!-- Search + Global Select Actions -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 pb-2 border-b border-gray-200 dark:border-gray-700">
                    <div class="relative flex-1 max-w-sm">
                        <input
                            v-model="searchPermission"
                            type="text"
                            placeholder="Search permissions (e.g. room, POS, payroll)..."
                            class="w-full text-xs rounded-xl !py-2 !pl-3 !pr-7"
                        />
                        <button
                            v-if="searchPermission"
                            type="button"
                            @click="searchPermission = ''"
                            class="absolute right-2.5 top-2 text-gray-400 hover:text-gray-600 text-xs cursor-pointer"
                        >
                            ✕
                        </button>
                    </div>
                    <div class="flex items-center justify-between sm:justify-end gap-3">
                        <div class="text-xs font-bold text-gray-900 dark:text-white">
                            Selected: <span class="text-primary font-black">{{ selectedPermissions.length }}</span> / {{ allPermissionNames.length }}
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="selectAllGlobal"
                                class="text-xs font-bold text-primary hover:underline cursor-pointer"
                            >
                                Select All
                            </button>
                            <span class="text-gray-300">|</span>
                            <button
                                type="button"
                                @click="clearAllGlobal"
                                class="text-xs font-semibold text-gray-500 hover:underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Permission Modules List -->
                <div class="space-y-4">
                    <div
                        v-for="(perms, moduleName) in filteredModalModules"
                        :key="moduleName"
                        class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/50 dark:bg-gray-700/30"
                    >
                        <div class="flex items-center justify-between mb-3 pb-2 border-b border-gray-200 dark:border-gray-600">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-xs uppercase tracking-wider text-gray-800 dark:text-gray-200">
                                    {{ moduleName }}
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-primary-soft text-primary">
                                    {{ getModuleSelectedCount(perms) }} / {{ Object.keys(perms).length }}
                                </span>
                            </div>
                            <button
                                type="button"
                                @click="toggleModuleAll(perms)"
                                class="text-[11px] font-bold text-primary hover:underline cursor-pointer"
                            >
                                {{ isModuleAllSelected(perms) ? 'Deselect Module' : 'Select All in Module' }}
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <label
                                v-for="(label, permName) in perms"
                                :key="permName"
                                class="flex items-start gap-2.5 p-2.5 rounded-lg transition cursor-pointer border"
                                :class="selectedPermissions.includes(permName)
                                    ? 'bg-white dark:bg-gray-800 border-primary/40 shadow-xs'
                                    : 'border-transparent hover:bg-white dark:hover:bg-gray-700 hover:border-gray-200 dark:hover:border-gray-600'"
                            >
                                <input
                                    type="checkbox"
                                    :checked="selectedPermissions.includes(permName)"
                                    @change="togglePermission(permName)"
                                    class="rounded border-gray-300 text-primary focus:ring-primary h-4 w-4 mt-0.5 shrink-0"
                                />
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-gray-900 dark:text-white leading-snug">
                                        {{ label }}
                                    </div>
                                    <div class="text-[10px] font-mono text-gray-400 dark:text-gray-500 mt-0.5 truncate">
                                        {{ permName }}
                                    </div>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div v-if="Object.keys(filteredModalModules).length === 0" class="py-8 text-center text-xs text-gray-400">
                        No permissions match "{{ searchPermission }}".
                    </div>
                </div>
            </form>

            <div class="px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/90 flex items-center justify-end gap-3 shrink-0">
                <button
                    type="button"
                    @click="showModal = false"
                    class="px-4 py-2 text-xs font-semibold text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 rounded-xl transition cursor-pointer"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    form="rolePermissionForm"
                    :disabled="isSubmitting || !roleName.trim()"
                    class="px-5 py-2 text-xs font-bold text-white bg-primary hover:bg-primary-dark rounded-xl shadow-xs transition disabled:opacity-50 cursor-pointer"
                >
                    {{ isEditing ? 'Save Changes' : 'Create Role' }}
                </button>
            </div>
        </div>
    </div>
</template>
