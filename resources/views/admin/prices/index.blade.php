@extends('layouts.admin')
@section('title', 'Manajemen Data Harga')
@section('content')
<div class="breadcrumb">BeliPas Admin / Data Harga</div>
<h1>Manajemen Data Harga</h1>
<p class="subtitle">Unggah CSV operasional yang sudah disiapkan tim. Semua baris diperiksa sebelum harga disimpan.</p>
@include('admin.partials.feedback')
<section class="card">
    <h2>Upload CSV</h2>
    <p>Kolom: <code>date,commodity_code,market_code,price,unit,source_name</code></p>
    <p>Tanggal YYYY-MM-DD, harga tanpa pemisah ribuan. Duplikat ditolak; satu baris gagal membatalkan seluruh impor. Maksimal 10 MB / 50.000 baris.</p>
    <a class="admin-button" href="{{ route('admin.prices.template') }}">Unduh template kosong</a>
    @if($releaseError)
        <p role="status">{{ $releaseError }}</p>
    @else
        <p>Release: <strong>{{ $release['model_version'] }}</strong> · {{ count($release['series']) }} seri didukung.</p>
    @endif
    @if(auth()->user()->canManageAdmin('data'))
    <form method="POST" action="{{ route('admin.prices.import') }}" enctype="multipart/form-data" style="margin-top:20px">
        @csrf
        <label for="csv">File CSV operasional</label>
        <input id="csv" name="csv" type="file" accept=".csv,.txt" required>
        <button class="admin-button" @disabled($releaseError)>Validasi dan impor</button>
    </form>
    @endif
</section>
<h2 class="section-title">Riwayat impor</h2>
<div class="card table-wrap"><table>
<thead><tr><th>File / Pelaksana</th><th>Status / Waktu</th><th>Baris</th><th>Hasil validasi</th></tr></thead>
<tbody>@forelse($imports as $import)
<tr><td>#{{ $import->id }} {{ $import->original_filename }}<br>{{ $import->uploader?->name ?? 'Akun dihapus' }}</td>
<td>{{ $import->status }}<br>{{ $import->completed_at ?? $import->created_at }}</td>
<td>Total {{ $import->total_rows }} · Masuk {{ $import->inserted_rows }} · Ditolak {{ $import->rejected_rows }}</td>
<td style="white-space:pre-line">{{ $import->error_summary ?? '—' }}</td></tr>
@empty<tr><td colspan="4">Belum ada impor.</td></tr>@endforelse</tbody></table>{{ $imports->links() }}</div>
<h2 class="section-title">20 harga terbaru</h2>
<div class="card table-wrap"><table><thead><tr><th>Tanggal</th><th>Komoditas / Pasar</th><th>Harga</th><th>Sumber</th></tr></thead><tbody>
@forelse($prices as $price)<tr><td>{{ $price->price_date->format('Y-m-d') }}</td><td>{{ $price->commodity->name }} / {{ $price->market->name }}</td><td>Rp{{ number_format((float)$price->price, 2, ',', '.') }} / {{ $price->commodity->unit }}</td><td>{{ $price->source_name }}</td></tr>
@empty<tr><td colspan="4">Belum ada data harga operasional.</td></tr>@endforelse
</tbody></table></div>
@endsection
