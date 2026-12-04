<?php

namespace App\Actions;

use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

class ImportEtablissementsAction
{
    public function __construct(private RecordEtablissementEventAction $recordEvent) {}

    private const int MAX_ROWS = 1000;

    private const int MAX_ERRORS = 100;

    /**
     * @var list<string>
     */
    private const array HEADERS = [
        'code',
        'nom',
        'type',
        'statut',
        'arrondissement',
        'adresse',
        'latitude',
        'longitude',
        'telephone',
        'email',
        'actif',
    ];

    /**
     * @var list<string>
     */
    private const array REQUIRED_HEADERS = ['code', 'nom', 'type', 'statut'];

    /**
     * @return array{
     *     valid: bool,
     *     dry_run: bool,
     *     total_rows: int,
     *     created_count: int,
     *     error_count: int,
     *     errors: list<array{row: int|null, message: string}>,
     *     preview: list<array<string, mixed>>
     * }
     */
    public function handle(UploadedFile $file, User $actor, bool $dryRun): array
    {
        try {
            $rows = $this->readRows($file);
        } catch (Throwable) {
            return $this->result($dryRun, 0, [], 1, [[
                'row' => null,
                'message' => 'Le fichier est illisible ou son format n’est pas pris en charge.',
            ]]);
        }

        if ($rows === []) {
            return $this->result($dryRun, 0, [], 1, [[
                'row' => null,
                'message' => 'Le fichier ne contient aucune ligne d’en-tête.',
            ]]);
        }

        while ($rows !== [] && $this->isBlankRow($rows[0]['cells'])) {
            array_shift($rows);
        }

        if ($rows === []) {
            return $this->result($dryRun, 0, [], 1, [[
                'row' => null,
                'message' => 'Le fichier ne contient aucune ligne d’en-tête.',
            ]]);
        }

        $headerRow = array_shift($rows);
        $headers = array_map(
            static fn (mixed $value): string => is_scalar($value) ? mb_strtolower(trim((string) $value)) : '',
            $headerRow['cells'],
        );
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]) ?? $headers[0];
        }

        $errors = [];
        $errorCount = 0;
        $unknownHeaders = array_values(array_diff($headers, self::HEADERS));
        $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, $headers));

        if (count($headers) !== count(array_unique($headers))) {
            $this->addError($errors, $errorCount, null, 'Le fichier contient des en-têtes en double.');
        }
        if ($unknownHeaders !== []) {
            $this->addError($errors, $errorCount, null, 'En-têtes non reconnus : '.implode(', ', $unknownHeaders).'.');
        }
        if ($missingHeaders !== []) {
            $this->addError($errors, $errorCount, null, 'En-têtes obligatoires manquants : '.implode(', ', $missingHeaders).'.');
        }
        if ($unknownHeaders !== [] || $missingHeaders !== [] || count($headers) !== count(array_unique($headers))) {
            return $this->result($dryRun, count($rows), [], $errorCount, $errors);
        }

        $totalRows = count($rows);
        if ($totalRows > self::MAX_ROWS) {
            return $this->result($dryRun, $totalRows, [], 1, [[
                'row' => null,
                'message' => 'Le fichier dépasse la limite de '.self::MAX_ROWS.' établissements.',
            ]]);
        }

        if ($totalRows === 0) {
            return $this->result($dryRun, 0, [], 1, [[
                'row' => null,
                'message' => 'Le fichier ne contient aucun établissement à importer.',
            ]]);
        }

        /** @var list<array{row: int, attributes: array<string, mixed>}> $records */
        $records = [];
        /** @var array<string, list<int>> $rowNumbersByCode */
        $rowNumbersByCode = [];
        foreach ($rows as $row) {
            /** @var array<string, mixed> $record */
            $record = array_fill_keys(self::HEADERS, null);
            $hasUnlabeledValues = false;
            foreach (array_slice($row['cells'], count($headers)) as $extraCell) {
                if ($extraCell !== null && (! is_scalar($extraCell) || trim((string) $extraCell) !== '')) {
                    $hasUnlabeledValues = true;
                    break;
                }
            }

            if ($hasUnlabeledValues) {
                $this->addError($errors, $errorCount, $row['line'], 'La ligne contient des valeurs sans en-tête correspondant.');

                continue;
            }

            foreach ($headers as $index => $header) {
                $record[$header] = $this->normalizeCell($row['cells'][$index] ?? null);
            }
            $record['code'] = is_string($record['code']) ? trim($record['code']) : $record['code'];
            $record['nom'] = is_string($record['nom']) ? trim($record['nom']) : $record['nom'];
            $record['actif'] = $this->normalizeActive($record['actif']);

            $validator = Validator::make($record, [
                'code' => ['required', 'string', 'max:30'],
                'nom' => ['required', 'string', 'max:200'],
                'type' => ['required', Rule::in(['primaire', 'secondaire'])],
                'statut' => ['required', Rule::in(['public', 'prive'])],
                'arrondissement' => ['nullable', 'string', 'max:100'],
                'adresse' => ['nullable', 'string', 'max:255'],
                'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
                'telephone' => ['nullable', 'string', 'max:30'],
                'email' => ['nullable', 'email', 'max:255'],
                'actif' => ['nullable', 'boolean'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $this->addError($errors, $errorCount, $row['line'], $message);
                }

                continue;
            }

            $record['actif'] ??= true;
            $code = $record['code'] ?? null;
            if (! is_string($code)) {
                continue;
            }

            $records[] = ['row' => $row['line'], 'attributes' => $record];
            $rowNumbersByCode[$code][] = $row['line'];
        }

        foreach ($rowNumbersByCode as $code => $lineNumbers) {
            if (count($lineNumbers) > 1) {
                foreach ($lineNumbers as $lineNumber) {
                    $this->addError($errors, $errorCount, $lineNumber, "Le code administratif « {$code} » apparaît plusieurs fois dans le fichier.");
                }
            }
        }

        $existingCodes = Etablissement::query()
            ->whereIn('code', array_keys($rowNumbersByCode))
            ->pluck('code')
            ->all();
        foreach ($existingCodes as $code) {
            if (! is_string($code)) {
                continue;
            }

            foreach ($rowNumbersByCode[$code] ?? [] as $lineNumber) {
                $this->addError($errors, $errorCount, $lineNumber, "Le code administratif « {$code} » existe déjà.");
            }
        }

        $valid = $errorCount === 0;
        $preview = array_map(
            static fn (array $record): array => $record['attributes'],
            array_slice($records, 0, 10),
        );

        if (! $valid || $dryRun) {
            return $this->result($dryRun, $totalRows, $preview, $errorCount, $errors, $valid);
        }

        try {
            $createdCount = DB::transaction(function () use ($records, $actor): int {
                foreach ($records as $record) {
                    $etablissement = Etablissement::create($record['attributes']);
                    $changes = [];

                    foreach ($record['attributes'] as $field => $value) {
                        $changes[$field] = ['from' => null, 'to' => $value];
                    }

                    $this->recordEvent->handle($etablissement, $actor, 'created', $changes);
                }

                return count($records);
            });
        } catch (Throwable $exception) {
            report($exception);

            return $this->result(false, $totalRows, $preview, 1, [[
                'row' => null,
                'message' => 'Aucun établissement n’a été importé. Une erreur est survenue pendant l’enregistrement; vérifiez les codes et réessayez.',
            ]]);
        }

        return $this->result(false, $totalRows, $preview, 0, [], true, $createdCount);
    }

    /**
     * @return list<array{line: int, cells: list<mixed>}>
     */
    private function readRows(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw new \RuntimeException('Uploaded file path is unavailable.');
        }

        $extension = mb_strtolower($file->getClientOriginalExtension());
        if ($extension === 'csv') {
            $fileLines = file($path, FILE_IGNORE_NEW_LINES);
            $firstLine = is_array($fileLines) ? ($fileLines[0] ?? '') : '';
            $commaCount = count(str_getcsv($firstLine, ','));
            $semicolonCount = count(str_getcsv($firstLine, ';'));
            $delimiter = $semicolonCount > $commaCount ? ';' : ',';
            $reader = new CsvReader(new CsvOptions(false, $delimiter));
        } else {
            $reader = new XlsxReader;
        }

        $reader->open($path);
        $rows = [];
        $line = 0;

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $normalizedCells = array_values($row->toArray());
                    if (! $this->isBlankRow($normalizedCells)) {
                        $rows[] = ['line' => $line, 'cells' => $normalizedCells];
                    }

                    if (count($rows) > self::MAX_ROWS + 1) {
                        break 2;
                    }
                }

                break;
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }

    private function normalizeCell(mixed $value): string|bool|null
    {
        if ($value === null || is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    private function normalizeActive(string|bool|null $value): string|bool|null
    {
        if (is_string($value)) {
            return match (mb_strtolower($value)) {
                'oui', 'yes', 'true' => true,
                'non', 'no', 'false' => false,
                default => $value,
            };
        }

        return $value;
    }

    /**
     * @param  list<mixed>  $cells
     */
    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (is_array($cell) || is_object($cell)) {
                return false;
            }

            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{row: int|null, message: string}>  $errors
     */
    private function addError(array &$errors, int &$errorCount, ?int $row, string $message): void
    {
        $errorCount++;
        if (count($errors) < self::MAX_ERRORS) {
            $errors[] = ['row' => $row, 'message' => $message];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $preview
     * @param  list<array{row: int|null, message: string}>  $errors
     * @return array{
     *     valid: bool,
     *     dry_run: bool,
     *     total_rows: int,
     *     created_count: int,
     *     error_count: int,
     *     errors: list<array{row: int|null, message: string}>,
     *     preview: list<array<string, mixed>>
     * }
     */
    private function result(
        bool $dryRun,
        int $totalRows,
        array $preview,
        int $errorCount,
        array $errors,
        bool $valid = false,
        int $createdCount = 0,
    ): array {
        return [
            'valid' => $valid,
            'dry_run' => $dryRun,
            'total_rows' => $totalRows,
            'created_count' => $createdCount,
            'error_count' => $errorCount,
            'errors' => $errors,
            'preview' => $preview,
        ];
    }
}
