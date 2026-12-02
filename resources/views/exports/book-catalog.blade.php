<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Library Book Catalog</title>
    <style>
        @page { margin: 28px 30px 40px; }
        /* DejaVu Sans ships with dompdf and covers ñ, é and other accented letters. */
        body { font-family: 'DejaVu Sans', sans-serif; color: #1f2937; font-size: 9px; }
        h1 { color: #800000; font-size: 17px; margin: 0 0 4px; border-bottom: 3px solid #FFC72C; padding-bottom: 6px; }
        .meta { color: #6b7280; font-size: 9px; margin: 0 0 12px; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; } /* repeat the header on every page */
        th { background: #800000; color: #fff; padding: 6px 7px; text-align: left; font-weight: bold; font-size: 8.5px; }
        td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        tr:nth-child(even) td { background: #f9fafb; }
        tr { page-break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; white-space: nowrap; }
        .empty { padding: 24px; text-align: center; color: #6b7280; font-style: italic; }
        .footer { position: fixed; bottom: -26px; left: 0; right: 0; text-align: center; color: #9ca3af; font-size: 8px; }
    </style>
</head>
<body>
    <h1>PUP San Juan Library: Book Catalog</h1>
    <p class="meta">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('title', $rows->count()) }} &middot; Generated {{ $generatedAt }}</p>

    @if($rows->isEmpty())
        <p class="empty">The catalog is empty.</p>
    @else
        <table>
            <thead>
                <tr>
                    @foreach($headings as $heading)
                        <th @class(['num' => in_array($heading, ['Year', 'Available Copies', 'On Loan'])])>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>
                        @foreach($row as $i => $value)
                            @php $heading = $headings[$i]; @endphp
                            <td @class([
                                'num'  => in_array($heading, ['Year', 'Available Copies', 'On Loan']),
                                'mono' => in_array($heading, ['Barcode', 'Call No.']),
                            ])>{{ $value === null || $value === '' ? '—' : $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">PUPSJ Libris Nexus &middot; Book Catalog Export</div>
</body>
</html>
