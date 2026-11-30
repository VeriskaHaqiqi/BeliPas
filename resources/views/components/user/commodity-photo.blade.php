@props(['commodity', 'size' => 48, 'cover' => false])

@php
    $code = strtolower($commodity['id'] ?? '');
    $photo = match (strtolower($commodity['category'] ?? '')) {
        'bawang' => str_contains($code, 'putih') ? 'bawang-putih' : 'bawang',
        'beras' => 'beras',
        'daging sapi' => 'sapi',
        'gula pasir' => 'gula',
        'ayam' => 'ayam',
        'telur' => 'telur',
        'minyak goreng' => 'minyak',
        'cabai' => match (true) {
            str_contains($code, 'hijau') => 'rawit-hijau',
            str_contains($code, 'keriting') => 'merah-keriting',
            str_contains($code, 'besar') => 'merah-besar',
            default => 'rawit-merah',
        },
        default => null,
    };
    $dim = max(24, min(64, (int) $size));
    $extension = in_array($photo, ['bawang-putih', 'beras', 'sapi', 'gula'], true) ? 'jpg' : 'webp';
    $relativePath = $photo ? 'images/belipas-beranda/'.$photo.'.'.$extension : null;
@endphp

@if ($relativePath && is_file(public_path($relativePath)))
    @if ($cover)
        <img data-bp-commodity-photo src="{{ asset($relativePath) }}" alt="Ilustrasi {{ $commodity['name'] }}" loading="lazy" width="640" height="128" style="display:block;width:100%;height:128px;object-fit:cover;border-radius:8px;margin-bottom:12px">
    @else
        <img src="{{ asset($relativePath) }}" alt="" title="Ilustrasi {{ $commodity['name'] }}" width="{{ $dim }}" height="{{ $dim }}" style="display:block;width:{{ $dim }}px;height:{{ $dim }}px;max-width:100%;object-fit:cover;border-radius:8px;flex-shrink:0">
    @endif
@elseif (! empty($commodity['icon']))
    <img src="{{ asset('images/'.$commodity['icon']) }}" alt="" width="22" height="22" style="display:block;width:22px;height:22px;object-fit:contain;flex-shrink:0">
@endif
