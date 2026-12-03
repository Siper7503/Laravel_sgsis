<?php

namespace App\Actions\AnnualReports;

use App\AnnualReportSections;
use App\AnnualReportStatus;
use App\AnnualReportType;
use App\EtablissementType;
use App\Models\AnnualReport;
use App\Models\AnnualReportDeadline;
use App\Models\Etablissement;
use App\Models\User;
use App\UserFunction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessAnnualReportAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createDraft(
        Etablissement $etablissement,
        User $actor,
        string $schoolYear,
        AnnualReportType $reportType,
        array $data,
    ): AnnualReport {
        return DB::transaction(function () use ($etablissement, $actor, $schoolYear, $reportType, $data): AnnualReport {
            $report = AnnualReport::create([
                'etablissement_id' => $etablissement->getKey(),
                'created_by' => $actor->getKey(),
                'school_year' => $schoolYear,
                'report_type' => $reportType,
                'form_version' => 1,
                'status' => AnnualReportStatus::Draft,
                'data' => $data,
            ]);

            $this->recordEvent($report, $actor, 'draft_created', null, AnnualReportStatus::Draft);

            return $report;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(AnnualReport $annualReport, User $actor, array $data): AnnualReport
    {
        return DB::transaction(function () use ($annualReport, $actor, $data): AnnualReport {
            $report = $this->lockReport($annualReport);

            if (! $report->status->canBeEditedByAgent()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport ne peut plus être modifié à cette étape.'],
                ]);
            }

            $report->update([
                'data' => $this->mergeReportData($report->data ?? [], $data),
            ]);
            $this->recordEvent($report, $actor, 'draft_updated', $report->status, $report->status);

            return $report;
        });
    }

    public function submitToDse(AnnualReport $annualReport, User $actor): AnnualReport
    {
        return DB::transaction(function () use ($annualReport, $actor): AnnualReport {
            $report = $this->lockReport($annualReport);

            if (! $report->status->canBeEditedByAgent()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport ne peut pas être soumis à cette étape.'],
                ]);
            }

            $this->ensureSubmissionSectionIsOpen($report);

            $missingSections = AnnualReportSections::missing(
                $report->data ?? [],
                $report->report_type,
                $report->etablissement->type,
                $report->etablissement->statut,
            );

            if ($missingSections !== []) {
                throw ValidationException::withMessages([
                    'data' => [
                        'Sections manquantes : '.implode(', ', $missingSections).'.',
                    ],
                ]);
            }

            if ($report->etablissement->type === EtablissementType::Primaire) {
                $submissionErrors = AnnualReportSections::submissionErrors(
                    $report->data ?? [],
                    $report->report_type,
                    $report->etablissement->type,
                    $report->etablissement->statut,
                );

                if ($submissionErrors !== []) {
                    throw ValidationException::withMessages($submissionErrors);
                }
            }

            if (
                $report->etablissement->type !== EtablissementType::Primaire
                && ! AnnualReportSections::hasValidStructure(
                    $report->data ?? [],
                    $report->report_type,
                    $report->etablissement->type,
                    $report->etablissement->statut,
                )
            ) {
                throw ValidationException::withMessages([
                    'data' => [
                        'Le rapport est incomplet ou contient des données incohérentes. Vérifiez ses rubriques avant de le soumettre.',
                    ],
                ]);
            }

            $this->transition(
                $report,
                $actor,
                AnnualReportStatus::SubmittedToDse,
                'submitted_to_dse',
            );

            return $report;
        });
    }

    public function reviewByDse(
        AnnualReport $annualReport,
        User $actor,
        string $decision,
        ?string $comment,
    ): AnnualReport {
        return DB::transaction(function () use ($annualReport, $actor, $decision, $comment): AnnualReport {
            $report = $this->lockReport($annualReport);

            if (! $report->status->canBeReviewedByDse()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport n’est pas en attente de vérification par la DSE.'],
                ]);
            }

            $this->transition(
                $report,
                $actor,
                $decision === 'forward'
                    ? AnnualReportStatus::SubmittedToDgss
                    : AnnualReportStatus::ReturnedToAgent,
                $decision === 'forward' ? 'forwarded_to_dgss' : 'returned_to_agent',
                $comment,
            );

            return $report;
        });
    }

    public function reviewByDgss(
        AnnualReport $annualReport,
        User $actor,
        string $decision,
        ?string $comment,
    ): AnnualReport {
        return DB::transaction(function () use ($annualReport, $actor, $decision, $comment): AnnualReport {
            $report = $this->lockReport($annualReport);

            if (! $report->status->canBeReviewedByDgss()) {
                throw ValidationException::withMessages([
                    'status' => ['Ce rapport n’est pas en attente de validation finale par la DGSS.'],
                ]);
            }

            $this->transition(
                $report,
                $actor,
                $decision === 'approve'
                    ? AnnualReportStatus::Approved
                    : AnnualReportStatus::ReturnedToDse,
                $decision === 'approve' ? 'approved_by_dgss' : 'returned_to_dse',
                $comment,
            );

            return $report;
        });
    }

    private function lockReport(AnnualReport $annualReport): AnnualReport
    {
        return AnnualReport::query()
            ->lockForUpdate()
            ->whereKey($annualReport->getKey())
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

    private function ensureSubmissionSectionIsOpen(AnnualReport $report): void
    {
        $agentFunction = match ($report->etablissement->type) {
            EtablissementType::Primaire => UserFunction::DirecteurEcole->value,
            EtablissementType::Secondaire => UserFunction::Proviseur->value,
        };

        $deadlineQuery = AnnualReportDeadline::query()
            ->where('is_active', true)
            ->where('school_year', $report->school_year)
            ->where('report_type', $report->report_type->value);

        $deadline = (clone $deadlineQuery)
            ->where('agent_function_scope', $agentFunction)
            ->lockForUpdate()
            ->first();

        $deadline ??= $deadlineQuery
            ->where('agent_function_scope', 'all_agents')
            ->lockForUpdate()
            ->first();

        if ($deadline === null) {
            throw ValidationException::withMessages([
                'deadline' => [
                    'La section de dépôt n’est pas activée pour cette année scolaire et ce type de rapport. Contactez un administrateur.',
                ],
            ]);
        }

        if (
            now()->greaterThan($deadline->due_at)
            && ! $deadline->is_submission_reopened
            && ! $this->wasSubmittedBeforeDeadline($report, $deadline)
        ) {
            throw ValidationException::withMessages([
                'deadline' => [
                    'La section de dépôt est fermée depuis le '.$deadline->due_at->format('d/m/Y à H:i').'. Contactez un administrateur pour sa réouverture.',
                ],
            ]);
        }
    }

    private function wasSubmittedBeforeDeadline(AnnualReport $report, AnnualReportDeadline $deadline): bool
    {
        return $report->status === AnnualReportStatus::ReturnedToAgent
            && $report->events()
                ->where('action', 'submitted_to_dse')
                ->where('created_at', '<=', $deadline->due_at)
                ->exists();
    }

    private function transition(
        AnnualReport $report,
        User $actor,
        AnnualReportStatus $newStatus,
        string $action,
        ?string $comment = null,
    ): void {
        $oldStatus = $report->status;
        $report->update(['status' => $newStatus]);
        $this->recordEvent($report, $actor, $action, $oldStatus, $newStatus, $comment);
    }

    private function recordEvent(
        AnnualReport $report,
        User $actor,
        string $action,
        ?AnnualReportStatus $fromStatus,
        AnnualReportStatus $toStatus,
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
