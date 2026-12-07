@if (is_array($value) && $value !== [] && array_is_list($value) && is_array($value[0] ?? null))
    @php
        $columns = collect($value)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->flatMap(fn (array $row): array => array_keys($row))
            ->unique()
            ->values();
    @endphp
    <table class="report-table" border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:100%;">
        <thead><tr>
            @foreach ($columns as $column)
                <th style="background-color:#e9edf2;border:1px solid #888;padding:4px;text-align:left;">{{ $label($column) }}</th>
            @endforeach
        </tr></thead>
        <tbody>
            @foreach ($value as $row)
                @if (is_array($row))
                    <tr>
                        @foreach ($columns as $column)
                            <td style="border:1px solid #888;padding:4px;vertical-align:top;">
                                @include('exports.report-value', ['value' => $row[$column] ?? null, 'label' => $label])
                            </td>
                        @endforeach
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
@elseif (is_array($value) && $value !== [] && ! array_is_list($value))
    <table class="report-table" border="1" cellspacing="0" cellpadding="4" style="border-collapse:collapse;width:100%;">
        <tbody>
            @foreach ($value as $key => $nestedValue)
                <tr>
                    <th style="background-color:#e9edf2;border:1px solid #888;padding:4px;text-align:left;vertical-align:top;">{{ $label($key) }}</th>
                    <td style="border:1px solid #888;padding:4px;vertical-align:top;">
                        @include('exports.report-value', ['value' => $nestedValue, 'label' => $label])
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@elseif (is_array($value))
    <p>{{ collect($value)->map(fn (mixed $item): string => is_bool($item) ? ($item ? 'Oui' : 'Non') : (is_scalar($item) ? (string) $item : ''))->implode(', ') ?: '—' }}</p>
@elseif (is_bool($value))
    <p>{{ $value ? 'Oui' : 'Non' }}</p>
@elseif (is_scalar($value) && $value !== '')
    <p>{{ $value }}</p>
@else
    <p>—</p>
@endif
