<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FlaskConical, History, ListChecks } from '@lucide/vue';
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
import { index as activityIndex } from '@/routes/activity';
import { index as evalsIndex } from '@/routes/evals';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: "Today's issues",
        href: dashboard(),
        icon: ListChecks,
    },
    {
        title: 'Activity log',
        href: activityIndex(),
        icon: History,
    },
    {
        title: 'Evals',
        href: evalsIndex(),
        icon: FlaskConical,
    },
];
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
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
