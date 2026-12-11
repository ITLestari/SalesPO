<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap {{ $sheet['product']['label'] }}</title>
    @include('pdf.partials.styles')
</head>
<body>
    @php
        $from = \Illuminate\Support\Carbon::parse($filters['from'])->translatedFormat('d M Y');
        $to = \Illuminate\Support\Carbon::parse($filters['to'])->translatedFormat('d M Y');
    @endphp

    <table class="header-table">
        <tr>
            <td>
                <div class="brand">SalesPO — Rekap Order per Produk</div>
                <div class="muted small">Tanggal order {{ $from }} – {{ $to }}</div>
            </td>
            <td class="right">
                <div class="doc-number">{{ $sheet['total'] }} pcs</div>
                <div class="muted small">{{ count($sheet['orders']) }} PO</div>
            </td>
        </tr>
    </table>

    @include('pdf.partials.product', [
        'photo' => $photo,
        'label' => $sheet['product']['label'],
        'platform' => $sheet['product']['platform'],
    ])

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 14%;">ADMIN</th>
                <th style="width: 22%;">CUSTOMER</th>
                @foreach ($sheet['carats'] as $carat)
                    <th>
                        {{ $carat['code'] }}
                        <div class="carat-bar" style="background: {{ $carat['color'] }};"></div>
                    </th>
                @endforeach
                <th style="width: 12%;">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sheet['groups'] as $group)
                @foreach ($group['rows'] as $index => $row)
                    <tr>
                        @if ($index === 0)
                            <td class="admin" rowspan="{{ count($group['rows']) }}">{{ $group['salesman_code'] }}</td>
                        @endif
                        <td>{{ $row['customer_label'] }}</td>
                        @foreach ($sheet['carats'] as $carat)
                            <td class="qty">{{ ($row['qty'][$carat['id']] ?? 0) ?: '' }}</td>
                        @endforeach
                        <td class="qty bold">{{ $row['total'] }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total">
                <td colspan="2" class="center">TOTAL</td>
                @foreach ($sheet['carats'] as $carat)
                    <td class="qty">{{ ($sheet['totals'][$carat['id']] ?? 0) ?: '' }}</td>
                @endforeach
                <td class="qty">{{ $sheet['total'] }} pcs</td>
            </tr>
        </tbody>
    </table>

    <p class="small muted" style="margin-top: 8px;">
        PO: @foreach ($sheet['orders'] as $order){{ $order['number'] }} ({{ $order['salesman_code'] }}/{{ $order['customer_label'] }})@if (! $loop->last), @endif @endforeach
    </p>

    <div class="footer">
        Dicetak {{ $printedAt->translatedFormat('d M Y H:i') }} WIB oleh {{ $printedBy }} · Rekap {{ $sheet['product']['label'] }}
    </div>
</body>
</html>
