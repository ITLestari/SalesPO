{{-- Blok kartu produk seperti formulir kertas: foto, nama produk (ukuran berwarna merah), Platform. --}}
@php
    $labelText = (string) $label;
    $sizeStart = strrpos($labelText, ' (');
    $mainLabel = $sizeStart !== false ? substr($labelText, 0, $sizeStart) : $labelText;
    $sizeLabel = $sizeStart !== false ? substr($labelText, $sizeStart) : '';
@endphp
<div class="product">
    @if ($photo)
        <img src="{{ $photo }}" alt="{{ $labelText }}">
    @endif
    <div class="label">{{ $mainLabel }}@if ($sizeLabel !== '')<span class="size">{{ $sizeLabel }}</span>@endif</div>
    <div class="platform">
        <span class="bold">Platform :</span> {{ $platform ?? '-' }}
    </div>
</div>
