import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarDays,
    Globe,
    HandCoins,
    IdCard,
    LayoutGrid,
    ReceiptText,
    ShieldCheck,
    Tags,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'My membership',
        url: '/my-membership',
        icon: IdCard,
    },
];

const applicantReviewRoles = ['super-admin', 'membership-secretary', 'batch-representative'];

const contentEditorRoles = ['super-admin', 'content-editor'];

const adminNavItems: NavItem[] = [
    {
        title: 'Members',
        url: '/admin/members',
        icon: Users,
    },
    {
        title: 'Membership requests',
        url: '/admin/applicants',
        icon: UserCheck,
    },
];

const treasurerRoles = ['super-admin', 'treasurer'];

const treasurerNavItems: NavItem[] = [
    {
        title: 'Membership payments',
        url: '/admin/membership/payments',
        icon: ReceiptText,
    },
    {
        title: 'Membership plans',
        url: '/admin/membership/plans',
        icon: Tags,
    },
    {
        title: 'Supporters',
        url: '/admin/supporters',
        icon: HandCoins,
    },
];

const accountsRoles = ['super-admin', 'treasurer', 'finance-reviewer'];

const accountsNavItems: NavItem[] = [
    {
        title: 'Accounts',
        url: '/admin/accounts',
        icon: BookOpenCheck,
    },
];

/** Committee members read the reports, not the books behind them. */
const reportsNavItems: NavItem[] = [
    {
        title: 'Accounts reports',
        url: '/admin/accounts/reports',
        icon: BookOpenCheck,
    },
];

/** Anyone in the admin portal may take cash (at the gate, for a fee); the page is empty for those holding none. */
const myCashNavItems: NavItem[] = [
    {
        title: 'My cash',
        url: '/admin/my-cash',
        icon: Wallet,
    },
];

const eventRoles = ['super-admin', 'treasurer', 'event-admin'];

const eventNavItems: NavItem[] = [
    {
        title: 'Events',
        url: '/admin/events',
        icon: CalendarDays,
    },
];

const contentNavItems: NavItem[] = [
    {
        title: 'Website content',
        url: '/admin/content',
        icon: Globe,
    },
];

const superAdminNavItems: NavItem[] = [
    {
        title: 'Roles',
        url: '/admin/roles',
        icon: ShieldCheck,
    },
];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const canReview = auth.roles.some((role) => applicantReviewRoles.includes(role));
    const canEditContent = auth.roles.some((role) => contentEditorRoles.includes(role));
    const canManageSponsors = auth.roles.some((role) => treasurerRoles.includes(role));
    const canManageEvents = auth.roles.some((role) => eventRoles.includes(role));
    const canSeeAccounts = auth.roles.some((role) => accountsRoles.includes(role));
    const navItems = [
        ...mainNavItems,
        ...(canReview ? adminNavItems : []),
        ...(canManageSponsors ? treasurerNavItems : []),
        ...(canSeeAccounts ? accountsNavItems : auth.roles.includes('committee-member') ? reportsNavItems : []),
        ...(auth.adminPortal ? myCashNavItems : []),
        ...(canManageEvents ? eventNavItems : []),
        ...(canEditContent ? contentNavItems : []),
        ...(auth.roles.includes('super-admin') ? superAdminNavItems : []),
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
