{{-- Meta & aset PWA. Disertakan di semua halaman publik dan panel Filament. --}}
<link rel="manifest" href="/manifest.json?v=9">
<meta name="theme-color" content="#2563eb">
<meta name="application-name" content="Pinjam Ruang">

{{-- iOS: wajib supaya bisa "Add to Home Screen" dan menerima Web Push (iOS 16.4+). --}}
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Pinjam Ruang">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=9">
<link rel="icon" type="image/png" href="/purbayan.png?v=9">

{{-- Konfigurasi untuk /js/pwa.js --}}
<meta name="vapid-key" content="{{ config('webpush.public_key') }}">
<meta name="pwa-authenticated" content="{{ auth()->check() ? '1' : '0' }}">
<meta name="pwa-is-admin" content="{{ auth()->check() && (auth()->user()->is_admin || auth()->user()->email === 'admin@ruangan.com') ? '1' : '0' }}">
<meta name="pwa-csrf" content="{{ csrf_token() }}">

<script src="/js/pwa.js?v=9" defer></script>
