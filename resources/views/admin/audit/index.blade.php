@extends('layouts.admin')
@section('title', 'Log & Audit')
@section('content')
<div class="breadcrumb">BeliPas Admin / Audit</div><h1>Log & Audit</h1>
<p class="subtitle">Aktivitas Admin, riwayat impor dan batch ML. Password, token dan isi CSV tidak dicatat dalam audit.</p>
<h2 class="section-title">Aktivitas Admin</h2><div class="card table-wrap"><table><thead><tr><th>Waktu</th><th>Pelaksana</th><th>Aktivitas / Target</th></tr></thead><tbody>
@forelse($activities as $activity)<tr><td>{{ $activity->created_at }}</td><td>{{ $activity->actor?->name ?? 'Akun dihapus' }}</td><td>{{ $activity->action }}<br>{{ json_encode($activity->details, JSON_UNESCAPED_UNICODE) }}</td></tr>@empty<tr><td colspan="3">Belum ada aktivitas.</td></tr>@endforelse</tbody></table>{{ $activities->links() }}</div>
<h2 class="section-title">20 batch ML terakhir</h2><div class="card table-wrap"><table><thead><tr><th>Waktu / Mode</th><th>Status</th><th>Hasil</th></tr></thead><tbody>
@forelse($runs as $run)<tr><td>{{ $run->created_at }}<br>{{ $run->historical_replay ? 'Replay historis' : 'Live' }}</td><td>{{ $run->status }}</td><td>{{ $run->summary ?? 'Belum selesai' }}</td></tr>@empty<tr><td colspan="3">Belum ada batch ML yang dijalankan.</td></tr>@endforelse</tbody></table></div>
<h2 class="section-title">20 impor terakhir</h2><div class="card table-wrap"><table><thead><tr><th>Waktu / Pelaksana</th><th>File / Status</th><th>Ringkasan</th></tr></thead><tbody>
@forelse($imports as $import)<tr><td>{{ $import->created_at }}<br>{{ $import->uploader?->name }}</td><td>{{ $import->original_filename }}<br>{{ $import->status }}</td><td>Masuk {{ $import->inserted_rows }} / {{ $import->total_rows }}<br>{{ $import->error_summary }}</td></tr>@empty<tr><td colspan="3">Belum ada impor.</td></tr>@endforelse</tbody></table></div>
@endsection
