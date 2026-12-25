import { Head } from '@inertiajs/react';
import { DiscussionCenter } from '@/components/discussions/discussion-center';
import { dashboard } from '@/routes';
import { index as discussionsPage } from '@/routes/discussions';

export default function DiscussionsPage() {
    return (
        <>
            <Head title="Discussions" />
            <div className="px-4 py-6">
                <DiscussionCenter />
            </div>
        </>
    );
}

DiscussionsPage.layout = {
    breadcrumbs: [
        {
            title: 'Tableau de bord',
            href: dashboard(),
        },
        {
            title: 'Discussions',
            href: discussionsPage(),
        },
    ],
};
