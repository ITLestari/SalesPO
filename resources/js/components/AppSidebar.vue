<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Bell,
    ClipboardList,
    FileClock,
    FilePlus2,
    LayoutGrid,
    LayoutList,
    PlugZap,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { dashboard } from '@/routes';
import { index as adminSync } from '@/routes/admin/sync';
import { index as adminUsers } from '@/routes/admin/users';
import { index as notifications } from '@/routes/notifications';
import { create, drafts, index as orders } from '@/routes/orders';
import { index as recap } from '@/routes/recap';
import type { NavItem } from '@/types';

const page = usePage();
const can = computed(() => page.props.auth.can);
const { currentUrl } = useCurrentUrl();

// "Purchase Order" aktif untuk daftar & detail, tapi tidak untuk Buat PO / Draf.
const onOrderPages = computed(() => {
    const path = currentUrl.value;

    return (
        path.startsWith('/orders') &&
        !path.startsWith('/orders/create') &&
        !path.startsWith('/orders/drafts')
    );
});

const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
    ...(can.value.create_orders
        ? [{ title: 'Buat PO', href: create(), icon: FilePlus2 }]
        : []),
    {
        title: 'Purchase Order',
        href: orders(),
        icon: ClipboardList,
        isActive: onOrderPages.value,
    },
    ...(can.value.create_orders
        ? [{ title: 'Draf & antrean', href: drafts(), icon: FileClock }]
        : []),
    ...(can.value.approve_orders
        ? [{ title: 'Rekap produk', href: recap(), icon: LayoutList }]
        : []),
    { title: 'Notifikasi', href: notifications(), icon: Bell },
]);

const adminNavItems = computed<NavItem[]>(() =>
    can.value.admin
        ? [
              { title: 'Pengguna', href: adminUsers(), icon: Users },
              { title: 'Integrasi ERP', href: adminSync(), icon: PlugZap },
          ]
        : [],
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" label="Menu" />
            <NavMain
                v-if="adminNavItems.length > 0"
                :items="adminNavItems"
                label="Admin"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
