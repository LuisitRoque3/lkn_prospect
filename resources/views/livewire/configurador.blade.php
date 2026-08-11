<div class="min-h-screen bg-[#fdfaf6] py-8 px-4 sm:px-6 lg:px-8 font-sans">
    <div class="max-w-7xl mx-auto space-y-8">
        
        <!-- HEADER -->
        <header class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pb-6 border-b border-[#3d2b1f]/10">
            <div class="space-y-1">
                <span class="text-[9px] font-black uppercase tracking-[0.2em] text-[#a3583d]">
                    Locknode CRM - Panel de Control
                </span>
                <h1 class="text-3xl font-black uppercase tracking-tight text-[#3d2b1f]">
                    ⚙️ Configuración del Motor
                </h1>
                <p class="text-xs text-[#3d2b1f]/60 font-medium">Controla las tareas automatizadas y visualiza el mapa de saturación.</p>
            </div>
            <div>
                <button wire:click="$toggle('showCreateForm')" class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#a3583d] hover:bg-[#8f4730] text-white text-xs font-black uppercase tracking-wider rounded-xl transition-all shadow-md">
                    <span>{{ $showCreateForm ? '✕ Cerrar Formulario' : '+ Nueva Extracción Automática' }}</span>
                </button>
            </div>
        </header>

        @if (session()->has('message'))
            <div class="p-4 bg-emerald-50 border-l-4 border-emerald-500 text-emerald-800 text-xs rounded-r-xl flex justify-between items-center shadow-sm">
                <span class="font-bold">{{ session('message') }}</span>
                <button type="button" class="text-emerald-800 font-bold hover:underline" onclick="this.parentElement.remove()">✕</button>
            </div>
        @endif

        <!-- FORMULARIO CREAR -->
        @if($showCreateForm)
            <div class="bg-white border border-[#3d2b1f]/10 rounded-2xl p-6 shadow-sm space-y-4">
                <h2 class="text-xs font-black uppercase tracking-wider text-[#a3583d]">Programar Nueva Extracción Diaria</h2>
                
                <form wire:submit.prevent="crearConfig" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-[#3d2b1f]/50 mb-1.5">Giro Comercial</label>
                        <select wire:model="giro" class="w-full px-4 py-3 bg-[#fdfaf6] border border-[#3d2b1f]/10 rounded-xl text-xs font-bold text-[#3d2b1f] focus:outline-none focus:ring-2 focus:ring-[#a3583d]/20 focus:border-[#a3583d]">
                            <option value="">Selecciona un giro...</option>
                            @foreach($girosDisponibles as $g)
                                <option value="{{ $g }}">{{ $g }}</option>
                            @endforeach
                        </select>
                        @error('giro') <span class="text-red-500 text-[10px] font-bold">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase text-[#3d2b1f]/50 mb-1.5">Ciudad de Búsqueda</label>
                        <select wire:model="ciudad" class="w-full px-4 py-3 bg-[#fdfaf6] border border-[#3d2b1f]/10 rounded-xl text-xs font-bold text-[#3d2b1f] focus:outline-none focus:ring-2 focus:ring-[#a3583d]/20 focus:border-[#a3583d]">
                            <option value="">Selecciona una ciudad...</option>
                            @foreach($ciudadesDisponibles as $c)
                                <option value="{{ $c }}">{{ $c }}</option>
                            @endforeach
                        </select>
                        @error('ciudad') <span class="text-red-500 text-[10px] font-bold">{{ $message }}</span> @enderror
                    </div>

                    @if(count($organizaciones) > 0)
                        <div>
                            <label class="block text-[10px] font-black uppercase text-[#3d2b1f]/50 mb-1.5">Organización Destino</label>
                            <select wire:model="organizacion_id" class="w-full px-4 py-3 bg-[#fdfaf6] border border-[#3d2b1f]/10 rounded-xl text-xs font-bold text-[#3d2b1f] focus:outline-none focus:ring-2 focus:ring-[#a3583d]/20 focus:border-[#a3583d]">
                                @foreach($organizaciones as $org)
                                    <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                                @endforeach
                            </select>
                            @error('organizacion_id') <span class="text-red-500 text-[10px] font-bold">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    <div class="md:col-span-3 flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showCreateForm', false)" class="px-4 py-2 border border-gray-200 rounded-xl text-[10px] font-black uppercase text-gray-500">Cancelar</button>
                        <button type="submit" class="px-5 py-2 bg-[#a3583d] text-white rounded-xl text-[10px] font-black uppercase tracking-wider">Guardar Tarea</button>
                    </div>
                </form>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- PANEL IZQUIERDO: TAREAS PROGRAMADAS (2 tercios en pantallas grandes) -->
            <div class="lg:col-span-2 space-y-8">
                
                <div class="bg-white border border-[#3d2b1f]/10 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-[#3d2b1f]/10 bg-gray-50 flex justify-between items-center">
                        <h2 class="text-xs font-black uppercase tracking-wider text-[#3d2b1f]">Tareas Activas de Extracción</h2>
                        <span class="px-2 py-0.5 bg-[#a3583d]/10 text-[#a3583d] text-[8px] font-black uppercase rounded-full">Automáticas</span>
                    </div>

                    @if(count($configs) == 0)
                        <div class="p-8 text-center text-xs text-[#3d2b1f]/50 font-bold">
                            No hay tareas automáticas programadas en este momento.
                        </div>
                    @else
                        <div class="divide-y divide-[#3d2b1f]/5">
                            @foreach($configs as $config)
                                <div class="p-6 flex items-center justify-between gap-4">
                                    <div class="space-y-1">
                                        <p class="text-xs font-black text-[#3d2b1f] uppercase tracking-wide">💼 {{ $config->giro_parsed }}</p>
                                        <p class="text-[10px] text-[#3d2b1f]/60 font-bold">📍 {{ $config->ciudad_parsed }}</p>
                                        <p class="text-[9px] text-[#a3583d] font-bold uppercase tracking-wider">🏢 Org: {{ $config->organizacion_nombre }}</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <!-- Toggle Switch -->
                                        <button wire:click="toggleEstado({{ $config->id }})" class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none {{ $config->estado ? 'bg-emerald-500' : 'bg-gray-200' }}">
                                            <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out {{ $config->estado ? 'translate-x-5' : 'translate-x-0' }}"></span>
                                        </button>
                                        
                                        <!-- Eliminar -->
                                        <button wire:click="eliminarConfig({{ $config->id }})" class="p-2 border border-red-200 rounded-lg text-red-500 hover:bg-red-50 hover:text-red-700 transition-all">
                                            🗑️
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- HISTORIAL RECIENTE -->
                <div class="bg-white border border-[#3d2b1f]/10 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-[#3d2b1f]/10 bg-gray-50">
                        <h2 class="text-xs font-black uppercase tracking-wider text-[#3d2b1f]">Registro Reciente del Motor</h2>
                    </div>

                    @if(count($historialReciente) == 0)
                        <div class="p-8 text-center text-xs text-[#3d2b1f]/50 font-bold">
                            Aún no hay ejecuciones registradas en el historial.
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-gray-50 border-b border-[#3d2b1f]/10">
                                        <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#3d2b1f]/50">Combinación</th>
                                        <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#3d2b1f]/50">Leads (Total / Nuevos)</th>
                                        <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#3d2b1f]/50">Estado</th>
                                        <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#3d2b1f]/50">Fecha</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#3d2b1f]/5">
                                    @foreach($historialReciente as $run)
                                        <tr class="text-xs font-bold text-[#3d2b1f]">
                                            <td class="px-6 py-4">
                                                <div class="space-y-0.5">
                                                    <p class="uppercase tracking-wide">💼 {{ $run->giro }}</p>
                                                    <p class="text-[10px] text-[#3d2b1f]/50">📍 {{ $run->ciudad }}</p>
                                                    <p class="text-[9px] text-[#a3583d] uppercase font-bold tracking-wider">{{ $run->organizacion_nombre ?? 'Sistema / Fallback' }}</p>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-[#3d2b1f]">{{ $run->leads_encontrados }}</span>
                                                    <span class="text-[#3d2b1f]/30">/</span>
                                                    <span class="text-emerald-600">+{{ $run->leads_nuevos }}</span>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                @if($run->estado == 'ejecutando')
                                                    <span class="px-2 py-0.5 bg-blue-50 text-blue-700 text-[9px] font-black uppercase rounded animate-pulse">Running</span>
                                                @elseif($run->estado == 'completado')
                                                    <span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 text-[9px] font-black uppercase rounded">Listo</span>
                                                @else
                                                    <span class="px-2 py-0.5 bg-red-50 text-red-700 text-[9px] font-black uppercase rounded" title="{{ $run->error_mensaje }}">Error</span>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-[10px] text-[#3d2b1f]/60">
                                                {{ \Carbon\Carbon::parse($run->created_at)->diffForHumans() }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            </div>

            <!-- PANEL DERECHO: MAPA DE SATURACIÓN (1 tercio en pantallas grandes) -->
            <div class="space-y-8">
                
                <div class="bg-white border border-[#3d2b1f]/10 rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-[#3d2b1f]/10 bg-gray-50 flex items-center justify-between">
                        <h2 class="text-xs font-black uppercase tracking-wider text-[#3d2b1f]">🔴 Mapa de Saturación</h2>
                        <span class="px-2 py-0.5 bg-red-50 text-red-600 text-[8px] font-black uppercase rounded-full">Google Maps</span>
                    </div>
                    
                    <div class="p-6 bg-red-50/20 border-b border-[#3d2b1f]/10">
                        <p class="text-[10px] font-semibold text-[#3d2b1f]/70 leading-relaxed">
                            Las siguientes combinaciones han arrojado <strong>más del 90% de duplicados</strong> en sus últimas 3 corridas. La extracción en Google Maps ha sido suspendida para estas combinaciones con el fin de ahorrar cuota de API.
                        </p>
                    </div>

                    @if(count($saturados) == 0)
                        <div class="p-8 text-center text-xs text-[#3d2b1f]/50 font-bold">
                            ✅ No hay combinaciones saturadas actualmente.
                        </div>
                    @else
                        <div class="divide-y divide-[#3d2b1f]/5">
                            @foreach($saturados as $sat)
                                <div class="p-5 space-y-2">
                                    <div class="flex justify-between items-start">
                                        <div class="space-y-0.5">
                                            <h3 class="text-xs font-black uppercase text-[#3d2b1f] tracking-wide">💼 {{ $sat['giro'] }}</h3>
                                            <p class="text-[10px] text-[#3d2b1f]/60 font-bold">📍 {{ $sat['ciudad'] }}</p>
                                        </div>
                                        <span class="px-2 py-0.5 bg-red-100 text-red-700 text-[9px] font-black rounded-lg">
                                            {{ $sat['tasa_duplicados'] }}% Dupl.
                                        </span>
                                    </div>
                                    <div class="flex justify-between items-center text-[9px] text-[#3d2b1f]/50 font-bold">
                                        <span>Última extracción:</span>
                                        <span>{{ \Carbon\Carbon::parse($sat['ultima_ejecucion'])->format('d M, Y H:i') }}</span>
                                    </div>
                                    <div class="px-2 py-1 bg-red-50 text-red-700 text-[8px] font-black uppercase tracking-wider rounded text-center">
                                        🚫 Google Maps Suspendido
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

            </div>

        </div>

    </div>
</div>
