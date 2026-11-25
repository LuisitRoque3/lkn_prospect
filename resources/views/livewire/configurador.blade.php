<div class="min-h-screen bg-[#080710] py-8 px-4 sm:px-6 lg:px-8 font-sans text-[#f7f8f8]">
    <div class="max-w-7xl mx-auto space-y-8">

        <!-- HEADER + ESTADO REAL DEL MOTOR -->
        <header class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pb-6 border-b border-white/5">
            <div class="space-y-1">
                <span class="text-[9px] font-black uppercase tracking-[0.2em] text-[#5e6ad2]">
                    Locknode CRM - Panel de Administración
                </span>
                <h1 class="text-3xl font-black uppercase tracking-tight text-white">
                    ⚙️ Configuración del Sistema
                </h1>
                <p class="text-xs text-[#b4bcd0]/60 font-medium">Administra extracciones, organizaciones, usuarios e historial del motor.</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="px-3.5 py-2 bg-[#0c0b14] border border-white/5 rounded-xl text-[10px] font-bold text-[#b4bcd0] flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full {{ $motorStatus['estado'] === 'ejecutando' ? 'bg-blue-400 animate-pulse' : ($motorStatus['estado'] === 'completado' ? 'bg-emerald-400' : 'bg-white/30') }}"></span>
                    <span class="uppercase tracking-wider">Motor: <strong class="text-white">{{ $motorStatus['estado'] }}</strong></span>
                    @if($motorStatus['timestamp'])
                        <span class="text-[#b4bcd0]/50">· {{ \Carbon\Carbon::parse($motorStatus['timestamp'])->diffForHumans() }}</span>
                    @endif
                </div>
                <div class="px-3.5 py-2 bg-[#0c0b14] border border-white/5 rounded-xl text-[10px] font-bold text-[#b4bcd0]">
                    Google Places hoy: <strong class="text-white">{{ $motorStatus['quota_llamadas'] }}</strong>
                </div>
            </div>
        </header>

        @if (session()->has('message'))
            <div class="p-4 bg-emerald-950/40 border-l-4 border-emerald-500 text-emerald-300 text-xs rounded-r-xl flex justify-between items-center shadow-sm">
                <span class="font-bold">{{ session('message') }}</span>
                <button type="button" class="text-emerald-300 font-bold hover:underline" onclick="this.parentElement.remove()">✕</button>
            </div>
        @endif

        <!-- SUBNAVEGACIÓN DE SECCIONES -->
        <div class="flex flex-wrap gap-2">
            <button wire:click="changeSection('extractor')"
                    class="px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all {{ $activeSection === 'extractor' ? 'bg-[#5e6ad2] text-white border-[#5e6ad2]/40' : 'bg-[#0c0b14] text-[#b4bcd0] border-white/5 hover:bg-white/5' }}">
                🤖 Extractor y Saturación
            </button>
            <button wire:click="changeSection('organizaciones')"
                    class="px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all {{ $activeSection === 'organizaciones' ? 'bg-[#5e6ad2] text-white border-[#5e6ad2]/40' : 'bg-[#0c0b14] text-[#b4bcd0] border-white/5 hover:bg-white/5' }}">
                🏢 Organizaciones ({{ count($organizaciones) }})
            </button>
            <button wire:click="changeSection('usuarios')"
                    class="px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all {{ $activeSection === 'usuarios' ? 'bg-[#5e6ad2] text-white border-[#5e6ad2]/40' : 'bg-[#0c0b14] text-[#b4bcd0] border-white/5 hover:bg-white/5' }}">
                👥 Usuarios ({{ count($usuarios) }})
            </button>
            <button wire:click="changeSection('historial')"
                    class="px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider border transition-all {{ $activeSection === 'historial' ? 'bg-[#5e6ad2] text-white border-[#5e6ad2]/40' : 'bg-[#0c0b14] text-[#b4bcd0] border-white/5 hover:bg-white/5' }}">
                📊 Historial ({{ $metricas['total'] }})
            </button>
        </div>

        <!-- SECCIÓN 1: EXTRACTOR Y SATURACIÓN -->
        @if($activeSection === 'extractor')
            <div class="flex justify-end">
                <button wire:click="$toggle('showCreateForm')" class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-xs font-black uppercase tracking-wider rounded-xl transition-all shadow-[0_0_15px_rgba(94,106,210,0.4)]">
                    <span>{{ $showCreateForm ? '✕ Cerrar Formulario' : '+ Nueva Extracción Automática' }}</span>
                </button>
            </div>

            @if($showCreateForm)
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-6 shadow-2xl space-y-5">
                    <h2 class="text-xs font-black uppercase tracking-wider text-[#5e6ad2]">
                        {{ $editingConfigId ? 'Editar Extracción Programada' : 'Programar Nueva Extracción Diaria' }}
                    </h2>

                    <form wire:submit.prevent="crearConfig" class="space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Giros -->
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-black uppercase text-[#b4bcd0]/60">Giros Comerciales</label>
                                    <button type="button" wire:click="seleccionarTodosGiros" class="text-[10px] text-[#5e6ad2] font-bold hover:underline">Marcar todos</button>
                                </div>
                                <div class="max-h-44 overflow-y-auto bg-[#080710] border border-white/5 rounded-xl p-3 space-y-2">
                                    @foreach($girosDisponibles as $g)
                                        <label class="flex items-center gap-2 text-xs text-[#b4bcd0] cursor-pointer">
                                            <input type="checkbox" value="{{ $g }}" wire:model="selectedGiros" class="rounded bg-[#0c0b14] border-white/20 text-[#5e6ad2]">
                                            <span>{{ $g }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="flex gap-2">
                                    <input type="text" wire:model="nuevoGiro" wire:keydown.enter.prevent="agregarGiroPersonalizado" placeholder="Añadir otro giro..." class="flex-1 px-3 py-2 bg-[#080710] border border-white/5 rounded-xl text-xs text-white focus:outline-none focus:border-[#5e6ad2]">
                                    <button type="button" wire:click="agregarGiroPersonalizado" class="px-3 py-2 bg-white/5 border border-white/10 rounded-xl text-xs font-black text-white hover:bg-white/10">+</button>
                                </div>
                                @error('selectedGiros') <span class="text-red-400 text-[10px] font-bold">{{ $message }}</span> @enderror
                            </div>

                            <!-- Ciudades -->
                            <div class="space-y-2">
                                <div class="flex justify-between items-center">
                                    <label class="text-[10px] font-black uppercase text-[#b4bcd0]/60">Ciudades de Búsqueda</label>
                                    <button type="button" wire:click="seleccionarTodasCiudades" class="text-[10px] text-[#5e6ad2] font-bold hover:underline">Marcar todas</button>
                                </div>
                                <div class="max-h-44 overflow-y-auto bg-[#080710] border border-white/5 rounded-xl p-3 space-y-2">
                                    @foreach($ciudadesDisponibles as $c)
                                        <label class="flex items-center gap-2 text-xs text-[#b4bcd0] cursor-pointer">
                                            <input type="checkbox" value="{{ $c }}" wire:model="selectedCiudades" class="rounded bg-[#0c0b14] border-white/20 text-[#5e6ad2]">
                                            <span>{{ $c }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <div class="flex gap-2">
                                    <input type="text" wire:model="nuevaCiudad" wire:keydown.enter.prevent="agregarCiudadPersonalizada" placeholder="Añadir otra ciudad..." class="flex-1 px-3 py-2 bg-[#080710] border border-white/5 rounded-xl text-xs text-white focus:outline-none focus:border-[#5e6ad2]">
                                    <button type="button" wire:click="agregarCiudadPersonalizada" class="px-3 py-2 bg-white/5 border border-white/10 rounded-xl text-xs font-black text-white hover:bg-white/10">+</button>
                                </div>
                                @error('selectedCiudades') <span class="text-red-400 text-[10px] font-bold">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
                            <div>
                                <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1.5">Organización Destino</label>
                                <select wire:model="organizacion_id" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white focus:outline-none focus:border-[#5e6ad2]">
                                    <option value="">Selecciona una organización...</option>
                                    @foreach($organizaciones as $org)
                                        <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                                    @endforeach
                                </select>
                                @error('organizacion_id') <span class="text-red-400 text-[10px] font-bold">{{ $message }}</span> @enderror
                            </div>

                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="cancelarEdicionTarea" class="px-4 py-2.5 bg-white/5 border border-white/10 rounded-xl text-[10px] font-black uppercase text-white hover:bg-white/10">Cancelar</button>
                                <button type="submit" class="px-5 py-2.5 bg-[#5e6ad2] text-white rounded-xl text-[10px] font-black uppercase tracking-wider shadow-[0_0_15px_rgba(94,106,210,0.4)]">
                                    {{ $editingConfigId ? 'Actualizar Tarea' : 'Guardar Tarea' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Tareas programadas -->
                <div class="lg:col-span-2 bg-[#0c0b14] border border-white/5 rounded-2xl shadow-2xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02] flex justify-between items-center">
                        <h2 class="text-xs font-black uppercase tracking-wider text-white">Tareas Programadas de Extracción</h2>
                        <span class="px-2 py-0.5 bg-[#5e6ad2]/10 border border-[#5e6ad2]/20 text-[#5e6ad2] text-[8px] font-black uppercase rounded-full">Cron 03:30</span>
                    </div>

                    @if(count($configs) == 0)
                        <div class="p-8 text-center text-xs text-[#b4bcd0]/50 font-bold">
                            No hay tareas automáticas programadas. El cron omitirá la ejecución hasta que actives una tarea.
                        </div>
                    @else
                        <div class="divide-y divide-white/5">
                            @foreach($configs as $config)
                                <div class="p-6 flex items-center justify-between gap-4">
                                    <div class="space-y-1">
                                        <p class="text-xs font-black text-white uppercase tracking-wide">💼 {{ $config->giro_parsed }}</p>
                                        <p class="text-[10px] text-[#b4bcd0]/60 font-bold">📍 {{ $config->ciudad_parsed }}</p>
                                        <p class="text-[9px] text-[#5e6ad2] font-bold uppercase tracking-wider">🏢 Org: {{ $config->organizacion_nombre ?? 'Sin organización' }}</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <button wire:click="toggleEstado({{ $config->id }})" class="relative inline-flex h-6 w-11 flex-shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 {{ $config->estado ? 'bg-emerald-500' : 'bg-white/10' }}" title="Activar/Desactivar">
                                            <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow transition duration-200 {{ $config->estado ? 'translate-x-5' : 'translate-x-0' }}"></span>
                                        </button>
                                        <button wire:click="editarTarea({{ $config->id }})" class="px-2.5 py-1.5 border border-white/10 text-[#b4bcd0] hover:bg-white/5 rounded-lg text-[10px] font-black uppercase">Editar</button>
                                        <button wire:click="eliminarConfig({{ $config->id }})" class="p-2 border border-red-950 text-red-400 hover:bg-red-950/40 rounded-lg transition-all" title="Eliminar">🗑️</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <!-- Mapa de saturación -->
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl shadow-2xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02] flex items-center justify-between">
                        <h2 class="text-xs font-black uppercase tracking-wider text-white">🔴 Mapa de Saturación</h2>
                        <span class="px-2 py-0.5 bg-red-950/60 border border-red-900/50 text-red-400 text-[8px] font-black uppercase rounded-full">≥90% Dupl.</span>
                    </div>
                    @if(count($saturados) == 0)
                        <div class="p-8 text-center text-xs text-[#b4bcd0]/50 font-bold">
                            ✅ No hay combinaciones saturadas actualmente.
                        </div>
                    @else
                        <div class="divide-y divide-white/5">
                            @foreach($saturados as $sat)
                                <div class="p-5 space-y-2">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <h3 class="text-xs font-black uppercase text-white">💼 {{ $sat['giro'] }}</h3>
                                            <p class="text-[10px] text-[#b4bcd0]/60 font-bold">📍 {{ $sat['ciudad'] }}</p>
                                        </div>
                                        <span class="px-2 py-0.5 bg-red-950/60 border border-red-900/50 text-red-400 text-[9px] font-black rounded-lg">
                                            {{ $sat['tasa_duplicados'] }}% Dupl.
                                        </span>
                                    </div>
                                    <p class="text-[9px] text-[#b4bcd0]/50 font-bold">Última: {{ \Carbon\Carbon::parse($sat['ultima_ejecucion'])->format('d M, Y H:i') }}</p>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <!-- SECCIÓN 2: ORGANIZACIONES -->
        @if($activeSection === 'organizaciones')
            <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-6 shadow-2xl space-y-6">
                <form wire:submit.prevent="crearOrganizacion" class="flex flex-col sm:flex-row gap-3 items-end">
                    <div class="flex-1 w-full">
                        <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1.5">Nueva Organización</label>
                        <input type="text" wire:model="orgNombre" placeholder="Ej: Equipo Comercial Monterrey" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs text-white focus:outline-none focus:border-[#5e6ad2]">
                        @error('orgNombre') <span class="text-red-400 text-[10px] font-bold">{{ $message }}</span> @enderror
                    </div>
                    <button type="submit" class="px-5 py-3 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-[10px] font-black uppercase tracking-wider rounded-xl">Crear Organización</button>
                </form>

                <div class="divide-y divide-white/5 border-t border-white/5">
                    @foreach($organizaciones as $org)
                        <div class="py-4 flex items-center justify-between">
                            <div>
                                <p class="text-xs font-black text-white uppercase">{{ $org->nombre }}</p>
                                <p class="text-[10px] text-[#b4bcd0]/50">ID #{{ $org->id }}</p>
                            </div>
                            <button wire:click="eliminarOrganizacion({{ $org->id }})" class="px-3 py-1.5 border border-red-950 text-red-400 hover:bg-red-950/40 rounded-lg text-[10px] font-black uppercase">Eliminar</button>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- SECCIÓN 3: USUARIOS -->
        @if($activeSection === 'usuarios')
            <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-6 shadow-2xl space-y-6">
                <form wire:submit.prevent="asignarUsuario" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                    <div>
                        <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1.5">Usuario</label>
                        <select wire:model.live="userToAssign" class="w-full px-4 py-3 bg-[#080710] border border-white/5 rounded-xl text-xs font-bold text-white focus:outline-none focus:border-[#5e6ad2]">
                            <option value="">Selecciona un usuario...</option>
                            @foreach($usuarios as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                            @endforeach
                        </select>
                        @error('userToAssign') <span class="text-red-400 text-[10px] font-bold">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1.5">Organizaciones Asignadas</label>
                        <div class="bg-[#080710] border border-white/5 rounded-xl p-3 space-y-2 max-h-36 overflow-y-auto">
                            @foreach($organizaciones as $org)
                                <label class="flex items-center gap-2 text-xs text-[#b4bcd0] cursor-pointer">
                                    <input type="checkbox" value="{{ $org->id }}" wire:model="orgsToAssign" class="rounded bg-[#0c0b14] border-white/20 text-[#5e6ad2]">
                                    <span>{{ $org->nombre }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-5">
                        <button type="submit" class="w-full px-5 py-3 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-[10px] font-black uppercase tracking-wider rounded-xl">Guardar Asignación</button>
                    </div>
                </form>

                <div class="divide-y divide-white/5 border-t border-white/5">
                    @foreach($usuarios as $u)
                        <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-black text-white">{{ $u->name }}
                                    @if($u->is_admin)
                                        <span class="ml-1 px-1.5 py-0.5 bg-red-950/60 border border-red-800 text-red-400 text-[8px] font-black uppercase rounded">Admin</span>
                                    @endif
                                </p>
                                <p class="text-[10px] text-[#b4bcd0]/60">{{ $u->email }}</p>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse($u->orgs as $orgName)
                                    <span class="px-2 py-0.5 bg-[#5e6ad2]/10 border border-[#5e6ad2]/20 text-[#5e6ad2] text-[9px] font-black uppercase rounded">{{ $orgName }}</span>
                                @empty
                                    <span class="text-[10px] text-[#b4bcd0]/40">Sin organizaciones</span>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- SECCIÓN 4: HISTORIAL -->
        @if($activeSection === 'historial')
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-4">
                    <p class="text-[9px] font-black uppercase text-[#b4bcd0]/50">Corridas</p>
                    <p class="text-2xl font-black text-white mt-1">{{ $metricas['total'] }}</p>
                </div>
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-4">
                    <p class="text-[9px] font-black uppercase text-emerald-400/70">Completadas</p>
                    <p class="text-2xl font-black text-emerald-400 mt-1">{{ $metricas['completados'] }}</p>
                </div>
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-4">
                    <p class="text-[9px] font-black uppercase text-amber-400/70">Omitidas</p>
                    <p class="text-2xl font-black text-amber-400 mt-1">{{ $metricas['omitidos'] }}</p>
                </div>
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-4">
                    <p class="text-[9px] font-black uppercase text-red-400/70">Errores</p>
                    <p class="text-2xl font-black text-red-400 mt-1">{{ $metricas['errores'] }}</p>
                </div>
                <div class="bg-[#0c0b14] border border-white/5 rounded-2xl p-4">
                    <p class="text-[9px] font-black uppercase text-[#5e6ad2]">Leads Nuevos</p>
                    <p class="text-2xl font-black text-white mt-1">+{{ $metricas['nuevos'] }} <span class="text-xs text-[#b4bcd0]/50">/ {{ $metricas['encontrados'] }}</span></p>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <input type="text" wire:model.live.debounce.300ms="searchHistorial" placeholder="Buscar por giro o ciudad..." class="flex-1 min-w-[200px] px-4 py-2.5 bg-[#0c0b14] border border-white/5 rounded-xl text-xs text-white focus:outline-none focus:border-[#5e6ad2]">
                <select wire:model.live="filterTipo" class="px-4 py-2.5 bg-[#0c0b14] border border-white/5 rounded-xl text-xs text-white font-bold">
                    <option value="">Todos los tipos</option>
                    <option value="automatica">Automática</option>
                    <option value="manual">Manual</option>
                </select>
                <select wire:model.live="filterEstado" class="px-4 py-2.5 bg-[#0c0b14] border border-white/5 rounded-xl text-xs text-white font-bold">
                    <option value="">Todos los estados</option>
                    <option value="completado">Completado</option>
                    <option value="omitido">Omitido</option>
                    <option value="ejecutando">Ejecutando</option>
                    <option value="error">Error</option>
                </select>
            </div>

            <div class="bg-[#0c0b14] border border-white/5 rounded-2xl shadow-2xl overflow-hidden">
                @if(count($historialReciente) == 0)
                    <div class="p-8 text-center text-xs text-[#b4bcd0]/50 font-bold">No hay ejecuciones que coincidan con el filtro.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white/[0.01] border-b border-white/5">
                                    <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/50">Combinación</th>
                                    <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/50">Tipo</th>
                                    <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/50">Leads (Total / Nuevos)</th>
                                    <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/50">Estado</th>
                                    <th class="px-6 py-3 text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/50">Fecha</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5">
                                @foreach($historialReciente as $run)
                                    <tr class="text-xs font-bold text-[#b4bcd0]">
                                        <td class="px-6 py-4">
                                            <p class="uppercase tracking-wide text-white">💼 {{ $run->giro }}</p>
                                            <p class="text-[10px] text-[#b4bcd0]/50">📍 {{ $run->ciudad }}</p>
                                            <p class="text-[9px] text-[#5e6ad2] uppercase font-bold">{{ $run->organizacion_nombre ?? 'Sin organización' }}</p>
                                        </td>
                                        <td class="px-6 py-4 uppercase text-[10px]">{{ $run->tipo }}</td>
                                        <td class="px-6 py-4">
                                            <span class="text-white">{{ $run->leads_encontrados }}</span>
                                            <span class="text-white/20">/</span>
                                            <span class="text-emerald-400">+{{ $run->leads_nuevos }}</span>
                                        </td>
                                        <td class="px-6 py-4">
                                            @if($run->estado === 'ejecutando')
                                                <span class="px-2 py-0.5 bg-blue-950/40 text-blue-400 border border-blue-900/50 text-[9px] font-black uppercase rounded animate-pulse">Running</span>
                                            @elseif($run->estado === 'completado')
                                                <span class="px-2 py-0.5 bg-emerald-950/40 text-emerald-400 border border-emerald-900/50 text-[9px] font-black uppercase rounded">Listo</span>
                                            @elseif($run->estado === 'omitido')
                                                <span class="px-2 py-0.5 bg-amber-950/40 text-amber-400 border border-amber-900/50 text-[9px] font-black uppercase rounded" title="{{ $run->error_mensaje }}">Omitido</span>
                                            @else
                                                <span class="px-2 py-0.5 bg-red-950/40 text-red-400 border border-red-900/50 text-[9px] font-black uppercase rounded" title="{{ $run->error_mensaje }}">Error</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-[10px] text-[#b4bcd0]/60">
                                            {{ \Carbon\Carbon::parse($run->created_at)->diffForHumans() }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

    </div>
</div>
