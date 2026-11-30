<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5fbf8">
    <title>@yield('title', 'Beranda') · BeliPas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="user-app-page">
    @php
        $hasHistoricalReplay = ($is_historical_replay ?? false) || ($commodity['is_historical_replay'] ?? false);
    @endphp
    @if ($hasHistoricalReplay)
        <aside class="border-b border-user-dashboard-border bg-user-dashboard-surface px-6 py-3 text-sm text-user-dashboard-brand" role="note">
            <strong>REPLAY HISTORIS</strong> · Prediksi menggunakan tanggal acuan historis, bukan prediksi live. Harga tercatat tetap terpisah dari hasil model. Cakupan wilayah mengikuti pasar acuan yang ditampilkan.
        </aside>
    @endif
    <x-user.dashboard-header :profile="$profile" :active-nav="$activeNav ?? 'dashboard'" :detail-code="$detailCode ?? ($commodities[0]['id'] ?? 'cabai-rawit-merah')" />
    @yield('content')
    <x-user.logout-confirmation-dialog />
    <x-user.record-shopping-modal :commodities="$commodities ?? []" />
    <div class="user-dashboard-toast" data-dashboard-toast role="status" aria-live="polite" hidden></div>
</body>
</html>
