@extends('layouts.admin')

@section('title', 'Model & Evaluation')

@push('styles')
<style>
    .ml-note{padding:14px 16px;background:#F5FAF9;border:1px solid #DAE5E3;border-radius:10px;color:#52625F;margin:18px 0}
    .evaluation-card{margin-bottom:18px}.ml-sub{display:block;color:#657370;font-size:12px;margin-top:4px}.unavailable{color:#8A5A12;font-weight:600}
    @media(max-width:700px){.content{padding:18px}}
</style>
@endpush

@section('content')
    <div class="breadcrumb">BeliPas Admin / Machine Learning / Model & Evaluation</div>
    <h1>Model & Evaluation</h1>
    <p class="subtitle">Metadata dan metrik dibaca dari evaluation yang disertakan dalam bundle ML.</p>
    <div class="ml-note">MAE dan RMSE ditampilkan beserta satuan masing-masing seri. MAPE adalah ukuran galat, bukan persentase akurasi. Metode selected dapat berupa baseline dan tidak selalu XGBoost.</div>
    @forelse($rows as $row)
        <section class="card evaluation-card">
            <h2 class="section-title" style="margin-top:0">{{ $row['commodity']->name }} <span class="ml-sub">{{ $row['commodity']->code }}</span></h2>
            @if(!$row['available'])
                <p class="unavailable">Evaluasi belum tersedia atau provider tidak dapat mengidentifikasi seri secara unik.</p>
            @else
                @php($metrics = $row['metrics'])
                <p><strong>Model:</strong> {{ $metrics['model_version'] ?? '—' }} · <strong>Pasar:</strong> {{ $row['market']?->name ?? ($metrics['market_code'] ?? '—') }} <span class="ml-sub">{{ $metrics['market_code'] ?? '' }}</span></p>
                <p><strong>Periode test:</strong> {{ $metrics['test_start'] ?? '—' }} sampai {{ $metrics['test_end'] ?? '—' }} · <strong>Sampel:</strong> {{ $metrics['samples'] ?? '—' }}</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Metode</th><th>MAE (Rp/{{ $metrics['unit'] }})</th><th>RMSE (Rp/{{ $metrics['unit'] }})</th><th>MAPE (galat %)</th></tr></thead>
                        <tbody>
                        @foreach(['selected' => 'Selected', 'xgboost' => 'XGBoost', 'persistence' => 'Persistence / harga terakhir', 'moving_average' => 'Moving average'] as $key => $label)
                            @php($method = $metrics['methods'][$key] ?? null)
                            @if($method)
                                <tr><td>{{ $label }}</td><td>{{ isset($method['mae']) ? number_format((float)$method['mae'], 2, ',', '.') : '—' }}</td><td>{{ isset($method['rmse']) ? number_format((float)$method['rmse'], 2, ',', '.') : '—' }}</td><td>{{ isset($method['mape_pct']) ? number_format((float)$method['mape_pct'], 3, ',', '.') : '—' }}</td></tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @empty
        <div class="card"><div class="empty-state">Belum ada komoditas aktif dengan data operasional.</div></div>
    @endforelse
@endsection
