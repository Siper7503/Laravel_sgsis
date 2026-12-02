<?php

namespace App\Http\Controllers\Api;

use App\AnnualReportStatus;
use App\Http\Controllers\Controller;
use App\Models\AnnualReport;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualReportExportController extends Controller
{
    public function pdf(AnnualReport $annualReport): StreamedResponse
    {
        $report = $this->approvedReport($annualReport);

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
        $report = $this->approvedReport($annualReport);
        $document = new PhpWord;
        $section = $document->addSection();
        $section->addTitle('Rapport annuel scolaire — '.ucfirst($report->report_type->value), 1);
        $section->addText('Établissement : '.$report->etablissement->nom.' ('.$report->etablissement->code.')');
        $section->addText('Année scolaire : '.$report->school_year);

        foreach ($report->data as $key => $value) {
            $sectionTitle = str((string) $key)->replace('_', ' ')->headline()->toString();
            $section->addTitle($sectionTitle, 2);
            $section->addText(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '');
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sgsis-word-');
        abort_if($temporaryPath === false, 500);
        WordIOFactory::createWriter($document, 'Word2007')->save($temporaryPath);

        return response()->download($temporaryPath, $this->filename($report, 'docx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    public function excel(AnnualReport $annualReport): BinaryFileResponse
    {
        $report = $this->approvedReport($annualReport);
        $temporaryPath = tempnam(sys_get_temp_dir(), 'sgsis-xlsx-');
        abort_if($temporaryPath === false, 500);

        $writer = new Writer;
        $writer->openToFile($temporaryPath);
        foreach ($report->data as $sectionName => $content) {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName(substr(preg_replace('/[^A-Za-z0-9 _-]/', '', (string) $sectionName) ?: 'Rapport', 0, 31));
            $writer->addRow(Row::fromValues(['Établissement', $report->etablissement->nom]));
            $writer->addRow(Row::fromValues(['Code', $report->etablissement->code]));
            $writer->addRow(Row::fromValues(['Année scolaire', $report->school_year]));
            $writer->addRow(Row::fromValues(['Rubrique', (string) $sectionName]));
            $writer->addRow(Row::fromValues(['Données JSON', json_encode($content, JSON_UNESCAPED_UNICODE) ?: '']));
            if ($sectionName !== array_key_last($report->data)) {
                $writer->addNewSheetAndMakeItCurrent();
            }
        }
        $writer->close();

        return response()->download($temporaryPath, $this->filename($report, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function approvedReport(AnnualReport $annualReport): AnnualReport
    {
        Gate::authorize('view', $annualReport);
        abort_unless($annualReport->status === AnnualReportStatus::Approved, 404);

        return $annualReport->loadMissing(['etablissement', 'creator']);
    }

    private function filename(AnnualReport $report, string $extension): string
    {
        return sprintf('rapport-%s-%s-%s.%s', $report->report_type->value, $report->school_year, $report->etablissement->code, $extension);
    }
}
