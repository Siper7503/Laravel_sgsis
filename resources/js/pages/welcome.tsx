import { Head, Link, usePage } from '@inertiajs/react';
import { dashboard, login } from '@/routes';
import { register } from '@/routes';

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="SGSIS-CO | Suivi des infrastructures scolaires" />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="border-b border-border bg-card">
                    <div className="mx-auto grid w-full max-w-7xl grid-cols-2 items-center gap-y-3 px-4 py-3 sm:grid-cols-[1fr_auto_1fr] sm:gap-4 sm:px-6 lg:px-8">
                        <Link
                            href={auth.user ? dashboard() : '/'}
                            className="justify-self-start rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            aria-label="Accueil SGSIS-CO"
                        >
                            <img
                                src="/images/sgsis-logo.png"
                                alt="Logo du Système de Gestion et de Suivi des Infrastructures Scolaires"
                                className="size-20 object-contain sm:size-24"
                                loading="eager"
                            />
                        </Link>

                        <nav className="col-span-2 row-start-2 flex items-center justify-center gap-3 sm:col-span-1 sm:col-start-2 sm:row-start-1">
                            {auth.user ? (
                                <Link
                                    href={dashboard()}
                                    className="inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    Accéder au tableau de bord
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={login()}
                                        className="inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        Se connecter
                                    </Link>
                                    <Link
                                        href={register()}
                                        className="inline-flex items-center justify-center rounded-md border border-border bg-card px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        Créer un compte
                                    </Link>
                                </>
                            )}
                        </nav>

                        <div className="col-start-2 row-start-1 justify-self-end rounded-xl border border-border bg-white p-1.5 shadow-sm sm:col-start-3">
                            <img
                                src="/images/mairie-ouagadougou-logo.jpg"
                                alt="Armoiries de la Mairie de Ouagadougou"
                                className="size-16 object-contain sm:size-20"
                                loading="eager"
                            />
                        </div>
                    </div>
                </header>

                <main className="mx-auto flex w-full max-w-7xl flex-1 items-center px-4 py-12 sm:px-6 lg:px-8">
                    <section className="grid w-full items-center gap-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(20rem,0.9fr)] lg:gap-16">
                        <div className="flex flex-col items-start gap-6">
                            <div
                                aria-hidden="true"
                                className="flex h-1.5 w-28 overflow-hidden rounded-full"
                            >
                                <span className="w-1/3 bg-sidebar-primary" />
                                <span className="w-1/3 bg-primary" />
                                <span className="w-1/3 bg-foreground" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold tracking-wide text-secondary-foreground">
                                    Mairie de Ouagadougou · SGSIS-CO
                                </p>
                                <h1 className="mt-4 max-w-3xl text-4xl font-semibold tracking-tight text-foreground sm:text-5xl lg:text-6xl">
                                    Le suivi des infrastructures scolaires,
                                    simplement.
                                </h1>
                                <p className="mt-6 max-w-2xl text-lg leading-8 text-muted-foreground">
                                    Une plateforme centralisée pour consulter
                                    les établissements, préparer les rapports
                                    annuels et suivre leur avancement.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-3">
                                <Link
                                    href={auth.user ? dashboard() : login()}
                                    className="inline-flex items-center justify-center rounded-md bg-primary px-5 py-3 text-sm font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    {auth.user
                                        ? 'Ouvrir mon tableau de bord'
                                        : 'Se connecter'}
                                </Link>
                                {!auth.user && (
                                    <Link
                                        href={register()}
                                        className="inline-flex items-center justify-center rounded-md border border-border bg-card px-5 py-3 text-sm font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        Créer un compte
                                    </Link>
                                )}
                            </div>
                        </div>

                        <aside className="relative overflow-hidden rounded-3xl border border-border bg-card p-8 shadow-sm sm:p-10">
                            <div
                                aria-hidden="true"
                                className="pointer-events-none absolute -top-12 -right-12 size-40 rounded-full bg-primary/10 blur-2xl"
                            />
                            <div className="relative flex flex-col gap-6">
                                <div className="flex size-12 items-center justify-center rounded-xl bg-secondary text-secondary-foreground">
                                    <span className="size-5 rounded-full border-[5px] border-current" />
                                </div>
                                <div className="flex flex-col gap-3">
                                    <h2 className="text-2xl font-semibold tracking-tight">
                                        Un suivi clair, au même endroit
                                    </h2>
                                    <p className="leading-7 text-muted-foreground">
                                        Retrouvez les informations utiles à
                                        votre rôle et accompagnez le suivi des
                                        infrastructures scolaires et des
                                        rapports annuels.
                                    </p>
                                </div>
                                <ul className="flex flex-col gap-3 border-t border-border pt-5 text-sm">
                                    <li className="flex items-center gap-3">
                                        <span className="size-2 rounded-full bg-sidebar-primary" />
                                        Gestion des établissements
                                    </li>
                                    <li className="flex items-center gap-3">
                                        <span className="size-2 rounded-full bg-primary" />
                                        Suivi des rapports annuels
                                    </li>
                                    <li className="flex items-center gap-3">
                                        <span className="size-2 rounded-full bg-foreground" />
                                        Indicateurs et pilotage
                                    </li>
                                </ul>
                            </div>
                        </aside>
                    </section>
                </main>

                <footer className="border-t border-border">
                    <div className="mx-auto flex w-full max-w-7xl flex-col gap-1 px-4 py-5 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
                        <span>Mairie de Ouagadougou</span>
                        <span>
                            Système de Gestion et de Suivi des Infrastructures
                            Scolaires
                        </span>
                    </div>
                </footer>
            </div>
        </>
    );
}
