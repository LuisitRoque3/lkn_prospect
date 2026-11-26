<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>LockNode Intelligence</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#344B40">
    <link rel="apple-touch-icon" href="/favicon.ico">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#F5F3EE] text-[#242622] antialiased min-h-dvh pb-safe"
      x-data="{
          activeTab: 'leads',
          isKeyboardOpen: false,
          isOffline: !navigator.onLine,
          showOnlineToast: false,
          deferredPrompt: null,
          showIOSPrompt: false
      }"
      @focusin="isKeyboardOpen = ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName)"
      @focusout="setTimeout(() => { isKeyboardOpen = ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) }, 50)"
      @online.window="isOffline = false; showOnlineToast = true; setTimeout(() => showOnlineToast = false, 3000)"
      @offline.window="isOffline = true"
      @beforeinstallprompt.window="event.preventDefault(); deferredPrompt = event">

    <!-- NAVEGACIÓN GLOBAL EDITORIAL -->
    <nav aria-label="Navegación principal" class="bg-[#FDFCF9] border-b border-[#DDD9D0] sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-15">

                <!-- Identidad y Pestañas (Desktop) -->
                <div class="flex items-center gap-8">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 text-[#242622]">
                        <span class="w-2 h-2 bg-[#344B40] inline-block" aria-hidden="true"></span>
                        <span class="font-mono text-xs tracking-[0.14em] uppercase font-medium">LockNode Intelligence</span>
                    </a>

                    <div class="hidden sm:flex items-center gap-1" role="tablist">
                        <button type="button"
                                role="tab"
                                :aria-selected="activeTab === 'leads'"
                                @click="activeTab = 'leads'"
                                :class="activeTab === 'leads' ? 'text-[#242622] border-[#344B40] font-semibold' : 'text-[#5D6058] border-transparent hover:text-[#242622]'"
                                class="h-15 px-3 text-xs border-b-2 transition-colors cursor-pointer">
                            Catálogo de Empresas
                        </button>
                        @if(auth()->user()->is_admin)
                            <button type="button"
                                    role="tab"
                                    :aria-selected="activeTab === 'config'"
                                    @click="activeTab = 'config'"
                                    :class="activeTab === 'config' ? 'text-[#242622] border-[#344B40] font-semibold' : 'text-[#5D6058] border-transparent hover:text-[#242622]'"
                                    class="h-15 px-3 text-xs border-b-2 transition-colors cursor-pointer">
                                Administración
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Perfil y Cierre de sesión -->
                <div class="flex items-center gap-4">
                    <div class="hidden md:block text-right">
                        <div class="flex items-center gap-2 justify-end">
                            <p class="text-xs font-medium text-[#242622] leading-none">{{ auth()->user()->name }}</p>
                            @if(auth()->user()->is_admin)
                                <span class="font-mono text-[10px] uppercase tracking-wider px-1.5 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm">Admin</span>
                            @endif
                        </div>
                        <p class="font-mono text-[10px] text-[#5D6058] mt-1">{{ auth()->user()->email }}</p>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="mi-btn-secondary px-3 py-1.5 text-xs font-medium cursor-pointer">
                            Salir
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </nav>

    <!-- CONTENIDO PRINCIPAL -->
    <main class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 pb-28 sm:pb-12">
        <div x-show="activeTab === 'leads'">
            <livewire:prospectos />
        </div>

        @if(auth()->user()->is_admin)
            <div x-show="activeTab === 'config'" x-cloak>
                <livewire:configurador />
            </div>
        @endif
    </main>

    <!-- BARRA INFERIOR MÓVIL -->
    <nav aria-label="Navegación móvil"
         class="sm:hidden fixed bottom-0 left-0 right-0 z-40 bg-[#FDFCF9] border-t border-[#DDD9D0] pb-safe flex justify-around items-center h-14 px-4"
         x-show="!isKeyboardOpen">
        <button type="button"
                @click="activeTab = 'leads'"
                :class="activeTab === 'leads' ? 'text-[#344B40] font-semibold' : 'text-[#5D6058]'"
                class="flex items-center gap-2 text-xs py-2 px-4 cursor-pointer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
            <span>Catálogo</span>
        </button>
        @if(auth()->user()->is_admin)
            <button type="button"
                    @click="activeTab = 'config'"
                    :class="activeTab === 'config' ? 'text-[#344B40] font-semibold' : 'text-[#5D6058]'"
                    class="flex items-center gap-2 text-xs py-2 px-4 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/></svg>
                <span>Administración</span>
            </button>
        @endif
    </nav>

    <!-- Banner PWA discreto -->
    <div x-show="deferredPrompt && !isKeyboardOpen"
         x-transition.opacity
         class="fixed bottom-18 left-4 right-4 sm:left-auto sm:right-6 sm:w-80 z-50 bg-[#FDFCF9] border border-[#DDD9D0] rounded p-4 shadow-sm flex items-center justify-between gap-3"
         x-cloak>
        <div class="flex-1">
            <p class="text-xs font-semibold text-[#242622]">Instalar aplicación</p>
            <p class="text-[11px] text-[#5D6058] mt-0.5">Acceso directo desde tu pantalla de inicio.</p>
        </div>
        <div class="flex gap-2">
            <button type="button" @click="deferredPrompt = null" class="mi-btn-secondary px-2.5 py-1.5 text-[11px]">Luego</button>
            <button type="button" @click="deferredPrompt.prompt(); deferredPrompt.userChoice.then(choice => { if(choice.outcome === 'accepted') { deferredPrompt = null } })" class="mi-btn-primary px-2.5 py-1.5 text-[11px]">Instalar</button>
        </div>
    </div>

    <!-- Estados de conectividad -->
    <div x-show="isOffline" x-transition.opacity role="status" class="fixed bottom-18 left-4 right-4 sm:right-auto sm:w-72 z-50 bg-[#F6EFE2] border border-[#DECBA8] rounded px-4 py-3 text-xs text-[#7A4F12]" x-cloak>
        <p class="font-semibold">Sin conexión</p>
        <p class="text-[11px] mt-0.5">Modo lectura. Se requiere red para guardar cambios.</p>
    </div>

    <div x-show="showOnlineToast" x-transition.opacity role="status" class="fixed bottom-18 left-4 right-4 sm:right-auto sm:w-72 z-50 bg-[#E8F0EC] border border-[#C5D8CE] rounded px-4 py-3 text-xs text-[#28543F]" x-cloak>
        <p class="font-semibold">Conexión restablecida</p>
    </div>

    @livewireScripts

    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            });
        }
        window.hapticPulse = function (type = 'light') {
            if (!navigator.vibrate) return;
            if (type === 'success') navigator.vibrate([20, 40, 20]);
            else if (type === 'warning') navigator.vibrate([60, 40, 60]);
            else navigator.vibrate(15);
        };
    </script>
</body>
</html>
