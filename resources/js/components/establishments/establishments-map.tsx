import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useHttp } from '@inertiajs/react';
import {
    Building2,
    LocateFixed,
    Map as MapIcon,
    MapPinned,
    RefreshCw,
    Satellite,
    School,
} from 'lucide-react';
import { map as establishmentsMap } from '@/actions/App/Http/Controllers/Api/EtablissementController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';

type EstablishmentType = 'primaire' | 'secondaire';
type EstablishmentStatus = 'public' | 'prive';
type MapView = 'plan' | 'satellite';

type MapEstablishment = {
    id: number;
    code: string;
    nom: string;
    type: EstablishmentType;
    statut: EstablishmentStatus | null;
    arrondissement: string | null;
    adresse: string | null;
    latitude: number;
    longitude: number;
};

type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
};

const TILE_URLS: Record<MapView, string> = {
    plan: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    satellite:
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
};

const typeLabels: Record<EstablishmentType, string> = {
    primaire: 'Primaire',
    secondaire: 'Secondaire',
};

const statusLabels: Record<EstablishmentStatus, string> = {
    public: 'Public',
    prive: 'Privé',
};

const MIN_ZOOM = 3;
const MAX_ZOOM = 19;
const TILE_SIZE = 256;

const longitudeToWorldX = (longitude: number, zoom: number): number =>
    ((longitude + 180) / 360) * TILE_SIZE * 2 ** zoom;

const latitudeToWorldY = (latitude: number, zoom: number): number => {
    const clampedLatitude = Math.max(Math.min(latitude, 85.05112878), -85.05112878);
    const radians = (clampedLatitude * Math.PI) / 180;

    return (
        ((1 -
            Math.log(Math.tan(radians) + 1 / Math.cos(radians)) / Math.PI) /
            2) *
        TILE_SIZE *
        2 ** zoom
    );
};

function tileUrls(
    view: MapView,
    centerLatitude: number,
    centerLongitude: number,
    zoom: number,
    width: number,
    height: number,
): Array<{ key: string; src: string; left: number; top: number }> {
    const tiles: Array<{ key: string; src: string; left: number; top: number }> = [];
    const worldTiles = 2 ** zoom;
    const centerWorldX = longitudeToWorldX(centerLongitude, zoom);
    const centerWorldY = latitudeToWorldY(centerLatitude, zoom);
    const offsetX = centerWorldX - width / 2;
    const offsetY = centerWorldY - height / 2;
    const minTileX = Math.floor(offsetX / TILE_SIZE) - 1;
    const maxTileX = Math.floor((offsetX + width) / TILE_SIZE) + 1;
    const minTileY = Math.max(
        0,
        Math.floor(offsetY / TILE_SIZE) - 1,
    );
    const maxTileY = Math.min(
        worldTiles - 1,
        Math.floor((offsetY + height) / TILE_SIZE) + 1,
    );

    for (let tileY = minTileY; tileY <= maxTileY; tileY += 1) {
        for (let tileX = minTileX; tileX <= maxTileX; tileX += 1) {
            const wrappedTileX = ((tileX % worldTiles) + worldTiles) % worldTiles;

            tiles.push({
                key: `${view}-${zoom}-${tileX}-${tileY}`,
                src: TILE_URLS[view]
                    .replace('{z}', String(zoom))
                    .replace('{x}', String(wrappedTileX))
                    .replace('{y}', String(tileY)),
                left: tileX * TILE_SIZE - offsetX,
                top: tileY * TILE_SIZE - offsetY,
            });
        }
    }

    return tiles;
}

export function EstablishmentsMap() {
    const [error, setError] = useState('');
    const [view, setView] = useState<MapView>('plan');
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [establishments, setEstablishments] = useState<MapEstablishment[]>([]);
    const [total, setTotal] = useState(0);
    const [tileError, setTileError] = useState(false);
    const [containerSize, setContainerSize] = useState({ width: 0, height: 0 });
    const [center, setCenter] = useState({ latitude: 12.37, longitude: -1.52 });
    const [zoom, setZoom] = useState(7);
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const hasAutoFittedRef = useRef(false);
    const dragState = useRef<{
        pointerId: number;
        startX: number;
        startY: number;
        centerX: number;
        centerY: number;
        zoom: number;
        moved: boolean;
    } | null>(null);
    const request = useHttp<Record<string, never>, Paginated<MapEstablishment>>(
        {},
    );

    const loadEstablishments = useCallback(async () => {
        setError('');
        const collected: MapEstablishment[] = [];
        let page = 1;
        let lastPage = 1;
        let totalCount = 0;

        try {
            do {
                const response = await request.get(
                    establishmentsMap.url({
                        query: { page, per_page: 500 },
                    }),
                    {
                        onHttpException: () =>
                            setError(
                                'La carte des établissements n’a pas pu être chargée.',
                            ),
                        onNetworkError: () =>
                            setError(
                                'Connexion impossible. Vérifie le serveur puis réessaie.',
                            ),
                    },
                );

                collected.push(...response.data);
                totalCount = response.total;
                lastPage = response.last_page;
                page += 1;
            } while (page <= lastPage);

            setEstablishments(collected);
            setTotal(totalCount);
        } catch {
            setEstablishments([]);
        }
    }, [request.get]);

    useEffect(() => {
        void loadEstablishments();
    }, [loadEstablishments]);

    useEffect(() => {
        setTileError(false);
    }, [view]);

    useEffect(() => {
        const element = mapContainerRef.current;
        if (!element) {
            return;
        }

        const updateSize = () => {
            setContainerSize({
                width: element.clientWidth,
                height: element.clientHeight,
            });
        };
        const onWheel = (event: WheelEvent) => {
            event.preventDefault();
            const direction = event.deltaY < 0 ? 1 : -1;

            setZoom((currentZoom) =>
                Math.max(
                    MIN_ZOOM,
                    Math.min(MAX_ZOOM, currentZoom + direction),
                ),
            );
        };
        const touchPoints = new Map<number, { x: number; y: number }>();
        let previousPinchDistance = 0;
        const onTouchPointerDown = (event: PointerEvent) => {
            if (event.pointerType === 'touch') {
                touchPoints.set(event.pointerId, {
                    x: event.clientX,
                    y: event.clientY,
                });
            }
        };
        const onTouchPointerMove = (event: PointerEvent) => {
            if (event.pointerType !== 'touch') {
                return;
            }
            touchPoints.set(event.pointerId, {
                x: event.clientX,
                y: event.clientY,
            });
            if (touchPoints.size !== 2) {
                return;
            }
            const [first, second] = [...touchPoints.values()];
            const distance = Math.hypot(
                first.x - second.x,
                first.y - second.y,
            );
            if (previousPinchDistance > 0) {
                const threshold = Math.max(previousPinchDistance * 0.15, 30);
                const direction =
                    distance - previousPinchDistance > threshold
                        ? 1
                        : previousPinchDistance - distance > threshold
                          ? -1
                          : 0;
                if (direction !== 0) {
                    setZoom((currentZoom) =>
                        Math.max(
                            MIN_ZOOM,
                            Math.min(MAX_ZOOM, currentZoom + direction),
                        ),
                    );
                    previousPinchDistance = distance;
                }
            } else {
                previousPinchDistance = distance;
            }
        };
        const onTouchPointerUp = (event: PointerEvent) => {
            if (event.pointerType === 'touch') {
                touchPoints.delete(event.pointerId);
                if (touchPoints.size < 2) {
                    previousPinchDistance = 0;
                }
            }
        };

        updateSize();
        const observer = new ResizeObserver(updateSize);
        observer.observe(element);
        element.addEventListener('wheel', onWheel, { passive: false });
        element.addEventListener('pointerdown', onTouchPointerDown);
        element.addEventListener('pointermove', onTouchPointerMove);
        element.addEventListener('pointerup', onTouchPointerUp);
        element.addEventListener('pointercancel', onTouchPointerUp);

        return () => {
            observer.disconnect();
            element.removeEventListener('wheel', onWheel);
            element.removeEventListener('pointerdown', onTouchPointerDown);
            element.removeEventListener('pointermove', onTouchPointerMove);
            element.removeEventListener('pointerup', onTouchPointerUp);
            element.removeEventListener('pointercancel', onTouchPointerUp);
        };
    }, []);

    const selectedEstablishment =
        establishments.find((establishment) => establishment.id === selectedId) ??
        null;

    const fitToEstablishments = useCallback(() => {
        if (establishments.length === 0) {
            setCenter({ latitude: 12.37, longitude: -1.52 });
            setZoom(7);
            return;
        }

        if (containerSize.width === 0 || containerSize.height === 0) {
            return;
        }

        const latitudes = establishments.map((establishment) => establishment.latitude);
        const longitudes = establishments.map((establishment) => establishment.longitude);
        const minLatitude = Math.min(...latitudes);
        const maxLatitude = Math.max(...latitudes);
        const minLongitude = Math.min(...longitudes);
        const maxLongitude = Math.max(...longitudes);
        const nextCenter = {
            latitude: (minLatitude + maxLatitude) / 2,
            longitude: (minLongitude + maxLongitude) / 2,
        };

        setCenter(nextCenter);
        if (establishments.length === 1) {
            setZoom(15);
            return;
        }

        const spanLatitude = Math.max(maxLatitude - minLatitude, 0.01);
        const spanLongitude = Math.max(maxLongitude - minLongitude, 0.01);
        const availableWidth = Math.max(containerSize.width - 80, TILE_SIZE);
        const availableHeight = Math.max(containerSize.height - 80, TILE_SIZE);
        const zoomForLongitude = Math.log2(
            (availableWidth * 360) / (spanLongitude * TILE_SIZE),
        );
        const zoomForLatitude = Math.log2(
            (availableHeight * 180) / (spanLatitude * TILE_SIZE),
        );

        setZoom(
            Math.max(
                MIN_ZOOM,
                Math.min(MAX_ZOOM, Math.floor(Math.min(zoomForLongitude, zoomForLatitude))),
            ),
        );
    }, [containerSize.height, containerSize.width, establishments]);

    useEffect(() => {
        if (
            establishments.length > 0 &&
            containerSize.width > 0 &&
            !hasAutoFittedRef.current
        ) {
            hasAutoFittedRef.current = true;
            fitToEstablishments();
        }
    }, [containerSize.width, fitToEstablishments, establishments.length]);

    const tiles = useMemo(() => {
        if (!containerSize.width || !containerSize.height) {
            return [];
        }

        return tileUrls(
            view,
            center.latitude,
            center.longitude,
            zoom,
            containerSize.width,
            containerSize.height,
        );
    }, [center.latitude, center.longitude, containerSize.height, containerSize.width, view, zoom]);

    const centerWorldX = longitudeToWorldX(center.longitude, zoom);
    const centerWorldY = latitudeToWorldY(center.latitude, zoom);

    function zoomBy(delta: number): void {
        setZoom((currentZoom) =>
            Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, currentZoom + delta)),
        );
    }

    function focusEstablishment(establishment: MapEstablishment): void {
        setSelectedId(establishment.id);
        setCenter({
            latitude: establishment.latitude,
            longitude: establishment.longitude,
        });
        setZoom((currentZoom) => Math.max(currentZoom, 14));
    }

    function handlePointerDown(event: React.PointerEvent<HTMLDivElement>): void {
        const target = event.target as HTMLElement;
        if (target.closest('button')) {
            return;
        }

        event.currentTarget.setPointerCapture(event.pointerId);
        dragState.current = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            centerX: centerWorldX,
            centerY: centerWorldY,
            zoom,
            moved: false,
        };
    }

    function handlePointerMove(event: React.PointerEvent<HTMLDivElement>): void {
        const drag = dragState.current;
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }

        const deltaX = event.clientX - drag.startX;
        const deltaY = event.clientY - drag.startY;
        if (Math.abs(deltaX) > 3 || Math.abs(deltaY) > 3) {
            drag.moved = true;
        }

        const dragZoom = drag.zoom;
        const nextWorldX = drag.centerX - deltaX;
        const nextWorldY = drag.centerY - deltaY;
        const nextLongitude =
            (nextWorldX / (TILE_SIZE * 2 ** dragZoom)) * 360 - 180;
        const nextLatitudeRadians =
            Math.atan(
                Math.sinh(
                    Math.PI *
                        (1 -
                            (2 * nextWorldY) /
                                (TILE_SIZE * 2 ** dragZoom)),
                ),
            );

        setCenter({
            latitude: Math.max(
                Math.min((nextLatitudeRadians * 180) / Math.PI, 85),
                -85,
            ),
            longitude: Math.max(Math.min(nextLongitude, 180), -180),
        });
    }

    function handlePointerUp(event: React.PointerEvent<HTMLDivElement>): void {
        if (dragState.current?.pointerId === event.pointerId) {
            dragState.current = null;
        }
    }

    return (
        <section id="cartographie" className="flex flex-col gap-5 px-4 py-6">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-xl font-semibold">Cartographie</h2>
                    <p className="text-sm text-muted-foreground">
                        Localisation des établissements recensés à partir de leurs
                        coordonnées.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary" className="h-9 px-3 text-sm">
                        <Building2 />
                        {total} établissement{total === 1 ? '' : 's'}
                    </Badge>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => void loadEstablishments()}
                        disabled={request.processing}
                    >
                        {request.processing ? <Spinner /> : <RefreshCw />}
                        Actualiser
                    </Button>
                </div>
            </div>

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}

            <Card className="overflow-hidden py-0">
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3 border-b py-4">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <MapPinned />
                            Carte des établissements
                        </CardTitle>
                        <CardDescription>
                            Déplacez la carte, zoomez et sélectionnez un marqueur
                            pour afficher les informations de l’établissement.
                        </CardDescription>
                    </div>
                    <div
                        role="group"
                        aria-label="Mode d’affichage de la carte"
                        className="inline-flex rounded-md border border-input bg-background p-1 shadow-xs"
                    >
                        <Button
                            type="button"
                            size="sm"
                            variant={view === 'plan' ? 'default' : 'ghost'}
                            aria-pressed={view === 'plan'}
                            onClick={() => setView('plan')}
                            className="rounded-sm"
                        >
                            <MapIcon />
                            Plan
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={view === 'satellite' ? 'default' : 'ghost'}
                            aria-pressed={view === 'satellite'}
                            onClick={() => setView('satellite')}
                            className="rounded-sm"
                        >
                            <Satellite />
                            Satellite
                        </Button>
                    </div>
                </CardHeader>

                <CardContent className="p-0">
                    <div className="grid lg:grid-cols-[minmax(0,1fr)_20rem]">
                        <div
                            ref={mapContainerRef}
                            className="relative h-[32rem] min-h-[26rem] w-full touch-none overflow-hidden bg-muted select-none"
                            onPointerDown={handlePointerDown}
                            onPointerMove={handlePointerMove}
                            onPointerUp={handlePointerUp}
                            onPointerCancel={handlePointerUp}
                            aria-label="Carte interactive des établissements"
                        >
                            {tiles.map((tile) => (
                                <img
                                    key={tile.key}
                                    src={tile.src}
                                    alt=""
                                    draggable={false}
                                    onError={() => setTileError(true)}
                                    className="pointer-events-none absolute max-w-none select-none"
                                    style={{
                                        left: tile.left,
                                        top: tile.top,
                                        width: TILE_SIZE,
                                        height: TILE_SIZE,
                                    }}
                                />
                            ))}

                            {establishments.map((establishment) => {
                                const worldX = longitudeToWorldX(
                                    establishment.longitude,
                                    zoom,
                                );
                                const worldY = latitudeToWorldY(
                                    establishment.latitude,
                                    zoom,
                                );
                                const left = worldX - centerWorldX + containerSize.width / 2;
                                const top = worldY - centerWorldY + containerSize.height / 2;
                                const isSelected = selectedId === establishment.id;

                                return (
                                    <button
                                        key={establishment.id}
                                        type="button"
                                        onClick={() => focusEstablishment(establishment)}
                                        className={`absolute z-10 -translate-x-1/2 -translate-y-full rounded-full p-1 transition-transform focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                            isSelected ? 'scale-125' : 'hover:scale-110'
                                        }`}
                                        style={{ left, top }}
                                        aria-label={`Afficher ${establishment.nom}`}
                                        title={establishment.nom}
                                    >
                                        <span
                                            className={`flex size-8 items-center justify-center rounded-full border-2 border-white shadow-lg ${
                                                isSelected
                                                    ? 'bg-accent-foreground text-white'
                                                    : 'bg-primary text-primary-foreground'
                                            }`}
                                        >
                                            <School className="size-4" />
                                        </span>
                                    </button>
                                );
                            })}

                            {!request.processing && establishments.length === 0 && (
                                <div className="absolute inset-0 flex items-center justify-center p-6">
                                    <div className="max-w-sm rounded-lg border bg-card p-4 text-center text-sm text-muted-foreground shadow-sm">
                                        Aucun établissement géolocalisé n’est disponible
                                        pour votre périmètre.
                                    </div>
                                </div>
                            )}

                            {request.processing && establishments.length === 0 && (
                                <div className="absolute inset-0 flex items-center justify-center bg-background/50">
                                    <Spinner className="size-6" />
                                </div>
                            )}

                            {tileError && (
                                <div className="absolute inset-x-0 top-3 z-20 mx-auto w-fit max-w-[calc(100%-5rem)] rounded-md border bg-card px-3 py-2 text-xs text-muted-foreground shadow-sm">
                                    Les tuiles cartographiques n’ont pas pu être chargées.
                                    Les marqueurs restent positionnés à partir des
                                    coordonnées enregistrées.
                                </div>
                            )}

                            <div className="absolute top-3 left-3 z-20 flex flex-col gap-1">
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="secondary"
                                    onClick={() => zoomBy(1)}
                                    aria-label="Zoomer"
                                >
                                    +
                                </Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="secondary"
                                    onClick={() => zoomBy(-1)}
                                    aria-label="Dézoomer"
                                >
                                    −
                                </Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="secondary"
                                    onClick={fitToEstablishments}
                                    aria-label="Afficher tous les établissements"
                                >
                                    <LocateFixed />
                                </Button>
                            </div>

                            <div className="absolute right-2 bottom-2 z-20 rounded bg-background/85 px-2 py-1 text-[10px] text-muted-foreground shadow-xs">
                                {view === 'plan'
                                    ? '© OpenStreetMap contributors'
                                    : '© Esri satellite imagery'}
                            </div>
                        </div>

                        <aside className="flex max-h-[32rem] flex-col border-t lg:border-t-0 lg:border-l">
                            <div className="border-b px-4 py-3">
                                <h3 className="text-sm font-semibold">
                                    Établissements géolocalisés
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    Sélectionnez un établissement pour le centrer sur la
                                    carte.
                                </p>
                            </div>

                            <div className="flex-1 overflow-y-auto p-2">
                                {establishments.length === 0 ? (
                                    <p className="p-3 text-sm text-muted-foreground">
                                        Aucun établissement à afficher.
                                    </p>
                                ) : (
                                    <ul className="flex flex-col gap-1">
                                        {establishments.map((establishment) => (
                                            <li key={establishment.id}>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        focusEstablishment(establishment)
                                                    }
                                                    className={`w-full rounded-md px-3 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                                        selectedId === establishment.id
                                                            ? 'bg-accent text-accent-foreground'
                                                            : 'hover:bg-muted'
                                                    }`}
                                                >
                                                    <span className="block truncate text-sm font-medium">
                                                        {establishment.nom}
                                                    </span>
                                                    <span className="block truncate text-xs text-muted-foreground">
                                                        {establishment.code}
                                                        {establishment.arrondissement
                                                            ? ` · ${establishment.arrondissement}`
                                                            : ''}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </aside>
                    </div>
                </CardContent>
            </Card>

            {selectedEstablishment && (
                <Card>
                    <CardHeader>
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <School />
                            {selectedEstablishment.nom}
                            <Badge variant="outline">
                                {typeLabels[selectedEstablishment.type]}
                            </Badge>
                            {selectedEstablishment.statut && (
                                <Badge variant="secondary">
                                    {statusLabels[selectedEstablishment.statut]}
                                </Badge>
                            )}
                        </CardTitle>
                        <CardDescription>
                            {selectedEstablishment.adresse ??
                                selectedEstablishment.arrondissement ??
                                'Adresse non renseignée'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-3 text-sm sm:grid-cols-3">
                        <div>
                            <span className="block text-xs text-muted-foreground">
                                Code
                            </span>
                            <span className="font-medium">
                                {selectedEstablishment.code}
                            </span>
                        </div>
                        <div>
                            <span className="block text-xs text-muted-foreground">
                                Latitude
                            </span>
                            <span className="font-medium">
                                {selectedEstablishment.latitude.toFixed(6)}
                            </span>
                        </div>
                        <div>
                            <span className="block text-xs text-muted-foreground">
                                Longitude
                            </span>
                            <span className="font-medium">
                                {selectedEstablishment.longitude.toFixed(6)}
                            </span>
                        </div>
                    </CardContent>
                </Card>
            )}
        </section>
    );
}
