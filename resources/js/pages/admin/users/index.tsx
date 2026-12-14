import { Head, usePage } from '@inertiajs/react';
import { UserManagement } from '@/components/users/user-management';
import { dashboard } from '@/routes';
import { index as userManagementPage } from '@/routes/admin/users';

export default function UserManagementPage() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Gestion des comptes" />
            <UserManagement role={auth.user.role} />
        </>
    );
}

UserManagementPage.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Gestion des comptes',
            href: userManagementPage(),
        },
    ],
};
