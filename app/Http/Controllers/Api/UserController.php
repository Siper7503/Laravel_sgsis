<?php

namespace App\Http\Controllers\Api;

use App\Actions\ChangeUserAccessAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserAccessRequest;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $manageableRoles = array_map(
            static fn (UserRole $role): string => $role->value,
            $actor->role->manageableRoles(),
        );
        $manageableFunctions = collect($actor->role->manageableRoles())
            ->flatMap(static fn (UserRole $role) => $role->assignableFunctions())
            ->map(static fn (UserFunction $function): string => $function->value)
            ->unique()
            ->values()
            ->all();

        $validated = $request->validate([
            'role' => ['sometimes', Rule::in($manageableRoles)],
            'organizational_function' => ['sometimes', Rule::in($manageableFunctions)],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = User::query()
            ->select(['id', 'name', 'email', 'role', 'organizational_function', 'is_active', 'created_at'])
            ->whereIn('role', $manageableRoles)
            ->when(isset($validated['role']), fn ($query) => $query->where('role', $validated['role']))
            ->when(
                isset($validated['organizational_function']),
                fn ($query) => $query->where('organizational_function', $validated['organizational_function']),
            )
            ->when(isset($validated['is_active']), fn ($query) => $query->where('is_active', $validated['is_active']))
            ->orderBy('name')
            ->orderBy('id');

        return response()->json($query->paginate($validated['per_page'] ?? 20));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $user = DB::transaction(function () use ($validated, $actor): User {
            $user = new User;
            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Str::random(64),
                'role' => UserRole::from($validated['role']),
                'organizational_function' => isset($validated['organizational_function'])
                    ? UserFunction::from($validated['organizational_function'])
                    : null,
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();

            $user->accessEvents()->create([
                'actor_id' => $actor->getKey(),
                'action' => 'created',
                'reason' => 'Compte cree par l administration.',
                'changes' => [
                    'role' => ['from' => null, 'to' => $user->role->value],
                    'organizational_function' => [
                        'from' => null,
                        'to' => $user->organizational_function?->value,
                    ],
                    'is_active' => ['from' => null, 'to' => true],
                ],
                'created_at' => now(),
            ]);

            return $user;
        });

        Password::sendResetLink(['email' => $user->email]);

        return response()->json([
            'message' => 'Compte cree et active. Un lien de definition du mot de passe a ete envoye.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'organizational_function' => $user->organizational_function?->value,
                'is_active' => $user->is_active,
            ],
        ], 201);
    }

    public function updateAccess(
        UpdateUserAccessRequest $request,
        User $user,
        ChangeUserAccessAction $changeUserAccess,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $updatedUser = $changeUserAccess->handle(
            $actor,
            $user,
            $request->boolean('is_active'),
            $request->validated('reason'),
        );

        return response()->json([
            'message' => $updatedUser->is_active ? 'Compte reactive.' : 'Compte suspendu.',
            'data' => [
                'id' => $updatedUser->id,
                'name' => $updatedUser->name,
                'email' => $updatedUser->email,
                'role' => $updatedUser->role->value,
                'organizational_function' => $updatedUser->organizational_function?->value,
                'is_active' => $updatedUser->is_active,
            ],
        ]);
    }

    public function accessEvents(Request $request, User $user): JsonResponse
    {
        Gate::authorize('viewAccessEvents', $user);

        return response()->json([
            'data' => $user->accessEvents()
                ->with('actor:id,name,role,organizational_function')
                ->latest('created_at')
                ->paginate(50),
        ]);
    }
}
