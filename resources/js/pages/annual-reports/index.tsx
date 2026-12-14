import ProfileDashboard from '@/components/dashboard/profile-dashboard';
import { dashboard } from '@/routes';
import { page as annualReportsPage } from '@/routes/annual-reports';

export default function AnnualReportsIndex() {
    return <ProfileDashboard view="annual-reports" />;
}

AnnualReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Rapports annuels',
            href: annualReportsPage(),
        },
    ],
};
