<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'Admin') - BeliPas</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --teal: #1F6B67;
            --mint: #A5E9DD;
            --border: #DAE5E3;
            --text: #223432;
            --muted: #657370;
            --surface: #F5FAF9;
        }

        * { box-sizing: border-box; }
        .sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            color: var(--text);
            background: #fff;
        }

        a { color: inherit; text-decoration: none; }

        .admin-shell {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 248px;
            flex-shrink: 0;
            padding: 22px 12px;
            border-right: 1px solid var(--border);
            background: #fff;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px 30px;
        }

        .brand-mark {
            display: grid;
            place-items: center;
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: var(--teal);
            color: white;
            font-weight: 700;
            font-size: 22px;
        }

        .brand strong {
            font-size: 20px;
            color: #164D49;
        }

        .brand small {
            display: block;
            margin-top: 3px;
            color: var(--muted);
            font-size: 11px;
        }

        .nav-group { margin: 15px 0 23px; }

        .nav-heading {
            padding: 0 10px;
            margin-bottom: 10px;
            color: #89938F;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            border-radius: 10px;
            padding: 13px 12px;
            margin-bottom: 5px;
            font-size: 13px;
            font-weight: 600;
        }

        .nav-link.active {
            background: #A5E9DD;
            color: #165853;
            border-left: none;
        }

        .nav-link.active::before {
            content: "";
            position: absolute;
            left: -12px;
            top: 9px;
            bottom: 9px;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background: #1F6B67;
        }

        .nav-link.disabled {
            color: #929C99;
            cursor: not-allowed;
        }

        .main-area {
            flex: 1;
            min-width: 0;
        }

        .topbar {
            height: 69px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 32px;
            border-bottom: 1px solid var(--border);
        }

        .topbar-label {
            color: var(--muted);
            font-size: 13px;
        }

        .admin-account {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
        }

        .avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--teal);
            color: #fff;
            display: grid;
            place-items: center;
            font-weight: 700;
        }

        .content {
            padding: 32px 40px;
            max-width: 1700px;
            margin: auto;
        }

        h1, h2, h3 {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        h1 {
            font-size: 29px;
            font-weight: 600;
            margin: 10px 0 7px;
        }

        .breadcrumb {
            color: var(--teal);
            font-size: 12px;
            font-weight: 600;
        }

        .subtitle {
            color: var(--muted);
            margin: 0 0 28px;
            font-size: 14px;
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
        }

        .card {
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 20px;
            background: #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,.025);
        }

        .stat-label {
            color: var(--muted);
            font-size: 13px;
        }

        .stat-number {
            margin-top: 12px;
            font-size: 26px;
            font-weight: 700;
        }

        .section-title {
            font-size: 18px;
            margin: 30px 0 16px;
        }

        .table-wrap { overflow-x: auto; }

        table {
            border-collapse: collapse;
            width: 100%;
            font-size: 13px;
        }

        th {
            text-align: left;
            color: #495B57;
            background: var(--surface);
            font-size: 12px;
            padding: 15px;
        }

        td {
            border-bottom: 1px solid var(--border);
            padding: 17px 15px;
        }

        .empty-state {
            padding: 42px 20px;
            text-align: center;
            color: var(--muted);
        }

        .brand-mark-image { display:block; width:40px; height:40px; flex:0 0 40px; border-radius:11px; object-fit:contain; }
        .brand-copy strong { display:block; color:#164D49; font-family:'Plus Jakarta Sans',sans-serif; }
        .sidebar { position:sticky; top:0; display:flex; flex-direction:column; height:100vh; }
        .sidebar-navigation { flex:1; min-height:0; overflow-y:auto; }
        .nav-heading { margin-top:0; }
        .nav-link svg, .sidebar-logout-button svg { width:19px; height:19px; flex:0 0 19px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
        .sidebar-footer { padding-top:14px; border-top:1px solid #E7EEEC; }
        .sidebar-logout-button { display:flex; width:100%; min-height:46px; align-items:center; gap:12px; border:1px solid var(--border); border-radius:10px; background:#fff; padding:0 12px; color:#B42318; font-size:13px; font-weight:600; text-align:left; }
        .sidebar-logout-button:hover { background:#FFF7F6; }
        .topbar { position:relative; z-index:20; gap:20px; }
        .topbar-search { display:flex; width:min(100%,320px); height:46px; align-items:center; gap:10px; border:1px solid #AEBBB8; border-radius:10px; padding:0 13px; }
        .topbar-search svg { width:18px; height:18px; flex:0 0 18px; fill:none; stroke:#657370; stroke-width:1.7; stroke-linecap:round; }
        .topbar-search input { width:100%; min-width:0; border:0; outline:0; color:#202927; font-size:13px; background:transparent; }
        .topbar-search input::placeholder { color:#929C99; }
        .topbar-actions { display:flex; align-items:center; gap:16px; }
        .topbar-icon-button { display:grid; width:38px; height:38px; place-items:center; border:0; border-radius:9px; background:transparent; color:#4A5250; }
        .topbar-icon-button svg { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.7; stroke-linecap:round; stroke-linejoin:round; }
        .admin-account { position:relative; }
        .admin-account-trigger { display:flex; min-height:44px; align-items:center; gap:10px; border:0; border-radius:10px; background:transparent; padding:3px 5px; text-align:left; }
        .admin-account-trigger:hover { background:#F4FAF9; }
        .admin-account-info small { display:block; margin-top:3px; color:#657370; font-size:11px; }
        .account-chevron { width:16px; height:16px; margin-left:5px; fill:none; stroke:#4A5250; stroke-width:1.8; }
        .admin-account-menu { position:absolute; top:calc(100% + 10px); right:0; z-index:50; width:250px; border:1px solid var(--border); border-radius:13px; background:#fff; padding:8px; box-shadow:0 12px 35px #1117161f; }
        .admin-account-menu[hidden] { display:none; }
        .admin-account-menu-identity { display:flex; align-items:center; gap:10px; padding:9px 8px 12px; }
        .admin-account-menu-identity strong,.admin-account-menu-identity small { display:block; overflow:hidden; max-width:175px; text-overflow:ellipsis; white-space:nowrap; }
        .admin-account-menu-identity small { margin-top:3px; color:#657370; font-size:11px; }
        .admin-account-menu a,.admin-account-menu button { display:flex; width:100%; min-height:42px; align-items:center; gap:10px; border:0; border-radius:8px; background:transparent; padding:0 9px; color:#34413F; font-size:13px; text-align:left; }
        .admin-account-menu a:hover,.admin-account-menu button:hover { background:#F4FAF9; }
        .admin-account-menu button { color:#B42318; }
        .admin-account-menu svg { width:18px; height:18px; fill:none; stroke:currentColor; stroke-width:1.7; }
        .admin-logout-dialog { width:min(480px,calc(100% - 32px)); max-width:none; border:0; border-radius:16px; padding:0; background:transparent; }
        .admin-logout-dialog::backdrop { background:#0007; }
        .admin-logout-dialog-card { border-radius:16px; background:#fff; padding:24px; box-shadow:0 20px 60px #0003; }
        .admin-logout-dialog-top { display:flex; justify-content:space-between; }
        .admin-logout-icon-tile { display:grid; width:50px; height:50px; place-items:center; border-radius:13px; background:#FDEDEC; color:#C62828; }
        .admin-logout-icon-tile svg,.admin-logout-close svg { width:22px; height:22px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; }
        .admin-logout-close { border:0; background:transparent; color:#596461; }
        .admin-logout-dialog-copy { margin-top:20px; }
        .admin-logout-dialog-copy h2 { margin:0; font-size:19px; }
        .admin-logout-dialog-copy p { color:#596461; font-size:14px; }
        .admin-logout-dialog-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:25px; }
        .admin-logout-dialog-actions form { margin:0; }
        .admin-button { display:inline-flex; min-height:46px; align-items:center; justify-content:center; border:1px solid var(--teal); border-radius:11px; background:#fff; padding:0 18px; color:var(--teal); font:600 14px Inter,sans-serif; cursor:pointer; }
        .admin-button-danger { border-color:#B42318; background:#B42318; color:#fff; }
        @media(max-width:700px) {
            .sidebar { height:auto; padding-bottom:10px; }
            .sidebar-navigation { display:flex; gap:12px; overflow-x:auto; }
            .nav-group { flex:0 0 auto; margin:8px 0 12px; }
            .nav-heading { display:none; }
            .nav-link { min-width:max-content; }
            .sidebar-footer { padding-top:10px; }
            .sidebar-logout-button { justify-content:center; }
            .topbar { gap:8px; }
            .topbar-search { width:min(48%,240px); }
            .topbar-actions { gap:7px; }
            .admin-account-info,.account-chevron { display:none; }
        }

        @media (max-width: 1100px) {
            .stat-grid { grid-template-columns: repeat(2, 1fr); }
            .sidebar { width: 215px; }
            .content { padding: 25px; }
        }

        @media (max-width: 700px) {
            .admin-shell { flex-direction: column; }
            .sidebar { width: 100%; }
            .topbar { padding: 0 20px; }
            .stat-grid { grid-template-columns: 1fr; }
        }
    </style>

    @stack('styles')
</head>
<body>
<div class="admin-shell">

    <x-admin.sidebar />

    <div class="main-area">
        <x-admin.topbar />

        <main class="content">
            @yield('content')
        </main>
    </div>

</div>
<x-admin.logout-confirmation-dialog />

<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-admin-account-toggle]');
    const menu = document.querySelector('[data-admin-account-menu]');
    const dialog = document.querySelector('[data-admin-logout-dialog]');
    const search = document.querySelector('[data-admin-menu-search]');

    toggle?.addEventListener('click', () => {
        const open = menu?.hidden ?? false;
        if (menu) menu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (event) => {
        if (menu && !event.target.closest('[data-admin-account]')) {
            menu.hidden = true;
            toggle?.setAttribute('aria-expanded', 'false');
        }
    });
    document.querySelectorAll('[data-open-admin-logout]').forEach((button) => button.addEventListener('click', () => {
        if (menu) menu.hidden = true;
        toggle?.setAttribute('aria-expanded', 'false');
        if (dialog && !dialog.open) dialog.showModal();
    }));
    document.querySelectorAll('[data-close-admin-logout]').forEach((button) => button.addEventListener('click', () => dialog?.close()));
    dialog?.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
    search?.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase('id');
        document.querySelectorAll('.sidebar .nav-group').forEach((group) => {
            let matches = 0;
            group.querySelectorAll('[data-nav-label]').forEach((link) => {
                const visible = link.dataset.navLabel.toLocaleLowerCase('id').includes(query);
                link.hidden = !visible;
                if (visible) matches++;
            });
            group.hidden = matches === 0;
        });
    });
});
</script>
</body>
</html>
