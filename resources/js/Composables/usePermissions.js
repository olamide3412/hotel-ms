import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function usePermissions() {
    const page = usePage();

    const isSuperAdmin = computed(() =>
        Boolean(page.props.auth?.isSuperAdmin || page.props.auth?.user?.is_super_admin)
    );

    const permissions = computed(() => page.props.auth?.permissions || {});

    const can = (permission) => {
        if (isSuperAdmin.value) return true;
        if (!permission) return true;
        return Boolean(permissions.value[permission]);
    };

    const canAny = (list = []) => {
        if (isSuperAdmin.value) return true;
        return list.some((p) => Boolean(permissions.value[p]));
    };

    const canAll = (list = []) => {
        if (isSuperAdmin.value) return true;
        return list.every((p) => Boolean(permissions.value[p]));
    };

    return {
        isSuperAdmin,
        permissions,
        can,
        canAny,
        canAll,
    };
}
