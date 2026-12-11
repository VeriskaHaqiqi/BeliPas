@extends('layouts.admin')

@section('title', 'Dashboard Admin')

@section('content')
    <div class="breadcrumb">
        BeliPas Admin / Dashboard Admin
    </div>

    <h1>Dashboard Admin</h1>
    <p class="subtitle">
        Pantau kondisi data dan aktivitas operasional BeliPas.
    </p>

    <div class="card" style="margin-bottom:20px">
        <strong>{{ $mlStatus['bundleStatus'] }}</strong>
        <p>Impor terakhir: {{ $mlStatus['latestImport']?->completed_at ?? 'Belum tersedia' }} · {{ $mlStatus['latestImport']?->status ?? 'Belum ada impor' }}</p>
    </div>
    <div class="stat-grid">
        <div class="card">
            <div class="stat-label">Komoditas Aktif</div>
            <div class="stat-number">
                {{ number_format($activeCommodities, 0, ',', '.') }}
            </div>
            <div class="stat-label">
                Dari {{ $totalCommodities }} komoditas
            </div>
        </div>

        <div class="card">
            <div class="stat-label">Dataset Records</div>
            <div class="stat-number">
                {{ number_format($totalPrices, 0, ',', '.') }}
            </div>
            <div class="stat-label">Data harga aktual</div>
        </div>

        <div class="card">
            <div class="stat-label">Wilayah / Pasar</div>
            <div class="stat-number">
                {{ number_format($totalMarkets, 0, ',', '.') }}
            </div>
            <div class="stat-label">Lokasi referensi harga</div>
        </div>

        <div class="card">
            <div class="stat-label">Pengguna UMKM</div>
            <div class="stat-number">
                {{ number_format($totalUmkmUsers, 0, ',', '.') }}
            </div>
            <div class="stat-label">Akun dengan role user</div>
        </div>
    </div>

    <h2 class="section-title">Data Harga Terbaru</h2>

    <div class="card table-wrap">
        @if($latestPrices->isEmpty())
            <div class="empty-state">
                <strong>Belum ada data harga</strong>
                <p>
                    Data harga akan ditampilkan setelah
                    Admin melakukan input atau import dataset.
                </p>
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Komoditas</th>
                        <th>Wilayah / Pasar</th>
                        <th>Harga</th>
                        <th>Satuan</th>
                        <th>Sumber</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($latestPrices as $record)
                        <tr>
                            <td>
                                {{ $record->price_date->format('d/m/Y') }}
                            </td>
                            <td>
                                {{ $record->commodity->name }}
                            </td>
                            <td>
                                {{ $record->market->name }}
                            </td>
                            <td>
                                Rp{{ number_format($record->price, 2, ',', '.') }}
                            </td>
                            <td>
                                Rp/{{ $record->commodity->unit }}
                            </td>
                            <td>
                                {{ $record->source_name }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <h2 class="section-title">Status Integrasi</h2>

    <div class="card">
        <p><strong>Database:</strong> Supabase PostgreSQL (Laravel Eloquent)</p>
        <p><strong>Konfigurasi ML:</strong>
            @if($mlStatus['batchEnvironmentReady']) Batch mode dan path runtime sudah diisi
            @elseif($mlStatus['mlMode'] === 'mock') Mock mode (local/testing)
            @else Belum lengkap (mode: {{ $mlStatus['mlMode'] }}) @endif
        </p>
        <p><strong>Forecast tervalidasi:</strong> {{ $mlStatus['forecastCount'] }} dari {{ $mlStatus['seriesCount'] }} pasangan komoditas/pasar tercatat</p>
        @if($mlStatus['historicalForecastCount'] > 0)
            <p><strong>REPLAY HISTORIS:</strong> {{ $mlStatus['historicalForecastCount'] }} seri menggunakan tanggal acuan historis, bukan forecast live hari ini.</p>
        @endif
        @if($mlStatus['forecastCount'] === 0)
            <p>Provider belum mengembalikan forecast tervalidasi. Bundle bisa belum tersedia, invalid, stale, atau tidak cocok dengan data database.</p>
        @endif
        <p><strong>Model version:</strong> {{ count($mlStatus['modelVersions']) ? implode(', ', $mlStatus['modelVersions']) : 'Belum tersedia' }}</p>
        <p><strong>Generate terakhir:</strong> {{ $mlStatus['generatedAt']?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? 'Belum tersedia' }}</p>
        <p><strong>Recommendation Engine:</strong>
            @if(!$mlStatus['recommendationDataReady']) Belum ada katalog operasional
            @elseif($mlStatus['recommendationAvailable'] > 0) {{ $mlStatus['recommendationAvailable'] }} rekomendasi tersedia
            @else Belum ada forecast tervalidasi untuk rekomendasi @endif
        </p>
        @if($mlStatus['recommendationDataReady'])
            <p>BUY NOW: {{ $mlStatus['recommendationCounts']['BUY NOW'] ?? 0 }} · WAIT: {{ $mlStatus['recommendationCounts']['WAIT'] ?? 0 }} · MONITOR: {{ $mlStatus['recommendationCounts']['MONITOR'] ?? 0 }}</p>
        @endif
    </div>
@endsection
