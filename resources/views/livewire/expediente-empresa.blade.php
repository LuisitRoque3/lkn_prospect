<div class="space-y-8 text-[#242622]">
    @if (session()->has('message'))
        <div role="status" class="px-4 py-3 bg-[#E8F0EC] border border-[#C5D8CE] rounded text-xs text-[#28543F] flex justify-between items-center">
            <span class="font-medium">{{ session('message') }}</span>
            <button type="button" class="text-[#28543F] hover:underline text-xs font-medium cursor-pointer" onclick="this.parentElement.remove()">Cerrar</button>
        </div>
    @endif

    <!-- CABECERA CURATORIAL: IDENTIDAD EMPRESARIAL + PRÓXIMA ACCIÓN + ACCIONES DE CONTACTO -->
    <header class="border-b border-[#DDD9D0] pb-6 space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
            <div class="space-y-3 max-w-3xl">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    @php
                        $idState = $empresa->estado_identidad ?? 'parcial';
                        $idLabel = $idState === 'verificada' ? 'Identidad verificada' : ($idState === 'no_verificada' ? 'Identidad sin verificar' : 'Identidad parcial');
                    @endphp
                    <span class="px-2 py-0.5 rounded-sm border font-medium
                        {{ $idState === 'verificada' ? 'bg-[#E8F0EC] text-[#28543F] border-[#C5D8CE]' : '' }}
                        {{ $idState === 'parcial' ? 'bg-[#F6EFE2] text-[#7A4F12] border-[#DECBA8]' : '' }}
                        {{ $idState === 'no_verificada' ? 'bg-[#F7EAE9] text-[#8C2D28] border-[#E2C2C0]' : '' }}">
                        {{ $idLabel }}
                    </span>
                    <span class="font-mono text-[11px] text-[#5D6058] tabular-nums">ID #{{ $empresa->id }}</span>
                    <span class="text-[#DDD9D0]" aria-hidden="true">·</span>
                    <span class="text-[#5D6058] tabular-nums">{{ $senales->where('vigencia_estado', 'activa')->count() }} señales activas</span>
                    <span class="text-[#DDD9D0]" aria-hidden="true">·</span>
                    <span class="text-[#5D6058] tabular-nums">{{ $oportunidades->count() }} oportunidades</span>
                </div>

                <h1 class="font-editorial text-3xl sm:text-5xl text-[#242622]">{{ $empresa->empresa }}</h1>

                <dl class="flex flex-wrap gap-x-6 gap-y-2 text-xs text-[#5D6058] pt-1">
                    <div class="flex items-center gap-1.5">
                        <dt class="sr-only">Ubicación</dt>
                        <dd>{{ $empresa->ubicacion_local ?: 'Sin ubicación registrada' }}</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt class="sr-only">Giro</dt>
                        <dd class="capitalize">{{ $empresa->giro_negocio ?: 'Giro sin clasificar' }}</dd>
                    </div>
                    @if($empresa->url_origen && $empresa->url_origen !== 'N/A')
                        <div>
                            <dt class="sr-only">Dominio</dt>
                            <dd class="font-mono text-[#344B40]">{{ $empresa->url_origen }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="inline text-[#5D6058]">Origen:</dt>
                        <dd class="inline font-medium text-[#242622]">{{ ucfirst($empresa->fuente_descubrimiento ?: 'Sin fuente') }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Estado comercial de la cuenta -->
            <div class="bg-[#FDFCF9] border border-[#DDD9D0] rounded px-4 py-3 min-w-[210px] lg:shrink-0">
                <label for="estado-cuenta" class="block text-[11px] font-medium text-[#5D6058] mb-1.5">Estado de cuenta</label>
                <select id="estado-cuenta"
                        wire:change="actualizarEstadoCuenta($event.target.value)"
                        class="mi-input w-full min-h-10 px-2.5 py-1.5 text-xs font-medium">
                    <option value="pendiente" {{ in_array($cuenta->estado_contacto, ['pendiente', 'Nuevo'], true) ? 'selected' : '' }}>Pendiente</option>
                    <option value="enviado" {{ $cuenta->estado_contacto === 'enviado' ? 'selected' : '' }}>Contactado</option>
                    <option value="respondido" {{ $cuenta->estado_contacto === 'respondido' ? 'selected' : '' }}>En conversación</option>
                    <option value="descartado" {{ $cuenta->estado_contacto === 'descartado' ? 'selected' : '' }}>Descartado</option>
                </select>
            </div>
        </div>

        <!-- FRANJA PRIORITARIA: PRÓXIMA ACCIÓN COMERCIAL + CONTACTO DIRECTO AL DECISOR -->
        @php
            $contactoNombreHeader = $decisorPrincipal?->nombre ?: ($empresa->director_nombre ?: 'Sin decisor asignado');
            $contactoPuestoHeader = $decisorPrincipal?->puesto;
            $contactoWaHeader = $decisorPrincipal?->telefono_whatsapp ?: $empresa->telefono_whatsapp;
            $contactoTelHeader = $decisorPrincipal?->telefono_fijo ?: $empresa->telefono_fijo_oficina;
            $contactoEmailHeader = $decisorPrincipal?->correo ?: ($empresa->correo_corporativo !== 'N/A' ? $empresa->correo_corporativo : null);
            $waCleanHeader = $contactoWaHeader ? preg_replace('/[^0-9]/', '', $contactoWaHeader) : null;
            $contactoBloqueado = (bool) $bloqueoNoContactar || (bool) ($decisorPrincipal?->no_contactar);
        @endphp

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Próxima acción comercial (jerarquía principal) -->
            <div class="lg:col-span-6 bg-[#E7ECE9]/70 border border-[#344B40]/40 rounded px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-[#344B40]">Próxima acción comercial</p>
                    @if($proximaAccion)
                        <p class="text-sm font-semibold text-[#242622]">{{ $proximaAccion->proxima_accion_texto ?: 'Seguimiento programado' }}</p>
                        @if($proximaAccion->proxima_accion_en)
                            <p class="font-mono text-xs text-[#344B40] tabular-nums">{{ $proximaAccion->proxima_accion_en->locale('es')->translatedFormat('d M Y · H:i') }}</p>
                        @endif
                    @else
                        <p class="text-sm font-medium text-[#242622]">Sin acción programada</p>
                        <p class="text-xs text-[#5D6058]">Define el siguiente paso dentro de una oportunidad comercial.</p>
                    @endif
                </div>
                @if(!$proximaAccion)
                    <button type="button" wire:click="$set('showOportunidadForm', true)" class="mi-btn-primary min-h-10 px-3.5 py-2 text-xs font-medium shrink-0 cursor-pointer">
                        Programar acción
                    </button>
                @endif
            </div>

            <!-- Decisor y acciones de contacto inmediato (visible sin scroll en móvil) -->
            <div class="lg:col-span-6 bg-[#FDFCF9] border {{ $contactoBloqueado ? 'border-[#E2C2C0]' : 'border-[#DDD9D0]' }} rounded px-5 py-4 space-y-2.5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-[#5D6058]">Decisor principal</p>
                        <p class="text-sm font-semibold text-[#242622] mt-0.5">
                            {{ $contactoNombreHeader }}
                            @if($contactoPuestoHeader)
                                <span class="text-xs font-normal text-[#5D6058]">· {{ $contactoPuestoHeader }}</span>
                            @endif
                        </p>
                    </div>
                    @if($contactoBloqueado)
                        <span class="px-2 py-0.5 text-[11px] font-medium bg-[#F7EAE9] text-[#8C2D28] border border-[#E2C2C0] rounded-sm">
                            No contactar
                        </span>
                    @endif
                </div>

                @if($contactoBloqueado)
                    <p role="alert" class="text-xs text-[#8C2D28] bg-[#F7EAE9] border border-[#E2C2C0] rounded px-3 py-2">
                        Restricción de no contacto activa{{ $bloqueoNoContactar?->motivo ? ': ' . $bloqueoNoContactar->motivo : '.' }} Los canales de envío directo están bloqueados.
                    </p>
                @else
                    <div class="flex flex-wrap items-center gap-2">
                        @if($waCleanHeader || $contactoTelHeader)
                            <a href="tel:{{ $waCleanHeader ?: $contactoTelHeader }}" class="mi-btn-secondary min-h-10 inline-flex items-center px-3 py-1.5 text-xs font-medium">
                                Llamar
                            </a>
                        @endif
                        @if($waCleanHeader)
                            <a href="https://wa.me/{{ $waCleanHeader }}" target="_blank" rel="noopener" class="mi-btn-primary min-h-10 inline-flex items-center px-3 py-1.5 text-xs font-medium">
                                WhatsApp
                            </a>
                        @endif
                        @if($contactoEmailHeader)
                            <a href="mailto:{{ $contactoEmailHeader }}" class="mi-btn-secondary min-h-10 inline-flex items-center px-3 py-1.5 text-xs font-medium">
                                Correo
                            </a>
                        @endif
                        @if(!$waCleanHeader && !$contactoTelHeader && !$contactoEmailHeader)
                            <span class="text-xs text-[#5D6058]">Sin canales directos registrados.</span>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </header>

    <!-- COMPOSICIÓN CURATORIAL EN DOS COLUMNAS: HECHOS PÚBLICOS (IZQ) / INTELIGENCIA PRIVADA (DER) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">

        <!-- COLUMNA IZQUIERDA (7 cols): HECHOS PUBLICADOS Y EVIDENCIAS -->
        <div class="lg:col-span-7 space-y-8">

            <!-- SECCIÓN: SEÑALES Y VACANTES -->
            <section aria-labelledby="heading-senales" class="mi-panel">
                <div class="px-6 py-4 border-b border-[#DDD9D0] flex flex-wrap justify-between items-center gap-3">
                    <div>
                        <h2 id="heading-senales" class="font-editorial text-2xl text-[#242622]">Señales y vacantes</h2>
                        <p class="text-xs text-[#5D6058] mt-0.5">Hechos publicados por la empresa, separados de inferencias y estimaciones.</p>
                    </div>
                    <button type="button" wire:click="$toggle('showSenalForm')" class="mi-btn-primary px-3.5 py-2 text-xs font-medium cursor-pointer">
                        {{ $showSenalForm ? 'Cerrar formulario' : 'Registrar señal' }}
                    </button>
                </div>

                @if($showSenalForm)
                    <form wire:submit.prevent="registrarSenalManual" class="p-6 bg-[#EFECE5]/60 border-b border-[#DDD9D0] space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-[#242622] mb-1">Tipo de señal</label>
                                <select wire:model="senalTipo" class="mi-input w-full px-3 py-2 text-xs">
                                    <option value="vacante_puesto_puente">Vacante puesto puente</option>
                                    <option value="dolor_manual">Dolor manual</option>
                                    <option value="erp_detectado">ERP detectado</option>
                                    <option value="expansion">Expansión operativa</option>
                                    <option value="manual">Señal manual</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-[#242622] mb-1">Título de la señal *</label>
                                <input type="text" wire:model="senalTitulo" placeholder="Ej: Vacante Controlador de Inventarios" class="mi-input w-full px-3 py-2 text-xs">
                                @error('senalTitulo') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-[#242622] mb-1">Hecho publicado (resumen objetivo)</label>
                            <textarea wire:model="senalResumenHecho" rows="2" placeholder="Describe exclusivamente lo publicado por la empresa..." class="mi-input w-full px-3 py-2 text-xs"></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                            <div>
                                <label class="block text-xs font-medium text-[#242622] mb-1">URL original</label>
                                <input type="text" wire:model="senalUrlOrigen" placeholder="https://..." class="mi-input w-full px-3 py-2 text-xs font-mono">
                            </div>
                            <label class="inline-flex items-center gap-2 pt-4 text-xs text-[#242622] cursor-pointer">
                                <input type="checkbox" wire:model.live="incluirVacante" class="rounded-sm border-[#B8B3A7] text-[#344B40] focus:ring-[#344B40]">
                                <span>Adjuntar vacante estructurada</span>
                            </label>
                        </div>

                        @if($incluirVacante)
                            <div class="pt-3 border-t border-[#DDD9D0] space-y-3">
                                <p class="font-mono text-[10px] uppercase tracking-wider text-[#5D6058]">Ficha de vacante</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <input type="text" wire:model="vacanteTituloPuesto" placeholder="Título del puesto *" class="mi-input px-3 py-2 text-xs">
                                    <input type="text" wire:model="vacanteCiudad" placeholder="Ciudad" class="mi-input px-3 py-2 text-xs">
                                    <input type="text" wire:model="vacantePortal" placeholder="Portal (computrabajo)" class="mi-input px-3 py-2 text-xs font-mono">
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <input type="number" wire:model="vacanteSalarioMin" placeholder="Salario mín MXN" class="mi-input px-3 py-2 text-xs font-mono">
                                    <input type="number" wire:model="vacanteSalarioMax" placeholder="Salario máx MXN" class="mi-input px-3 py-2 text-xs font-mono">
                                    <select wire:model="vacantePeriodicidad" class="mi-input px-3 py-2 text-xs">
                                        <option value="mensual">Mensual</option>
                                        <option value="quincenal">Quincenal</option>
                                        <option value="semanal">Semanal</option>
                                        <option value="anual">Anual</option>
                                        <option value="desconocida">Periodicidad desconocida</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <input type="text" wire:model="vacanteErps" placeholder="ERPs mencionados (coma): SAP, Odoo" class="mi-input px-3 py-2 text-xs">
                                    <input type="text" wire:model="vacanteActividadesManuales" placeholder="Actividades manuales (coma): Excel, BUSCARV" class="mi-input px-3 py-2 text-xs">
                                </div>
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-medium text-[#242622] mb-1">Evidencia textual literal</label>
                            <textarea wire:model="senalEvidenciaTextual" rows="2" placeholder="Fragmento textual de la fuente..." class="mi-input w-full px-3 py-2 text-xs"></textarea>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">Guardar señal</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-[#DDD9D0]">
                    @forelse($senales as $senal)
                        <article class="p-6 space-y-4">
                            <div class="flex flex-wrap justify-between items-start gap-3">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2 py-0.5 text-[10px] font-medium bg-[#E8F0EC] text-[#28543F] border border-[#C5D8CE] rounded-sm">
                                            Hecho publicado
                                        </span>
                                        <span class="text-[11px] uppercase tracking-wider text-[#5D6058]">{{ str_replace('_', ' ', $senal->tipo) }}</span>
                                    </div>
                                    <h3 class="text-base font-semibold text-[#242622]">{{ $senal->titulo }}</h3>
                                </div>
                                @if(auth()->user()?->is_admin)
                                    <select aria-label="Estado de vigencia global de señal"
                                            wire:change="actualizarVigenciaSenal({{ $senal->id }}, $event.target.value)"
                                            class="mi-input min-h-9 px-2.5 py-1 text-xs">
                                        @foreach(\App\Models\SenalComercial::ESTADOS_VIGENCIA as $vEstado)
                                            <option value="{{ $vEstado }}" {{ $senal->vigencia_estado === $vEstado ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $vEstado)) }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="px-2 py-0.5 text-[11px] bg-[#F5F3EE] border border-[#DDD9D0] text-[#5D6058] rounded-sm">
                                        {{ ucfirst(str_replace('_', ' ', $senal->vigencia_estado)) }}
                                    </span>
                                @endif
                            </div>

                            @if($senal->resumen_hecho)
                                <p class="text-sm text-[#242622]/90 leading-relaxed max-w-[68ch]">{{ $senal->resumen_hecho }}</p>
                            @endif

                            @if($senal->vacante)
                                @php
                                    $per = $senal->vacante->salario_periodicidad ?? 'desconocida';
                                    $perLabels = [
                                        'mensual' => 'mensual',
                                        'quincenal' => 'quincenal',
                                        'semanal' => 'semanal',
                                        'anual' => 'anual',
                                        'diaria' => 'diario',
                                    ];
                                    $perTexto = $perLabels[$per] ?? null;
                                @endphp
                                <div class="pt-3 border-t border-[#DDD9D0]/70 space-y-2.5 text-xs">
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <span class="font-medium text-[#242622]">
                                            {{ $senal->vacante->titulo_puesto }}
                                            @if($senal->vacante->portal)
                                                <span class="text-[11px] text-[#5D6058]">· {{ $senal->vacante->portal }}</span>
                                            @endif
                                        </span>
                                        @if($senal->vacante->salario_min_mxn || $senal->vacante->salario_max_mxn)
                                            <span class="font-mono text-xs {{ $perTexto ? 'text-[#28543F]' : 'text-[#7A4F12]' }} font-medium tabular-nums">
                                                ${{ number_format($senal->vacante->salario_min_mxn ?? $senal->vacante->salario_max_mxn) }}@if($senal->vacante->salario_max_mxn && $senal->vacante->salario_max_mxn !== $senal->vacante->salario_min_mxn) – ${{ number_format($senal->vacante->salario_max_mxn) }}@endif MXN
                                                @if($perTexto)
                                                    ({{ $perTexto }})
                                                @else
                                                    (periodicidad no especificada)
                                                @endif
                                            </span>
                                        @endif
                                    </div>
                                    @if(($senal->vacante->salario_min_mxn || $senal->vacante->salario_max_mxn) && !$perTexto)
                                        <p class="text-[11px] text-[#7A4F12] bg-[#F6EFE2] border border-[#DECBA8] rounded px-2.5 py-1.5">
                                            La publicación no indica periodicidad salarial; no asumir monto mensual.
                                        </p>
                                    @endif

                                    @if(!empty($senal->vacante->erps_mencionados) || !empty($senal->vacante->actividades_manuales_detectadas))
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach(($senal->vacante->erps_mencionados ?? []) as $erp)
                                                <span class="text-[11px] px-2 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm font-medium">ERP: {{ $erp }}</span>
                                            @endforeach
                                            @foreach(($senal->vacante->actividades_manuales_detectadas ?? []) as $act)
                                                <span class="text-[11px] px-2 py-0.5 bg-[#EFECE5] text-[#242622] border border-[#DDD9D0] rounded-sm">{{ $act }}</span>
                                            @endforeach
                                        </div>
                                    @endif

                                    @if($senal->vacante->url_original)
                                        <a href="{{ $senal->vacante->url_original }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-[#344B40] underline underline-offset-4 hover:text-[#273A31]">
                                            <span>Consultar publicación original</span>
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 19.5l15-15m0 0H8.25m11.25 0v11.25"/></svg>
                                        </a>
                                    @endif
                                </div>
                            @endif

                            @if($senal->estimaciones_economicas)
                                <div class="px-3.5 py-2.5 bg-[#F6EFE2] border border-[#DECBA8] rounded text-xs text-[#7A4F12] space-y-0.5">
                                    <p class="font-semibold">Estimación orientativa (no es hecho comprobado)</p>
                                    <p class="font-mono tabular-nums">Costo patronal anual estimado: ${{ number_format($senal->estimaciones_economicas['costo_patronal_anual_estimado_mxn'] ?? 0) }} MXN.</p>
                                </div>
                            @endif

                            <p class="text-[11px] text-[#5D6058] tabular-nums">
                                Primera detección: {{ optional($senal->detectada_en)->locale('es')->translatedFormat('d M Y') ?? 'N/A' }} · Última confirmación: {{ optional($senal->ultima_confirmacion_en)->locale('es')->translatedFormat('d M Y, H:i') ?? 'N/A' }}
                            </p>
                        </article>
                    @empty
                        <div class="p-8 text-center space-y-2">
                            <p class="text-sm font-medium text-[#242622]">Sin señales estructuradas</p>
                            <p class="text-xs text-[#5D6058]">Registra manualmente una vacante o señal para documentar evidencia de esta empresa.</p>
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- SECCIÓN: EVIDENCIAS ORIGINALES (APPEND-ONLY) -->
            <section aria-labelledby="heading-evidencias" class="mi-panel">
                <div class="px-6 py-4 border-b border-[#DDD9D0]">
                    <h2 id="heading-evidencias" class="font-editorial text-2xl text-[#242622]">Evidencias originales</h2>
                    <p class="text-xs text-[#5D6058] mt-0.5">Registro cronológico inmutable de fuentes y extractos capturados.</p>
                </div>
                <div class="divide-y divide-[#DDD9D0] max-h-96 overflow-y-auto">
                    @forelse($evidencias as $ev)
                        <div class="px-6 py-4 space-y-1.5">
                            <div class="flex justify-between items-center text-[11px] text-[#5D6058]">
                                <span class="uppercase tracking-wider">{{ $ev->fuente }} · {{ str_replace('_', ' ', $ev->categoria_dato) }}</span>
                                <span class="font-mono text-[10px] tabular-nums">{{ optional($ev->capturada_en)->locale('es')->translatedFormat('d M Y · H:i') }}</span>
                            </div>
                            @if($ev->evidencia_textual)
                                <p class="text-xs text-[#242622]/90 leading-relaxed max-w-[68ch]">{{ \Illuminate\Support\Str::limit($ev->evidencia_textual, 320) }}</p>
                            @endif
                            @if($ev->url_origen)
                                <a href="{{ $ev->url_origen }}" target="_blank" rel="noopener" class="font-mono text-[11px] text-[#344B40] underline underline-offset-2 break-all">{{ \Illuminate\Support\Str::limit($ev->url_origen, 90) }}</a>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-[#5D6058]">Sin evidencias registradas todavía.</div>
                    @endforelse
                </div>
            </section>
        </div>

        <!-- COLUMNA DERECHA (5 cols): INTELIGENCIA PRIVADA DE LA ORGANIZACIÓN -->
        <div class="lg:col-span-5 space-y-8">

            <!-- SECCIÓN: CONTACTOS EMPRESARIALES -->
            <section aria-labelledby="heading-contactos" class="mi-panel">
                <div class="px-6 py-4 border-b border-[#DDD9D0] flex justify-between items-center gap-3">
                    <h2 id="heading-contactos" class="font-editorial text-2xl text-[#242622]">Contactos</h2>
                    <button type="button" wire:click="$toggle('showContactoForm')" class="mi-btn-secondary px-3 py-1.5 text-xs font-medium cursor-pointer">
                        {{ $showContactoForm ? 'Cerrar' : 'Añadir contacto' }}
                    </button>
                </div>

                @if($showContactoForm)
                    <form wire:submit.prevent="registrarContacto" class="p-5 bg-[#EFECE5]/60 border-b border-[#DDD9D0] space-y-3">
                        <div>
                            <input type="text" wire:model="contactoNombre" placeholder="Nombre completo *" class="mi-input w-full px-3 py-2 text-xs">
                            @error('contactoNombre') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" wire:model="contactoPuesto" placeholder="Puesto" class="mi-input px-3 py-2 text-xs">
                            <select wire:model="contactoNivelDecision" class="mi-input px-3 py-2 text-xs">
                                <option value="decisor_operativo">Decisor operativo</option>
                                <option value="direccion">Dirección</option>
                                <option value="compras">Compras</option>
                                <option value="rrhh">RRHH</option>
                                <option value="desconocido">Sin clasificar</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" wire:model="contactoTelefonoWa" placeholder="Teléfono / WhatsApp" class="mi-input px-3 py-2 text-xs font-mono">
                            <input type="email" wire:model="contactoCorreo" placeholder="Correo corporativo" class="mi-input px-3 py-2 text-xs">
                        </div>
                        <div class="flex justify-between items-center pt-1">
                            <label class="inline-flex items-center gap-2 text-xs text-[#242622] cursor-pointer">
                                <input type="checkbox" wire:model="contactoEsPrincipal" class="rounded-sm border-[#B8B3A7] text-[#344B40]">
                                <span>Contacto principal</span>
                            </label>
                            <button type="submit" class="mi-btn-primary px-3.5 py-1.5 text-xs font-medium cursor-pointer">Guardar</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-[#DDD9D0]">
                    @forelse($contactos as $c)
                        <div class="px-6 py-4 space-y-1">
                            <div class="flex justify-between items-baseline gap-2">
                                <p class="text-sm font-semibold text-[#242622]">
                                    {{ $c->nombre }}
                                    @if($c->es_principal)
                                        <span class="font-mono text-[10px] uppercase text-[#344B40] ml-1">Principal</span>
                                    @endif
                                </p>
                                <span class="font-mono text-[10px] uppercase text-[#5D6058]">{{ str_replace('_', ' ', $c->nivel_decision) }}</span>
                            </div>
                            @if($c->puesto)<p class="text-xs text-[#5D6058]">{{ $c->puesto }}</p>@endif
                            <div class="flex flex-wrap gap-x-4 gap-y-1 pt-1 font-mono text-[11px] text-[#242622] tabular-nums">
                                @if($c->telefono_whatsapp)<span>{{ $c->telefono_whatsapp }}</span>@endif
                                @if($c->correo)<span>{{ $c->correo }}</span>@endif
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-5 text-xs text-[#5D6058] space-y-1">
                            <p class="font-medium text-[#242622]">{{ $empresa->director_nombre ?: 'Sin contacto identificado' }}</p>
                            @if($empresa->telefono_whatsapp || $empresa->correo_corporativo)
                                <p class="font-mono text-[11px] tabular-nums">
                                    {{ $empresa->telefono_whatsapp ?: 'Sin teléfono' }}
                                    @if($empresa->correo_corporativo && $empresa->correo_corporativo !== 'N/A') · {{ $empresa->correo_corporativo }} @endif
                                </p>
                            @endif
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- SECCIÓN: HIPÓTESIS Y OPORTUNIDADES (PRIVADA DE LA ORGANIZACIÓN) -->
            <section aria-labelledby="heading-oportunidades" class="mi-panel">
                <div class="px-6 py-4 border-b border-[#DDD9D0] flex justify-between items-center gap-3">
                    <div>
                        <h2 id="heading-oportunidades" class="font-editorial text-2xl text-[#242622]">Hipótesis y oportunidades</h2>
                        <p class="text-xs text-[#5D6058] mt-0.5">Inteligencia privada de tu organización.</p>
                    </div>
                    <button type="button" wire:click="$toggle('showOportunidadForm')" class="mi-btn-primary px-3 py-1.5 text-xs font-medium cursor-pointer">
                        {{ $showOportunidadForm ? 'Cerrar' : 'Nueva oportunidad' }}
                    </button>
                </div>

                @if($showOportunidadForm)
                    <form wire:submit.prevent="registrarOportunidad" class="p-5 bg-[#EFECE5]/60 border-b border-[#DDD9D0] space-y-3">
                        <div>
                            <input type="text" wire:model="opTitulo" placeholder="Título de la oportunidad *" class="mi-input w-full px-3 py-2 text-xs">
                            @error('opTitulo') <p class="text-[#8C2D28] text-[11px] mt-1">{{ $message }}</p> @enderror
                        </div>

                        <textarea wire:model="opHipotesis" rows="2" placeholder="Hipótesis comercial del vendedor..." class="mi-input w-full px-3 py-2 text-xs"></textarea>
                        <textarea wire:model="opNecesidadesConfirmadas" rows="2" placeholder="Necesidades confirmadas mediante diagnóstico..." class="mi-input w-full px-3 py-2 text-xs"></textarea>

                        <div class="grid grid-cols-2 gap-2">
                            <select wire:model="opEtapa" class="mi-input px-3 py-2 text-xs">
                                @foreach($etapas as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <select wire:model="opEstadoAlternativo" class="mi-input px-3 py-2 text-xs">
                                <option value="">Activa en pipeline</option>
                                @foreach($estadosAlternativos as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if($senales->count() > 0)
                            <div class="p-3 bg-[#FDFCF9] border border-[#DDD9D0] rounded space-y-1.5">
                                <p class="font-mono text-[10px] uppercase tracking-wider text-[#5D6058]">Señales vinculadas</p>
                                @foreach($senales as $s)
                                    <label class="flex items-center gap-2 text-xs text-[#242622] cursor-pointer">
                                        <input type="checkbox" value="{{ $s->id }}" wire:model="opSenalesIds" class="rounded-sm border-[#B8B3A7] text-[#344B40]">
                                        <span>{{ $s->titulo }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" wire:model="opProximaAccionTexto" placeholder="Próxima acción" class="mi-input px-3 py-2 text-xs">
                            <input type="datetime-local" wire:model="opProximaAccionEn" class="mi-input px-3 py-2 text-xs font-mono">
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="mi-btn-primary px-4 py-2 text-xs font-medium cursor-pointer">Guardar oportunidad</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-[#DDD9D0]">
                    @forelse($oportunidades as $op)
                        <article class="p-6 space-y-3">
                            <div class="flex justify-between items-start gap-2">
                                <h3 class="text-sm font-semibold text-[#242622]">{{ $op->titulo }}</h3>
                                @if($op->estado_alternativo)
                                    <span class="font-mono text-[10px] uppercase px-2 py-0.5 bg-[#F7EAE9] border border-[#E2C2C0] text-[#8C2D28] rounded-sm">{{ $estadosAlternativos[$op->estado_alternativo] ?? $op->estado_alternativo }}</span>
                                @endif
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <select aria-label="Etapa de oportunidad"
                                        wire:change="actualizarOportunidadEtapa({{ $op->id }}, $event.target.value, '{{ $op->estado_alternativo ?? '' }}')"
                                        class="mi-input px-2.5 py-1.5 text-xs font-medium">
                                    @foreach($etapas as $key => $label)
                                        <option value="{{ $key }}" {{ $op->etapa === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <select aria-label="Estado alternativo de oportunidad"
                                        wire:change="actualizarOportunidadEtapa({{ $op->id }}, '{{ $op->etapa }}', $event.target.value)"
                                        class="mi-input px-2.5 py-1.5 text-xs text-[#5D6058]">
                                    <option value="">Activa</option>
                                    @foreach($estadosAlternativos as $key => $label)
                                        <option value="{{ $key }}" {{ $op->estado_alternativo === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if($op->hipotesis_comercial)
                                <div class="px-3 py-2 bg-[#F5F3EE] border border-[#DDD9D0] rounded text-xs text-[#242622] leading-relaxed">
                                    <span class="font-semibold text-[#5D6058] uppercase text-[10px] tracking-wider block mb-0.5">Hipótesis comercial</span>
                                    {{ $op->hipotesis_comercial }}
                                </div>
                            @endif
                            @if($op->necesidades_confirmadas)
                                <div class="px-3 py-2 bg-[#E8F0EC] border border-[#C5D8CE] rounded text-xs text-[#28543F] leading-relaxed">
                                    <span class="font-semibold uppercase text-[10px] tracking-wider block mb-0.5">Confirmado en diagnóstico</span>
                                    {{ $op->necesidades_confirmadas }}
                                </div>
                            @endif
                            @if($op->senales->count() > 0)
                                <div class="flex flex-wrap gap-1.5 pt-1">
                                    @foreach($op->senales as $s)
                                        <span class="text-[11px] px-2 py-0.5 bg-[#E7ECE9] text-[#344B40] rounded-sm">{{ $s->titulo }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if($op->proxima_accion_texto)
                                <p class="text-xs text-[#344B40] font-medium pt-1 tabular-nums">
                                    Siguiente paso: {{ $op->proxima_accion_texto }}@if($op->proxima_accion_en) · {{ $op->proxima_accion_en->locale('es')->translatedFormat('d M Y, H:i') }}@endif
                                </p>
                            @endif
                        </article>
                    @empty
                        <div class="p-6 text-center space-y-1">
                            <p class="text-xs font-medium text-[#242622]">Sin oportunidades abiertas</p>
                            <p class="text-[11px] text-[#5D6058]">Una señal puede registrarse y evaluarse antes de abrir una oportunidad.</p>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>
