@props(['size' => 26])
{{--
    Logo TACI (wordmark resmi): huruf miring tebal biru dengan potongan merah di ujung huruf "I".
    Dibuat dari teks SVG + clip-path, jadi warna merahnya selalu pas di huruf terakhir
    tanpa bergantung file gambar.
--}}
@php $clip = 'taci-clip-'.\Illuminate\Support\Str::random(6); @endphp
<svg class="brand-mark" viewBox="0 0 102 40" height="{{ $size }}" role="img" aria-label="{{ config('camera.ui.brand') }}" focusable="false">
    <defs>
        <clipPath id="{{ $clip }}"><polygon points="86,-10 118,-10 118,20 86,10"/></clipPath>
    </defs>
    <text x="2" y="32" class="bm-t">TACI</text>
    <g clip-path="url(#{{ $clip }})"><text x="2" y="32" class="bm-t bm-red">TACI</text></g>
</svg>
