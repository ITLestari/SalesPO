{{-- Blok kartu produk seperti formulir kertas: foto, label, badge DC & berat, Platform & Min Order. --}}
@php
    $labelText = (string) $label;
    $sizeStart = strrpos($labelText, ' (');
    $mainLabel = $sizeStart !== false ? substr($labelText, 0, $sizeStart) : $labelText;
    $sizeLabel = $sizeStart !== false ? substr($labelText, $sizeStart) : '';
    $formatWeight = fn ($value) => number_format((float) $value, 3, ',', '.');
@endphp
<div class="product">
    @if ($photo)
        <img src="{{ $photo }}" alt="{{ $labelText }}">
    @endif
    <div class="label">{{ $mainLabel }}@if ($sizeLabel !== '')<span class="size">{{ $sizeLabel }}</span>@endif</div>
    <div>
        @if ($isDc)
            <span class="badge badge-dc">DC</span>
        @endif
        @if ($weightMin !== null)
            <span class="badge badge-weight">
                {{ $formatWeight($weightMin) }}@if ($weightMax !== null && (float) $weightMax !== (float) $weightMin) – {{ $formatWeight($weightMax) }}@endif GR
            </span>
        @endif
    </div>
    <div class="platform">
        <span class="bold">Platform :</span> {{ $platformTray ?? '-' }}
        &nbsp;&nbsp;&nbsp;
        <span class="bold">Min Order :</span> {{ $minOrder ?? '-' }}
    </div>
</div>
