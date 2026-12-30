<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Building2,
    FolderGit2,
    House,
    LayoutTemplate,
    MailCheck,
    Plus,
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
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { t } from '@/lib/i18n';
import { dashboard } from '@/routes';
import { index as companies } from '@/routes/admin/companies';
import { index as campaigns } from '@/routes/campaigns';
import { index as contacts } from '@/routes/contacts';
import { edit, sending } from '@/routes/teams';
import { index as templates } from '@/routes/templates';
import type { NavItem } from '@/types';

const page = usePage();
const { isCurrentUrl } = useCurrentUrl();

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: t('Dashboard'),
        href: dashboardUrl.value,
        icon: House,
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
]);

const canManage = computed(
    () => page.props.currentTeam && page.props.currentTeam.role !== 'viewer',
);

// Each person only sees what they can open.
const companyNavItems = computed<NavItem[]>(() => [
    ...(page.props.currentTeam?.role === 'owner'
        ? [
              {
                  title: t('Sending and domains'),
                  href: sending(page.props.currentTeam.slug).url,
                  // One address is inside the other.
                  isActive: isCurrentUrl(sending(page.props.currentTeam.slug)),
                  icon: MailCheck,
              },
              {
                  title: t('Team settings'),
                  href: edit(page.props.currentTeam.slug).url,
                  // One address is inside the other.
                  isActive: isCurrentUrl(edit(page.props.currentTeam.slug)),
                  icon: Building2,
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
            <SidebarMenu v-if="canManage" class="px-2 pt-2">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        :tooltip="t('New campaign')"
                        class="h-10 justify-center bg-primary font-semibold text-primary-foreground hover:bg-primary/90 hover:text-primary-foreground active:bg-primary/90 active:text-primary-foreground"
                    >
                        <Link
                            :href="
                                campaigns(page.props.currentTeam!.slug, {
                                    query: { new: 1 },
                                })
                            "
                        >
                            <Plus />
                            <span>{{ t('New campaign') }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavMain :label="t('Platform')" :items="mainNavItems" />
            <NavMain
                v-if="companyNavItems.length"
                :label="t('Company')"
                :items="companyNavItems"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
