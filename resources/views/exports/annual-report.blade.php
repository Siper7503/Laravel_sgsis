<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #202124; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        h2 { font-size: 14px; margin-top: 22px; border-bottom: 1px solid #777; padding-bottom: 4px; }
        h3 { font-size: 11px; margin-top: 14px; }
        .meta { color: #555; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin: 8px 0 14px; }
        th, td { border: 1px solid #aaa; padding: 5px; text-align: left; vertical-align: top; }
        th { background: #eee; }
        .empty { color: #777; font-style: italic; }
    </style>
</head>
<body>
    <h1>Rapport annuel scolaire — {{ ucfirst($report->report_type->value) }}</h1>
    <div class="meta">
        Établissement : {{ $report->etablissement->nom }} ({{ $report->etablissement->code }})<br>
        Année scolaire : {{ $report->school_year }}<br>
        Type : {{ $report->etablissement->type->value }} — Statut : approuvé<br>
        Créé par : {{ $report->creator->name }} — Approuvé le : {{ $report->events->first()?->created_at?->format('d/m/Y H:i') ?? 'Date indisponible' }}
    </div>

    @foreach ($report->data as $section => $content)
        <h2>{{ str($section)->replace('_', ' ')->headline() }}</h2>
        @if (is_array($content) && $content !== [])
            @foreach ($content as $subsection => $rows)
                @if (is_array($rows))
                    <h3>{{ is_string($subsection) ? str($subsection)->replace('_', ' ')->headline() : 'Données' }}</h3>
                    @if ($rows !== [] && array_is_list($rows) && is_array($rows[0] ?? null))
                        @php
                            $columns = collect($rows)
                                ->filter(fn (mixed $row): bool => is_array($row))
                                ->flatMap(fn (array $row): array => array_keys($row))
                                ->unique()
                                ->values();
                        @endphp
                        <table>
                            <thead><tr>
                                @foreach ($columns as $column)
                                    <th>{{ str((string) $column)->replace('_', ' ')->headline() }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr>
                                        @foreach ($columns as $column)
                                            <td>{{ is_scalar($row[$column] ?? null) ? (string) $row[$column] : json_encode($row[$column] ?? null, JSON_UNESCAPED_UNICODE) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <table>
                            <tbody>
                                @foreach ($rows as $key => $value)
                                    <tr>
                                        <th>{{ is_string($key) ? str($key)->replace('_', ' ')->headline() : 'Valeur' }}</th>
                                        <td>{{ is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                @else
                    <p><strong>{{ is_string($subsection) ? str($subsection)->replace('_', ' ')->headline() : 'Valeur' }} :</strong> {{ is_scalar($rows) ? (string) $rows : json_encode($rows, JSON_UNESCAPED_UNICODE) }}</p>
                @endif
            @endforeach
        @else
            <p class="empty">Aucune donnée renseignée.</p>
        @endif
    @endforeach
</body>
</html>
