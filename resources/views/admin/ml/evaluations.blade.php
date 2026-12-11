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
    <section class="card evaluation-card">
        <h2>Metadata release model (read-only)</h2>
        @if($releaseError)<p>{{ $releaseError }}</p>@else
        <p>Versi {{ $releaseMetadata['release']['model_version'] }} · {{ count($releaseMetadata['rows']) }} seri · Dibuat {{ $releaseMetadata['release']['created_at'] ?? 'Tidak dicatat' }}</p>
        <p>SHA-256 input training: {{ $releaseMetadata['release']['input_sha256'] ?? 'Tidak dicatat' }}</p>
        <div class="table-wrap"><table><thead><tr><th>Seri / sumber</th><th>Dataset</th><th>Batas blok kronologis</th><th>Strategi per horizon</th></tr></thead><tbody>
        @foreach($releaseMetadata['rows'] as $entry)
        @php($meta = $entry['metadata'])
        <tr><td>{{ $entry['series']['commodity_code'] }} / {{ $entry['series']['market_code'] }}<br>{{ $entry['series']['source_name'] }} · {{ $entry['series']['unit'] }} · {{ $entry['series']['market_scope_type'] }}</td>
        <td>{{ $meta['observations'] ?? 'Tidak dicatat' }} observasi<br>{{ $meta['first_observation'] ?? '—' }} sampai {{ $meta['last_observation'] ?? '—' }}</td>
        <td>Train: mulai {{ $meta['first_observation'] ?? '—' }}, target sebelum validation<br>Validation mulai {{ $meta['validation_start'] ?? '—' }}<br>Calibration mulai {{ $meta['calibration_start'] ?? '—' }}<br>Test mulai {{ $meta['test_start'] ?? '—' }}<br>Akhir test {{ $entry['series']['evaluation']['test_end'] ?? '—' }}</td>
        <td>
            @forelse(($meta['selection'] ?? []) as $horizon => $selection)
                H+{{ $horizon }}: {{ $selection['strategy'] ?? 'Tidak dicatat' }}<br>
            @empty
                Tidak dicatat
            @endforelse
        </td></tr>
        @endforeach</tbody></table></div>
        @foreach($releaseMetadata['rows'] as $entry)
        <h3>{{ $entry['series']['commodity_code'] }} / {{ $entry['series']['market_code'] }} — evaluasi release</h3>
        <div class="table-wrap"><table><thead><tr><th>Metode</th><th>MAE</th><th>RMSE</th><th>MAPE (galat %)</th><th>Sampel</th></tr></thead><tbody>
        @foreach(['selected', 'xgboost', 'persistence', 'moving_average'] as $method)
        @php($values = $entry['series']['evaluation']['methods'][$method] ?? [])
        <tr><td>{{ $method }}</td>@foreach(['mae', 'rmse', 'mape_pct'] as $metric)
        <td>{{ is_numeric($values[$metric] ?? null) && is_finite((float)$values[$metric]) && $values[$metric] >= 0 ? number_format((float)$values[$metric], 3, ',', '.') : 'Tidak tersedia' }}</td>@endforeach
        <td>{{ $values['samples'] ?? ($entry['series']['evaluation']['samples'] ?? 'Tidak dicatat') }}</td></tr>
        @endforeach</tbody></table></div>
        @endforeach
        @endif
    </section>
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
