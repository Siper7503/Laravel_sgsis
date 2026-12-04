<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecordEtablissementEventAction;
use App\EtablissementType;
use App\Http\Controllers\Controller;
use App\Models\Etablissement;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EtablissementController extends Controller
{
    public function __construct(private RecordEtablissementEventAction $recordEvent) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Etablissement::class);

        $query = Etablissement::query()->orderBy('nom');

        if ($request->user()->role === UserRole::Agent) {
            $query->whereHas('agents', function (Builder $query) use ($request): void {
                $query->whereKey($request->user()->getKey());
            });
        } elseif ($request->user()->role === UserRole::Usager) {
            $query->where('actif', true);
        }

        return response()->json($query->paginate(20));
    }

    public function map(Request $request): JsonResponse
    {
        Gate::authorize('viewMap', Etablissement::class);

        $validated = $request->validate([
            'q' => ['sometimes', 'string', 'max:200'],
            'arrondissement' => ['sometimes', 'string', 'max:100'],
            'type' => ['sometimes', Rule::enum(EtablissementType::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ]);

        $user = $request->user();
        $query = Etablissement::query()
            ->select([
                'id',
                'code',
                'nom',
                'type',
                'statut',
                'arrondissement',
                'adresse',
                'latitude',
                'longitude',
            ])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');

        if ($user->role === UserRole::Agent) {
            $query->whereHas('agents', function (Builder $agents) use ($user): void {
                $agents->whereKey($user->getKey());
            });
        } elseif ($user->role === UserRole::Usager) {
            $query->where('actif', true);
        }

        $query
            ->when(
                isset($validated['q']),
                fn (Builder $query) => $query->whereRaw(
                    'LOWER(nom) LIKE ?',
                    ['%'.mb_strtolower($validated['q']).'%'],
                ),
            )
            ->when(
                isset($validated['arrondissement']),
                fn (Builder $query) => $query->where('arrondissement', $validated['arrondissement']),
            )
            ->when(
                isset($validated['type']),
                fn (Builder $query) => $query->where('type', $validated['type']),
            )
            ->orderBy('nom');

        return response()->json($query->paginate($validated['per_page'] ?? 100));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Etablissement::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:etablissements,code'],
            'nom' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(['primaire', 'secondaire'])],
            'statut' => ['required', Rule::in(['public', 'prive'])],
            'arrondissement' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'numeric', 'between:-180,180'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $etablissement = DB::transaction(function () use ($validated, $request): Etablissement {
            $etablissement = Etablissement::create($validated);
            $changes = [];

            foreach ($validated as $field => $value) {
                $changes[$field] = ['from' => null, 'to' => $value];
            }

            $this->recordEvent->handle($etablissement, $this->authenticatedActor($request), 'created', $changes);

            return $etablissement;
        });

        return response()->json([
            'message' => 'Etablissement cree avec succes.',
            'data' => $etablissement,
        ], 201);
    }

    public function show(Request $request, Etablissement $etablissement): JsonResponse
    {
        $this->hideUnassignedEstablishmentFromAgent($request->user(), $etablissement);
        Gate::authorize('view', $etablissement);

        return response()->json($etablissement);
    }

    public function update(Request $request, Etablissement $etablissement): JsonResponse
    {
        $this->hideUnassignedEstablishmentFromAgent($request->user(), $etablissement);
        Gate::authorize('update', $etablissement);

        if ($request->user()->role === UserRole::Agent) {
            abort_unless(
                array_diff($request->keys(), ['adresse', 'telephone', 'email']) === [],
                403,
                'Un agent peut uniquement modifier les coordonnées de contact de son établissement.',
            );
        }

        if ($request->exists('latitude') || $request->exists('longitude')) {
            Gate::authorize('updateLocation', $etablissement);
        }

        if (
            $request->filled('statut')
            && $etablissement->statut !== null
            && $request->input('statut') !== $etablissement->statut
            && $etablissement->annualReports()->exists()
        ) {
            return response()->json([
                'message' => 'Le statut ne peut pas être modifié après la création de rapports annuels.',
            ], 409);
        }

        $validated = $request->validate([
            'code' => [
                'sometimes', 'required', 'string', 'max:30',
                Rule::unique('etablissements', 'code')->ignore($etablissement->id),
            ],
            'nom' => ['sometimes', 'required', 'string', 'max:200'],
            'type' => ['sometimes', 'required', Rule::in(['primaire', 'secondaire'])],
            'statut' => ['sometimes', 'required', Rule::in(['public', 'prive'])],
            'arrondissement' => ['nullable', 'string', 'max:100'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude', 'numeric', 'between:-180,180'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $etablissement = DB::transaction(function () use ($etablissement, $validated, $request): Etablissement {
            $etablissement = Etablissement::query()
                ->lockForUpdate()
                ->whereKey($etablissement->getKey())
                ->firstOrFail();
            /** @var array<string, mixed> $before */
            $before = [];

            foreach (array_keys($validated) as $key) {
                $field = (string) $key;
                $before[$field] = $etablissement->getAttribute($field);
            }

            $etablissement->update($validated);
            $etablissement->refresh();
            /** @var array<string, mixed> $changes */
            $changes = [];

            foreach (array_keys($validated) as $key) {
                $field = (string) $key;
                $after = $etablissement->getAttribute($field);
                if ($before[$field] !== $after) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $after];
                }
            }

            if ($changes !== []) {
                $action = match (true) {
                    array_key_exists('actif', $changes) => $changes['actif']['to'] ? 'activated' : 'deactivated',
                    array_key_exists('latitude', $changes) || array_key_exists('longitude', $changes) => 'location_updated',
                    default => 'updated',
                };

                $this->recordEvent->handle($etablissement, $this->authenticatedActor($request), $action, $changes);
            }

            return $etablissement;
        });

        return response()->json([
            'message' => 'Etablissement mis a jour avec succes.',
            'data' => $etablissement->fresh(),
        ]);
    }

    public function destroy(Request $request, Etablissement $etablissement): JsonResponse
    {
        $this->hideUnassignedEstablishmentFromAgent($request->user(), $etablissement);
        Gate::authorize('delete', $etablissement);

        if ($etablissement->annualReports()->exists()) {
            return response()->json([
                'message' => 'Cet établissement ne peut pas être supprimé, car il possède des rapports annuels. Désactivez-le pour conserver son historique.',
            ], 409);
        }

        DB::transaction(function () use ($etablissement, $request): void {
            $etablissement = Etablissement::query()
                ->lockForUpdate()
                ->whereKey($etablissement->getKey())
                ->firstOrFail();

            $this->recordEvent->handle($etablissement, $this->authenticatedActor($request), 'deleted');
            $etablissement->delete();
        });

        return response()->json([
            'message' => 'Etablissement supprime avec succes.',
        ]);
    }

    private function hideUnassignedEstablishmentFromAgent(
        User $user,
        Etablissement $etablissement,
    ): void {
        if (
            $user->role === UserRole::Agent
            && ! $user->etablissements()->whereKey($etablissement->getKey())->exists()
        ) {
            abort(404);
        }
    }

    private function authenticatedActor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
