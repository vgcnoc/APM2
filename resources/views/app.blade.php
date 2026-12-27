<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title inertia>ISP Management System</title>
    <meta name="description" content="Aplikasi Manajemen Pelanggan & Infrastruktur ISP">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />

    @php
        $domainCompany = \App\Support\CompanyDomain::company();
        $favicon = $domainCompany ? $domainCompany->favicon_url : \App\Models\Setting::get('app_favicon');
        $defaultTheme = \App\Http\Controllers\SettingController::resolveAppTheme();
    @endphp
    @if($favicon)
        <link rel="icon" href="{{ asset('storage/' . $favicon) }}">
        <link rel="shortcut icon" href="{{ asset('storage/' . $favicon) }}">
    @elseif(!$domainCompany)
        <link rel="icon" href="/favicon.ico">
    @endif

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    <!-- Multi-Theme Init Script (Anti-FOUC) -->
    <script>
        (function() {
            try {
                var validThemes = [
                    'midnight-cobalt',
                    'arctic-clean', 'azure-ocean', 'ivory-executive', 'emerald-breeze', 'lavender-mist', 'royal-violet', 'slate-platinum'
                ];
                var darkThemes = [
                    'midnight-cobalt'
                ];
                var legacyRemovedDarkThemes = [
                    'obsidian-cyber', 'matrix-noc', 'royal-purple', 'carbon-amber', 'stealth-crimson'
                ];
                var serverDefault = @json($defaultTheme);
                if (legacyRemovedDarkThemes.indexOf(serverDefault) !== -1) serverDefault = 'midnight-cobalt';
                if (validThemes.indexOf(serverDefault) === -1) serverDefault = 'arctic-clean';
                window.__APP_DEFAULT_THEME__ = serverDefault;

                // Bersihkan key tema lama secara permanen
                localStorage.removeItem('apm_theme');
                localStorage.removeItem('apm_bg_pattern');

                var saved = localStorage.getItem('apm_ui_theme');
                if (saved && legacyRemovedDarkThemes.indexOf(saved) !== -1) {
                    saved = 'midnight-cobalt';
                    localStorage.setItem('apm_ui_theme', saved);
                }
                var active = (saved && validThemes.indexOf(saved) !== -1) ? saved : serverDefault;
                var isDark = darkThemes.indexOf(active) !== -1;

                var validSidebarThemes = ['black', 'theme'];
                var savedSidebar = localStorage.getItem('apm_sidebar_theme');
                var activeSidebar = (savedSidebar && validSidebarThemes.indexOf(savedSidebar) !== -1) ? savedSidebar : 'black';
                var isDarkSidebar = activeSidebar === 'black' || isDark || active === 'royal-violet';

                var root = document.documentElement;
                root.setAttribute('data-theme', active);
                root.setAttribute('data-sidebar-theme', activeSidebar);
                root.removeAttribute('data-bg-pattern');
                if (isDark) {
                    root.classList.add('dark');
                    root.style.colorScheme = 'dark';
                } else {
                    root.classList.remove('dark');
                    root.style.colorScheme = 'light';
                }
                if (isDarkSidebar) {
                    root.classList.add('dark-sidebar');
                } else {
                    root.classList.remove('dark-sidebar');
                }
            } catch (e) {}
        })();

        // Auto-recovery jika chunk Vite lama 404 (mencegah layar putih saat browser membuka sesi lama)
        window.addEventListener('error', function(e) {
            if (e && e.target && (e.target.tagName === 'SCRIPT' || e.target.tagName === 'LINK')) {
                var src = e.target.src || e.target.href || '';
                if (src.indexOf('/build/') !== -1) {
                    var lastReload = sessionStorage.getItem('apm_chunk_reload');
                    var now = Date.now();
                    if (!lastReload || now - parseInt(lastReload, 10) > 8000) {
                        sessionStorage.setItem('apm_chunk_reload', String(now));
                        window.location.reload();
                    }
                }
            }
        }, true);
    </script>

    @routes
    @vite(['resources/js/app.js'])
    @inertiaHead
</head>
<body class="font-sans antialiased @guest auth-device-scale @else auth-app-scale @endguest">
    @inertia
</body>
</html>
