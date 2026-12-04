<?php

namespace App\Http\Controllers\Api;

use App\Actions\RecordEtablissementEventAction;
use App\EtablissementType;
use App\Http\Controllers\Controller;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EtablissementAgentController extends Controller
{
    public function __construct(private RecordEtablissementEventAction $recordEvent) {}

    public function store(Request $request, Etablissement $etablissement, User $agent): JsonResponse
    {
        DB::transaction(function () use ($request, $etablissement, $agent): void {
            $etablissement = Etablissement::query()
                ->lockForUpdate()
                ->whereKey($etablissement->getKey())
                ->firstOrFail();
            $this->ensureAgentCanManageEstablishment($etablissement, $agent);

            if ($etablissement->agents()->whereKey($agent->getKey())->exists()) {
                return;
            }

            $etablissement->agents()->attach($agent->getKey());
            $this->recordEvent->handle($etablissement, $this->authenticatedActor($request), 'agent_assigned', [
                'agent' => ['from' => null, 'to' => [
                    'id' => $agent->getKey(),
                    'name' => $agent->name,
                ]],
            ]);
        });

        return response()->json([
            'message' => 'Agent affecte a l etablissement.',
        ], 201);
    }

    public function destroy(Request $request, Etablissement $etablissement, User $agent): JsonResponse
    {
        DB::transaction(function () use ($request, $etablissement, $agent): void {
            $etablissement = Etablissement::query()
                ->lockForUpdate()
                ->whereKey($etablissement->getKey())
                ->firstOrFail();
            $this->ensureAgentCanManageEstablishment($etablissement, $agent);

            if (! $etablissement->agents()->whereKey($agent->getKey())->exists()) {
                return;
            }

            $etablissement->agents()->detach($agent->getKey());
            $this->recordEvent->handle($etablissement, $this->authenticatedActor($request), 'agent_unassigned', [
                'agent' => ['from' => [
                    'id' => $agent->getKey(),
                    'name' => $agent->name,
                ], 'to' => null],
            ]);
        });

        return response()->json([
            'message' => 'Affectation de l agent retiree.',
        ]);
    }

    private function ensureAgentCanManageEstablishment(Etablissement $etablissement, User $user): void
    {
        $requiredFunction = match ($etablissement->type) {
            EtablissementType::Primaire => UserFunction::DirecteurEcole,
            EtablissementType::Secondaire => UserFunction::Proviseur,
        };

        if (
            $user->role !== UserRole::Agent
            || $user->organizational_function !== $requiredFunction
        ) {
            throw ValidationException::withMessages([
                'agent' => ['La fonction du compte Agent ne correspond pas au type d’etablissement.'],
            ]);
        }
    }

    private function authenticatedActor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
