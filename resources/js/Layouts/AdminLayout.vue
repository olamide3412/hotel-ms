<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { usePage, Link, router } from '@inertiajs/vue3';
import Logo from '../../images/logo.png';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import FlashMessages from '@/Components/FlashMessages.vue';
import { useThemeStore } from '@/Stores/themeStore';

const page = usePage();
const themeStore = useThemeStore();

watch(
    () => [
        page.props.theme_settings?.theme_primary_color,
        page.props.theme_settings?.theme_secondary_color,
        page.props.theme_settings?.theme_dark_mode_text_color,
    ],
    ([primary, secondary, darkText]) => {
        themeStore.applyBrandColors(primary, secondary, darkText);
    },
    { immediate: true }
);
const isSidebarOpen = ref(false);
const isCollapsed = ref(false);
const isHotelMenuOpen = ref(false);

const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);

onMounted(() => {
    if (typeof window !== 'undefined' && localStorage.getItem('admin_sidebar_collapsed') === 'true') {
        isCollapsed.value = true;
    }
    if (typeof window !== 'undefined') {
        window.addEventListener('online', () => { isOnline.value = true; });
        window.addEventListener('offline', () => { isOnline.value = false; });
    }
});

const toggleSidebar = () => {
    isSidebarOpen.value = !isSidebarOpen.value;
};

const closeSidebar = () => {
    isSidebarOpen.value = false;
};

const toggleCollapse = () => {
    isCollapsed.value = !isCollapsed.value;
    if (typeof window !== 'undefined') {
        localStorage.setItem('admin_sidebar_collapsed', isCollapsed.value);
    }
};

const activeHotel = computed(() => page.props.activeHotel || { name: 'Hotel MS', currency_code: 'NGN' });
const availableHotels = computed(() => page.props.availableHotels || []);
const user = computed(() => page.props.auth?.user || {});

const switchHotel = (hotelId) => {
    isHotelMenuOpen.value = false;
    router.post(route('hotel.switch'), { hotel_id: hotelId }, {
        preserveScroll: true,
    });
};

const navItems = computed(() => {
    const isSuperAdmin = Boolean(page.props.auth?.isSuperAdmin || user.value.is_super_admin || user.value.role === 'super administrator');
    const permissions = page.props.auth?.permissions || {};
    const hotelFeatures = activeHotel.value?.features || page.props.activeHotelFeatures || {};

    const canAccess = (item) => {
        if (item.feature && Object.prototype.hasOwnProperty.call(hotelFeatures, item.feature) && !hotelFeatures[item.feature]) {
            return false;
        }
        if (isSuperAdmin) return true;
        if (!item.permission) return true;
        if (Array.isArray(item.permission)) {
            return item.permission.some((p) => Boolean(permissions[p]));
        }
        return Boolean(permissions[item.permission]);
    };

    const rawStructure = [
        {
            name: 'Dashboard',
            href: route('dashboard'),
            active: page.component === 'Auth/Dashboard',
            iconPath: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        },
        {
            name: 'Front Desk & Rooms',
            iconPath: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
            children: [
                {
                    name: 'Room Board',
                    href: route('frontdesk.rooms.index'),
                    active: page.component === 'FrontDesk/RoomBoard',
                    permission: 'frontdesk.room_board',
                    iconPath: 'M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z',
                },
                {
                    name: 'Reservations',
                    href: route('frontdesk.reservations.index'),
                    active: page.component.startsWith('FrontDesk/Reservations'),
                    permission: ['reservations.view', 'reservations.manage'],
                    iconPath: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                },
                {
                    name: 'Guests',
                    href: route('frontdesk.guests.index'),
                    active: page.component.startsWith('FrontDesk/Guests'),
                    permission: 'guests.manage',
                    iconPath: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
                },
                {
                    name: 'Room Types & Rates',
                    href: route('frontdesk.room-types.index'),
                    active: page.component.startsWith('FrontDesk/RoomTypes'),
                    permission: ['room_types.view', 'room_types.manage'],
                    iconPath: 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z',
                },
                {
                    name: 'Room Inventory',
                    href: route('frontdesk.rooms.manage'),
                    active: page.component.startsWith('FrontDesk/Rooms'),
                    permission: 'rooms.manage',
                    iconPath: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
                },
            ],
        },
        {
            name: 'POS & Kitchen',
            iconPath: 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
            children: [
                {
                    name: 'Point of Sale (POS)',
                    href: route('pos.index'),
                    active: page.component.startsWith('Pos/'),
                    permission: ['pos.access', 'pos.menu_manage'],
                    iconPath: 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z',
                },
                {
                    name: 'Kitchen Display (KDS)',
                    href: route('kitchen.index'),
                    active: page.component.startsWith('Kitchen/'),
                    permission: 'kitchen.kds',
                    iconPath: 'M17.657 18.657A8 8 0 016.343 7.343S7 9 9 10c0-2 .5-5 2.986-7C14 5 16.09 5.777 17.656 7.343A7.975 7.975 0 0120 13a7.975 7.975 0 01-2.343 5.657z',
                },
            ],
        },
        {
            name: 'Housekeeping',
            iconPath: 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
            children: [
                {
                    name: 'Housekeeping Board',
                    href: route('housekeeping.board'),
                    active: page.component === 'Housekeeping/Board',
                    permission: 'housekeeping.board',
                    iconPath: 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z',
                },
                {
                    name: 'My Cleaning Tasks',
                    href: route('housekeeping.myTasks'),
                    active: page.component === 'Housekeeping/MyTasks',
                    permission: 'housekeeping.my_tasks',
                    iconPath: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                },
            ],
        },
        {
            name: 'Inventory & Procurement',
            iconPath: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
            children: [
                {
                    name: 'Inventory & Stock',
                    href: route('inventory.stock.index'),
                    active: page.component.startsWith('Inventory/Stock'),
                    permission: 'inventory.stock',
                    iconPath: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
                },
                {
                    name: 'Purchase Orders',
                    href: route('inventory.po.index'),
                    active: page.component.startsWith('Inventory/PurchaseOrders'),
                    permission: 'inventory.purchase_orders',
                    iconPath: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                },
                {
                    name: 'Suppliers',
                    href: route('inventory.suppliers.index'),
                    active: page.component.startsWith('Inventory/Suppliers'),
                    permission: 'inventory.suppliers',
                    iconPath: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
                },
            ],
        },
        {
            name: 'HR & Attendance',
            iconPath: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
            children: [
                {
                    name: 'Employees (HR)',
                    href: route('hr.employees.index'),
                    active: page.component.startsWith('Hr/Employees') || page.component.startsWith('Hr/Departments'),
                    permission: 'hr.employees',
                    iconPath: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
                },
                {
                    name: 'Shifts & Roster',
                    href: route('hr.shifts.index'),
                    active: page.component.startsWith('Hr/Shifts'),
                    permission: 'hr.shifts',
                    iconPath: 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z',
                },
                {
                    name: 'Leave Requests',
                    href: route('hr.leave.index'),
                    active: page.component.startsWith('Hr/Leave'),
                    permission: 'hr.leave',
                    iconPath: 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                },
                {
                    name: 'Attendance',
                    href: route('attendance.index'),
                    active: page.component.startsWith('Attendance/'),
                    permission: 'attendance.manage',
                    iconPath: 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                },
            ],
        },
        {
            name: 'Finance & Reports',
            iconPath: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            children: [
                {
                    name: 'Daily Revenue',
                    href: route('reports.dailyRevenue'),
                    active: page.component === 'Reports/DailyRevenue',
                    permission: 'reports.daily_revenue',
                    iconPath: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
                },
                {
                    name: 'Occupancy & RevPAR',
                    href: route('reports.occupancy'),
                    active: page.component === 'Reports/Occupancy',
                    permission: 'reports.occupancy',
                    iconPath: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
                },
                {
                    name: 'Expenses & P&L',
                    href: route('reports.expenses'),
                    active: page.component === 'Reports/Expenses',
                    permission: 'reports.expenses',
                    iconPath: 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z',
                },
                {
                    name: 'Cashier Reconciliation',
                    href: route('billing.reconciliation.index'),
                    active: page.component === 'Billing/CashierReconciliation',
                    permission: 'billing.reconciliation',
                    feature: 'cashier_reconciliation',
                    iconPath: 'M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z',
                },
                {
                    name: 'Payroll',
                    href: route('payroll.runs.index'),
                    active: page.component.startsWith('Payroll/'),
                    permission: 'payroll.manage',
                    iconPath: 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
                },
            ],
        },
        {
            name: 'Promo & Coupon Codes',
            href: route('admin.promo-codes.index'),
            active: page.component.startsWith('Admin/PromoCodes'),
            permission: ['admin.promo_codes', 'admin.settings'],
            iconPath: 'M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z',
        },
        {
            name: 'Administration',
            iconPath: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
            children: [
                {
                    name: 'Branches & Properties',
                    href: route('admin.hotels.index'),
                    active: page.component.startsWith('Admin/Hotels'),
                    permission: 'admin.branches',
                    iconPath: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
                },
                {
                    name: 'Staff & Access',
                    href: route('admin.users.index'),
                    active: page.component.startsWith('Admin/Users'),
                    permission: 'admin.users',
                    iconPath: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
                },
                {
                    name: 'Roles & Permissions',
                    href: route('admin.roles.index'),
                    active: page.component.startsWith('Admin/Roles'),
                    permission: 'admin.roles',
                    iconPath: 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z',
                },
                {
                    name: 'Activity Logs',
                    href: route('log.index'),
                    active: page.component.startsWith('Auth/Logs'),
                    permission: 'admin.logs',
                    iconPath: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                },
                {
                    name: 'Color Themes',
                    href: route('admin.themes.index'),
                    active: page.component.startsWith('Admin/Themes'),
                    permission: 'admin.themes',
                    iconPath: 'M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01',
                },
                {
                    name: 'Hotel Settings',
                    href: route('admin.settings.index'),
                    active: page.component.startsWith('Admin/Settings'),
                    permission: 'admin.settings',
                    iconPath: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
                },
            ],
        },
        {
            name: 'My Profile',
            href: route('profile.edit'),
            active: page.component === 'Auth/Profile',
            iconPath: 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        },
    ];

    const resolved = [];
    for (const entry of rawStructure) {
        if (!entry.children) {
            if (canAccess(entry)) {
                resolved.push(entry);
            }
            continue;
        }

        const visibleChildren = entry.children.filter(canAccess);
        if (visibleChildren.length === 0) {
            continue;
        }

        // Smart single-item flattening: avoid 1-item dropdowns for restricted roles
        if (visibleChildren.length === 1) {
            resolved.push(visibleChildren[0]);
            continue;
        }

        resolved.push({
            ...entry,
            active: visibleChildren.some((c) => c.active),
            children: visibleChildren,
        });
    }

    return resolved;
});

const expandedMenus = ref([]);

const toggleSubmenu = (name) => {
    const idx = expandedMenus.value.indexOf(name);
    if (idx > -1) {
        expandedMenus.value.splice(idx, 1);
    } else {
        expandedMenus.value.push(name);
    }
};

const isExpanded = (name) => expandedMenus.value.includes(name);

// Auto-expand the group containing the active route on load & navigation
watch(
    () => page.component,
    () => {
        navItems.value.forEach((item) => {
            if (item.children && item.active && !expandedMenus.value.includes(item.name)) {
                expandedMenus.value.push(item.name);
            }
        });
    },
    { immediate: true }
);

const currentPageTitle = computed(() => {
    for (const item of navItems.value) {
        if (item.children) {
            const activeChild = item.children.find((c) => c.active);
            if (activeChild) return activeChild.name;
        } else if (item.active) {
            return item.name;
        }
    }
    return 'HMS Portal';
});
</script>

<template>
    <div class="h-screen w-screen overflow-hidden flex bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100">
        
        <!-- Mobile Sidebar Backdrop Overlay -->
        <div 
            v-if="isSidebarOpen" 
            @click="closeSidebar"
            class="fixed inset-0 z-40 bg-black/50 md:hidden transition-opacity"
        ></div>

        <!-- Collapsible Sidebar Navigation -->
        <aside 
            class="fixed inset-y-0 left-0 z-50 h-screen bg-white dark:bg-gray-800 border-r border-gray-200 dark:border-gray-700 flex flex-col flex-shrink-0 transform transition-all duration-300 ease-in-out md:translate-x-0 md:static md:inset-auto"
            :class="[
                isSidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
                isCollapsed ? 'w-20' : 'w-64'
            ]"
        >
            <!-- Sidebar Header / Property Branding -->
            <div class="h-16 flex items-center justify-between px-4 border-b border-gray-200 dark:border-gray-700 flex-shrink-0">
                <Link :href="route('dashboard')" class="flex items-center gap-3 overflow-hidden">
                    <div class="w-10 h-10 rounded-xl bg-primary flex items-center justify-center text-white font-black text-lg shadow-md flex-shrink-0">
                        🏨
                    </div>
                    <div v-if="!isCollapsed" class="truncate">
                        <span class="font-extrabold text-sm text-gray-900 dark:text-white tracking-tight block leading-tight truncate">
                            {{ activeHotel.name }}
                        </span>
                        <span class="text-[10px] uppercase tracking-wider font-bold text-primary dark:text-secondary-200">
                            Hotel PMS
                        </span>
                    </div>
                </Link>
                <button 
                    @click="closeSidebar" 
                    class="md:hidden p-1.5 rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Sidebar Navigation Links List -->
            <nav
                class="flex-1 px-3 py-4 space-y-1 scrollbar-thin"
                :class="isCollapsed ? 'overflow-visible' : 'overflow-y-auto'"
            >
                <template v-for="item in navItems" :key="item.name">
                    <!-- Direct Top-Level Link (or Flattened Single-Child Role Link) -->
                    <Link
                        v-if="!item.children"
                        :href="item.href"
                        @click="closeSidebar"
                        :title="isCollapsed ? item.name : ''"
                        class="flex items-center py-2.5 rounded-xl text-xs font-bold transition-all duration-200"
                        :class="[
                            item.active
                                ? 'bg-primary text-white shadow-md'
                                : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/60',
                            isCollapsed ? 'justify-center px-0' : 'px-3'
                        ]"
                    >
                        <svg
                            class="w-5 h-5 flex-shrink-0"
                            :class="[
                                isCollapsed ? '' : 'mr-3',
                                item.active ? 'text-white' : 'text-gray-400 dark:text-gray-400'
                            ]"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.iconPath" />
                        </svg>
                        <span v-if="!isCollapsed" class="whitespace-nowrap truncate">{{ item.name }}</span>
                    </Link>

                    <!-- Collapsible Parent Group with Submenu -->
                    <div v-else class="relative group">
                        <button
                            type="button"
                            @click="isCollapsed ? toggleCollapse() : toggleSubmenu(item.name)"
                            :title="isCollapsed ? item.name : ''"
                            class="w-full flex items-center py-2.5 rounded-xl text-xs font-bold transition-all duration-200"
                            :class="[
                                item.active
                                    ? 'theme-sidebar-active'
                                    : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/60',
                                isCollapsed ? 'justify-center px-0' : 'px-3 justify-between'
                            ]"
                        >
                            <div class="flex items-center min-w-0">
                                <svg
                                    class="w-5 h-5 flex-shrink-0"
                                    :class="[
                                        isCollapsed ? '' : 'mr-3',
                                        item.active ? '' : 'text-gray-400 dark:text-gray-400'
                                    ]"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.iconPath" />
                                </svg>
                                <span v-if="!isCollapsed" class="whitespace-nowrap truncate">{{ item.name }}</span>
                            </div>
                            <svg
                                v-if="!isCollapsed"
                                class="w-4 h-4 flex-shrink-0 transition-transform duration-200 opacity-70"
                                :class="isExpanded(item.name) ? 'rotate-180' : ''"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <!-- Expanded Inline Submenu (when sidebar is open) -->
                        <div
                            v-if="!isCollapsed && isExpanded(item.name)"
                            class="mt-1 ml-4 pl-3 border-l-2 border-gray-200 dark:border-gray-700 space-y-1"
                        >
                            <Link
                                v-for="child in item.children"
                                :key="child.name"
                                :href="child.href"
                                @click="closeSidebar"
                                class="flex items-center py-2 px-2.5 rounded-lg text-xs font-semibold transition-all duration-150"
                                :class="
                                    child.active
                                        ? 'bg-primary text-white shadow-sm'
                                        : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700/60'
                                "
                            >
                                <svg
                                    class="w-4 h-4 mr-2.5 flex-shrink-0"
                                    :class="child.active ? 'text-white' : 'text-gray-400 dark:text-gray-500'"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="child.iconPath" />
                                </svg>
                                <span class="whitespace-nowrap truncate">{{ child.name }}</span>
                            </Link>
                        </div>

                        <!-- Collapsed Hover Popover Submenu (when sidebar is icon-only) -->
                        <div
                            v-if="isCollapsed"
                            class="sidebar-popover absolute left-full top-0 ml-2 w-56 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl p-2 z-50"
                        >
                            <div class="px-2.5 py-1.5 text-[10px] font-black uppercase tracking-wider text-gray-400 dark:text-gray-500 border-b border-gray-100 dark:border-gray-700 mb-1">
                                {{ item.name }}
                            </div>
                            <div class="space-y-0.5">
                                <Link
                                    v-for="child in item.children"
                                    :key="child.name"
                                    :href="child.href"
                                    class="flex items-center py-2 px-2.5 rounded-lg text-xs font-semibold transition-all"
                                    :class="
                                        child.active
                                            ? 'bg-primary text-white shadow-sm'
                                            : 'text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700/70'
                                    "
                                >
                                    <svg
                                        class="w-4 h-4 mr-2.5 flex-shrink-0"
                                        :class="child.active ? 'text-white' : 'text-gray-400'"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="child.iconPath" />
                                    </svg>
                                    <span class="truncate">{{ child.name }}</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </template>
            </nav>

            <!-- Sidebar Footer (Logout) -->
            <div class="p-3 border-t border-gray-200 dark:border-gray-700 space-y-1 flex-shrink-0">
                <Link 
                    :href="route('logout')"
                    method="post"
                    as="button"
                    :title="isCollapsed ? 'Logout' : ''"
                    class="w-full flex items-center py-2 text-xs font-bold text-red-600 dark:text-red-400 rounded-xl hover:bg-red-50 dark:hover:bg-red-950/30 transition text-left"
                    :class="isCollapsed ? 'justify-center px-0' : 'px-3'"
                >
                    <svg 
                        class="w-5 h-5 text-red-500 dark:text-red-400 flex-shrink-0" 
                        :class="isCollapsed ? '' : 'mr-3'"
                        fill="none" 
                        stroke="currentColor" 
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    <span v-if="!isCollapsed" class="whitespace-nowrap">Logout</span>
                </Link>
            </div>
        </aside>

        <!-- Main Content Area Wrapper -->
        <div class="flex-1 flex flex-col min-w-0 h-screen overflow-hidden">
            
            <!-- Nigeria Connectivity / Power Outage Banner -->
            <div
                v-if="!isOnline"
                class="bg-amber-500 text-slate-950 px-4 py-2 text-xs font-bold flex items-center justify-center gap-2 shadow-md sticky top-0 z-50 animate-pulse transition-all duration-300"
            >
                <svg class="w-4 h-4 shrink-0 text-slate-950" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <span>⚠️ Offline / Power Outage: Network connection lost. Hotel PMS running in offline mode. New transactions may not sync until generator or ISP connectivity is restored.</span>
            </div>

            <!-- Static Admin Top Header Bar -->
            <header class="flex-shrink-0 h-16 bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-4 sm:px-6 flex items-center justify-between shadow-xs z-30">
                
                <!-- Left: Sidebar Toggle, Title & Property Badge -->
                <div class="flex items-center space-x-3">
                    <button 
                        @click="toggleSidebar" 
                        class="md:hidden p-2 rounded-lg text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 focus:outline-none"
                        aria-label="Toggle Mobile Sidebar"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <!-- Desktop Collapse Toggle Button in Header -->
                    <button 
                        @click="toggleCollapse"
                        class="hidden md:flex items-center justify-center p-2 rounded-lg text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-700 transition focus:outline-none"
                        :title="isCollapsed ? 'Expand Sidebar' : 'Collapse Sidebar'"
                    >
                        <svg class="w-5 h-5 transition-transform duration-300" :class="isCollapsed ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h8M4 18h16" />
                        </svg>
                    </button>
                    
                    <div class="flex items-center gap-3">
                        <h1 class="text-base sm:text-lg font-black text-gray-900 dark:text-white tracking-tight">
                            {{ currentPageTitle }}
                        </h1>

                        <!-- Multi-Property Switcher Dropdown (Super Admin) or Static Badge -->
                        <div class="relative" v-if="availableHotels && availableHotels.length > 1">
                            <button 
                                @click="isHotelMenuOpen = !isHotelMenuOpen"
                                class="flex items-center gap-1.5 px-3 py-1 bg-primary/10 hover:bg-primary/20 text-primary dark:bg-secondary/20 dark:text-secondary-200 text-xs font-bold rounded-full transition"
                            >
                                <span>🏨 {{ activeHotel.name }}</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <!-- Dropdown Menu -->
                            <div 
                                v-if="isHotelMenuOpen"
                                class="absolute left-0 mt-2 w-64 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl shadow-xl py-2 z-50"
                            >
                                <div class="px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-gray-400">
                                    Switch Property
                                </div>
                                <button
                                    v-for="h in availableHotels"
                                    :key="h.id"
                                    @click="switchHotel(h.id)"
                                    class="w-full text-left px-4 py-2 text-xs font-semibold hover:bg-gray-50 dark:hover:bg-gray-700/50 flex items-center justify-between"
                                    :class="h.id === activeHotel.id ? 'text-primary font-bold bg-primary/5' : 'text-gray-700 dark:text-gray-300'"
                                >
                                    <span>{{ h.name }}</span>
                                    <span v-if="h.id === activeHotel.id" class="text-xs">✓</span>
                                </button>
                            </div>
                        </div>

                        <span v-else class="hidden sm:inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                            🏨 {{ activeHotel.name }}
                        </span>
                    </div>
                </div>

                <!-- Right: Quick Actions, User Badge & Theme Toggle -->
                <div class="flex items-center space-x-2 sm:space-x-4">
                    
                    <!-- Quick New Reservation Action -->
                    <Link 
                        :href="route('frontdesk.reservations.create')"
                        class="px-3 py-1.5 bg-primary hover:bg-primary-dark text-white rounded-xl text-xs font-bold shadow-xs hover:shadow transition flex items-center gap-1.5"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span class="hidden sm:inline">New Booking</span>
                    </Link>

                    <!-- Logged-in User Pill -->
                    <div v-if="user && user.name" class="flex items-center space-x-2 pl-2 border-l border-gray-200 dark:border-gray-700">
                        <div class="w-8 h-8 rounded-full bg-primary text-white flex items-center justify-center font-bold text-xs shadow-xs">
                            {{ user.name.charAt(0).toUpperCase() }}
                        </div>
                        <div class="hidden md:block text-left">
                            <div class="text-xs font-bold text-gray-900 dark:text-gray-100 leading-tight">
                                {{ user.name }}
                            </div>
                            <div class="text-[10px] text-gray-500 dark:text-gray-400 capitalize">
                                {{ user.role || 'Super Admin' }}
                            </div>
                        </div>
                    </div>

                    <ThemeToggle />
                </div>
            </header>

            <!-- Scrollable Page Content -->
            <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-y-auto min-h-0">
                <slot />
            </main>

            <!-- Toast Messages -->
            <FlashMessages />
        </div>
    </div>
</template>
