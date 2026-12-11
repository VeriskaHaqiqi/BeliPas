@extends('layouts.admin')

@section('title', 'Recommendation Engine')

@push('styles')
<style>
    .signal{display:inline-block;padding:6px 10px;border-radius:999px;font-size:11px;font-weight:700;background:#EEF1F0;color:#52625F}
    .signal.buy{background:#E7F6E9;color:#266B36}.signal.wait{background:#FFF3DF;color:#8A5A12}.signal.monitor{background:#E8F4F3;color:#1F6B67}
    .ml-sub{display:block;color:#657370;font-size:12px;margin-top:4px}.ml-note{padding:14px 16px;background:#F5FAF9;border:1px solid #DAE5E3;border-radius:10px;color:#52625F;margin:18px 0}
    @media(max-width:700px){.content{padding:18px}}
</style>
@endpush

@section('content')
    <div class="breadcrumb">BeliPas Admin / Machine Learning / Recommendation Engine</div>
    <h1>Recommendation Engine</h1>
    <p class="subtitle">Hasil menggunakan data dan RecommendationService yang sama dengan halaman User.</p>
    <div class="ml-note">Sinyal hanya ditampilkan ketika User service memperoleh tujuh forecast yang tersedia. Jika katalog belum terhubung ke data operasional, halaman ini tidak menggunakan data demo.</div>
    @if(!$available)
        <div class="card"><div class="empty-state">Rekomendasi data operasional belum tersedia.</div></div>
    @else
        @if($is_historical_replay ?? false)
            <div class="ml-note"><strong>REPLAY HISTORIS</strong> — Rekomendasi berdasarkan forecast pada tanggal acuan historis, bukan saran pembelian untuk hari ini.</div>
        @endif
        <div class="stat-grid" style="margin-bottom:20px">
            @foreach(['BUY NOW', 'WAIT', 'MONITOR'] as $signal)
                <div class="card"><div class="stat-label">{{ $signal }}</div><div class="stat-number">{{ $counts[$signal] ?? 0 }}</div></div>
            @endforeach
        </div>
        <div class="card table-wrap">
            <table>
                <thead><tr><th>Komoditas / Pasar</th><th>Harga aktual</th><th>Rata-rata forecast 7 hari</th><th>Expected change</th><th>Sinyal</th><th>Alasan</th></tr></thead>
                <tbody>
                @forelse($items as $item)
                    <tr>
                        <td><strong>{{ $item['name'] }}</strong><span class="ml-sub">{{ $item['id'] }} · {{ $item['market_name'] ?? 'Pasar belum tersedia' }} ({{ $item['market_code'] ?? '—' }})</span></td>
                        <td>{{ isset($item['current_price_value']) ? 'Rp'.number_format((float)$item['current_price_value'], 2, ',', '.') : '—' }}<span class="ml-sub">{{ $item['source_date'] ?? 'Tanggal acuan belum tersedia' }} · {{ $item['unit'] ?? '' }}</span></td>
                        <td>{{ $item['recommendation_available'] && $item['average_forecast_value'] !== null ? 'Rp'.number_format((float)$item['average_forecast_value'], 2, ',', '.') : '—' }}</td>
                        <td>{{ $item['recommendation_available'] && $item['expected_change_percent'] !== null ? number_format((float)$item['expected_change_percent'], 2, ',', '.').'%' : '—' }}</td>
                        <td>
                            @if($item['recommendation_available'])
                                @php($signalClass = $item['recommendation'] === 'BUY NOW' ? 'buy' : ($item['recommendation'] === 'WAIT' ? 'wait' : 'monitor'))
                                <span class="signal {{ $signalClass }}">{{ $item['recommendation'] }}</span>
                            @else
                                <span class="signal">Belum tersedia</span>
                            @endif
                        </td>
                        <td>{{ $item['recommendation_reason'] ?? 'Forecast belum tersedia.' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty-state">Belum ada komoditas untuk ditampilkan.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
