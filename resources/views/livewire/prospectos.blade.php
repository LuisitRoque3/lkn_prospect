<div class="min-h-screen bg-[#080710] py-8 px-4 sm:px-6 lg:px-8 font-sans text-[#f7f8f8]">
    <div class="max-w-7xl mx-auto space-y-8">
        
        <!-- HEADER -->
        <header class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pb-6 border-b border-white/5">
            <div class="space-y-1">
                <span class="text-[9px] font-black uppercase tracking-[0.2em] text-[#5e6ad2]">
                    Locknode CRM
                </span>
                <h1 class="text-3xl font-black uppercase tracking-tight text-white">
                    Directorio
                </h1>
                <p class="text-xs text-[#b4bcd0]/60 font-medium">Gestiona tu prospección corporativa y local.</p>
            </div>
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4">
                <button wire:click="openCreateModal" onclick="window.hapticPulse('light')" class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-xs font-black uppercase tracking-wider rounded-xl transition-all shadow-[0_0_15px_rgba(94,106,210,0.4)] transform hover:-translate-y-0.5">
                    <span>+ Nuevo Prospecto</span>
                </button>
                <div class="flex items-center space-x-2 text-[10px] font-black uppercase tracking-wider text-[#b4bcd0]/50 bg-[#0c0b14] px-3 py-1.5 rounded-lg border border-white/5 shadow-sm">
                    <span class="w-2.5 h-2.5 bg-emerald-500 rounded-full animate-pulse shadow-[0_0_8px_rgba(16,185,129,0.5)]"></span>
                    <span>Motores Activos</span>
                </div>
            </div>
        </header>

        @if (session()->has('message'))
            <div class="p-4 bg-emerald-950/40 border-l-4 border-emerald-500 text-emerald-300 text-xs rounded-r-xl flex justify-between items-center shadow-sm">
                <span class="font-bold">{{ session('message') }}</span>
                <button type="button" class="text-emerald-300 font-bold hover:underline" onclick="this.parentElement.remove()">✕</button>
            </div>
        @endif

        @if (session()->has('error'))
            <div class="p-4 bg-red-950/40 border-l-4 border-red-500 text-red-300 text-xs rounded-r-xl flex justify-between items-center shadow-sm">
                <span class="font-bold">{{ session('error') }}</span>
                <button type="button" class="text-red-300 font-bold hover:underline" onclick="this.parentElement.remove()">✕</button>
            </div>
        @endif

        <!-- MÓVIL: FILTROS TÁCTILES HORIZONTALES (MOBILE-FIRST) -->
        <div class="sm:hidden space-y-3">
            <!-- Buscador -->
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <span class="text-white/40">🔍</span>
                </div>
                <input type="text" 
                       wire:model.live="search" 
                       placeholder="Buscar por empresa, contacto..." 
                       class="w-full pl-10 pr-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white placeholder-white/40 shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2]">
            </div>
            
            @if(count($this->userOrgs) > 1)
                <div class="space-y-1">
                    <select wire:model.live="orgFilter" class="w-full px-4 py-2.5 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs font-bold text-white focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                        <option value="">👥 Todas las organizaciones</option>
                        @foreach($this->userOrgs as $org)
                            <option value="{{ $org->id }}">👥 {{ $org->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            
            <!-- Cinta de Estados -->
            <div class="flex overflow-x-auto gap-2 pb-1 -mx-4 px-4 scrollbar-none">
                <button wire:click="$set('statusFilter', '')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $statusFilter === '' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    Todos
                </button>
                <button wire:click="$set('statusFilter', 'pendiente')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $statusFilter === 'pendiente' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    ⏳ Pendientes
                </button>
                <button wire:click="$set('statusFilter', 'enviado')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $statusFilter === 'enviado' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    ✉️ Contactados
                </button>
                <button wire:click="$set('statusFilter', 'respondido')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $statusFilter === 'respondido' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    💬 En Conversación
                </button>
                <button wire:click="$set('statusFilter', 'descartado')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $statusFilter === 'descartado' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    🗑️ Descartados
                </button>
            </div>

            <!-- Cinta de Filtros Rápidos (Prioridad, Fuentes y Contratando) -->
            <div class="flex overflow-x-auto gap-2 pb-2 -mx-4 px-4 scrollbar-none">
                <!-- Chip Contratando -->
                <button wire:click="$set('vacantesFilter', $vacantesFilter === '1' ? '' : '1')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $vacantesFilter === '1' ? 'bg-emerald-600 text-white border-transparent' : 'bg-[#0c0b14] text-emerald-400 border-emerald-900/50' }}">
                    🔥 Contratando
                </button>
                <!-- Chip Sin Vacantes -->
                <button wire:click="$set('vacantesFilter', $vacantesFilter === '0' ? '' : '0')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $vacantesFilter === '0' ? 'bg-white/10 text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    🚫 Sin vacantes
                </button>
                <!-- Chips Prioridades -->
                <button wire:click="$set('priorityFilter', $priorityFilter === 'alfa' ? '' : 'alfa')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $priorityFilter === 'alfa' ? 'bg-red-600 text-white border-transparent' : 'bg-[#0c0b14] text-red-400 border-red-900/50' }}">
                    🔴 Alta
                </button>
                <button wire:click="$set('priorityFilter', $priorityFilter === 'bravo' ? '' : 'bravo')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $priorityFilter === 'bravo' ? 'bg-yellow-600 text-white border-transparent' : 'bg-[#0c0b14] text-yellow-400 border-yellow-900/50' }}">
                    🟡 Media
                </button>
                <!-- Chips Fuentes -->
                <button wire:click="$set('fuenteFilter', $fuenteFilter === 'maps' ? '' : 'maps')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $fuenteFilter === 'maps' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    📍 Maps
                </button>
                <button wire:click="$set('fuenteFilter', $fuenteFilter === 'empleo' ? '' : 'empleo')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $fuenteFilter === 'empleo' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    💼 Empleos
                </button>
                <button wire:click="$set('fuenteFilter', $fuenteFilter === 'denue' ? '' : 'denue')" class="px-3.5 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all active:scale-95 whitespace-nowrap {{ $fuenteFilter === 'denue' ? 'bg-[#5e6ad2] text-white border-transparent' : 'bg-[#0c0b14] text-[#b4bcd0]/70 border-white/5' }}">
                    🏢 DENUE
                </button>
            </div>
        </div>

        <!-- ESCRITORIO: FILTROS Y BUSCADOR -->
        <div class="hidden sm:grid grid-cols-1 sm:grid-cols-2 {{ count($this->userOrgs) > 1 ? 'md:grid-cols-7' : 'md:grid-cols-6' }} gap-4">
            <div class="relative md:col-span-2 sm:col-span-2">
                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                    <span class="text-white/40">🔍</span>
                </div>
                <input type="text" 
                       wire:model.live="search" 
                       placeholder="Buscar por empresa, director, ubicación..." 
                       class="w-full pl-10 pr-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white placeholder-white/40 shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
            </div>
            <div class="col-span-1">
                <select wire:model.live="statusFilter" 
                        class="w-full px-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white font-bold shadow-sm focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                    <option value="">Estados</option>
                    <option value="pendiente">Pendiente</option>
                    <option value="enviado">Contactado</option>
                    <option value="respondido">En Conversación</option>
                    <option value="descartado">Descartado</option>
                </select>
            </div>
            <div class="col-span-1">
                <select wire:model.live="priorityFilter" 
                        class="w-full px-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white font-bold shadow-sm focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                    <option value="">Prioridades</option>
                    <option value="alfa">Alta</option>
                    <option value="bravo">Media</option>
                    <option value="charlie">Baja</option>
                </select>
            </div>
            <div class="col-span-1">
                <select wire:model.live="fuenteFilter" 
                        class="w-full px-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white font-bold shadow-sm focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                    <option value="">Fuentes</option>
                    <option value="maps">Google Maps</option>
                    <option value="empleo">Bolsa Empleo</option>
                    <option value="denue">DENUE INEGI</option>
                </select>
            </div>
            <div class="col-span-1">
                <select wire:model.live="giroFilter" 
                        class="w-full px-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white font-bold shadow-sm focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                    <option value="">Giros</option>
                    @foreach($girosDisponibles as $giroDisp)
                        <option value="{{ $giroDisp }}">{{ ucwords($giroDisp) }}</option>
                    @endforeach
                </select>
            </div>
            @if(count($this->userOrgs) > 1)
                <div class="col-span-1">
                    <select wire:model.live="orgFilter" 
                            class="w-full px-4 py-3 bg-[#0c0b14] border border-white/5 rounded-2xl text-xs text-white font-bold shadow-sm focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                        <option value="">Organizaciones</option>
                        @foreach($this->userOrgs as $org)
                            <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        <div class="hidden sm:flex items-center gap-4 bg-[#0c0b14] border border-white/5 px-4 py-3 rounded-2xl shadow-sm text-xs font-bold text-[#b4bcd0]/80">
            <span>Filtro de Contratación:</span>
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="radio" name="vacantesFilter" value="" wire:model.live="vacantesFilter" class="text-[#5e6ad2] focus:ring-[#5e6ad2]/20 bg-[#080710] border-white/10">
                <span>Todos</span>
            </label>
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="radio" name="vacantesFilter" value="1" wire:model.live="vacantesFilter" class="text-[#5e6ad2] focus:ring-[#5e6ad2]/20 bg-[#080710] border-white/10">
                <span class="text-emerald-400">Contratando (Solventes)</span>
            </label>
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="radio" name="vacantesFilter" value="0" wire:model.live="vacantesFilter" class="text-[#5e6ad2] focus:ring-[#5e6ad2]/20 bg-[#080710] border-white/10">
                <span>Sin vacantes</span>
            </label>
        </div>

        <!-- CONTEO Y ACCIONES MASIVAS -->
        <div class="flex justify-between items-center bg-[#0c0b14] border border-white/5 p-3.5 rounded-2xl shadow-sm text-xs font-bold text-[#b4bcd0]/70">
            <span class="text-[#b4bcd0]/60 font-black uppercase tracking-wider text-[10px]">
                Total: <span class="text-white">{{ $prospectos->total() }}</span> Prospectos
            </span>
            @if($search || $statusFilter || $priorityFilter || $fuenteFilter || $giroFilter || $vacantesFilter !== '')
                <button wire:click="abrirConfirmarMasiva" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-950/60 border border-red-900/50 rounded-xl text-[9px] font-black uppercase tracking-wider text-red-400 hover:bg-red-900 hover:text-white transition-all active:scale-95">
                    🚨 Eliminar Filtrados
                </button>
            @endif
        </div>

        <!-- MÓVIL: CONTROLES DE ORDENAMIENTO -->
        <div class="flex md:hidden justify-between items-center bg-[#0c0b14] border border-white/5 p-3 rounded-2xl shadow-sm text-xs font-bold text-[#b4bcd0]/70">
            <span>Ordenar por Fecha:</span>
            <button wire:click="sortBy('creado_at')" class="inline-flex items-center gap-1 px-3 py-1.5 bg-[#080710] border border-white/5 rounded-xl text-[10px] font-black uppercase tracking-wider text-[#5e6ad2] hover:bg-white/5">
                <span>{{ $sortDirection === 'asc' ? 'Más Antiguos ▲' : 'Más Recientes ▼' }}</span>
            </button>
        </div>

        <!-- MÓVIL: VISTA EN TARJETAS (CARDS) -->
        <div class="block md:hidden space-y-4">
            @forelse($prospectos as $prospecto)
                <div class="bg-[#0c0b14] border border-white/5 rounded-3xl p-5 shadow-2xl space-y-4 relative overflow-hidden group hover:border-white/10 transition-all duration-300">
                    <div class="absolute top-0 left-0 w-1 h-full 
                        {{ $prospecto->priority == 'alfa' ? 'bg-red-500' : '' }}
                        {{ $prospecto->priority == 'bravo' ? 'bg-yellow-500' : '' }}
                        {{ $prospecto->priority == 'charlie' || !$prospecto->priority ? 'bg-gray-700' : '' }}">
                    </div>
                    
                    <!-- Fila Superior: Nombre y Estado -->
                    <div class="space-y-2 pl-2">
                        <div class="flex justify-between items-start gap-3">
                            <h3 class="text-base font-black uppercase tracking-tight text-white leading-tight flex-1">
                                <a href="{{ route('empresas.expediente', $prospecto->id) }}" class="hover:text-[#5e6ad2] transition-colors">
                                    {{ $prospecto->empresa }}
                                </a>
                            </h3>
                            <div class="shrink-0">
                                <select wire:change="updateStatus({{ $prospecto->id }}, $event.target.value)" 
                                        onchange="window.hapticPulse('success')"
                                        class="inline-block px-2.5 py-1 rounded-md text-[9px] font-black uppercase tracking-wider cursor-pointer appearance-none text-center border focus:outline-none focus:ring-1 focus:ring-white/20
                                        {{ $prospecto->estado_contacto == 'pendiente' || !$prospecto->estado_contacto ? 'bg-blue-950/40 text-blue-400 border-blue-900/50' : '' }}
                                        {{ $prospecto->estado_contacto == 'enviado' ? 'bg-yellow-950/40 text-yellow-400 border-yellow-900/50' : '' }}
                                        {{ $prospecto->estado_contacto == 'respondido' ? 'bg-emerald-950/40 text-emerald-400 border-emerald-900/50' : '' }}
                                        {{ $prospecto->estado_contacto == 'descartado' ? 'bg-red-950/40 text-red-400 border-red-900/50' : '' }}
                                    ">
                                    <option value="pendiente" {{ $prospecto->estado_contacto == 'pendiente' || !$prospecto->estado_contacto ? 'selected' : '' }}>🔵 Pendiente</option>
                                    <option value="enviado" {{ $prospecto->estado_contacto == 'enviado' ? 'selected' : '' }}>🟡 Contactado</option>
                                    <option value="respondido" {{ $prospecto->estado_contacto == 'respondido' ? 'selected' : '' }}>🟢 Conversación</option>
                                    <option value="descartado" {{ $prospecto->estado_contacto == 'descartado' ? 'selected' : '' }}>🔴 Descartado</option>
                                </select>
                            </div>
                        </div>

                        <!-- Dirección, Fecha y Etiquetas (Ancho Completo) -->
                        <div class="w-full">
                            <p class="text-[10px] text-[#b4bcd0]/60 mt-1 uppercase tracking-wider font-semibold">📍 {{ $prospecto->ubicacion_local ?: 'Sin ubicación' }}</p>
                            <p class="text-[9px] text-[#b4bcd0]/40 font-bold uppercase mt-1">📅 {{ $prospecto->creado_at ? \Carbon\Carbon::parse($prospecto->creado_at)->translatedFormat('d M Y, h:i A') : 'N/A' }}</p>
                            
                            <div class="flex flex-wrap gap-1 mt-2">
                                @if($prospecto->giro_negocio)
                                    <span class="inline-block px-2 py-0.5 bg-amber-950/40 text-amber-300 text-[8px] font-black uppercase tracking-wider rounded border border-amber-900/40">
                                        {{ $prospecto->giro_negocio }}
                                    </span>
                                @endif
                                <span class="inline-block px-2 py-0.5 bg-white/5 text-[#b4bcd0] text-[8px] font-black uppercase tracking-wider rounded border border-white/5">
                                    {{ strtoupper($prospecto->fuente_descubrimiento ?: 'maps') }}
                                </span>
                                @if($prospecto->vacantes_activas)
                                    <span class="inline-block px-2 py-0.5 bg-emerald-950/40 text-emerald-400 text-[8px] font-black uppercase tracking-wider rounded border border-emerald-900/40 animate-pulse" title="Buscando: {{ $prospecto->puestos_buscados }}">
                                        🔥 {{ $prospecto->puestos_buscados ?: 'Contratando' }}
                                    </span>
                                @endif
                                @if($prospecto->organizacion)
                                    <span class="inline-block px-2 py-0.5 bg-[#5e6ad2]/10 text-[#5e6ad2] text-[8px] font-black uppercase tracking-wider rounded border border-[#5e6ad2]/20">
                                        👥 {{ $prospecto->organizacion->nombre }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Datos de Contacto -->
                    <div class="space-y-3 text-xs text-[#b4bcd0]/85 border-t border-white/5 pt-4 pl-2">
                        <div class="flex items-center gap-3">
                            <div class="w-8 h-8 rounded-full bg-white/5 flex items-center justify-center border border-white/5">
                                👤
                            </div>
                            <div>
                                <p class="font-bold text-white text-sm">{{ $prospecto->director_nombre }}</p>
                                @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                    <span class="inline-flex mt-1 items-center gap-1 bg-white/5 border border-white/5 px-2 py-0.5 rounded text-[10px] font-mono text-[#b4bcd0]">
                                        ✉️ {{ $prospecto->correo_corporativo }}
                                    </span>
                                @else
                                    <span class="inline-flex mt-1 items-center gap-1 bg-white/5 text-white/30 px-2 py-0.5 rounded text-[10px]">
                                        Sin Email
                                    </span>
                                @endif
                                @if($prospecto->telefono_whatsapp)
                                    <span class="inline-flex mt-1 ml-1 items-center gap-1 bg-emerald-950/40 border border-emerald-900/30 px-2 py-0.5 rounded text-[10px] font-mono text-emerald-400">
                                        📱 {{ $prospecto->telefono_whatsapp }}
                                    </span>
                                @endif
                                @if($prospecto->telefono_fijo_oficina)
                                    <span class="inline-flex mt-1 ml-1 items-center gap-1 bg-blue-950/40 border border-blue-900/30 px-2 py-0.5 rounded text-[10px] font-mono text-blue-400">
                                        🏢 {{ $prospecto->telefono_fijo_oficina }}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Dock de Control / Acciones Integrado -->
                        <div class="flex items-center justify-between bg-white/5 border border-white/5 rounded-2xl p-1 mt-3 gap-0.5">
                            <!-- Botón Editar -->
                            <button wire:click="edit({{ $prospecto->id }})" 
                                    onclick="window.hapticPulse('light')"
                                    class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 hover:bg-white/5 text-blue-400 rounded-xl transition-all active:scale-95 group/edit">
                                <span class="text-sm group-hover/edit:scale-110 transition-transform">✏️</span>
                                <span class="text-[8px] font-black uppercase tracking-wider text-[#b4bcd0]/75 mt-0.5">Editar</span>
                            </button>

                            <div class="w-px h-6 bg-white/10 shrink-0"></div>

                            <!-- Botón Llamar -->
                             @if($prospecto->telefono_fijo_oficina || $prospecto->telefono_whatsapp)
                                 <a href="tel:{{ preg_replace('/[^0-9+]/', '', $prospecto->telefono_fijo_oficina ?: $prospecto->telefono_whatsapp) }}" 
                                    onclick="window.hapticPulse('light')"
                                    class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 hover:bg-white/5 text-[#b4bcd0] rounded-xl transition-all active:scale-95 group/call">
                                     <span class="text-sm group-hover/call:scale-110 transition-transform">📞</span>
                                     <span class="text-[8px] font-black uppercase tracking-wider text-[#b4bcd0]/75 mt-0.5">Llamar</span>
                                 </a>
                             @else
                                 <div class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 text-white/20 rounded-xl cursor-not-allowed">
                                     <span class="text-sm opacity-40">📞</span>
                                     <span class="text-[8px] font-black uppercase tracking-wider text-white/30 mt-0.5">Sin Tel.</span>
                                 </div>
                             @endif

                            <div class="w-px h-6 bg-white/10 shrink-0"></div>

                            <!-- Botón WhatsApp -->
                            @if($prospecto->telefono_whatsapp)
                                @if($prospecto->tiene_whatsapp === 0 || $prospecto->tiene_whatsapp === false)
                                    <div class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 text-red-500 bg-red-950/20 rounded-xl cursor-not-allowed" title="Confirmado: Sin WhatsApp">
                                        <span class="text-sm opacity-50 relative">
                                            💬
                                            <span class="absolute inset-0 flex items-center justify-center text-red-500 font-bold text-xs select-none">✕</span>
                                        </span>
                                        <span class="text-[7px] font-black uppercase tracking-wider text-red-500/70 mt-0.5">Sin WA</span>
                                    </div>
                                @else
                                    <button wire:click="openWhatsappModal({{ $prospecto->id }})" 
                                            onclick="window.hapticPulse('light')"
                                            class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 hover:bg-white/5 text-emerald-400 rounded-xl transition-all active:scale-95 group/wa">
                                        <span class="text-sm group-hover/wa:scale-110 transition-transform">💬</span>
                                        <span class="text-[8px] font-black uppercase tracking-wider text-[#b4bcd0]/75 mt-0.5">WhatsApp</span>
                                    </button>
                                @endif
                            @else
                                <div class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 text-white/20 rounded-xl cursor-not-allowed">
                                    <span class="text-sm opacity-40">💬</span>
                                    <span class="text-[8px] font-black uppercase tracking-wider text-white/30 mt-0.5">Sin Tel.</span>
                                </div>
                            @endif

                            <div class="w-px h-6 bg-white/10 shrink-0"></div>

                            <!-- Botón Correo -->
                            @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                <button wire:click="sendColdEmail({{ $prospecto->id }})" 
                                        onclick="window.hapticPulse('light')"
                                        class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 hover:bg-white/5 text-[#5e6ad2] rounded-xl transition-all active:scale-95 group/mail">
                                    <span class="text-sm group-hover/mail:scale-110 transition-transform">✉️</span>
                                    <span class="text-[8px] font-black uppercase tracking-wider text-[#b4bcd0]/75 mt-0.5">Correo</span>
                                </button>
                            @else
                                <div class="flex-1 flex flex-col items-center justify-center gap-0.5 py-2 px-1 text-white/20 rounded-xl cursor-not-allowed">
                                    <span class="text-sm opacity-40">✉️</span>
                                    <span class="text-[8px] font-black uppercase tracking-wider text-white/30 mt-0.5">Sin Corr.</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-[#0c0b14] border border-white/5 rounded-3xl p-8 text-center text-[#b4bcd0]/50 text-xs">
                    No se encontraron prospectos.
                </div>
            @endforelse
        </div>

        <!-- ESCRITORIO: VISTA EN TABLA PREMIUM -->
        <div class="hidden md:block overflow-hidden bg-[#0c0b14] border border-white/5 rounded-3xl shadow-2xl">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-white/5 bg-white/[0.02]">
                        <th class="p-5 font-black uppercase text-[#5e6ad2] tracking-wider">Empresa & Ubicación</th>
                        <th class="p-5 font-black uppercase text-[#b4bcd0]/70 tracking-wider">Contacto Principal</th>
                        <th class="p-5 font-black uppercase text-[#b4bcd0]/70 tracking-wider cursor-pointer select-none whitespace-nowrap" wire:click="sortBy('creado_at')">
                            Fecha de Ingreso {!! $sortField === 'creado_at' ? ($sortDirection === 'asc' ? '▲' : '▼') : '' !!}
                        </th>
                        <th class="p-5 font-black uppercase text-[#b4bcd0]/70 tracking-wider text-center">Acciones Directas</th>
                        <th class="p-5 font-black uppercase text-[#b4bcd0]/70 tracking-wider text-center">Estado de Embudo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5 text-[#b4bcd0]">
                    @forelse($prospectos as $prospecto)
                        <tr class="hover:bg-white/[0.03] transition-colors group">
                            <!-- Columna 1: Empresa -->
                            <td class="p-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-1.5 h-8 rounded-full 
                                        {{ $prospecto->priority == 'alfa' ? 'bg-red-500' : '' }}
                                        {{ $prospecto->priority == 'bravo' ? 'bg-yellow-500' : '' }}
                                        {{ $prospecto->priority == 'charlie' || !$prospecto->priority ? 'bg-gray-700' : '' }}">
                                    </div>
                                    <div>
                                        <h4 class="font-black uppercase tracking-tight text-white text-sm">
                                            <a href="{{ route('empresas.expediente', $prospecto->id) }}" class="hover:text-[#5e6ad2] transition-colors">
                                                {{ $prospecto->empresa }}
                                            </a>
                                        </h4>
                                        <p class="text-[10px] text-[#b4bcd0]/50 font-bold uppercase mt-0.5 tracking-wider truncate max-w-[200px]" title="{{ $prospecto->ubicacion_local }}">
                                            📍 {{ $prospecto->ubicacion_local ?: 'Ubicación Desconocida' }}
                                        </p>
                                        <div class="flex flex-wrap gap-1 mt-1.5">
                                            @if($prospecto->giro_negocio)
                                                <span class="inline-block px-1.5 py-0.5 bg-amber-950/40 text-amber-300 text-[8px] font-black uppercase tracking-wider rounded border border-amber-900/40">
                                                    {{ $prospecto->giro_negocio }}
                                                </span>
                                            @endif
                                            <span class="inline-block px-1.5 py-0.5 bg-white/5 text-[#b4bcd0] text-[8px] font-black uppercase tracking-wider rounded border border-white/5">
                                                {{ strtoupper($prospecto->fuente_descubrimiento ?: 'maps') }}
                                            </span>
                                            @if($prospecto->vacantes_activas)
                                                <span class="inline-block px-1.5 py-0.5 bg-emerald-950/40 text-emerald-400 text-[8px] font-black uppercase tracking-wider rounded border border-emerald-900/40 animate-pulse" title="Buscando personal: {{ $prospecto->puestos_buscados }}">
                                                    🔥 {{ $prospecto->puestos_buscados ?: 'Contratando' }}
                                                </span>
                                            @endif
                                            @if($prospecto->organizacion)
                                                <span class="inline-block px-1.5 py-0.5 bg-[#5e6ad2]/10 text-[#5e6ad2] text-[8px] font-black uppercase tracking-wider rounded border border-[#5e6ad2]/20">
                                                    👥 {{ $prospecto->organizacion->nombre }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <!-- Columna 2: Contacto -->
                            <td class="p-5">
                                <div class="font-bold text-white">{{ $prospecto->director_nombre }}</div>
                                <div class="flex items-center gap-2 mt-1">
                                    @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                        <span class="inline-flex items-center gap-1 bg-white/5 border border-white/5 px-2 py-0.5 rounded text-[9px] font-mono text-[#b4bcd0]">
                                            ✉️ {{ $prospecto->correo_corporativo }}
                                        </span>
                                    @endif
                                    @if($prospecto->telefono_whatsapp)
                                        <span class="inline-flex items-center gap-1 bg-emerald-950/40 border border-emerald-900/30 px-2 py-0.5 rounded text-[9px] font-mono text-emerald-400">
                                            📱 {{ $prospecto->telefono_whatsapp }}
                                        </span>
                                    @endif
                                    @if($prospecto->telefono_fijo_oficina)
                                        <span class="inline-flex items-center gap-1 bg-blue-950/40 border border-blue-900/30 px-2 py-0.5 rounded text-[9px] font-mono text-blue-400">
                                            🏢 {{ $prospecto->telefono_fijo_oficina }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <!-- Columna 2.5: Fecha de Ingreso -->
                            <td class="p-5 whitespace-nowrap text-[#b4bcd0]/60 font-medium">
                                {{ $prospecto->creado_at ? \Carbon\Carbon::parse($prospecto->creado_at)->translatedFormat('d M Y, h:i A') : 'N/A' }}
                            </td>

                            <!-- Columna 3: Omnicanal -->
                            <td class="p-5 text-center">
                                <div class="flex justify-center gap-2 opacity-80 group-hover:opacity-100 transition-opacity">
                                    <!-- Edit Button -->
                                    <button wire:click="edit({{ $prospecto->id }})" 
                                            title="Editar Prospecto"
                                            class="inline-flex items-center justify-center w-8 h-8 bg-blue-950/40 hover:bg-blue-600 hover:text-white border border-blue-800 text-blue-400 rounded-lg transition-all shadow-sm transform hover:scale-110">
                                        ✏️
                                    </button>

                                    <!-- Call Button -->
                                    @if($prospecto->telefono_fijo_oficina || $prospecto->telefono_whatsapp)
                                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $prospecto->telefono_fijo_oficina ?: $prospecto->telefono_whatsapp) }}" 
                                           title="Llamar Prospecto"
                                           class="inline-flex items-center justify-center w-8 h-8 bg-white/5 hover:bg-white/10 border border-white/5 text-[#b4bcd0] rounded-lg transition-all shadow-sm transform hover:scale-110">
                                            📞
                                        </a>
                                    @else
                                        <div class="inline-flex items-center justify-center w-8 h-8 bg-white/5 border border-white/5 text-white/20 rounded-lg cursor-not-allowed" title="Sin Teléfono">📞</div>
                                    @endif

                                    <!-- WhatsApp Button -->
                                    @if($prospecto->telefono_whatsapp)
                                        @if($prospecto->tiene_whatsapp === 0 || $prospecto->tiene_whatsapp === false)
                                            <div class="inline-flex items-center justify-center w-8 h-8 bg-red-950/20 border border-red-900/50 text-red-500 rounded-lg cursor-not-allowed relative" title="Confirmado: Sin WhatsApp">
                                                💬
                                                <span class="absolute -top-1 -right-1 text-[8px] bg-red-500 text-white rounded-full w-3.5 h-3.5 flex items-center justify-center font-bold">✕</span>
                                            </div>
                                        @else
                                            <button wire:click="openWhatsappModal({{ $prospecto->id }})" 
                                                    title="Enviar WhatsApp"
                                                    class="inline-flex items-center justify-center w-8 h-8 bg-emerald-950/40 hover:bg-[#25D366] hover:text-white border border-emerald-900/30 text-emerald-400 rounded-lg transition-all shadow-sm transform hover:scale-110">
                                                💬
                                            </button>
                                        @endif
                                    @else
                                        <div class="inline-flex items-center justify-center w-8 h-8 bg-white/5 border border-white/5 text-white/20 rounded-lg cursor-not-allowed" title="Sin Teléfono">💬</div>
                                    @endif

                                    <!-- Email Button -->
                                    @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                        <button wire:click="sendColdEmail({{ $prospecto->id }})" 
                                                title="Enviar Email de Prospección"
                                                class="inline-flex items-center justify-center w-8 h-8 bg-[#5e6ad2]/10 hover:bg-[#5e6ad2] hover:text-white border border-[#5e6ad2]/20 text-[#5e6ad2] rounded-lg transition-all shadow-sm transform hover:scale-110">
                                            ✉️
                                        </button>
                                    @else
                                        <div class="inline-flex items-center justify-center w-8 h-8 bg-white/5 border border-white/5 text-white/20 rounded-lg cursor-not-allowed" title="Sin Correo">✉️</div>
                                    @endif
                                </div>
                                @if($prospecto->open_count > 0)
                                    <div class="mt-2 inline-flex items-center gap-1 text-[9px] text-blue-400 font-bold uppercase tracking-wider bg-blue-950/40 px-2 py-0.5 rounded-lg border border-blue-900/30">
                                        <span>🔥 Abierto {{ $prospecto->open_count }}x</span>
                                    </div>
                                @endif
                            </td>

                            <!-- Columna 4: Status -->
                            <td class="p-5 text-center space-y-2">
                                <select wire:change="updateStatus({{ $prospecto->id }}, $event.target.value)" 
                                    class="w-full text-[10px] font-black uppercase tracking-wider rounded-lg px-3 py-2 border cursor-pointer appearance-none text-center shadow-sm focus:ring-1 focus:ring-white/20
                                    {{ $prospecto->estado_contacto == 'pendiente' || !$prospecto->estado_contacto ? 'bg-blue-950/40 text-blue-400 border-blue-900/50' : '' }}
                                    {{ $prospecto->estado_contacto == 'enviado' ? 'bg-yellow-950/40 text-yellow-400 border-yellow-900/50' : '' }}
                                    {{ $prospecto->estado_contacto == 'respondido' ? 'bg-emerald-950/40 text-emerald-400 border-emerald-900/50' : '' }}
                                    {{ $prospecto->estado_contacto == 'descartado' ? 'bg-red-950/40 text-red-400 border-red-900/50' : '' }}
                                ">
                                    <option value="pendiente" {{ $prospecto->estado_contacto == 'pendiente' ? 'selected' : '' }}>🔵 Pendiente</option>
                                    <option value="enviado" {{ $prospecto->estado_contacto == 'enviado' ? 'selected' : '' }}>🟡 Contactado</option>
                                    <option value="respondido" {{ $prospecto->estado_contacto == 'respondido' ? 'selected' : '' }}>🟢 Conversación</option>
                                    <option value="descartado" {{ $prospecto->estado_contacto == 'descartado' ? 'selected' : '' }}>🔴 Descartado</option>
                                </select>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-10 text-center text-[#b4bcd0]/40">
                                <div class="text-4xl mb-3 opacity-20">📭</div>
                                <p class="font-bold text-sm uppercase tracking-wider">No se encontraron prospectos</p>
                                <p class="mt-1 text-xs">El motor de Google Maps poblará esta tabla automáticamente.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- PAGINACIÓN -->
        <div class="pt-4">
            {{ $prospectos->links() }}
        </div>
        
        <!-- MODAL DE CREACIÓN / EDICIÓN -->
        @if($showCreateModal)
            @teleport('body')
            <div class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-black/60 backdrop-blur-sm transition-opacity overflow-y-auto" style="z-index: 9999;">
                <div class="bg-[#0c0b14] border-t sm:border border-white/10 rounded-t-3xl sm:rounded-3xl p-6 shadow-2xl w-full max-w-lg space-y-6 transform transition-all max-h-[85vh] overflow-y-auto pb-12 sm:pb-6 text-white">
                    
                    <!-- Modal Header -->
                    <div class="flex justify-between items-center pb-4 border-b border-white/5">
                        <h2 class="text-sm font-black uppercase tracking-wider text-white">
                            {{ isset($prospectoId) && $prospectoId ? 'Editar Prospecto' : 'Agregar Nuevo Prospecto' }}
                        </h2>
                        <button wire:click="closeCreateModal" class="text-white/60 hover:text-white text-xl font-black w-8 h-8 flex items-center justify-center rounded-full hover:bg-white/5 transition-colors">
                            &times;
                        </button>
                    </div>

                    <!-- Modal Body Form -->
                    <form wire:submit.prevent="save" class="space-y-4 text-xs">
                        <!-- Empresa y Ubicación -->
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1 col-span-2 sm:col-span-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Empresa *</label>
                                <input type="text" wire:model="empresa" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                @error('empresa') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                            <div class="space-y-1 col-span-2 sm:col-span-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Ubicación Local</label>
                                <input type="text" wire:model="ubicacion_local" placeholder="Ej: Querétaro, Qro" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                @error('ubicacion_local') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Director -->
                        <div class="space-y-1">
                            <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Contacto Principal</label>
                            <input type="text" wire:model="director_nombre" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                            @error('director_nombre') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                        </div>

                        <!-- Contacto Directo -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="space-y-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Teléfono / WhatsApp</label>
                                <input type="text" wire:model="telefono_whatsapp" placeholder="Ej: +521234567890" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                @error('telefono_whatsapp') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                            <div class="space-y-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Teléfono Oficina</label>
                                <input type="text" wire:model="telefono_fijo_oficina" placeholder="Ej: 8001234567" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                @error('telefono_fijo_oficina') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                            <div class="space-y-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Correo Corporativo</label>
                                <input type="email" wire:model="correo_corporativo" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                @error('correo_corporativo') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Estado y Prioridad -->
                        <div class="grid grid-cols-2 gap-4 pt-2">
                            <div class="space-y-1 col-span-2 sm:col-span-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Estado de Embudo</label>
                                <select wire:model="estado_contacto" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                    <option value="pendiente">🔵 Pendiente</option>
                                    <option value="enviado">🟡 Contactado</option>
                                    <option value="respondido">🟢 Conversación</option>
                                    <option value="descartado">🔴 Descartado</option>
                                </select>
                                @error('estado_contacto') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                            <div class="space-y-1 col-span-2 sm:col-span-1">
                                <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Prioridad Táctica</label>
                                <select wire:model="priority" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                    <option value="alfa">🔴 Alta</option>
                                    <option value="bravo">🟡 Media</option>
                                    <option value="charlie">⚪ Baja</option>
                                </select>
                                @error('priority') <span class="text-red-500 font-bold text-[10px]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="flex justify-end gap-3 pt-6">
                            <button type="button" wire:click="closeCreateModal" class="px-5 py-2.5 bg-white/5 border border-white/10 hover:bg-white/10 text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all">
                                Cancelar
                            </button>
                            <button type="submit" onclick="window.hapticPulse('success')" class="px-5 py-2.5 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all shadow-[0_0_15px_rgba(94,106,210,0.4)] transform hover:-translate-y-0.5">
                                {{ isset($prospectoId) && $prospectoId ? 'Actualizar' : 'Guardar' }} Prospecto
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            @endteleport
        @endif

        <!-- MODAL DE PLANTILLAS DE WHATSAPP -->
        @if($showWhatsappModal && $selectedProspectForWhatsapp)
            @teleport('body')
            <div class="fixed inset-0 z-[100] flex flex-col justify-end sm:justify-center p-0 sm:p-4 bg-black/60 backdrop-blur-sm transition-opacity" style="z-index: 9999;">
                <div class="bg-[#0c0b14] border-t sm:border border-white/10 rounded-t-3xl sm:rounded-3xl p-6 shadow-2xl w-full max-w-lg space-y-6 transform transition-all pb-12 sm:pb-6 max-h-[85vh] overflow-y-auto text-white">
                    
                    <!-- Tirador táctil visual (Móvil) -->
                    <div class="sm:hidden w-12 h-1.5 bg-white/20 rounded-full mx-auto mb-2 cursor-pointer" wire:click="closeWhatsappModal"></div>

                    <!-- Modal Header -->
                    <div class="flex justify-between items-center pb-4 border-b border-white/5">
                        <div class="space-y-1">
                            <h2 class="text-sm font-black uppercase tracking-wider text-white">
                                Preparar WhatsApp
                            </h2>
                            <p class="text-[10px] text-[#b4bcd0]/60 font-bold uppercase">
                                Para: {{ $selectedProspectForWhatsapp->empresa }} ({{ $selectedProspectForWhatsapp->telefono_whatsapp }})
                            </p>
                        </div>
                        <button wire:click="closeWhatsappModal" class="text-white/60 hover:text-white text-xl font-black w-8 h-8 flex items-center justify-center rounded-full hover:bg-white/5 transition-colors">
                            &times;
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="space-y-4 text-xs">
                        @if($showTemplateManager)
                            <!-- GESTOR DE PLANTILLAS (CRUD) -->
                            <div class="space-y-4 bg-white/5 border border-white/5 p-4 rounded-2xl">
                                <div class="flex justify-between items-center pb-2 border-b border-white/5">
                                    <h3 class="font-black uppercase text-[10px] text-white">
                                        {{ $tempTemplateId ? 'Editar Plantilla' : 'Nueva Plantilla (Hasta 10)' }}
                                    </h3>
                                    <button type="button" wire:click="cancelTemplateEdit" class="text-xs font-bold text-[#5e6ad2] hover:underline">
                                        Volver a la selección
                                    </button>
                                </div>

                                @if (session()->has('template_error'))
                                    <div class="p-2.5 bg-red-950/40 border border-red-900/50 text-red-300 text-[10px] rounded-lg">
                                        {{ session('template_error') }}
                                    </div>
                                @endif

                                <!-- Formulario de Edición/Creación -->
                                <div class="space-y-3">
                                    <div>
                                        <label class="block font-black uppercase text-[9px] text-[#b4bcd0]/70 mb-1">Título de la Plantilla</label>
                                        <input type="text" wire:model="tempTemplateTitulo" placeholder="Ej: Contacto Inicial" class="w-full px-3 py-2 bg-[#080710] border border-white/5 rounded-lg text-xs text-white focus:outline-none focus:ring-1 focus:ring-[#5e6ad2] focus:border-[#5e6ad2]">
                                        @error('tempTemplateTitulo') <span class="text-red-500 text-[9px]">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block font-black uppercase text-[9px] text-[#b4bcd0]/70 mb-1">Mensaje</label>
                                        <textarea wire:model="tempTemplateMensaje" rows="3" placeholder="Hola {empresa}, nos gustaría..." class="w-full px-3 py-2 bg-[#080710] border border-white/5 rounded-lg text-xs text-white focus:outline-none focus:ring-1 focus:ring-[#5e6ad2] focus:border-[#5e6ad2] resize-none"></textarea>
                                        <p class="text-[9px] text-[#b4bcd0]/50 mt-1">Puedes usar <strong class="text-[#5e6ad2]">{empresa}</strong> y <strong class="text-[#5e6ad2]">{ubicacion}</strong> para reemplazo dinámico.</p>
                                        @error('tempTemplateMensaje') <span class="text-red-500 text-[9px]">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" wire:click="cancelTemplateEdit" class="px-3 py-1.5 bg-white/5 text-white border border-white/10 hover:bg-white/10 text-[9px] font-black uppercase tracking-wider rounded-lg">Cancelar</button>
                                        <button type="button" wire:click="saveTemplate" class="px-3 py-1.5 bg-[#5e6ad2] text-white text-[9px] font-black uppercase tracking-wider rounded-lg">Guardar</button>
                                    </div>
                                </div>

                                <!-- Listado para Editar/Eliminar -->
                                <div class="mt-4 pt-4 border-t border-white/5 space-y-2">
                                    <h4 class="font-black uppercase text-[9px] text-[#b4bcd0]/70">Lista de Plantillas Existentes</h4>
                                    <div class="max-h-36 overflow-y-auto space-y-2 pr-1">
                                        @foreach($this->getTemplates() as $pl)
                                            <div class="flex items-center justify-between p-2 bg-[#080710] border border-white/5 rounded-lg text-[10px]">
                                                <span class="font-bold text-white truncate max-w-[200px]" title="{{ $pl->titulo }}">{{ $pl->titulo }}</span>
                                                <div class="flex gap-2">
                                                    <button type="button" wire:click="editTemplate({{ $pl->id }})" class="text-blue-400 hover:underline">Editar</button>
                                                    <button type="button" wire:click="deleteTemplate({{ $pl->id }})" onclick="confirm('¿Estás seguro de eliminar esta plantilla?') || event.stopImmediatePropagation()" class="text-red-400 hover:underline">Eliminar</button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @else
                            @if(!$whatsappTriggered)
                                <!-- SELECTOR Y PREVISUALIZACIÓN -->
                                <div class="flex justify-between items-center">
                                    <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Seleccionar Plantilla de Mensaje</label>
                                    <button type="button" wire:click="$set('showTemplateManager', true)" class="text-[9px] font-black uppercase tracking-wider text-[#5e6ad2] hover:underline flex items-center gap-1">
                                        ⚙️ Gestionar Catálogo
                                    </button>
                                </div>

                                <div class="space-y-1">
                                    <select wire:model.live="selectedTemplate" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all">
                                        <option value="">-- Sin plantilla / Mensaje vacío --</option>
                                        @foreach($this->getTemplates() as $pl)
                                            <option value="{{ $pl->id }}">{{ $pl->titulo }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Editor del Mensaje -->
                                <div class="space-y-1">
                                    <label class="block font-black uppercase text-[#b4bcd0]/70 text-[9px] tracking-wider">Editar Mensaje (Personalizar si es necesario)</label>
                                    <textarea wire:model="whatsappMessage" rows="5" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-semibold text-white shadow-inner focus:outline-none focus:ring-2 focus:ring-[#5e6ad2]/20 focus:border-[#5e6ad2] transition-all resize-none"></textarea>
                                </div>

                                <!-- Botones de Acción -->
                                <div class="flex justify-end gap-3 pt-4 border-t border-white/5">
                                    <button type="button" wire:click="closeWhatsappModal" class="px-5 py-2.5 bg-white/5 border border-white/10 text-white hover:bg-white/10 text-[10px] font-black uppercase tracking-wider rounded-xl transition-all">
                                        Cancelar
                                    </button>
                                    
                                    <!-- Botón Enviar -->
                                    <a href="https://wa.me/{{ $selectedProspectForWhatsapp->clean_phone }}?text={{ urlencode($whatsappMessage) }}" 
                                       target="_blank"
                                       wire:click="triggerWhatsapp"
                                       onclick="window.hapticPulse('success')"
                                       class="inline-flex items-center px-5 py-2.5 bg-[#25D366] hover:bg-[#20ba59] text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all shadow-md transform hover:-translate-y-0.5">
                                        💬 Disparar WhatsApp
                                    </a>
                                </div>
                            @else
                                <!-- Pantalla de Confirmación de Estado WhatsApp -->
                                <div class="space-y-6 py-4 text-center">
                                    <div class="w-16 h-16 bg-[#25D366]/10 text-[#25D366] rounded-full flex items-center justify-center mx-auto shadow-sm text-2xl">
                                        💬
                                    </div>
                                    <div class="space-y-2">
                                        <h3 class="text-sm font-black uppercase tracking-wider text-white">
                                            ¿El número tiene WhatsApp?
                                        </h3>
                                        <p class="text-[10px] text-[#b4bcd0]/70 font-semibold max-w-xs mx-auto">
                                            Selecciona si pudiste abrir el chat de WhatsApp correctamente para este número. Esto actualizará el estado del prospecto.
                                        </p>
                                    </div>

                                    <div class="flex flex-col gap-2 max-w-xs mx-auto">
                                        <button type="button" 
                                                wire:click="confirmWhatsappStatus(true)" 
                                                onclick="window.hapticPulse('success')"
                                                class="w-full py-3 bg-[#25D366] hover:bg-[#20ba59] text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all shadow-md transform hover:-translate-y-0.5">
                                            ✅ Sí, tiene WhatsApp (Pasa a Contactado)
                                        </button>
                                        <button type="button" 
                                                wire:click="confirmWhatsappStatus(false)" 
                                                onclick="window.hapticPulse('warning')"
                                                class="w-full py-3 bg-red-950/40 hover:bg-red-900 text-red-400 border border-red-900/50 text-[10px] font-black uppercase tracking-wider rounded-xl transition-all shadow-sm">
                                            ❌ No tiene WhatsApp (Seguir Pendiente)
                                        </button>
                                        <button type="button" 
                                                wire:click="$set('whatsappTriggered', false)" 
                                                class="w-full py-2 bg-white/5 border border-white/10 text-white text-[9px] font-black uppercase tracking-wider rounded-xl transition-all mt-2 hover:bg-white/10">
                                            ⬅️ Volver a editar / Disparar de nuevo
                                        </button>
                                    </div>
                                </div>
                            @endif
                        @endif
                    </div>

                </div>
            </div>
            @endteleport
        @endif

        <!-- MODAL DE CONFIRMACIÓN DE ELIMINACIÓN MASIVA -->
        @if($showDeleteConfirmModal)
            @teleport('body')
            <div class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[999] flex items-center justify-center p-4">
                <div class="bg-[#0c0b14] rounded-3xl p-6 max-w-sm w-full border border-white/10 shadow-2xl relative text-white">
                    <div class="text-center space-y-4">
                        <div class="text-4xl">⚠️</div>
                        <h3 class="text-base font-black uppercase tracking-tight text-red-500 leading-tight">
                            Confirmar Eliminación Masiva
                        </h3>
                        <p class="text-xs text-[#b4bcd0]/80 leading-relaxed font-semibold">
                            Estás a punto de eliminar permanentemente <span class="font-black text-red-400 text-sm bg-red-950/40 border border-red-900/50 px-2 py-0.5 rounded-md">{{ $deleteCount }}</span> prospectos que coinciden con los filtros de búsqueda actuales.
                        </p>
                        
                        <div class="bg-[#080710] p-3 rounded-xl border border-white/5 text-left text-[10px] space-y-1 text-gray-400 font-mono">
                            <p class="font-bold text-[#b4bcd0]">Filtros Activos:</p>
                            @if($search) <p>• Búsqueda: "{{ $search }}"</p> @endif
                            @if($statusFilter) <p>• Estado: {{ strtoupper($statusFilter) }}</p> @endif
                            @if($priorityFilter) <p>• Prioridad: {{ strtoupper($priorityFilter) }}</p> @endif
                            @if($fuenteFilter) <p>• Fuente: {{ strtoupper($fuenteFilter) }}</p> @endif
                            @if($giroFilter) <p>• Giro: "{{ $giroFilter }}"</p> @endif
                            @if($vacantesFilter !== '') <p>• Vacantes: {{ $vacantesFilter === '1' ? 'CONTRATANDO' : 'SIN VACANTES' }}</p> @endif
                        </div>

                        <p class="text-[10px] text-red-400 font-bold uppercase tracking-wider animate-pulse">
                            ⚠️ Esta acción no se puede deshacer.
                        </p>

                        <!-- Acciones -->
                        <div class="flex gap-3 pt-2">
                            <button type="button" wire:click="cerrarConfirmarMasiva" 
                                    class="flex-1 py-2.5 bg-white/5 border border-white/10 hover:bg-white/10 text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all">
                                Cancelar
                            </button>
                            <button type="button" wire:click="ejecutarEliminacionMasiva" 
                                    class="flex-1 py-2.5 bg-red-600 hover:bg-red-700 text-white text-[10px] font-black uppercase tracking-wider rounded-xl transition-all shadow-md">
                                Sí, Eliminar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            @endteleport
        @endif
        
    </div>
</div>
