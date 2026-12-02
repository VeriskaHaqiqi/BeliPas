@php
    $admin = auth()->user();
    $nameParts = preg_split('/\s+/', trim($admin?->name ?? 'Admin')) ?: ['A'];
    $adminInitials = collect($nameParts)
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    $roleLabel = $admin?->role === 'admin'
        ? 'Admin'
        : \Illuminate\Support\Str::headline((string) ($admin?->role ?? 'Admin'));
@endphp

<header class="topbar">
    <div class="topbar-search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>
        <label class="sr-only" for="admin-menu-search">Cari menu</label>
        <input
            id="admin-menu-search"
            type="search"
            placeholder="Cari menu..."
            autocomplete="off"
            data-admin-menu-search
        >
    </div>

    <div class="topbar-actions">
        <button class="topbar-icon-button" type="button" disabled aria-label="Notifikasi belum tersedia" title="Notifikasi belum tersedia">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
        </button>

        <div class="admin-account" data-admin-account>
            <button
                class="admin-account-trigger"
                type="button"
                data-admin-account-toggle
                aria-expanded="false"
                aria-controls="admin-account-menu"
            >
                <span class="avatar" aria-hidden="true">{{ $adminInitials ?: 'AD' }}</span>
                <span class="admin-account-info">
                    <strong>{{ $admin?->name }}</strong>
                    <small>{{ $roleLabel }}</small>
                </span>
                <svg class="account-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg>
            </button>

            <div class="admin-account-menu" id="admin-account-menu" data-admin-account-menu hidden>
                <div class="admin-account-menu-identity">
                    <span class="avatar" aria-hidden="true">{{ $adminInitials ?: 'AD' }}</span>
                    <span>
                        <strong>{{ $admin?->name }}</strong>
                        <small>{{ $admin?->email }}</small>
                    </span>
                </div>
                <a href="{{ route('admin.profile.show') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 20c.7-3.5 3.3-5.5 7.5-5.5s6.8 2 7.5 5.5"/></svg>
                    Profil Admin
                </a>
                <button type="button" data-open-admin-logout>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="M14 16l4-4-4-4M18 12H9"/></svg>
                    Logout
                </button>
            </div>
        </div>
    </div>
</header>
