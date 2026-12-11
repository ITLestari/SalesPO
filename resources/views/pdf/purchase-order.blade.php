<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>PO {{ $order->number() }} — {{ $order->productLabel() }}</title>
    @include('pdf.partials.styles')
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <div class="brand">SalesPO — Purchase Order</div>
                <div class="muted small">{{ config('app.name') }}</div>
            </td>
            <td class="right">
                <div class="doc-number">No. PO {{ $order->number() }}</div>
            </td>
        </tr>
    </table>

    @include('pdf.partials.product', [
        'photo' => $photo,
        'label' => $order->productLabel(),
        'platform' => $order->productRecord?->Platform,
    ])

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 14%;">ADMIN</th>
                <th style="width: 22%;">CUSTOMER</th>
                @foreach ($carats as $carat)
                    <th>
                        {{ $carat['code'] }}
                        <div class="carat-bar" style="background: {{ $carat['color'] }};"></div>
                    </th>
                @endforeach
                <th style="width: 12%;">TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $index => $row)
                <tr>
                    @if ($index === 0)
                        <td class="admin" rowspan="{{ count($rows) }}">{{ $salesmanCode }}</td>
                    @endif
                    <td>{{ $row['customer_label'] }}</td>
                    @foreach ($carats as $carat)
                        <td class="qty">{{ ($row['qty'][$carat['id']] ?? 0) ?: '' }}</td>
                    @endforeach
                    <td class="qty bold">{{ $row['total'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2" class="center">TOTAL</td>
                @foreach ($carats as $carat)
                    <td class="qty">{{ ($totals[$carat['id']] ?? 0) ?: '' }}</td>
                @endforeach
                <td class="qty">{{ array_sum($totals) }} pcs</td>
            </tr>
        </tbody>
    </table>

    <table class="meta">
        <tr>
            <td style="width: 50%;">
                <div><span class="bold">Tanggal order:</span> {{ $order->CreateDate->translatedFormat('d F Y H:i') }} WIB</div>
                <div><span class="bold">Dibuat oleh:</span> {{ $order->CreateBy }}</div>
            </td>
            <td style="width: 50%;">
                <div><span class="bold">Salesman (ADMIN):</span> {{ $salesmanCode }}</div>
            </td>
        </tr>
    </table>

    <table class="signature">
        <tr>
            <td><div class="line">Sales ({{ $salesmanCode }})</div></td>
            <td><div class="line">MPC</div></td>
            <td><div class="line">PPIC</div></td>
        </tr>
    </table>

    <div class="footer">
        Dicetak {{ $printedAt->translatedFormat('d M Y H:i') }} WIB oleh {{ $printedBy }} · PO {{ $order->number() }}
    </div>
</body>
</html>
