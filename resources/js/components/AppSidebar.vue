<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, CalendarDays, ChartColumn, CirclePlus, HandCoins, LayoutGrid, Ticket, Undo2, Wallet } from '@lucide/vue';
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
import { dashboard } from '@/routes';
import { index as bookingsIndex } from '@/routes/bookings';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as commissionIndex } from '@/routes/admin/commission';
import { index as payoutsIndex } from '@/routes/admin/payouts';
import { index as refundsIndex } from '@/routes/admin/refunds';
import { index as systemIndex } from '@/routes/admin/system';
import { create as createEvent, index as eventsIndex } from '@/routes/organizer/events';
import { index as reportsIndex } from '@/routes/organizer/reports';
import { index as walletIndex } from '@/routes/organizer/wallet';
import type { NavItem } from '@/types';

const page = usePage();

const myBookings: NavItem = { title: 'My bookings', href: bookingsIndex(), icon: Ticket };

const mainNavItems = computed<NavItem[]>(() => {
    const role = page.props.auth.user?.role;

    if (role === 'admin') {
        return [
            { title: 'Dashboard', href: adminDashboard(), icon: LayoutGrid },
            { title: 'Refunds', href: refundsIndex(), icon: Undo2 },
            { title: 'Payouts', href: payoutsIndex(), icon: HandCoins },
            { title: 'Commission', href: commissionIndex(), icon: ChartColumn },
            { title: 'System', href: systemIndex(), icon: Activity },
            // Admins can run their own events and are paid for them like anyone else.
            { title: 'My events', href: eventsIndex(), icon: CalendarDays },
            { title: 'My wallet', href: walletIndex(), icon: Wallet },
        ];
    }

    if (role === 'organizer') {
        return [
            { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
            { title: 'My events', href: eventsIndex(), icon: CalendarDays },
            { title: 'Create event', href: createEvent(), icon: CirclePlus },
            { title: 'Wallet', href: walletIndex(), icon: Wallet },
            { title: 'Reports', href: reportsIndex(), icon: ChartColumn },
            myBookings,
        ];
    }

    return [myBookings];
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
