import { Head } from '@inertiajs/react';
import { RecoveryManagement } from '@/components/recovery/recovery-management';
import { dashboard } from '@/routes';
import { index as accessRecoveryPage } from '@/routes/superadmin/access-recovery';

export default function AccessRecoveryPage() {
    return (
        <>
            <Head title="Récupération des accès" />
            <RecoveryManagement />
        </>
    );
}

AccessRecoveryPage.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Récupération des accès',
            href: accessRecoveryPage(),
        },
    ],
};
