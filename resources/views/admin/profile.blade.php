@extends('layouts.admin')

@section('title', 'Profil Admin')

@php
    $admin = auth()->user();
    $nameParts = preg_split('/\s+/', trim($admin->name)) ?: ['A'];
    $adminInitials = collect($nameParts)
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    $roleLabel = $admin->role === 'admin'
        ? 'Admin'
        : \Illuminate\Support\Str::headline((string) $admin->role);
    $isEditing = request()->boolean('edit') || $errors->has('name') || $errors->has('email');
@endphp

@push('styles')
<style>
    .admin-profile-page { max-width: 1440px; }
    .admin-profile-heading-row { display:flex; align-items:flex-end; justify-content:space-between; gap:24px; margin-bottom:26px; }
    .admin-profile-breadcrumb { display:flex; align-items:center; gap:7px; color:var(--muted); font-size:12px; font-weight:600; }
    .admin-profile-breadcrumb a { color:var(--teal); }
    .admin-profile-heading-row h1 { margin:9px 0 5px; color:#111716; font-size:30px; letter-spacing:-.035em; }
    .admin-profile-heading-row p { margin:0; color:#4A5250; font-size:15px; }
    .admin-profile-heading-actions { display:flex; align-items:center; gap:9px; flex-shrink:0; }
    .admin-button { display:inline-flex; min-height:46px; align-items:center; justify-content:center; gap:9px; border:1px solid transparent; border-radius:11px; padding:0 18px; font:600 14px Inter,sans-serif; cursor:pointer; transition:background .15s,border-color .15s,transform .15s; }
    .admin-button:focus-visible, .admin-profile-field input:focus-visible { outline:3px solid rgba(31,107,103,.18); outline-offset:2px; }
    .admin-button-primary { background:#1F6B67; color:#fff; }
    .admin-button-primary:hover { background:#17504D; }
    .admin-button-outline { border-color:#1F6B67; background:#fff; color:#1F6B67; }
    .admin-button-outline:hover { background:#F4FAF9; }
    .admin-button svg { width:17px; height:17px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .admin-profile-grid { display:grid; grid-template-columns:minmax(0,1.2fr) minmax(360px,1fr); align-items:start; gap:20px; }
    .admin-profile-card { min-width:0; border:1px solid #D3DEDC; border-radius:16px; background:#fff; padding:20px; box-shadow:0 2px 4px rgba(17,23,22,.035); }
    .admin-profile-card h2 { margin:0; color:#111716; font-size:19px; font-weight:600; letter-spacing:-.02em; }
    .admin-profile-identity { display:flex; align-items:center; gap:16px; margin:18px 0 20px; }
    .admin-profile-avatar { display:grid; width:82px; height:82px; flex:0 0 82px; place-items:center; border-radius:50%; background:#1F6B67; color:#fff; font:700 25px 'Plus Jakarta Sans',sans-serif; }
    .admin-profile-avatar-copy strong { display:block; color:#111716; font-size:16px; }
    .admin-profile-avatar-copy span { display:block; margin-top:4px; color:#657370; font-size:13px; }
    .admin-profile-form { display:grid; gap:15px; }
    .admin-profile-field { display:grid; min-width:0; gap:7px; }
    .admin-profile-field label { color:#202927; font-size:13px; font-weight:600; }
    .admin-profile-field input { width:100%; min-height:46px; border:1px solid #AEBBB8; border-radius:10px; background:#fff; padding:0 14px; color:#202927; font:400 13px Inter,sans-serif; }
    .admin-profile-field input:disabled { background:#fff; color:#202927; opacity:1; cursor:default; }
    .admin-profile-field input[aria-invalid="true"] { border-color:#B42318; }
    .admin-profile-error { color:#B42318; font-size:12px; }
    .admin-profile-meta-grid { display:grid; grid-template-columns:1fr 1fr; gap:18px 24px; margin-top:23px; }
    .admin-profile-meta-item dt { margin-bottom:7px; color:#202927; font-size:12px; font-weight:700; }
    .admin-profile-meta-item dd { margin:0; color:#4A5250; font-size:13px; line-height:1.5; }
    .admin-profile-badge { display:inline-flex; min-height:28px; align-items:center; gap:6px; border-radius:999px; background:#E8F5EA; padding:0 11px; color:#256B37; font-size:12px; font-weight:700; }
    .admin-profile-badge-role { background:#E8F4F2; color:#1F6B67; }
    .admin-profile-security-description { margin:6px 0 22px; color:#4A5250; font-size:13px; line-height:1.55; }
    .admin-profile-password-form { display:grid; gap:15px; }
    .admin-profile-password-control { position:relative; }
    .admin-profile-password-control input { padding-right:48px; }
    .admin-profile-password-toggle { position:absolute; top:0; right:5px; display:grid; width:40px; height:46px; place-items:center; border:0; background:transparent; color:#657370; cursor:pointer; }
    .admin-profile-password-toggle svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
    .admin-profile-password-hint { color:#657370; font-size:11px; line-height:1.4; }
    .admin-profile-password-submit { width:100%; margin-top:1px; }
    .admin-profile-session { margin-top:20px; }
    .admin-profile-session h3 { margin:0 0 15px; color:#111716; font-size:16px; font-weight:600; }
    .admin-profile-session-row { display:flex; align-items:center; justify-content:space-between; gap:16px; }
    .admin-profile-session-copy { display:flex; align-items:center; gap:12px; min-width:0; }
    .admin-profile-session-icon { display:grid; width:27px; height:27px; flex:0 0 27px; place-items:center; color:#1F6B67; }
    .admin-profile-session-icon svg { width:23px; height:23px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
    .admin-profile-session-copy strong { display:block; color:#202927; font-size:13px; }
    .admin-profile-session-copy small { display:block; margin-top:3px; color:#657370; font-size:11px; }
    .admin-profile-session-status { min-width:110px; border-radius:999px; background:#E8F5EA; padding:6px 12px; color:#256B37; text-align:center; font-size:11px; font-weight:700; }
    .admin-profile-alert { margin-bottom:18px; border:1px solid #B8DCD5; border-radius:10px; background:#F1FAF7; padding:12px 14px; color:#17504D; font-size:13px; }
    .admin-profile-alert-error { border-color:#F0B8B5; background:#FFF5F4; color:#9F241C; }
    .admin-profile-card-actions { display:flex; justify-content:flex-end; gap:9px; margin-top:3px; }
    @media(max-width:1050px) { .admin-profile-grid { grid-template-columns:1fr; } }
    @media(max-width:700px) {
        .admin-profile-heading-row { align-items:flex-start; flex-direction:column; }
        .admin-profile-heading-actions { width:100%; }
        .admin-profile-heading-actions .admin-button { flex:1; }
        .admin-profile-card { padding:17px; }
        .admin-profile-meta-grid { gap:15px; }
        .admin-profile-session-row { align-items:flex-start; flex-direction:column; }
        .admin-profile-session-status { width:100%; }
    }
</style>
@endpush

@section('content')
<div class="admin-profile-page">
    <div class="admin-profile-heading-row">
        <div>
            <nav class="admin-profile-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('admin.dashboard') }}">BeliPas Admin</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Profil Admin</span>
            </nav>
            <h1>Profil Admin</h1>
            <p>Kelola informasi akun dan keamanan akses administrator.</p>
        </div>

        <div class="admin-profile-heading-actions">
            @if ($isEditing)
                <a class="admin-button admin-button-outline" href="{{ route('admin.profile.show') }}">Batal</a>
                <button class="admin-button admin-button-primary" type="submit" form="admin-profile-form">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                    Simpan Perubahan
                </button>
            @else
                <a class="admin-button admin-button-outline" href="{{ route('admin.profile.show', ['edit' => 1]) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6 4 4M4 20l4.5-1 10.8-10.8a2.1 2.1 0 0 0-3-3L5.5 16 4 20Z"/></svg>
                    Edit Profil
                </a>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="admin-profile-alert" role="status">{{ session('status') }}</div>
    @endif
    @if (session('password_status'))
        <div class="admin-profile-alert" role="status">{{ session('password_status') }}</div>
    @endif
    @if ($errors->has('current_password') || $errors->has('password') || $errors->has('password_confirmation'))
        <div class="admin-profile-alert admin-profile-alert-error" role="alert">
            Periksa kembali kolom perubahan password. Pastikan password saat ini benar dan password baru memenuhi ketentuan.
        </div>
    @endif

    <div class="admin-profile-grid">
        <section class="admin-profile-card" aria-labelledby="admin-profile-information-title">
            <h2 id="admin-profile-information-title">Informasi Profil</h2>

            <div class="admin-profile-identity">
                <div class="admin-profile-avatar" aria-hidden="true">{{ $adminInitials ?: 'AD' }}</div>
                <div class="admin-profile-avatar-copy">
                    <strong>{{ $admin->name }}</strong>
                    <span>{{ $admin->email }}</span>
                </div>
            </div>

            <form
                id="admin-profile-form"
                class="admin-profile-form"
                method="POST"
                action="{{ route('admin.profile.update', ['edit' => 1]) }}"
            >
                @csrf
                @method('PUT')

                <div class="admin-profile-field">
                    <label for="admin-profile-name">Nama admin</label>
                    <input
                        id="admin-profile-name"
                        name="name"
                        type="text"
                        value="{{ old('name', $admin->name) }}"
                        maxlength="120"
                        autocomplete="name"
                        {{ $isEditing ? '' : 'disabled' }}
                        @if ($errors->has('name')) aria-invalid="true" @endif
                    >
                    @error('name')
                        <span class="admin-profile-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="admin-profile-field">
                    <label for="admin-profile-email">Email</label>
                    <input
                        id="admin-profile-email"
                        name="email"
                        type="email"
                        value="{{ old('email', $admin->email) }}"
                        maxlength="255"
                        autocomplete="email"
                        {{ $isEditing ? '' : 'disabled' }}
                        @if ($errors->has('email')) aria-invalid="true" @endif
                    >
                    @error('email')
                        <span class="admin-profile-error">{{ $message }}</span>
                    @enderror
                </div>
            </form>

            <dl class="admin-profile-meta-grid">
                <div class="admin-profile-meta-item">
                    <dt>Role</dt>
                    <dd><span class="admin-profile-badge admin-profile-badge-role">{{ $roleLabel }}</span></dd>
                </div>
                <div class="admin-profile-meta-item">
                    <dt>Status akun</dt>
                    <dd>
                        @if ($admin->is_active)
                            <span class="admin-profile-badge"><span aria-hidden="true">✓</span> Aktif</span>
                        @else
                            <span class="admin-profile-badge" style="background:#FCE8E6;color:#A12622;">Nonaktif</span>
                        @endif
                    </dd>
                </div>
                <div class="admin-profile-meta-item">
                    <dt>Tanggal dibuat</dt>
                    <dd>{{ $admin->created_at?->locale('id')->translatedFormat('d F Y') ?? '—' }}</dd>
                </div>
                <div class="admin-profile-meta-item">
                    <dt>Terakhir login</dt>
                    <dd>
                        {{ $admin->last_login_at?->timezone(config('app.timezone'))->locale('id')->translatedFormat('d F Y, H.i') ?? 'Belum tercatat' }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="admin-profile-card" aria-labelledby="admin-profile-security-title">
            <h2 id="admin-profile-security-title">Keamanan Akun</h2>
            <p class="admin-profile-security-description">Gunakan password unik yang tidak digunakan di layanan lain.</p>

            <form class="admin-profile-password-form" method="POST" action="{{ route('admin.profile.password.update') }}">
                @csrf
                @method('PUT')

                <div class="admin-profile-field">
                    <label for="admin-current-password">Password saat ini</label>
                    <div class="admin-profile-password-control">
                        <input id="admin-current-password" name="current_password" type="password" placeholder="Masukkan password saat ini" autocomplete="current-password" required>
                        <button class="admin-profile-password-toggle" type="button" data-password-toggle aria-controls="admin-current-password" aria-label="Tampilkan password">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </button>
                    </div>
                    @error('current_password')
                        <span class="admin-profile-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="admin-profile-field">
                    <label for="admin-new-password">Password baru</label>
                    <div class="admin-profile-password-control">
                        <input id="admin-new-password" name="password" type="password" placeholder="Minimal 8 karakter" autocomplete="new-password" minlength="8" required>
                        <button class="admin-profile-password-toggle" type="button" data-password-toggle aria-controls="admin-new-password" aria-label="Tampilkan password">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </button>
                    </div>
                    <span class="admin-profile-password-hint">Minimal 8 karakter, kombinasi huruf dan angka.</span>
                    @error('password')
                        <span class="admin-profile-error">{{ $message }}</span>
                    @enderror
                </div>

                <div class="admin-profile-field">
                    <label for="admin-confirm-password">Konfirmasi password baru</label>
                    <div class="admin-profile-password-control">
                        <input id="admin-confirm-password" name="password_confirmation" type="password" placeholder="Ulangi password baru" autocomplete="new-password" minlength="8" required>
                        <button class="admin-profile-password-toggle" type="button" data-password-toggle aria-controls="admin-confirm-password" aria-label="Tampilkan password">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                        </button>
                    </div>
                    @error('password_confirmation')
                        <span class="admin-profile-error">{{ $message }}</span>
                    @enderror
                </div>

                <button class="admin-button admin-button-primary admin-profile-password-submit" type="submit">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3M12 14v3"/></svg>
                    Ubah Password
                </button>
            </form>

            <div class="admin-profile-session">
                <h3>Sesi terakhir</h3>
                <div class="admin-profile-session-row">
                    <div class="admin-profile-session-copy">
                        <span class="admin-profile-session-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M3 12h3l3-8 5 16 3-8h4"/></svg>
                        </span>
                        <span>
                            <strong>Sesi saat ini</strong>
                            <small>Login sebagai {{ $admin->email }}</small>
                        </span>
                    </div>
                    <span class="admin-profile-session-status">Aktif</span>
                </div>
            </div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.getAttribute('aria-controls'));
            if (!input) return;

            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        });
    });
});
</script>
@endpush
