import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    ChartNoAxesCombined,
    FileCheck2,
    FileText,
    FolderGit2,
    LayoutGrid,
    MapPinned,
    MessageCircle,
    School,
    ShieldAlert,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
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
import { index as establishmentsPage } from '@/routes/admin/etablissements';
import { index as statisticsPage } from '@/routes/admin/statistics';
import { index as userManagementPage } from '@/routes/admin/users';
import { page as annualReportsPage } from '@/routes/annual-reports';
import { index as cartographyPage } from '@/routes/cartographie';
import { index as discussionsPage } from '@/routes/discussions';
import { page as finalReportPage } from '@/routes/final-report';
import { index as accessRecoveryPage } from '@/routes/superadmin/access-recovery';
import type { NavItem } from '@/types';

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (auth.user.role === 'superadmin' || auth.user.role === 'admin') {
        mainNavItems.push({
            title: 'Établissements',
            href: establishmentsPage(),
            icon: School,
        });
        mainNavItems.push({
            title: 'Rapports annuels',
            href: annualReportsPage(),
            icon: FileText,
        });
        mainNavItems.push({
            title: 'Rapport final',
            href: finalReportPage(),
            icon: FileCheck2,
        });
        if (auth.user.role === 'admin') {
            mainNavItems.push({
                title: 'Discussions',
                href: discussionsPage(),
                icon: MessageCircle,
            });
        }
        mainNavItems.push({
            title: 'Statistiques',
            href: statisticsPage(),
            icon: ChartNoAxesCombined,
        });
        mainNavItems.push({
            title: 'Gestion des comptes',
            href: userManagementPage(),
            icon: Users,
        });
    }

    if (auth.user.role === 'agent') {
        mainNavItems.push({
            title: 'Rapports annuels',
            href: annualReportsPage(),
            icon: FileText,
        });
        mainNavItems.push({
            title: 'Discussions',
            href: discussionsPage(),
            icon: MessageCircle,
        });
    }

    mainNavItems.push({
        title: 'Cartographie',
        href: cartographyPage(),
        icon: MapPinned,
    });

    if (auth.user.role === 'superadmin') {
        mainNavItems.push({
            title: 'Récupération des accès',
            href: accessRecoveryPage(),
            icon: ShieldAlert,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
