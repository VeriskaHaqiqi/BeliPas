<aside class="sidebar" aria-label="Sidebar Admin">
    <a class="brand" href="{{ route('admin.dashboard') }}" aria-label="BeliPas, Dashboard Admin">
        <img class="brand-mark-image" src="{{ asset('images/belipas-brand-logo.png') }}" width="40" height="40" alt="">
        <span class="brand-copy"><strong>BeliPas</strong><small>Admin Dashboard</small></span>
    </a>

    <nav class="sidebar-navigation" aria-label="Navigasi Admin">
        <section class="nav-group">
            <h2 class="nav-heading">OVERVIEW</h2>
            <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" data-nav-label="Dashboard Admin" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.4"/></svg><span>Dashboard Admin</span>
            </a>
        </section>
        <section class="nav-group">
            <h2 class="nav-heading">DATA MANAGEMENT</h2>
            @if(Route::has('admin.prices.index'))
                <a href="{{ route('admin.prices.index') }}" class="nav-link {{ request()->routeIs('admin.prices.*') ? 'active' : '' }}" data-nav-label="Manajemen Data Harga"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6"/></svg><span>Manajemen Data Harga</span></a>
            @else
                <span class="nav-link disabled" aria-disabled="true" data-nav-label="Manajemen Data Harga">▤ &nbsp; Manajemen Data Harga</span>
            @endif
            <a href="{{ route('admin.commodities.index') }}" class="nav-link {{ request()->routeIs('admin.commodities.*', 'admin.markets.*') ? 'active' : '' }}" data-nav-label="Manajemen Komoditas Pasar" @if(request()->routeIs('admin.commodities.*', 'admin.markets.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3.5 8 4.5v8l-8 4.5L4 16V8l8-4.5Z"/><path d="m4.4 8.2 7.6 4.4 7.6-4.4M12 12.6v7.6"/></svg><span>Manajemen Komoditas &amp; Pasar</span>
            </a>
        </section>
        <section class="nav-group">
            <h2 class="nav-heading">MACHINE LEARNING</h2>
            <a href="{{ route('admin.ml.evaluations') }}" class="nav-link {{ request()->routeIs('admin.ml.evaluations') ? 'active' : '' }}" data-nav-label="Manajemen Model Evaluasi" @if(request()->routeIs('admin.ml.evaluations')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19V9m7 10V5m7 14v-7"/></svg><span>Manajemen Model &amp; Evaluasi</span></a>
            <a href="{{ route('admin.ml.forecasts') }}" class="nav-link {{ request()->routeIs('admin.ml.forecasts') ? 'active' : '' }}" data-nav-label="Monitoring Forecasting" @if(request()->routeIs('admin.ml.forecasts')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h3l3-8 5 16 3-8h4"/></svg><span>Monitoring Forecasting</span></a>
            <a href="{{ route('admin.ml.recommendations') }}" class="nav-link {{ request()->routeIs('admin.ml.recommendations') ? 'active' : '' }}" data-nav-label="Recommendation Engine" @if(request()->routeIs('admin.ml.recommendations')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.3 5.7L20 11l-5.7 2.3L12 19l-2.3-5.7L4 11l5.7-2.3L12 3Z"/></svg><span>Recommendation Engine</span></a>
        </section>
        <section class="nav-group">
            <h2 class="nav-heading">ACCOUNT</h2>
            @foreach(['users' => ['users', 'Pengguna UMKM'], 'accounts' => ['accounts', 'Admin & Hak Akses'], 'audit' => ['audit', 'Log & Audit']] as $menu => [$permission, $label])
                @if(auth()->user()->canManageAdmin($permission))
                    <a class="nav-link {{ request()->routeIs('admin.'.$menu.'.*') ? 'active' : '' }}" data-nav-label="{{ $label }}" href="{{ route('admin.'.$menu.'.index') }}">{{ $label }}</a>
                @endif
            @endforeach
            <a href="{{ route('admin.profile.show') }}" class="nav-link {{ request()->routeIs('admin.profile.*') ? 'active' : '' }}" data-nav-label="Profil Admin" @if(request()->routeIs('admin.profile.*')) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 20c.7-3.5 3.3-5.5 7.5-5.5s6.8 2 7.5 5.5"/></svg><span>Profil Admin</span></a>
        </section>
    </nav>

    <div class="sidebar-footer"><button class="sidebar-logout-button" type="button" data-open-admin-logout><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10"/><path d="m14 16 4-4-4-4M18 12H9"/></svg><span>Logout</span></button></div>
</aside>
