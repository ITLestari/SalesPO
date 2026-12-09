<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap {{ $sheet['label'] }}</title>
    @include('pdf.partials.styles')
</head>
<body>
    @php
        $statusLabel = ['A' => 'Aktif', 'P' => 'Posting', 'AP' => 'Aktif & Posting'][$filters['status']] ?? $filters['status'];
        $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
        $to = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    @endphp

    <table class="header-table">
        <tr>
            <td>
                <div class="brand">SalesPO — Rekap Order per Produk</div>
                <div class="muted small">Periode {{ $from }} – {{ $to }} · Status {{ $statusLabel }}</div>
            </td>
            <td class="right">
                <div class="doc-number">{{ $sheet['total'] }} pcs</div>
                <div class="muted small">{{ count($sheet['orders']) }} PO</div>
            </td>
        </tr>
    </table>

    @include('pdf.partials.product', [
        'photo' => $photo,
        'label' => $sheet['label'],
        'isDc' => $sheet['is_dc'],
        'weightMin' => $sheet['weight_min'],
        'weightMax' => $sheet['weight_max'],
        'platformTray' => $sheet['platform_tray'],
        'minOrder' => $sheet['min_order'],
    ])

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 11%;">ADMIN</th>
                <th style="width: 14%;">CUSTOMER</th>
                @foreach ($sheet['carats'] as $carat)
                    <th style="width: {{ round(40 / max(count($sheet['carats']), 1), 2) }}%;">
                        {{ $carat['code'] }}
                        <div class="carat-bar" style="background: {{ $carat['color'] }};"></div>
                    </th>
                @endforeach
                <th style="width: 13%;">WARNA SEPUH</th>
                <th>KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheet['groups'] as $group)
                @foreach ($group['rows'] as $index => $row)
                    <tr>
                        @if ($index === 0)
                            <td class="admin" rowspan="{{ count($group['rows']) }}">{{ $group['salesman_code'] }}</td>
                        @endif
                        <td>{{ $row['customer_code'] }}</td>
                        @foreach ($sheet['carats'] as $carat)
                            <td class="qty">{{ $row['qty'][$carat['id']] ?? '' }}</td>
                        @endforeach
                        <td>{{ $row['sepuh_label'] }}</td>
                        <td>{{ $row['note'] }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total">
                <td colspan="2" class="center">TOTAL</td>
                @foreach ($sheet['carats'] as $carat)
                    <td class="qty">{{ $sheet['totals'][$carat['id']] ?? '' }}</td>
                @endforeach
                <td colspan="2" class="center">{{ $sheet['total'] }} pcs</td>
            </tr>
        </tbody>
    </table>

    <p class="small muted" style="margin-top: 8px;">
        PO: @foreach ($sheet['orders'] as $order){{ $order['number'] }} ({{ $order['salesman_code'] }}, {{ $order['status_label'] }})@if (! $loop->last), @endif @endforeach
    </p>

    <div class="footer">
        Dicetak {{ $printedAt->translatedFormat('d M Y H:i') }} WIB oleh {{ $printedBy }} · Rekap {{ $sheet['label'] }}
    </div>
</body>
</html>
