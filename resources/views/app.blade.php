<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0f2d3e">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        @php
            $brandCompany = \App\Models\CompanySetting::current();
            $brandFavicon = $brandCompany->faviconUrl();
        @endphp
        @if($brandFavicon)
            <link rel="icon" href="{{ $brandFavicon }}">
            <link rel="apple-touch-icon" href="{{ $brandFavicon }}">
        @endif
        <meta name="description" content="Sistem Informasi Sumber Daya Manusia (HRIS) internal perusahaan untuk pengelolaan organisasi, karyawan, penempatan, shift, dan absensi lapangan.">
        <link rel="manifest" href="/manifest.webmanifest">
        <title inertia>{{ $brandCompany->name ?: config('app.name', 'HRIS Internal') }}</title>

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

        @routes
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-[#f4f6f8] text-[#0f172a]">
        @inertia
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js').catch(() => {});
                });
            }
        </script>
    </body>
</html>
