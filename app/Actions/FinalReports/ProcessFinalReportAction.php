<?php

namespace App\Actions\FinalReports;

use App\FinalReportDataValidator;
use App\FinalReportSections;
use App\FinalReportStatus;
use App\Models\FinalReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessFinalReportAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(User $actor, array $data): FinalReport
    {
        return DB::transaction(function () use ($actor, $data): FinalReport {
            if (FinalReport::query()->where('school_year', FinalReportSections::SCHOOL_YEAR)->exists()) {
                throw ValidationException::withMessages([
                    'school_year' => ["Un rapport final existe déjà pour l'année scolaire ".FinalReportSections::SCHOOL_YEAR.'.'],
                ]);
            }

            $report = FinalReport::create([
                'created_by' => $actor->getKey(),
                'school_year' => FinalReportSections::SCHOOL_YEAR,
                'status' => FinalReportStatus::Draft,
                'form_version' => 1,
                'data' => $data,
            ]);

            $this->recordEvent($report, $actor, 'draft_created', null, FinalReportStatus::Draft);

            return $report;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(FinalReport $finalReport, User $actor, array $data): FinalReport
    {
        return DB::transaction(function () use ($finalReport, $actor, $data): FinalReport {
            $report = $this->lockReport($finalReport);

            if (! $report->status->canBeEditedByDse()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport final ne peut plus être modifié à cette étape.'],
                ]);
            }

            $report->update([
                'data' => $this->mergeReportData($report->data ?? [], $data),
            ]);
            $this->recordEvent($report, $actor, 'draft_updated', $report->status, $report->status);

            return $report;
        });
    }

    public function submitToDgss(FinalReport $finalReport, User $actor): FinalReport
    {
        return DB::transaction(function () use ($finalReport, $actor): FinalReport {
            $report = $this->lockReport($finalReport);

            if (! $report->status->canBeEditedByDse()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport final ne peut pas être transmis à la DGSS à cette étape.'],
                ]);
            }

            $errors = FinalReportDataValidator::submissionErrors($report->data ?? []);

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $this->transition(
                $report,
                $actor,
                FinalReportStatus::SubmittedToDgss,
                'submitted_to_dgss',
                attributes: ['submitted_at' => now()],
            );

            return $report;
        });
    }

    public function reviewByDgss(
        FinalReport $finalReport,
        User $actor,
        string $decision,
        ?string $comment,
    ): FinalReport {
        return DB::transaction(function () use ($finalReport, $actor, $decision, $comment): FinalReport {
            $report = $this->lockReport($finalReport);

            if (! $report->status->canBeReviewedByDgss()) {
                throw ValidationException::withMessages([
                    'status' => ["Ce rapport final n'est pas en attente de vérification par la DGSS."],
                ]);
            }

            $this->transition(
                $report,
                $actor,
                $decision === 'approve'
                    ? FinalReportStatus::Approved
                    : FinalReportStatus::ReturnedToDse,
                $decision === 'approve' ? 'approved_by_dgss' : 'returned_to_dse',
                $comment,
            );

            return $report;
        });
    }

    private function lockReport(FinalReport $finalReport): FinalReport
    {
        return FinalReport::query()
            ->lockForUpdate()
            ->whereKey($finalReport->getKey())
            ->firstOrFail();
    }

    /**
     * @param  array<string|int, mixed>  $existing
     * @param  array<string|int, mixed>  $incoming
     * @return array<string|int, mixed>
     */
    private function mergeReportData(array $existing, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            $existingValue = $existing[$key] ?? null;

            if (
                ! array_key_exists($key, $existing)
                || ! is_array($existingValue)
                || ! is_array($value)
                || array_is_list($existingValue)
                || array_is_list($value)
            ) {
                $existing[$key] = $value;

                continue;
            }

            $existing[$key] = $this->mergeReportData($existingValue, $value);
        }

        return $existing;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(
        FinalReport $report,
        User $actor,
        FinalReportStatus $newStatus,
        string $action,
        ?string $comment = null,
        array $attributes = [],
    ): void {
        $oldStatus = $report->status;
        $report->update(array_merge(['status' => $newStatus], $attributes));
        $this->recordEvent($report, $actor, $action, $oldStatus, $newStatus, $comment);
    }

    private function recordEvent(
        FinalReport $report,
        User $actor,
        string $action,
        ?FinalReportStatus $fromStatus,
        FinalReportStatus $toStatus,
        ?string $comment = null,
    ): void {
        $report->events()->create([
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'comment' => $comment,
        ]);
    }
}
