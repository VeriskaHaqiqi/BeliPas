@extends('layouts.admin')

@section('title', 'Monitoring Forecasting')

@push('styles')
<style>
    .ml-note{padding:14px 16px;background:#F5FAF9;border:1px solid #DAE5E3;border-radius:10px;color:#52625F;margin:18px 0}
    .ml-status{font-weight:700}.ml-status.ready{color:#266B36}.ml-status.missing{color:#8A5A12}
    .ml-sub{display:block;color:#657370;font-size:12px;margin-top:4px}.forecast-list{margin:0;padding-left:18px;min-width:240px}
    .forecast-list li{margin:4px 0;white-space:nowrap}.badge{display:inline-block;padding:5px 9px;border-radius:99px;background:#EEF1F0;font-size:11px;margin:2px}
    @media(max-width:700px){.content{padding:18px}}
</style>
@endpush

@section('content')
    <div class="breadcrumb">BeliPas Admin / Machine Learning / Monitoring Forecasting</div>
    <h1>Monitoring Forecasting</h1>
    <p class="subtitle">Status berasal dari ForecastProvider yang sama dengan halaman User. Halaman ini tidak menjalankan refresh inference.</p>
    <div class="ml-note">Forecast hanya ditandai tersedia jika provider mengembalikan payload yang lolos validasi dan cocok dengan referensi database. Hasil yang tidak tersedia dapat disebabkan bundle hilang, invalid, stale, atau tidak cocok; alasan rinci tidak diekspos oleh kontrak provider.</div>
    <div class="ml-note"><strong>{{ $bundleStatus }}</strong>
        <p>Batch terakhir: {{ $latestRun?->status ?? 'Belum dijalankan' }} · {{ $latestRun?->completed_at ?? '—' }}</p>
        <p>Setelah data seluruh seri lengkap, PIC menjalankan <code>php artisan ml:refresh</code> di server. Seri berstatus belum tersedia tidak boleh dipakai untuk rekomendasi.</p>
    </div>
    <div class="card table-wrap">
        <table>
            <thead><tr><th>Komoditas / Pasar</th><th>Status</th><th>Harga aktual</th><th>Tanggal acuan</th><th>Model / Generate</th><th>H+1 sampai H+7</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr>
                    <td><strong>{{ $row['commodity_name'] }}</strong><span class="ml-sub">{{ $row['commodity_code'] }} · {{ $row['market_name'] }} ({{ $row['market_code'] }})</span><span class="ml-sub">Cakupan {{ $row['scope_type'] }}</span></td>
                    <td>
                        @if($row['available'])
                            <span class="ml-status ready">Tervalidasi</span>
                            @if($row['is_mock']) <span class="badge">Mock</span> @endif
                            @if($row['is_historical_replay']) <span class="badge">Historical replay</span> @endif
                        @else
                            <span class="ml-status missing">Belum tersedia</span>
                        @endif
                    </td>
                    <td>{{ $row['price'] !== null ? 'Rp'.number_format((float)$row['price'], 2, ',', '.') : '—' }}<span class="ml-sub">/ {{ $row['unit'] }}</span></td>
                    <td>{{ $row['source_date'] ?? '—' }}</td>
                    <td>{{ $row['model_version'] ?? '—' }}<span class="ml-sub">{{ $row['generated_at'] ?? 'Waktu generate belum tersedia' }}</span></td>
                    <td>
                        @if($row['available'] && count($row['predictions']))
                            <ol class="forecast-list">
                                @foreach($row['predictions'] as $prediction)
                                    <li>H+{{ $prediction['horizon'] }} ({{ $prediction['forecast_date'] }}): Rp{{ number_format((float)$prediction['predicted_price'], 2, ',', '.') }}</li>
                                @endforeach
                            </ol>
                        @else
                            <span class="ml-sub">Tidak ada angka forecast tervalidasi.</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty-state">Belum ada pasangan komoditas dan pasar aktif yang memiliki record harga.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
