<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $order->number }} — {{ $order->product_label }}</title>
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
                <div class="doc-number">{{ $order->number }}</div>
                <span class="status status-{{ $order->status->value }}">{{ strtoupper($order->status->label()) }}</span>
                @if ($order->is_urgent)
                    <span class="status" style="background:#d40000;">PATAS</span>
                @endif
            </td>
        </tr>
    </table>

    @include('pdf.partials.product', [
        'photo' => $photo,
        'label' => $order->product_label,
        'isDc' => $order->product_is_dc,
        'weightMin' => $order->product_weight_min,
        'weightMax' => $order->product_weight_max,
        'platformTray' => $order->platform_tray,
        'minOrder' => $order->min_order,
    ])

    <table class="grid">
        <thead>
            <tr>
                <th style="width: 11%;">ADMIN</th>
                <th style="width: 14%;">CUSTOMER</th>
                @foreach ($carats as $carat)
                    <th style="width: {{ round(40 / max(count($carats), 1), 2) }}%;">
                        {{ $carat['code'] }}
                        <div class="carat-bar" style="background: {{ $carat['color'] }};"></div>
                    </th>
                @endforeach
                <th style="width: 13%;">WARNA SEPUH</th>
                <th>KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $index => $row)
                <tr>
                    @if ($index === 0)
                        <td class="admin" rowspan="{{ count($rows) }}">{{ $order->salesman_code }}</td>
                    @endif
                    <td>{{ $row['customer_code'] }}</td>
                    @foreach ($carats as $carat)
                        <td class="qty">{{ $row['qty'][$carat['id']] ?? '' }}</td>
                    @endforeach
                    <td>{{ $row['sepuh_label'] }}</td>
                    <td>{{ $row['note'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2" class="center">TOTAL</td>
                @foreach ($carats as $carat)
                    <td class="qty">{{ $totals[$carat['id']] ?? '' }}</td>
                @endforeach
                <td colspan="2" class="center">{{ $order->total_qty }} pcs</td>
            </tr>
        </tbody>
    </table>

    <table class="meta">
        <tr>
            <td style="width: 50%;">
                <div><span class="bold">Tanggal order:</span> {{ $order->trans_date->translatedFormat('d F Y') }}</div>
                <div><span class="bold">Tanggal kebutuhan:</span> {{ $order->require_date->translatedFormat('d F Y') }}</div>
                @if ($order->note)
                    <div><span class="bold">Catatan:</span> {{ $order->note }}</div>
                @endif
            </td>
            <td style="width: 50%;">
                <div><span class="bold">Dikirim:</span> {{ $order->submitted_at?->translatedFormat('d M Y H:i') }} WIB</div>
                @if ($order->approved_at)
                    <div><span class="bold">Disetujui MPC:</span> {{ $order->approver?->name }}, {{ $order->approved_at->translatedFormat('d M Y H:i') }} WIB</div>
                @endif
                @if ($order->erp_reference)
                    <div><span class="bold">Form Order ERP:</span> {{ $order->erp_reference }}</div>
                @endif
                @if ($order->cancel_reason)
                    <div><span class="bold">Alasan batal:</span> {{ $order->cancel_reason }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="signature">
        <tr>
            <td><div class="line">Sales ({{ $order->creator->name }})</div></td>
            <td><div class="line">MPC{{ $order->approver ? ' ('.$order->approver->name.')' : '' }}</div></td>
            <td><div class="line">PPIC</div></td>
        </tr>
    </table>

    <div class="footer">
        Dicetak {{ $printedAt->translatedFormat('d M Y H:i') }} WIB oleh {{ $printedBy }} · {{ $order->number }} · versi {{ $order->version }}
    </div>
</body>
</html>
