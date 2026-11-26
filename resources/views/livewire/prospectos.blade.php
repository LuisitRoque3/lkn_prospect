<div class="space-y-6 text-[#242622]">

    <!-- HEADER DEL CATÁLOGO -->
    <header class="flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 pb-6 border-b border-[#DDD9D0]">
        <div>
            <h1 class="font-editorial text-3xl sm:text-4xl text-[#242622]">Catálogo de empresas</h1>
            <p class="text-xs text-[#5D6058] mt-1">Consulta señales empresariales, abre expedientes y gestiona el estado comercial por organización.</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="font-mono text-xs text-[#5D6058] tabular-nums">
                <strong class="text-[#242622]">{{ $prospectos->total() }}</strong> registros
            </span>
            <button type="button" wire:click="openCreateModal" onclick="window.hapticPulse('light')" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">
                Registrar empresa
            </button>
        </div>
    </header>

    @if (session()->has('message'))
        <div role="status" class="px-4 py-3 bg-[#E8F0EC] border border-[#C5D8CE] rounded text-xs text-[#28543F] flex justify-between items-center">
            <span class="font-medium">{{ session('message') }}</span>
            <button type="button" class="text-[#28543F] hover:underline font-medium cursor-pointer" onclick="this.parentElement.remove()">Cerrar</button>
        </div>
    @endif

    @if (session()->has('error'))
        <div role="alert" class="px-4 py-3 bg-[#F7EAE9] border border-[#E2C2C0] rounded text-xs text-[#8C2D28] flex justify-between items-center">
            <span class="font-medium">{{ session('error') }}</span>
            <button type="button" class="text-[#8C2D28] hover:underline font-medium cursor-pointer" onclick="this.parentElement.remove()">Cerrar</button>
        </div>
    @endif

    <!-- MÓVIL: FILTROS COMPACTOS CON PANEL PLEGABLE -->
    <div class="sm:hidden space-y-2.5" x-data="{ showMobileFilters: false }">
        <div class="flex items-center gap-2">
            <input type="text"
                   aria-label="Buscar empresa o contacto"
                   wire:model.live="search"
                   placeholder="Buscar empresa o contacto…"
                   class="mi-input flex-1 min-h-11 px-3.5 py-2 text-sm">
            <button type="button"
                    @click="showMobileFilters = !showMobileFilters"
                    :aria-expanded="showMobileFilters.toString()"
                    class="mi-btn-secondary min-h-11 px-3.5 text-xs font-medium inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75"/></svg>
                <span>Filtros</span>
                @if($activeFiltersCount > 0)
                    <span class="px-1.5 py-0.5 text-[10px] rounded bg-[#344B40] text-[#FDFCF9] font-semibold tabular-nums">{{ $activeFiltersCount }}</span>
                @endif
            </button>
        </div>

        <div x-show="showMobileFilters" x-cloak class="mi-panel p-3.5 space-y-3">
            @if(count($this->userOrgs) > 1)
                <div>
                    <label class="block text-[11px] font-medium text-[#5D6058] mb-1">Organización</label>
                    <select aria-label="Filtrar por organización" wire:model.live="orgFilter" class="mi-input w-full min-h-11 px-3 py-2 text-xs">
                        <option value="">Todas las organizaciones</option>
                        @foreach($this->userOrgs as $org)
                            <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="grid grid-cols-2 gap-2">
                <select aria-label="Filtrar por estado" wire:model.live="statusFilter" class="mi-input min-h-11 px-2.5 py-2 text-xs">
                    <option value="">Estado: Todos</option>
                    <option value="pendiente">Pendiente</option>
                    <option value="enviado">Contactado</option>
                    <option value="respondido">Conversación</option>
                    <option value="descartado">Descartado</option>
                </select>
                <select aria-label="Filtrar por prioridad" wire:model.live="priorityFilter" class="mi-input min-h-11 px-2.5 py-2 text-xs">
                    <option value="">Prioridad: Todas</option>
                    <option value="alfa">Alta</option>
                    <option value="bravo">Media</option>
                    <option value="charlie">Baja</option>
                </select>
                <select aria-label="Filtrar por vacantes" wire:model.live="vacantesFilter" class="mi-input min-h-11 px-2.5 py-2 text-xs">
                    <option value="">Vacantes: Todas</option>
                    <option value="1">Contratando</option>
                    <option value="0">Sin vacantes</option>
                </select>
                <select aria-label="Filtrar por fuente" wire:model.live="fuenteFilter" class="mi-input min-h-11 px-2.5 py-2 text-xs">
                    <option value="">Fuente: Todas</option>
                    <option value="empleo">Bolsa de empleo</option>
                    <option value="denue">DENUE INEGI</option>
                    <option value="maps">Google Maps</option>
                </select>
            </div>

            <div class="flex items-center justify-between gap-2 pt-2 border-t border-[#DDD9D0]">
                @if($hasActiveFilters)
                    <button type="button" wire:click="limpiarFiltros" class="text-xs font-medium text-[#344B40] underline underline-offset-2 min-h-9 px-1 cursor-pointer">
                        Limpiar filtros
                    </button>
                @else
                    <span class="text-[11px] text-[#5D6058]">Sin filtros activos</span>
                @endif
                <button type="button" @click="showMobileFilters = false" class="mi-btn-primary px-3.5 py-2 text-xs font-medium cursor-pointer">
                    Aplicar
                </button>
            </div>
        </div>
    </div>

    <!-- ESCRITORIO: BARRA DE BÚSQUEDA Y FILTROS DE ALTA DENSIDAD -->
    <div class="hidden sm:block mi-panel p-4 space-y-3">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5">
            <div class="md:col-span-3">
                <input type="text"
                       aria-label="Buscar por empresa o contacto"
                       wire:model.live="search"
                       placeholder="Buscar empresa o contacto…"
                       class="mi-input w-full px-3 py-2 text-xs">
            </div>
            <div class="md:col-span-2">
                <select aria-label="Filtrar por estado" wire:model.live="statusFilter" class="mi-input w-full px-2.5 py-2 text-xs">
                    <option value="">Estado: Todos</option>
                    <option value="pendiente">Pendiente</option>
                    <option value="enviado">Contactado</option>
                    <option value="respondido">En conversación</option>
                    <option value="descartado">Descartado</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select aria-label="Filtrar por vacantes" wire:model.live="vacantesFilter" class="mi-input w-full px-2.5 py-2 text-xs">
                    <option value="">Vacantes: Todas</option>
                    <option value="1">Contratando</option>
                    <option value="0">Sin vacantes</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select aria-label="Filtrar por giro" wire:model.live="giroFilter" class="mi-input w-full px-2.5 py-2 text-xs">
                    <option value="">Giro: Todos</option>
                    @foreach($girosDisponibles as $giroDisp)
                        <option value="{{ $giroDisp }}">{{ ucwords($giroDisp) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-1">
                <select aria-label="Filtrar por prioridad" wire:model.live="priorityFilter" class="mi-input w-full px-2 py-2 text-xs">
                    <option value="">Prioridad</option>
                    <option value="alfa">Alta</option>
                    <option value="bravo">Media</option>
                    <option value="charlie">Baja</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select aria-label="Filtrar por fuente" wire:model.live="fuenteFilter" class="mi-input w-full px-2.5 py-2 text-xs">
                    <option value="">Fuente: Todas</option>
                    <option value="empleo">Bolsa de empleo</option>
                    <option value="denue">DENUE INEGI</option>
                    <option value="maps">Google Maps</option>
                </select>
            </div>
        </div>

        @if(count($this->userOrgs) > 1 || $hasActiveFilters)
            <div class="flex flex-wrap items-center justify-between gap-3 pt-2.5 border-t border-[#DDD9D0]/70">
                <div class="flex items-center gap-3">
                    @if(count($this->userOrgs) > 1)
                        <select aria-label="Filtrar por organización" wire:model.live="orgFilter" class="mi-input px-3 py-1.5 text-xs min-w-[200px]">
                            <option value="">Organización: Todas</option>
                            @foreach($this->userOrgs as $org)
                                <option value="{{ $org->id }}">{{ $org->nombre }}</option>
                            @endforeach
                        </select>
                    @endif
                    @if($hasActiveFilters)
                        <button type="button" wire:click="limpiarFiltros" class="text-xs font-medium text-[#344B40] hover:underline underline-offset-2 cursor-pointer">
                            Limpiar filtros ({{ $activeFiltersCount }})
                        </button>
                    @endif
                </div>

                @if($hasActiveFilters && $prospectos->total() > 0)
                    <button type="button" wire:click="abrirConfirmarMasiva" class="px-3 py-1.5 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded text-xs font-medium hover:bg-[#efdad8] cursor-pointer">
                        Retirar filtrados de tu organización ({{ $prospectos->total() }})
                    </button>
                @endif
            </div>
        @endif
    </div>

    <!-- MÓVIL: ORDENAMIENTO -->
    <div class="flex md:hidden justify-between items-center text-xs text-[#5D6058]">
        <span>Ordenar por ingreso</span>
        <button type="button" wire:click="sortBy('creado_at')" class="mi-btn-secondary min-h-9 px-3 py-1.5 text-xs font-medium cursor-pointer">
            {{ $sortDirection === 'asc' ? 'Más antiguos' : 'Más recientes' }}
        </button>
    </div>

    <!-- MÓVIL: LISTA EDITORIAL -->
    <div class="block md:hidden mi-panel divide-y divide-[#DDD9D0]">
        @forelse($prospectos as $prospecto)
            @php
                $prioLabel = $prospecto->priority === 'alfa' ? 'Alta' : ($prospecto->priority === 'bravo' ? 'Media' : 'Baja');
                $prioClass = $prospecto->priority === 'alfa'
                    ? 'bg-[#F7EAE9] text-[#8C2D28] border-[#E2C2C0]'
                    : ($prospecto->priority === 'bravo'
                        ? 'bg-[#F6EFE2] text-[#7A4F12] border-[#DECBA8]'
                        : 'bg-[#F5F3EE] text-[#5D6058] border-[#DDD9D0]');
                $fuenteNorm = strtolower((string) $prospecto->fuente_descubrimiento);
                $mostrarFuente = $prospecto->fuente_descubrimiento && !($prospecto->vacantes_activas && in_array($fuenteNorm, ['vacantes', 'empleo'], true));
            @endphp
            <article class="p-4 space-y-3">
                <div class="flex justify-between items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-semibold text-[#242622] leading-snug">
                                <a href="{{ route('empresas.expediente', $prospecto->id) }}" class="hover:text-[#344B40] underline-offset-2 hover:underline">
                                    {{ $prospecto->empresa }}
                                </a>
                            </h2>
                            <span class="px-1.5 py-0.5 text-[10px] font-medium border rounded-sm {{ $prioClass }}">
                                Prioridad {{ $prioLabel }}
                            </span>
                        </div>
                        <p class="text-xs text-[#5D6058] mt-0.5 truncate">{{ $prospecto->ubicacion_local ?: 'Sin ubicación' }}</p>
                    </div>
                    <select aria-label="Estado comercial de {{ $prospecto->empresa }}"
                            wire:change="updateStatus({{ $prospecto->id }}, $event.target.value)"
                            onchange="window.hapticPulse('success')"
                            class="mi-input min-h-10 px-2.5 py-1 text-xs font-medium shrink-0">
                        <option value="pendiente" {{ in_array($prospecto->estado_contacto, ['pendiente', 'Nuevo', null], true) ? 'selected' : '' }}>Pendiente</option>
                        <option value="enviado" {{ $prospecto->estado_contacto === 'enviado' ? 'selected' : '' }}>Contactado</option>
                        <option value="respondido" {{ $prospecto->estado_contacto === 'respondido' ? 'selected' : '' }}>Conversación</option>
                        <option value="descartado" {{ $prospecto->estado_contacto === 'descartado' ? 'selected' : '' }}>Descartado</option>
                    </select>
                </div>

                <div class="flex flex-wrap gap-1.5 text-[11px]">
                    @if($prospecto->vacantes_activas)
                        <span class="px-2 py-0.5 bg-[#E8F0EC] text-[#28543F] border border-[#C5D8CE] rounded-sm font-medium">
                            Contratando{{ $prospecto->puestos_buscados && $prospecto->puestos_buscados !== 'N/A' ? ': ' . \Illuminate\Support\Str::limit($prospecto->puestos_buscados, 30) : '' }}
                        </span>
                    @endif
                    @if($prospecto->giro_negocio)
                        <span class="px-2 py-0.5 bg-[#EFECE5] text-[#242622] rounded-sm">{{ $prospecto->giro_negocio }}</span>
                    @endif
                    @if($mostrarFuente)
                        <span class="px-2 py-0.5 bg-[#F5F3EE] border border-[#DDD9D0] text-[#5D6058] rounded-sm">{{ strtoupper($prospecto->fuente_descubrimiento) }}</span>
                    @endif
                </div>

                <div class="text-xs text-[#5D6058] space-y-0.5">
                    <p class="text-[#242622] font-medium">{{ $prospecto->director_nombre ?: 'Sin contacto asignado' }}</p>
                    <p class="font-mono text-[11px] tabular-nums">
                        {{ $prospecto->telefono_whatsapp ?: ($prospecto->telefono_fijo_oficina ?: 'Sin teléfono') }}
                        @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A') · {{ $prospecto->correo_corporativo }} @endif
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 pt-1">
                    <a href="{{ route('empresas.expediente', $prospecto->id) }}" class="mi-btn-primary min-h-11 inline-flex items-center px-3.5 py-2 text-xs font-medium">Expediente</a>
                    <button type="button" wire:click="edit({{ $prospecto->id }})" class="mi-btn-secondary min-h-11 inline-flex items-center px-3.5 py-2 text-xs cursor-pointer">Editar</button>
                    @if($prospecto->telefono_whatsapp && $prospecto->tiene_whatsapp !== 0)
                        <button type="button" wire:click="openWhatsappModal({{ $prospecto->id }})" class="mi-btn-secondary min-h-11 inline-flex items-center px-3.5 py-2 text-xs cursor-pointer">WhatsApp</button>
                    @endif
                    @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                        <button type="button" wire:click="sendColdEmail({{ $prospecto->id }})" class="mi-btn-secondary min-h-11 inline-flex items-center px-3.5 py-2 text-xs cursor-pointer">Correo</button>
                    @endif
                </div>
            </article>
        @empty
            <div class="p-8 text-center space-y-3">
                @if($hasActiveFilters)
                    <p class="text-sm font-semibold text-[#242622]">No se encontraron empresas con estos criterios</p>
                    <p class="text-xs text-[#5D6058] max-w-xs mx-auto">Ningún registro coincide con los filtros actuales. Limpia los criterios para ver todo el catálogo.</p>
                    <div class="pt-1">
                        <button type="button" wire:click="limpiarFiltros" class="mi-btn-primary min-h-11 px-4 py-2 text-xs font-medium cursor-pointer">
                            Limpiar filtros
                        </button>
                    </div>
                @else
                    <p class="text-sm font-semibold text-[#242622]">Tu catálogo aún no tiene empresas</p>
                    <p class="text-xs text-[#5D6058] max-w-xs mx-auto">Registra manualmente una empresa para abrir su expediente comercial o programa una extracción en Administración.</p>
                    <div class="pt-1">
                        <button type="button" wire:click="openCreateModal" class="mi-btn-primary min-h-11 px-4 py-2 text-xs font-medium cursor-pointer">
                            Registrar empresa
                        </button>
                    </div>
                @endif
            </div>
        @endforelse
    </div>

    <!-- ESCRITORIO: CATÁLOGO TABULAR DE ALTA DENSIDAD -->
    <div class="hidden md:block mi-panel overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#EFECE5]/75 border-b border-[#DDD9D0] text-[11px] uppercase tracking-wider text-[#5D6058]">
                        <th class="px-5 py-3.5 font-medium">Empresa y señales</th>
                        <th class="px-5 py-3.5 font-medium">Contacto</th>
                        <th class="px-5 py-3.5 font-medium whitespace-nowrap">
                            <button type="button" wire:click="sortBy('creado_at')" class="inline-flex items-center gap-1 uppercase tracking-wider font-medium hover:text-[#242622] cursor-pointer">
                                <span>Ingreso</span>
                                <span aria-hidden="true">{{ $sortField === 'creado_at' ? ($sortDirection === 'asc' ? '↑' : '↓') : '' }}</span>
                            </button>
                        </th>
                        <th class="px-5 py-3.5 font-medium">Acciones</th>
                        <th class="px-5 py-3.5 font-medium text-right">Estado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#DDD9D0] text-xs">
                    @forelse($prospectos as $prospecto)
                        @php
                            $prioLabel = $prospecto->priority === 'alfa' ? 'Alta' : ($prospecto->priority === 'bravo' ? 'Media' : 'Baja');
                            $prioClass = $prospecto->priority === 'alfa'
                                ? 'bg-[#F7EAE9] text-[#8C2D28] border-[#E2C2C0]'
                                : ($prospecto->priority === 'bravo'
                                    ? 'bg-[#F6EFE2] text-[#7A4F12] border-[#DECBA8]'
                                    : 'bg-[#F5F3EE] text-[#5D6058] border-[#DDD9D0]');
                            $fuenteNorm = strtolower((string) $prospecto->fuente_descubrimiento);
                            $mostrarFuente = $prospecto->fuente_descubrimiento && !($prospecto->vacantes_activas && in_array($fuenteNorm, ['vacantes', 'empleo'], true));
                        @endphp
                        <tr class="hover:bg-[#F5F3EE]/70 transition-colors">
                            <!-- Empresa -->
                            <td class="px-5 py-4 align-top max-w-sm">
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <a href="{{ route('empresas.expediente', $prospecto->id) }}" class="text-sm font-semibold text-[#242622] hover:text-[#344B40] hover:underline underline-offset-2">
                                            {{ $prospecto->empresa }}
                                        </a>
                                        <span class="px-1.5 py-0.5 text-[10px] font-medium border rounded-sm {{ $prioClass }}">
                                            {{ $prioLabel }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-[#5D6058] truncate" title="{{ $prospecto->ubicacion_local }}">
                                        {{ $prospecto->ubicacion_local ?: 'Sin ubicación' }}
                                    </p>
                                    <div class="flex flex-wrap gap-1.5 pt-1 text-[11px]">
                                        @if($prospecto->vacantes_activas)
                                            <span class="px-1.5 py-0.5 bg-[#E8F0EC] text-[#28543F] border border-[#C5D8CE] rounded-sm font-medium" title="{{ $prospecto->puestos_buscados }}">
                                                Contratando{{ $prospecto->puestos_buscados && $prospecto->puestos_buscados !== 'N/A' ? ': ' . \Illuminate\Support\Str::limit($prospecto->puestos_buscados, 32) : '' }}
                                            </span>
                                        @endif
                                        @if($prospecto->giro_negocio)
                                            <span class="px-1.5 py-0.5 bg-[#EFECE5] text-[#242622] rounded-sm">{{ $prospecto->giro_negocio }}</span>
                                        @endif
                                        @if($mostrarFuente)
                                            <span class="px-1.5 py-0.5 bg-[#FDFCF9] border border-[#DDD9D0] text-[#5D6058] rounded-sm">{{ strtoupper($prospecto->fuente_descubrimiento) }}</span>
                                        @endif
                                        @if(count($this->userOrgs) > 1 && $prospecto->organizacion)
                                            <span class="px-1.5 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm">{{ $prospecto->organizacion->nombre }}</span>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <!-- Contacto -->
                            <td class="px-5 py-4 align-top">
                                <p class="font-medium text-[#242622]">{{ $prospecto->director_nombre ?: 'Sin asignar' }}</p>
                                @if($prospecto->telefono_whatsapp)
                                    <p class="font-mono text-[11px] text-[#5D6058] mt-0.5 tabular-nums">{{ $prospecto->telefono_whatsapp }}</p>
                                @elseif($prospecto->telefono_fijo_oficina)
                                    <p class="font-mono text-[11px] text-[#5D6058] mt-0.5 tabular-nums">Fijo: {{ $prospecto->telefono_fijo_oficina }}</p>
                                @else
                                    <p class="text-[11px] text-[#5D6058] mt-0.5">Sin teléfono</p>
                                @endif
                                @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                    <p class="font-mono text-[11px] text-[#344B40] truncate max-w-[210px]" title="{{ $prospecto->correo_corporativo }}">{{ $prospecto->correo_corporativo }}</p>
                                @endif
                            </td>

                            <!-- Fecha -->
                            <td class="px-5 py-4 align-top text-[11px] text-[#5D6058] whitespace-nowrap tabular-nums">
                                {{ $prospecto->creado_at ? \Carbon\Carbon::parse($prospecto->creado_at)->locale('es')->translatedFormat('d M Y') : 'N/A' }}
                            </td>

                            <!-- Acciones -->
                            <td class="px-5 py-4 align-top whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('empresas.expediente', $prospecto->id) }}"
                                       class="mi-btn-primary inline-flex items-center min-h-9 px-3 py-1.5 text-xs font-medium">
                                        Expediente
                                    </a>
                                    <button type="button"
                                            wire:click="edit({{ $prospecto->id }})"
                                            aria-label="Editar {{ $prospecto->empresa }}"
                                            class="mi-btn-secondary inline-flex items-center justify-center min-h-9 min-w-9 p-2 cursor-pointer" title="Editar empresa">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z"/></svg>
                                    </button>
                                    @if($prospecto->clean_phone || $prospecto->telefono_fijo_oficina)
                                        <a href="tel:{{ $prospecto->clean_phone ?: $prospecto->telefono_fijo_oficina }}"
                                           aria-label="Llamar a {{ $prospecto->empresa }}"
                                           class="mi-btn-secondary inline-flex items-center justify-center min-h-9 min-w-9 p-2" title="Llamar por teléfono">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z"/></svg>
                                        </a>
                                    @endif
                                    @if($prospecto->telefono_whatsapp)
                                        @if($prospecto->tiene_whatsapp === 0)
                                            <span class="inline-flex items-center justify-center min-h-9 min-w-9 p-2 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded cursor-not-allowed" title="Confirmado: Sin WhatsApp" aria-label="Sin WhatsApp disponible para {{ $prospecto->empresa }}" role="img">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            </span>
                                        @else
                                            <button type="button"
                                                    wire:click="openWhatsappModal({{ $prospecto->id }})"
                                                    aria-label="Enviar WhatsApp a {{ $prospecto->empresa }}"
                                                    class="mi-btn-secondary inline-flex items-center justify-center min-h-9 min-w-9 p-2 text-[#28543F] cursor-pointer" title="Enviar mensaje por WhatsApp">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H8.25m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0H12m4.125 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 01-2.555-.337A5.972 5.972 0 015.41 20.97a5.969 5.969 0 01-.474-.065 4.48 4.48 0 00.978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25z"/></svg>
                                            </button>
                                        @endif
                                    @endif
                                    @if($prospecto->correo_corporativo && $prospecto->correo_corporativo !== 'N/A')
                                        <button type="button"
                                                wire:click="sendColdEmail({{ $prospecto->id }})"
                                                aria-label="Enviar correo a {{ $prospecto->empresa }}"
                                                class="mi-btn-secondary inline-flex items-center justify-center min-h-9 min-w-9 p-2 cursor-pointer" title="Enviar correo corporativo">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>

                            <!-- Estado -->
                            <td class="px-5 py-4 align-top text-right">
                                <select aria-label="Estado comercial de {{ $prospecto->empresa }}"
                                        wire:change="updateStatus({{ $prospecto->id }}, $event.target.value)"
                                        class="mi-input min-h-9 px-2.5 py-1.5 text-xs font-medium">
                                    <option value="pendiente" {{ in_array($prospecto->estado_contacto, ['pendiente', 'Nuevo', null], true) ? 'selected' : '' }}>Pendiente</option>
                                    <option value="enviado" {{ $prospecto->estado_contacto === 'enviado' ? 'selected' : '' }}>Contactado</option>
                                    <option value="respondido" {{ $prospecto->estado_contacto === 'respondido' ? 'selected' : '' }}>Conversación</option>
                                    <option value="descartado" {{ $prospecto->estado_contacto === 'descartado' ? 'selected' : '' }}>Descartado</option>
                                </select>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center space-y-3">
                                @if($hasActiveFilters)
                                    <p class="text-sm font-semibold text-[#242622]">No se encontraron empresas con estos criterios</p>
                                    <p class="text-xs text-[#5D6058]">Limpia los filtros para volver al catálogo completo o registra una nueva empresa.</p>
                                    <div class="pt-1 flex justify-center gap-2.5">
                                        <button type="button" wire:click="limpiarFiltros" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">
                                            Limpiar filtros
                                        </button>
                                        <button type="button" wire:click="openCreateModal" class="mi-btn-secondary px-4 py-2 text-xs font-medium cursor-pointer">
                                            Registrar empresa
                                        </button>
                                    </div>
                                @else
                                    <p class="text-sm font-semibold text-[#242622]">Tu catálogo aún no tiene empresas</p>
                                    <p class="text-xs text-[#5D6058]">Registra manualmente una empresa para abrir su expediente comercial o configura el extractor en Administración.</p>
                                    <div class="pt-1">
                                        <button type="button" wire:click="openCreateModal" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">
                                            Registrar empresa
                                        </button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- PAGINACIÓN -->
    <div class="pt-2">
        {{ $prospectos->links() }}
    </div>

    <!-- MODAL: CREAR / EDITAR EMPRESA -->
    @if($showCreateModal)
        @teleport('body')
            <div class="fixed inset-0 z-50 bg-[#242622]/45 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="modal-empresa-title">
                <div class="bg-[#FDFCF9] border border-[#DDD9D0] rounded w-full max-w-lg max-h-[88vh] overflow-y-auto p-6 space-y-5 text-[#242622]">
                    <div class="flex justify-between items-center border-b border-[#DDD9D0] pb-3">
                        <h2 id="modal-empresa-title" class="font-editorial text-2xl text-[#242622]">
                            {{ $prospectoId ? 'Editar empresa' : 'Registrar empresa' }}
                        </h2>
                        <button type="button" wire:click="closeCreateModal" aria-label="Cerrar" class="text-[#5D6058] hover:text-[#242622] text-sm font-medium cursor-pointer">Cerrar</button>
                    </div>

                    <form wire:submit.prevent="save" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium mb-1">Empresa *</label>
                                <input type="text" wire:model="empresa" class="mi-input w-full px-3 py-2 text-xs">
                                @error('empresa') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1">Ubicación</label>
                                <input type="text" wire:model="ubicacion_local" placeholder="Ej: Querétaro, Qro." class="mi-input w-full px-3 py-2 text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium mb-1">Contacto principal</label>
                            <input type="text" wire:model="director_nombre" class="mi-input w-full px-3 py-2 text-xs">
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-medium mb-1">WhatsApp</label>
                                <input type="text" wire:model="telefono_whatsapp" class="mi-input w-full px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1">Teléfono fijo</label>
                                <input type="text" wire:model="telefono_fijo_oficina" class="mi-input w-full px-3 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1">Correo</label>
                                <input type="email" wire:model="correo_corporativo" class="mi-input w-full px-3 py-2 text-xs">
                                @error('correo_corporativo') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium mb-1">Estado comercial</label>
                                <select wire:model="estado_contacto" class="mi-input w-full px-3 py-2 text-xs">
                                    <option value="pendiente">Pendiente</option>
                                    <option value="enviado">Contactado</option>
                                    <option value="respondido">En conversación</option>
                                    <option value="descartado">Descartado</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium mb-1">Prioridad</label>
                                <select wire:model="priority" class="mi-input w-full px-3 py-2 text-xs">
                                    <option value="alfa">Alta</option>
                                    <option value="bravo">Media</option>
                                    <option value="charlie">Baja</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-3 border-t border-[#DDD9D0]">
                            <button type="button" wire:click="closeCreateModal" class="mi-btn-secondary px-4 py-2 text-xs font-medium cursor-pointer">Cancelar</button>
                            <button type="submit" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        @endteleport
    @endif

    <!-- MODAL: WHATSAPP Y PLANTILLAS -->
    @if($showWhatsappModal && $selectedProspectForWhatsapp)
        @teleport('body')
            <div class="fixed inset-0 z-50 bg-[#242622]/45 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="modal-wa-title">
                <div class="bg-[#FDFCF9] border border-[#DDD9D0] rounded w-full max-w-lg max-h-[88vh] overflow-y-auto p-6 space-y-5 text-[#242622]">
                    <div class="flex justify-between items-center border-b border-[#DDD9D0] pb-3">
                        <div>
                            <h2 id="modal-wa-title" class="font-editorial text-2xl text-[#242622]">Mensaje WhatsApp</h2>
                            <p class="text-xs text-[#5D6058]">{{ $selectedProspectForWhatsapp->empresa }}</p>
                        </div>
                        <button type="button" wire:click="closeWhatsappModal" class="text-[#5D6058] hover:text-[#242622] text-xs font-medium cursor-pointer">Cerrar</button>
                    </div>

                    @if($showTemplateManager)
                        <div class="space-y-4 bg-[#F5F3EE] border border-[#DDD9D0] rounded p-4">
                            <div class="flex justify-between items-center">
                                <p class="text-xs font-semibold">Plantillas de tu organización</p>
                                <button type="button" wire:click="$set('showTemplateManager', false)" class="text-xs text-[#344B40] underline cursor-pointer">Volver</button>
                            </div>
                            <input type="text" wire:model="tempTemplateTitulo" placeholder="Título de plantilla" class="mi-input w-full px-3 py-2 text-xs">
                            <textarea wire:model="tempTemplateMensaje" rows="3" placeholder="Texto con {empresa} y {ubicacion}…" class="mi-input w-full px-3 py-2 text-xs"></textarea>
                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="cancelTemplateEdit" class="mi-btn-secondary px-3 py-1.5 text-xs cursor-pointer">Cancelar</button>
                                <button type="button" wire:click="saveTemplate" class="mi-btn-primary px-3 py-1.5 text-xs cursor-pointer">Guardar plantilla</button>
                            </div>
                            <div class="divide-y divide-[#DDD9D0] border-t border-[#DDD9D0] pt-2">
                                @foreach($this->getTemplates() as $tpl)
                                    <div class="py-2 flex justify-between items-center gap-2 text-xs">
                                        <span class="truncate">{{ $tpl->titulo }}</span>
                                        <div class="flex gap-2 shrink-0">
                                            <button type="button" wire:click="editTemplate({{ $tpl->id }})" class="text-[#344B40] hover:underline cursor-pointer">Editar</button>
                                            <button type="button" wire:click="deleteTemplate({{ $tpl->id }})" class="text-[#8C2D28] hover:underline cursor-pointer">Eliminar</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @elseif($whatsappTriggered)
                        <div class="p-4 bg-[#F5F3EE] border border-[#DDD9D0] rounded space-y-4 text-center">
                            <p class="text-sm font-semibold text-[#242622]">Confirmación de canal</p>
                            <p class="text-xs text-[#5D6058]">¿El número <span class="font-mono">{{ $selectedProspectForWhatsapp->telefono_whatsapp }}</span> tiene WhatsApp activo?</p>
                            <div class="flex justify-center gap-3">
                                <button type="button" wire:click="confirmWhatsappStatus(false)" class="px-4 py-2 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded text-xs font-medium cursor-pointer">Sin WhatsApp</button>
                                <button type="button" wire:click="confirmWhatsappStatus(true)" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">Sí, enviado</button>
                            </div>
                        </div>
                    @else
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <label class="text-xs font-medium">Plantilla</label>
                                <button type="button" wire:click="$set('showTemplateManager', true)" class="text-xs text-[#344B40] underline underline-offset-2 cursor-pointer">Gestionar plantillas</button>
                            </div>
                            <select wire:model.live="selectedTemplate" class="mi-input w-full px-3 py-2 text-xs">
                                <option value="">Escribir mensaje libre…</option>
                                @foreach($this->getTemplates() as $tpl)
                                    <option value="{{ $tpl->id }}">{{ $tpl->titulo }}</option>
                                @endforeach
                            </select>

                            <textarea wire:model="whatsappMessage" rows="5" placeholder="Redacta el mensaje…" class="mi-input w-full px-3 py-2 text-xs"></textarea>

                            <div class="flex justify-end gap-2 pt-2 border-t border-[#DDD9D0]">
                                <button type="button" wire:click="closeWhatsappModal" class="mi-btn-secondary px-4 py-2 text-xs font-medium cursor-pointer">Cancelar</button>
                                <a href="https://wa.me/{{ $selectedProspectForWhatsapp->clean_phone }}?text={{ urlencode($whatsappMessage) }}"
                                   target="_blank"
                                   rel="noopener"
                                   wire:click="triggerWhatsapp"
                                   class="mi-btn-primary px-4 py-2 text-xs font-medium">
                                    Abrir WhatsApp
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endteleport
    @endif

    <!-- MODAL: CONFIRMACIÓN DE ELIMINACIÓN MASIVA -->
    @if($showDeleteConfirmModal)
        @teleport('body')
            <div class="fixed inset-0 z-50 bg-[#242622]/45 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                <div class="bg-[#FDFCF9] border border-[#DDD9D0] rounded w-full max-w-md p-6 space-y-4 text-[#242622]">
                    <h2 class="font-editorial text-2xl text-[#8C2D28]">Confirmar retiro masivo</h2>
                    <p class="text-xs text-[#5D6058] leading-relaxed">
                        Se retirarán <strong class="font-mono text-[#242622]">{{ $deleteCount }}</strong> relaciones comerciales únicamente de tu organización. Los registros maestros de empresa y otras organizaciones permanecerán intactos.
                    </p>
                    <div class="flex justify-end gap-2 pt-3 border-t border-[#DDD9D0]">
                        <button type="button" wire:click="cerrarConfirmarMasiva" class="mi-btn-secondary px-4 py-2 text-xs font-medium cursor-pointer">Cancelar</button>
                        <button type="button" wire:click="ejecutarEliminacionMasiva" class="px-4 py-2 bg-[#8C2D28] text-[#FDFCF9] rounded text-xs font-medium cursor-pointer">Confirmar retiro</button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif
</div>
