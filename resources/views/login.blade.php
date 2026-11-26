<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Acceso — LockNode Intelligence</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#344B40">
    <link rel="apple-touch-icon" href="/favicon.ico">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#F5F3EE] text-[#242622] antialiased min-h-dvh"
      x-data="{ isOffline: !navigator.onLine, showOnlineToast: false }"
      @online.window="isOffline = false; showOnlineToast = true; setTimeout(() => showOnlineToast = false, 3000)"
      @offline.window="isOffline = true">

    <livewire:auth.login />

    <!-- Aviso sin conexión -->
    <div x-show="isOffline"
         x-transition.opacity
         role="status"
         class="fixed bottom-4 left-4 right-4 sm:right-auto sm:w-80 z-50 bg-[#F6EFE2] border border-[#DECBA8] rounded px-4 py-3 text-xs text-[#7A4F12]"
         x-cloak>
        <p class="font-semibold">Sin conexión a internet</p>
        <p class="mt-0.5 text-[11px]">Se requiere red para iniciar sesión.</p>
    </div>

    <div x-show="showOnlineToast"
         x-transition.opacity
         role="status"
         class="fixed bottom-4 left-4 right-4 sm:right-auto sm:w-80 z-50 bg-[#E8F0EC] border border-[#C5D8CE] rounded px-4 py-3 text-xs text-[#28543F]"
         x-cloak>
        <p class="font-semibold">Conexión restablecida</p>
    </div>

    @livewireScripts
</body>
</html>
