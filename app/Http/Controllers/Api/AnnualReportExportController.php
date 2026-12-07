<?php

namespace App\Http\Controllers\Api;

use App\Actions\AnnualReports\BuildAnnualReportExportDataAction;
use App\Http\Controllers\Controller;
use App\Models\AnnualReport;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html as WordHtml;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AnnualReportExportController extends Controller
{
    public function __construct(private BuildAnnualReportExportDataAction $buildExportData) {}

    public function pdf(AnnualReport $annualReport): StreamedResponse
    {
        $report = $this->viewableReport($annualReport);

        $filename = sprintf(
            'rapport-%s-%s-%s.pdf',
            $report->report_type->value,
            $report->school_year,
            $report->etablissement->code,
        );

        return response()->streamDownload(
            fn () => print (app('dompdf.wrapper')
                ->loadView('exports.annual-report', ['report' => $report])
                ->setPaper('a4', 'landscape')
                ->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function word(AnnualReport $annualReport): BinaryFileResponse
    {
        $report = $this->viewableReport($annualReport);
        $document = new PhpWord;
        $section = $document->addSection([
            'orientation' => 'landscape',
            'pageSizeW' => 16838,
            'pageSizeH' => 11906,
            'margin' => 720,
        ]);
        $html = view('exports.annual-report', ['report' => $report])->render();
        preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $body);
        $wordContent = preg_replace('/<br\s*\/?>/i', '<br/>', $body[1] ?? $html);
        WordHtml::addHtml($section, $wordContent ?? '', false, false);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sgsis-word-');
        abort_if($temporaryPath === false, 500);

        try {
            WordIOFactory::createWriter($document, 'Word2007')->save($temporaryPath);
        } catch (Throwable $exception) {
            @unlink($temporaryPath);
            throw $exception;
        }

        return response()->download($temporaryPath, $this->filename($report, 'docx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    public function excel(AnnualReport $annualReport): BinaryFileResponse
    {
        $report = $this->viewableReport($annualReport);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'sgsis-xlsx-');
        abort_if($temporaryPath === false, 500);

        $writer = new Writer;
        try {
            $writer->openToFile($temporaryPath);
            foreach ($report->data as $sectionName => $content) {
                $sheet = $writer->getCurrentSheet();
                $sheet->setName(substr(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $sectionName) ?: 'Rapport', 0, 31));
                $writer->addRow(Row::fromValues(['Établissement', $report->etablissement->nom]));
                $writer->addRow(Row::fromValues(['Code', $report->etablissement->code]));
                $writer->addRow(Row::fromValues(['Année scolaire', $report->school_year]));
                $writer->addRow(Row::fromValues(['Champ', 'Valeur']));
                foreach ($this->flatten($content) as [$field, $fieldValue]) {
                    $writer->addRow(Row::fromValues([$field, $fieldValue]));
                }
                if ($sectionName !== array_key_last($report->data)) {
                    $writer->addNewSheetAndMakeItCurrent();
                }
            }
            $writer->close();
        } catch (Throwable $exception) {
            @unlink($temporaryPath);
            throw $exception;
        }

        return response()->download($temporaryPath, $this->filename($report, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function viewableReport(AnnualReport $annualReport): AnnualReport
    {
        Gate::authorize('view', $annualReport);

        $report = $annualReport->loadMissing(['etablissement', 'creator']);
        $report->load(['events' => static fn ($query) => $query->where('action', 'approved_by_dgss')]);
        $report->data = $this->buildExportData->handle($report->data, $report->etablissement->type);

        return $report;
    }

    private function filename(AnnualReport $report, string $extension): string
    {
        return sprintf('rapport-%s-%s-%s.%s', $report->report_type->value, $report->school_year, $report->etablissement->code, $extension);
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function flatten(mixed $value, string $prefix = ''): array
    {
        if (! is_array($value) || $value === []) {
            return [[$prefix !== '' ? $prefix : 'Valeur', is_scalar($value) ? (string) $value : '']];
        }

        $rows = [];
        foreach ($value as $key => $nestedValue) {
            $field = $prefix === ''
                ? (string) $key
                : $prefix.'.'.(string) $key;
            if (is_array($nestedValue) && $nestedValue !== []) {
                array_push($rows, ...$this->flatten($nestedValue, $field));
            } else {
                $rows[] = [
                    $field,
                    is_scalar($nestedValue) ? (string) $nestedValue : '',
                ];
            }
        }

        return $rows;
    }
}
