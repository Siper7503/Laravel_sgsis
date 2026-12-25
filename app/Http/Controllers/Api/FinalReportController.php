<?php

namespace App\Http\Controllers\Api;

use App\Actions\FinalReports\ProcessFinalReportAction;
use App\FinalReportSections;
use App\FinalReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewFinalReportRequest;
use App\Http\Requests\StoreFinalReportRequest;
use App\Http\Requests\SubmitFinalReportRequest;
use App\Http\Requests\UpdateFinalReportRequest;
use App\Models\FinalReport;
use App\Models\User;
use App\UserFunction;
use App\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FinalReportController extends Controller
{
    public function current(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', FinalReport::class);

        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $query = FinalReport::query()
            ->where('school_year', FinalReportSections::SCHOOL_YEAR)
            ->with($this->relations());

        if (
            $user->role === UserRole::Admin
            && $user->organizational_function === UserFunction::DirecteurDgss
        ) {
            $query->whereIn('status', array_map(
                static fn (FinalReportStatus $status): string => $status->value,
                FinalReportStatus::visibleToDgss(),
            ));
        }

        return response()->json([
            'data' => $query->first(),
            'template' => FinalReportSections::template(),
        ]);
    }

    public function store(
        StoreFinalReportRequest $request,
        ProcessFinalReportAction $processFinalReport,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $data = $request->validated('data');

        if (! is_array($data)) {
            abort(422);
        }

        $report = $processFinalReport->createDraft($actor, $data);

        return response()->json([
            'data' => $this->loadRelations($report),
        ], 201);
    }

    public function show(FinalReport $finalReport): JsonResponse
    {
        Gate::authorize('view', $finalReport);

        return response()->json([
            'data' => $this->loadRelations($finalReport),
        ]);
    }

    public function update(
        UpdateFinalReportRequest $request,
        FinalReport $finalReport,
        ProcessFinalReportAction $processFinalReport,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $data = $request->validated('data');

        if (! is_array($data)) {
            abort(422);
        }

        $report = $processFinalReport->updateDraft($finalReport, $actor, $data);

        return response()->json([
            'data' => $this->loadRelations($report),
        ]);
    }

    public function submit(
        SubmitFinalReportRequest $request,
        FinalReport $finalReport,
        ProcessFinalReportAction $processFinalReport,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $report = $processFinalReport->submitToDgss($finalReport, $actor);

        return response()->json([
            'data' => $this->loadRelations($report),
        ]);
    }

    public function reviewByDgss(
        ReviewFinalReportRequest $request,
        FinalReport $finalReport,
        ProcessFinalReportAction $processFinalReport,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $comment = $request->validated('comment');
        $decision = $request->validated('decision');

        if (! is_string($decision)) {
            abort(422);
        }

        $report = $processFinalReport->reviewByDgss(
            $finalReport,
            $actor,
            $decision,
            is_string($comment) ? $comment : null,
        );

        return response()->json([
            'data' => $this->loadRelations($report),
        ]);
    }

    private function loadRelations(FinalReport $finalReport): FinalReport
    {
        return $finalReport->load($this->relations());
    }

    /**
     * @return array<int, string>
     */
    private function relations(): array
    {
        return [
            'creator:id,name,role,organizational_function',
            'events.actor:id,name,role,organizational_function',
        ];
    }
}
