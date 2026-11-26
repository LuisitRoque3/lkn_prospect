<div class="space-y-8 text-[#242622]">

    <!-- HEADER + ESTADO DEL MOTOR -->
    @php
        $estadoRaw = (string) ($motorStatus['estado'] ?? 'inactivo');
        $estadoKey = strtolower($estadoRaw);
        $estadosMotorMap = [
            'pausado_post_reinicio' => 'Pausado tras reinicio comercial',
            'ejecutando' => 'En ejecución',
            'completado' => 'Completado',
            'omitido' => 'Omitido sin tareas activas',
            'parcial' => 'Completado con advertencias',
            'error' => 'Detenido con error',
            'inactivo' => 'En espera',
        ];
        $estadoLegible = $estadosMotorMap[$estadoKey] ?? ucfirst(str_replace('_', ' ', $estadoKey));
        $dotColor = $estadoKey === 'ejecutando'
            ? 'bg-[#344B40]'
            : ($estadoKey === 'completado'
                ? 'bg-[#28543F]'
                : (in_array($estadoKey, ['error', 'parcial'], true) ? 'bg-[#8C2D28]' : 'bg-[#7A4F12]'));
    @endphp
    <header class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 pb-6 border-b border-[#DDD9D0]">
        <div>
            <h1 class="font-editorial text-3xl sm:text-4xl text-[#242622]">Administración</h1>
            <p class="text-xs text-[#5D6058] mt-1">Tareas de extracción, organizaciones, asignación de usuarios e historial operativo.</p>
        </div>

        <div class="flex flex-wrap items-center gap-3 text-xs text-[#5D6058]">
            <div class="px-3 py-1.5 bg-[#FDFCF9] border border-[#DDD9D0] rounded flex flex-wrap items-center gap-2" title="Código técnico: {{ $estadoRaw }}">
                <span class="w-2 h-2 rounded-full {{ $dotColor }}" aria-hidden="true"></span>
                <span>Motor: <strong class="text-[#242622] font-semibold">{{ $estadoLegible }}</strong></span>
                <span class="font-mono text-[10px] text-[#5D6058]">({{ $estadoRaw }})</span>
                @if($motorStatus['timestamp'])
                    <span class="tabular-nums">· {{ \Carbon\Carbon::parse($motorStatus['timestamp'])->locale('es')->diffForHumans() }}</span>
                @endif
            </div>
            <div class="px-3 py-1.5 bg-[#FDFCF9] border border-[#DDD9D0] rounded tabular-nums">
                Google Places hoy: <strong class="font-mono text-[#242622]">{{ $motorStatus['quota_llamadas'] }}</strong>
            </div>
        </div>
    </header>

    @if (session()->has('message'))
        <div role="status" class="px-4 py-3 bg-[#E8F0EC] border border-[#C5D8CE] rounded text-xs text-[#28543F] flex justify-between items-center">
            <span class="font-medium">{{ session('message') }}</span>
            <button type="button" class="text-[#28543F] hover:underline font-medium cursor-pointer" onclick="this.parentElement.remove()">Cerrar</button>
        </div>
    @endif

    <!-- SUBNAVEGACIÓN EDITORIAL -->
    <div class="flex flex-wrap gap-1 border-b border-[#DDD9D0]" role="tablist">
        <button type="button" role="tab" wire:click="changeSection('extractor')"
                class="px-4 py-2.5 text-xs border-b-2 transition-colors cursor-pointer {{ $activeSection === 'extractor' ? 'border-[#344B40] text-[#242622] font-semibold' : 'border-transparent text-[#5D6058] hover:text-[#242622]' }}">
            Extractor y saturación
        </button>
        <button type="button" role="tab" wire:click="changeSection('organizaciones')"
                class="px-4 py-2.5 text-xs border-b-2 transition-colors cursor-pointer {{ $activeSection === 'organizaciones' ? 'border-[#344B40] text-[#242622] font-semibold' : 'border-transparent text-[#5D6058] hover:text-[#242622]' }}">
            Organizaciones <span class="font-mono text-[11px] tabular-nums">({{ count($organizaciones) }})</span>
        </button>
        <button type="button" role="tab" wire:click="changeSection('usuarios')"
                class="px-4 py-2.5 text-xs border-b-2 transition-colors cursor-pointer {{ $activeSection === 'usuarios' ? 'border-[#344B40] text-[#242622] font-semibold' : 'border-transparent text-[#5D6058] hover:text-[#242622]' }}">
            Usuarios <span class="font-mono text-[11px] tabular-nums">({{ count($usuarios) }})</span>
        </button>
        <button type="button" role="tab" wire:click="changeSection('historial')"
                class="px-4 py-2.5 text-xs border-b-2 transition-colors cursor-pointer {{ $activeSection === 'historial' ? 'border-[#344B40] text-[#242622] font-semibold' : 'border-transparent text-[#5D6058] hover:text-[#242622]' }}">
            Historial <span class="font-mono text-[11px] tabular-nums">({{ $metricas['total'] }})</span>
        </button>
    </div>

    <!-- SECCIÓN 1: EXTRACTOR Y SATURACIÓN -->
    @if($activeSection === 'extractor')
        <div class="flex justify-end">
            <button type="button" wire:click="$toggle('showCreateForm')" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">
                {{ $showCreateForm ? 'Cerrar formulario' : 'Nueva extracción automática' }}
            </button>
        </div>

        @if($showCreateForm)
            <div class="mi-panel p-6 space-y-5">
                <h2 class="font-editorial text-2xl text-[#242622]">
                    {{ $editingConfigId ? 'Editar extracción programada' : 'Programar extracción diaria' }}
                </h2>

                <form wire:submit.prevent="crearConfig" class="space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-2">
                            <div class="flex justify-between items-center">
                                <label class="text-xs font-medium text-[#242622]">Giros comerciales</label>
                                <button type="button" wire:click="seleccionarTodosGiros" class="text-xs text-[#344B40] underline underline-offset-2 cursor-pointer">Marcar todos</button>
                            </div>
                            <div class="max-h-44 overflow-y-auto bg-[#F5F3EE] border border-[#DDD9D0] rounded p-3 space-y-2">
                                @foreach($girosDisponibles as $g)
                                    <label class="flex items-center gap-2 text-xs text-[#242622] cursor-pointer">
                                        <input type="checkbox" value="{{ $g }}" wire:model="selectedGiros" class="rounded-sm border-[#B8B3A7] text-[#344B40]">
                                        <span>{{ $g }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex gap-2">
                                <input type="text" wire:model="nuevoGiro" wire:keydown.enter.prevent="agregarGiroPersonalizado" placeholder="Añadir otro giro..." class="mi-input flex-1 px-3 py-1.5 text-xs">
                                <button type="button" wire:click="agregarGiroPersonalizado" class="mi-btn-secondary px-3 py-1.5 text-xs font-medium cursor-pointer">Añadir</button>
                            </div>
                            @error('selectedGiros') <p class="text-[#8C2D28] text-[11px]">{{ $message }}</p> @enderror
                        </div>

                        <div class="space-y-2">
                            <div class="flex justify-between items-center">
                                <label class="text-xs font-medium text-[#242622]">Ciudades de búsqueda</label>
                                <button type="button" wire:click="seleccionarTodasCiudades" class="text-xs text-[#344B40] underline underline-offset-2 cursor-pointer">Marcar todas</button>
                            </div>
                            <div class="max-h-44 overflow-y-auto bg-[#F5F3EE] border border-[#DDD9D0] rounded p-3 space-y-2">
                                @foreach($ciudadesDisponibles as $c)
                                    <label class="flex items-center gap-2 text-xs text-[#242622] cursor-pointer">
                                        <input type="checkbox" value="{{ $c }}" wire:model="selectedCiudades" class="rounded-sm border-[#B8B3A7] text-[#344B40]">
                                        <span>{{ $c }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex gap-2">
                                <input type="text" wire:model="nuevaCiudad" wire:keydown.enter.prevent="agregarCiudadPersonalizada" placeholder="Añadir otra ciudad..." class="mi-input flex-1 px-3 py-1.5 text-xs">
                                <button type="button" wire:click="agregarCiudadPersonalizada" class="mi-btn-secondary px-3 py-1.5 text-xs font-medium cursor-pointer">Añadir</button>
                            </div>
                            @error('selectedCiudades') <p class="text-[#8C2D28] text-[11px]">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end pt-2 border-t border-[#DDD9D0]">
                        <div>
                            <label class="block text-xs font-medium text-[#242622] mb-1.5">Organización destino</label>
                            <select wire:model="organizacion_id" class="mi-input w-full px-3 py-2 text-xs">
                                <option value="">Selecciona una organización…</option>
                                @foreach($organizaciones as $org)
                                    <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                                @endforeach
                            </select>
                            @error('organizacion_id') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" wire:click="cancelarEdicionTarea" class="mi-btn-secondary px-4 py-2 text-xs font-medium cursor-pointer">Cancelar</button>
                            <button type="submit" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">
                                {{ $editingConfigId ? 'Actualizar tarea' : 'Guardar tarea' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
            <section class="lg:col-span-2 mi-panel overflow-hidden">
                <div class="px-6 py-4 border-b border-[#DDD9D0] flex justify-between items-center">
                    <h2 class="font-editorial text-2xl text-[#242622]">Tareas programadas</h2>
                    <span class="font-mono text-[10px] uppercase tracking-wider text-[#5D6058]">Cron 03:30</span>
                </div>

                @if(count($configs) == 0)
                    <div class="p-8 text-center text-xs text-[#5D6058]">
                        No hay tareas programadas. El cron omitirá la ejecución automática hasta activar una tarea.
                    </div>
                @else
                    <div class="divide-y divide-[#DDD9D0]">
                        @foreach($configs as $config)
                            <div class="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="space-y-1">
                                    <p class="text-sm font-semibold text-[#242622]">{{ $config->giro_parsed }}</p>
                                    <p class="text-xs text-[#5D6058]">{{ $config->ciudad_parsed }}</p>
                                    <p class="font-mono text-[11px] text-[#344B40]">Organización: {{ $config->organizacion_nombre ?? 'Sin asignar' }}</p>
                                </div>
                                <div class="flex items-center gap-2.5">
                                    <button type="button"
                                            role="switch"
                                            aria-checked="{{ $config->estado ? 'true' : 'false' }}"
                                            aria-label="Activar o desactivar tarea"
                                            wire:click="toggleEstado({{ $config->id }})"
                                            class="relative inline-flex h-5 w-10 shrink-0 cursor-pointer rounded-full border border-transparent transition-colors {{ $config->estado ? 'bg-[#344B40]' : 'bg-[#DDD9D0]' }}">
                                        <span class="pointer-events-none inline-block h-4 w-4 rounded-full bg-[#FDFCF9] transition-transform {{ $config->estado ? 'translate-x-5' : 'translate-x-0.5' }} mt-0.5"></span>
                                    </button>
                                    <button type="button" wire:click="editarTarea({{ $config->id }})" class="mi-btn-secondary min-h-9 px-3 py-1.5 text-xs cursor-pointer">Editar</button>
                                    <button type="button" wire:click="eliminarConfig({{ $config->id }})" wire:confirm="¿Eliminar esta tarea programada de extracción?" class="min-h-9 px-3 py-1.5 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded text-xs font-medium hover:bg-[#efdad8] cursor-pointer">Eliminar</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="mi-panel overflow-hidden">
                <div class="px-6 py-4 border-b border-[#DDD9D0] flex items-center justify-between">
                    <h2 class="font-editorial text-2xl text-[#242622]">Saturación</h2>
                    <span class="font-mono text-[10px] uppercase text-[#8C2D28]">≥90% dupl.</span>
                </div>
                @if(count($saturados) == 0)
                    <div class="p-6 text-xs text-[#5D6058]">
                        No hay combinaciones saturadas en los últimos 30 días.
                    </div>
                @else
                    <div class="divide-y divide-[#DDD9D0]">
                        @foreach($saturados as $sat)
                            <div class="p-5 space-y-1.5">
                                <div class="flex justify-between items-baseline gap-2">
                                    <h3 class="text-xs font-semibold text-[#242622]">{{ $sat['giro'] }}</h3>
                                    <span class="font-mono text-[11px] text-[#8C2D28] tabular-nums">{{ $sat['tasa_duplicados'] }}%</span>
                                </div>
                                <p class="text-xs text-[#5D6058]">{{ $sat['ciudad'] }}</p>
                                <p class="text-[11px] text-[#5D6058] tabular-nums">Última ejecución: {{ \Carbon\Carbon::parse($sat['ultima_ejecucion'])->locale('es')->translatedFormat('d M Y · H:i') }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    @endif

    <!-- SECCIÓN 2: ORGANIZACIONES -->
    @if($activeSection === 'organizaciones')
        <section class="mi-panel p-6 space-y-6">
            <form wire:submit.prevent="crearOrganizacion" class="flex flex-col sm:flex-row gap-3 items-end">
                <div class="flex-1 w-full">
                    <label class="block text-xs font-medium text-[#242622] mb-1.5">Nueva organización</label>
                    <input type="text" wire:model="orgNombre" placeholder="Ej: Equipo Comercial Monterrey" class="mi-input w-full px-3.5 py-2 text-xs">
                    @error('orgNombre') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">Crear organización</button>
            </form>

            <div class="divide-y divide-[#DDD9D0] border-t border-[#DDD9D0]">
                @foreach($organizaciones as $org)
                    <div class="py-4 flex items-center justify-between">
                        <div>
                            <p class="text-sm font-semibold text-[#242622]">{{ $org->nombre }}</p>
                            <p class="font-mono text-[11px] text-[#5D6058] tabular-nums">ID #{{ $org->id }}</p>
                        </div>
                        <button type="button" wire:click="eliminarOrganizacion({{ $org->id }})" wire:confirm="¿Eliminar esta organización? Esta acción no se puede deshacer." class="min-h-9 px-3 py-1.5 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded text-xs font-medium cursor-pointer">Eliminar</button>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <!-- SECCIÓN 3: USUARIOS -->
    @if($activeSection === 'usuarios')
        <section class="mi-panel p-6 space-y-6">
            <form wire:submit.prevent="asignarUsuario" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                <div>
                    <label class="block text-xs font-medium text-[#242622] mb-1.5">Usuario</label>
                    <select wire:model.live="userToAssign" class="mi-input w-full px-3 py-2 text-xs">
                        <option value="">Selecciona un usuario…</option>
                        @foreach($usuarios as $u)
                            <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                        @endforeach
                    </select>
                    @error('userToAssign') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-[#242622] mb-1.5">Organizaciones asignadas</label>
                    <div class="bg-[#F5F3EE] border border-[#DDD9D0] rounded p-3 space-y-2 max-h-36 overflow-y-auto">
                        @foreach($organizaciones as $org)
                            <label class="flex items-center gap-2 text-xs text-[#242622] cursor-pointer">
                                <input type="checkbox" value="{{ $org->id }}" wire:model="orgsToAssign" class="rounded-sm border-[#B8B3A7] text-[#344B40]">
                                <span>{{ $org->nombre }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="pt-6">
                    <button type="submit" class="mi-btn-primary w-full px-4 py-2 text-xs font-medium cursor-pointer">Guardar asignación</button>
                </div>
            </form>

            <div class="divide-y divide-[#DDD9D0] border-t border-[#DDD9D0]">
                @foreach($usuarios as $u)
                    <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-[#242622]">
                                {{ $u->name }}
                                @if($u->is_admin)
                                    <span class="ml-1.5 font-mono text-[10px] uppercase px-1.5 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm">Admin</span>
                                @endif
                            </p>
                            <p class="font-mono text-[11px] text-[#5D6058]">{{ $u->email }}</p>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            @forelse($u->orgs as $orgName)
                                <span class="font-mono text-[10px] px-2 py-0.5 bg-[#EFECE5] border border-[#DDD9D0] text-[#242622] rounded-sm">{{ $orgName }}</span>
                            @empty
                                <span class="text-xs text-[#5D6058]">Sin organizaciones</span>
                            @endforelse
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <!-- SECCIÓN 4: HISTORIAL -->
    @if($activeSection === 'historial')
        <div class="mi-panel px-6 py-4 flex flex-wrap items-center justify-between gap-4 font-mono text-xs tabular-nums">
            <span>Corridas: <strong class="text-[#242622]">{{ $metricas['total'] }}</strong></span>
            <span class="text-[#28543F]">Completadas: <strong>{{ $metricas['completados'] }}</strong></span>
            <span class="text-[#7A4F12]">Omitidas: <strong>{{ $metricas['omitidos'] }}</strong></span>
            <span class="text-[#8C2D28]">Errores: <strong>{{ $metricas['errores'] }}</strong></span>
            <span class="text-[#344B40]">Leads nuevos: <strong>+{{ $metricas['nuevos'] }}</strong> / {{ $metricas['encontrados'] }}</span>
        </div>

        <div class="flex flex-wrap gap-3">
            <input type="text" wire:model.live.debounce.300ms="searchHistorial" placeholder="Filtrar por giro o ciudad…" class="mi-input flex-1 min-w-[200px] px-3.5 py-2 text-xs">
            <select wire:model.live="filterTipo" class="mi-input px-3 py-2 text-xs">
                <option value="">Todos los tipos</option>
                <option value="automatica">Automática</option>
                <option value="manual">Manual</option>
            </select>
            <select wire:model.live="filterEstado" class="mi-input px-3 py-2 text-xs">
                <option value="">Todos los estados</option>
                <option value="completado">Completado</option>
                <option value="omitido">Omitido</option>
                <option value="ejecutando">Ejecutando</option>
                <option value="error">Error</option>
            </select>
        </div>

        <div class="mi-panel overflow-hidden">
            @if(count($historialReciente) == 0)
                <div class="p-8 text-center text-xs text-[#5D6058]">No hay ejecuciones que coincidan con el filtro.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#EFECE5]/70 border-b border-[#DDD9D0] font-mono text-[10px] uppercase tracking-wider text-[#5D6058]">
                                <th class="px-5 py-3 font-medium">Combinación</th>
                                <th class="px-5 py-3 font-medium">Tipo</th>
                                <th class="px-5 py-3 font-medium">Leads (Total / Nuevos)</th>
                                <th class="px-5 py-3 font-medium">Estado</th>
                                <th class="px-5 py-3 font-medium">Fecha</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#DDD9D0] text-xs">
                            @foreach($historialReciente as $run)
                                <tr class="hover:bg-[#F5F3EE]/60">
                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-[#242622]">{{ $run->giro }}</p>
                                        <p class="text-[11px] text-[#5D6058]">{{ $run->ciudad }} · {{ $run->organizacion_nombre ?? 'Sin organización' }}</p>
                                    </td>
                                    <td class="px-5 py-3.5 font-mono text-[11px] uppercase text-[#5D6058]">{{ $run->tipo }}</td>
                                    <td class="px-5 py-3.5 font-mono tabular-nums">
                                        <span class="text-[#242622]">{{ $run->leads_encontrados }}</span>
                                        <span class="text-[#B8B3A7]">/</span>
                                        <span class="text-[#28543F]">+{{ $run->leads_nuevos }}</span>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        @if($run->estado === 'ejecutando')
                                            <span class="font-mono text-[10px] uppercase px-2 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm">Ejecutando</span>
                                        @elseif($run->estado === 'completado')
                                            <span class="font-mono text-[10px] uppercase px-2 py-0.5 bg-[#E8F0EC] text-[#28543F] rounded-sm">Completado</span>
                                        @elseif($run->estado === 'omitido')
                                            <span class="font-mono text-[10px] uppercase px-2 py-0.5 bg-[#F6EFE2] text-[#7A4F12] rounded-sm" title="{{ $run->error_mensaje }}">Omitido</span>
                                        @else
                                            <span class="font-mono text-[10px] uppercase px-2 py-0.5 bg-[#F7EAE9] text-[#8C2D28] rounded-sm" title="{{ $run->error_mensaje }}">Error</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-xs text-[#5D6058] tabular-nums">
                                        {{ \Carbon\Carbon::parse($run->created_at)->locale('es')->diffForHumans() }}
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
