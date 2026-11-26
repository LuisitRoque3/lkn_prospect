<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Expediente Empresarial - Locknode Intelligence</title>
    <meta name="theme-color" content="#080710">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#080710] text-[#f7f8f8] antialiased min-h-dvh">
    <nav class="bg-[#0c0b14]/70 backdrop-blur-md border-b border-white/5 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="{{ route('dashboard') }}" class="px-3 py-1.5 bg-white/5 border border-white/10 rounded-xl text-[10px] font-black uppercase tracking-wider text-[#b4bcd0] hover:bg-white/10 transition-all">
                    ← Directorio
                </a>
                <span class="text-xs font-black uppercase tracking-[0.2em] text-[#5e6ad2] bg-[#5e6ad2]/10 px-3 py-1 rounded-full border border-[#5e6ad2]/20">
                    Locknode Intelligence
                </span>
            </div>
            <div class="text-right hidden sm:block">
                <p class="text-xs font-black uppercase text-white">{{ auth()->user()->name }}</p>
                <p class="text-[10px] text-[#b4bcd0]/60">{{ auth()->user()->email }}</p>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
        <livewire:expediente-empresa :cuenta-id="$cuentaId" />
    </main>

    @livewireScripts
</body>
</html>
