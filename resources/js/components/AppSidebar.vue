<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    FolderGit2,
    LayoutGrid,
    LayoutTemplate,
    Send,
    ShieldCheck,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import TeamSwitcher from '@/components/TeamSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as companies } from '@/routes/admin/companies';
import { index as campaigns } from '@/routes/campaigns';
import { index as contacts } from '@/routes/contacts';
import { index as templates } from '@/routes/templates';
import type { NavItem } from '@/types';

const page = usePage();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboardUrl.value,
        icon: LayoutGrid,
    },
    ...(page.props.currentTeam
        ? [
              {
                  title: t('Campaigns'),
                  href: campaigns(page.props.currentTeam.slug).url,
                  icon: Send,
              },
              {
                  title: t('Contacts'),
                  href: contacts(page.props.currentTeam.slug).url,
                  icon: Users,
              },
              {
                  title: t('Templates'),
                  href: templates(page.props.currentTeam.slug).url,
                  icon: LayoutTemplate,
              },
          ]
        : []),
    ...(page.props.isAdmin
        ? [
              {
                  title: t('Administration'),
                  href: companies().url,
                  icon: ShieldCheck,
              },
          ]
        : []),
]);

const footerNavItems = computed<NavItem[]>(() => [
    {
        title: t('Source code'),
        href: page.props.sourceUrl,
        icon: FolderGit2,
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboardUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarMenu>
                <SidebarMenuItem>
                    <TeamSwitcher />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
