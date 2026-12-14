import { Head } from '@inertiajs/react';
import { StatisticsOverview } from '@/components/statistics/statistics-overview';
import { dashboard } from '@/routes';
import { index as statisticsPage } from '@/routes/admin/statistics';

export default function StatisticsPage() {
    return (
        <>
            <Head title="Statistiques" />
            <StatisticsOverview />
        </>
    );
}

StatisticsPage.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Statistiques',
            href: statisticsPage(),
        },
    ],
};
