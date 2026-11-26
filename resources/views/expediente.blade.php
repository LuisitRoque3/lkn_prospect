<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Expediente — LockNode Intelligence</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#344B40">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#F5F3EE] text-[#242622] antialiased min-h-dvh">
    <nav aria-label="Navegación de expediente" class="bg-[#FDFCF9] border-b border-[#DDD9D0] sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-15 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-[#5D6058] hover:text-[#242622] transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18"/></svg>
                    <span>Catálogo</span>
                </a>
                <span class="text-[#DDD9D0]" aria-hidden="true">/</span>
                <span class="font-mono text-xs tracking-[0.12em] uppercase text-[#344B40] font-medium">LockNode Intelligence</span>
            </div>
            <div class="text-right hidden sm:block">
                <p class="text-xs font-medium text-[#242622] leading-none">{{ auth()->user()->name }}</p>
                <p class="font-mono text-[10px] text-[#5D6058] mt-1">{{ auth()->user()->email }}</p>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 pb-16">
        <livewire:expediente-empresa :cuenta-id="$cuentaId" />
    </main>

    @livewireScripts
</body>
</html>
