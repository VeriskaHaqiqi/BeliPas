@props(['commodity', 'size' => 48])

@php
    $code = strtolower($commodity['id'] ?? '');
    $photo = match (strtolower($commodity['category'] ?? '')) {
        'bawang' => 'bawang',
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
    $relativePath = $photo ? 'images/belipas-beranda/'.$photo.'.webp' : null;
@endphp

@if ($relativePath && is_file(public_path($relativePath)))
    <img src="{{ asset($relativePath) }}" alt="" title="Ilustrasi {{ $commodity['name'] }}" width="{{ $dim }}" height="{{ $dim }}" style="display:block;width:{{ $dim }}px;height:{{ $dim }}px;max-width:100%;object-fit:cover;border-radius:8px;flex-shrink:0">
@elseif (! empty($commodity['icon']))
    <img src="{{ asset('images/'.$commodity['icon']) }}" alt="" width="22" height="22" style="display:block;width:22px;height:22px;object-fit:contain;flex-shrink:0">
@endif
