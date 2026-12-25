import { Head } from '@inertiajs/react';
import { EstablishmentsMap } from '@/components/establishments/establishments-map';
import { dashboard } from '@/routes';
import { index as cartographyPage } from '@/routes/cartographie';

export default function CartographyPage() {
    return (
        <>
            <Head title="Cartographie" />
            <EstablishmentsMap />
        </>
    );
}

CartographyPage.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Cartographie',
            href: cartographyPage(),
        },
    ],
};
