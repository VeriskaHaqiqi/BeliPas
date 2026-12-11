@extends('layouts.admin')
@section('title', $admins ? 'Admin & Hak Akses' : 'Pengguna UMKM')
@section('content')
<div class="breadcrumb">BeliPas Admin / Akun</div>
<h1>{{ $admins ? 'Admin & Hak Akses' : 'Pengguna UMKM' }}</h1>
<p class="subtitle">{{ $admins ? 'Super Admin mengelola akun; Data/ML mengelola harga dan katalog; Support mengelola pengguna UMKM.' : 'Kelola status akun UMKM. Akun nonaktif ditolak saat login dan pada permintaan halaman berikutnya.' }}</p>
@include('admin.partials.feedback')
@if($admins)
<details class="card" style="margin-bottom:20px"><summary>Tambah Admin</summary>
<form method="POST" action="{{ route('admin.accounts.store') }}">@csrf
    <p><label>Nama <input name="name" required maxlength="150" value="{{ old('name') }}"></label></p>
    <p><label>Email <input name="email" type="email" required value="{{ old('email') }}"></label></p>
    <p><label>Peran <select name="admin_role"><option value="data_ml">Data / ML</option><option value="support">Support</option><option value="super">Super Admin</option></select></label></p>
    <p><label>Password <input name="password" type="password" minlength="12" required autocomplete="new-password"></label></p>
    <p><label>Ulangi password <input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label></p>
    <button class="admin-button">Tambah Admin</button>
</form></details>
@endif
<form method="GET" class="card">
<label for="search">Cari nama, email atau usaha</label> <input id="search" name="search" value="{{ $search }}">
<label for="status">Status</label><select id="status" name="status"><option value="">Semua</option><option value="active" @selected(request('status') === 'active')>Aktif</option><option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option></select>
<button class="admin-button">Cari</button>
</form>
<div class="card table-wrap" style="margin-top:20px"><table><thead><tr><th>Detail akun</th><th>Registrasi / Login terakhir</th><th>Status & Akses</th></tr></thead><tbody>
@forelse($accounts as $account)
<tr><td><strong>{{ $account->name }}</strong><br>{{ $account->email }}<br>{{ $account->business_name }}<br>{{ $account->phone }}</td><td>{{ $account->created_at }}<br>{{ $account->last_login_at ?? 'Belum login' }}</td>
<td>@if($account->id === auth()->id())Akun Anda · {{ $account->admin_role }}@else
<form method="POST" action="{{ route($admins ? 'admin.accounts.update' : 'admin.users.update', $account) }}">@csrf @method('PATCH')
<label>Status <select name="is_active"><option value="1" @selected($account->is_active)>Aktif</option><option value="0" @selected(!$account->is_active)>Nonaktif</option></select></label>
@if($admins)<label>Peran <select name="admin_role">@foreach(['super' => 'Super Admin', 'data_ml' => 'Data / ML', 'support' => 'Support'] as $role => $label)<option value="{{ $role }}" @selected($account->admin_role === $role)>{{ $label }}</option>@endforeach</select></label>@endif
<button class="admin-button">Simpan</button></form>@endif</td></tr>
@empty<tr><td colspan="3">Tidak ada akun yang cocok.</td></tr>@endforelse
</tbody></table>{{ $accounts->links() }}</div>
@endsection
