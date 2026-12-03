<?php

namespace App\Http\Controllers\Api;

use App\AnnualReportType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAnnualReportDeadlineRequest;
use App\Http\Requests\UpdateAnnualReportDeadlineRequest;
use App\Models\AnnualReportDeadline;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AnnualReportDeadlineController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AnnualReportDeadline::class);

        $validated = $request->validate([
            'school_year' => ['sometimes', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'report_type' => ['sometimes', Rule::enum(AnnualReportType::class)],
        ]);

        $query = AnnualReportDeadline::query()
            ->when(isset($validated['school_year']), fn ($query) => $query->where('school_year', $validated['school_year']))
            ->when(isset($validated['report_type']), fn ($query) => $query->where('report_type', $validated['report_type']))
            ->orderByDesc('school_year')
            ->orderBy('report_type')
            ->orderBy('agent_function_scope');

        if ($request->user()?->role === UserRole::Agent) {
            $function = $request->user()->organizational_function?->value;
            $query
                ->where('is_active', true)
                ->whereIn('agent_function_scope', array_filter(['all_agents', $function]));
        }

        return response()->json($query->paginate(20));
    }

    public function current(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'school_year' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'report_type' => ['required', Rule::enum(AnnualReportType::class)],
            'agent_function_scope' => [
                Rule::requiredIf($user->role !== UserRole::Agent),
                Rule::prohibitedIf($user->role === UserRole::Agent),
                Rule::in(['all_agents', 'proviseur', 'directeur_ecole']),
            ],
        ]);

        if ($user->role === UserRole::Agent) {
            $agentFunction = $user->organizational_function?->value;
            abort_unless(in_array($agentFunction, [UserFunction::Proviseur->value, UserFunction::DirecteurEcole->value], true), 403);
            $scopes = [$agentFunction, 'all_agents'];
        } else {
            $agentFunction = $validated['agent_function_scope'];
            $scopes = $agentFunction === 'all_agents' ? ['all_agents'] : [$agentFunction, 'all_agents'];
        }

        $deadline = AnnualReportDeadline::query()
            ->where('is_active', true)
            ->where('school_year', $validated['school_year'])
            ->where('report_type', $validated['report_type'])
            ->whereIn('agent_function_scope', $scopes)
            ->orderByRaw('CASE WHEN agent_function_scope = ? THEN 0 ELSE 1 END', [$agentFunction])
            ->first();

        return response()->json([
            'data' => $deadline,
            'is_overdue' => $deadline !== null && now()->greaterThan($deadline->due_at),
            'is_submission_open' => $deadline !== null
                && (
                    now()->lessThanOrEqualTo($deadline->due_at)
                    || $deadline->is_submission_reopened
                ),
        ]);
    }

    public function store(StoreAnnualReportDeadlineRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $userId = $request->user()->getKey();
        $isSubmissionReopened = filter_var($validated['is_submission_reopened'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $validated['is_submission_reopened'] = $isSubmissionReopened;

        $deadline = DB::transaction(function () use ($validated, $userId, $isSubmissionReopened): AnnualReportDeadline {
            $deadline = AnnualReportDeadline::create([
                ...$validated,
                'created_by' => $userId,
                'updated_by' => $userId,
                'submission_reopened_at' => $isSubmissionReopened ? now() : null,
                'submission_reopened_by' => $isSubmissionReopened ? $userId : null,
            ]);

            $changes = [];
            foreach ($this->auditSnapshot($deadline) as $field => $value) {
                $changes[$field] = ['from' => null, 'to' => $value];
            }

            $this->recordEvent($deadline, $userId, 'created', $changes);

            return $deadline;
        });

        return response()->json(['data' => $deadline], 201);
    }

    public function show(Request $request, AnnualReportDeadline $annualReportDeadline): JsonResponse
    {
        Gate::authorize('view', $annualReportDeadline);

        $response = ['data' => $annualReportDeadline];

        if (in_array($request->user()?->role, [UserRole::Admin, UserRole::Superadmin], true)) {
            $response['events'] = $annualReportDeadline->events()
                ->with('actor:id,name')
                ->get();
        }

        return response()->json($response);
    }

    public function update(
        UpdateAnnualReportDeadlineRequest $request,
        AnnualReportDeadline $annualReportDeadline,
    ): JsonResponse {
        $validated = $request->validated();
        $userId = $request->user()->getKey();
        $validated['updated_by'] = $userId;

        if (array_key_exists('is_submission_reopened', $validated)) {
            $isSubmissionReopened = filter_var($validated['is_submission_reopened'], FILTER_VALIDATE_BOOLEAN);
            $validated['is_submission_reopened'] = $isSubmissionReopened;
            $validated['submission_reopened_at'] = $isSubmissionReopened ? now() : null;
            $validated['submission_reopened_by'] = $isSubmissionReopened ? $userId : null;
        }

        $deadline = DB::transaction(function () use ($annualReportDeadline, $validated, $userId): AnnualReportDeadline {
            $deadline = AnnualReportDeadline::query()
                ->lockForUpdate()
                ->whereKey($annualReportDeadline->getKey())
                ->firstOrFail();
            $before = $this->auditSnapshot($deadline);

            $deadline->update($validated);
            $after = $this->auditSnapshot($deadline->refresh());
            $changes = [];

            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[$field] = ['from' => $before[$field], 'to' => $value];
                }
            }

            if ($changes !== []) {
                $this->recordEvent($deadline, $userId, $this->eventAction($changes), $changes);
            }

            return $deadline;
        });

        return response()->json(['data' => $deadline]);
    }

    /**
     * @return array<string, bool|string>
     */
    private function auditSnapshot(AnnualReportDeadline $deadline): array
    {
        return [
            'school_year' => $deadline->school_year,
            'report_type' => $deadline->report_type,
            'agent_function_scope' => $deadline->agent_function_scope,
            'due_at' => $deadline->due_at->toIso8601String(),
            'is_active' => $deadline->is_active,
            'is_submission_reopened' => $deadline->is_submission_reopened,
        ];
    }

    /**
     * @param  array<string, array{from: bool|string|null, to: bool|string}>  $changes
     */
    private function recordEvent(
        AnnualReportDeadline $deadline,
        int $actorId,
        string $action,
        array $changes,
    ): void {
        $deadline->events()->create([
            'actor_id' => $actorId,
            'action' => $action,
            'changes' => $changes,
        ]);
    }

    /**
     * @param  array<string, array{from: bool|string|null, to: bool|string}>  $changes
     */
    private function eventAction(array $changes): string
    {
        if (isset($changes['is_submission_reopened'])) {
            return $changes['is_submission_reopened']['to'] ? 'submission_reopened' : 'submission_closed';
        }

        if (isset($changes['is_active'])) {
            return $changes['is_active']['to'] ? 'activated' : 'deactivated';
        }

        return 'updated';
    }
}
