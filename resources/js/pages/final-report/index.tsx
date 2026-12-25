import { Head } from '@inertiajs/react';
import { FinalReportWorkspace } from '@/components/final-report/final-report-workspace';
import { dashboard } from '@/routes';
import { page as finalReportPage } from '@/routes/final-report';

export default function FinalReportIndex() {
    return (
        <>
            <Head title="Rapport final" />
            <FinalReportWorkspace />
        </>
    );
}

FinalReportIndex.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Rapport final',
            href: finalReportPage(),
        },
    ],
};
