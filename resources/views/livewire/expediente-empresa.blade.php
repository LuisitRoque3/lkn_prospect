<div class="space-y-6 font-sans text-[#f7f8f8]">
    @if (session()->has('message'))
        <div class="p-4 bg-emerald-950/40 border-l-4 border-emerald-500 text-emerald-300 text-xs rounded-r-xl flex justify-between items-center">
            <span class="font-bold">{{ session('message') }}</span>
            <button type="button" class="text-emerald-300 font-bold hover:underline" onclick="this.parentElement.remove()">✕</button>
        </div>
    @endif

    <!-- BLOQUE 1 + 6 + 7: IDENTIDAD EMPRESARIAL, ESTADO COMERCIAL Y PRÓXIMA ACCIÓN -->
    <section class="glow-card p-6 space-y-5">
        <div class="flex flex-col lg:flex-row justify-between gap-4">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[9px] font-black uppercase tracking-[0.2em] text-[#5e6ad2]">Expediente Empresarial</span>
                    @php
                        $idState = $empresa->estado_identidad ?? 'parcial';
                    @endphp
                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase border
                        {{ $idState === 'verificada' ? 'bg-emerald-950/50 text-emerald-400 border-emerald-800/60' : '' }}
                        {{ $idState === 'parcial' ? 'bg-amber-950/50 text-amber-300 border-amber-800/60' : '' }}
                        {{ $idState === 'no_verificada' ? 'bg-red-950/50 text-red-400 border-red-800/60' : '' }}">
                        Identidad: {{ str_replace('_', ' ', $idState) }}
                    </span>
                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase bg-white/5 border border-white/10 text-[#b4bcd0]">
                        {{ $senales->where('vigencia_estado', 'activa')->count() }} Señales activas
                    </span>
                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase bg-[#5e6ad2]/15 border border-[#5e6ad2]/30 text-[#a5b0ff]">
                        {{ $oportunidades->count() }} Oportunidades
                    </span>
                </div>

                <h1 class="text-2xl sm:text-3xl font-black uppercase tracking-tight text-white">{{ $empresa->empresa }}</h1>
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-[#b4bcd0]/80">
                    <span>📍 {{ $empresa->ubicacion_local ?: 'Sin ubicación' }}</span>
                    <span>💼 {{ $empresa->giro_negocio ?: 'Giro no clasificado' }}</span>
                    @if($empresa->url_origen && $empresa->url_origen !== 'N/A')
                        <span>🌐 {{ $empresa->url_origen }}</span>
                    @endif
                    <span>🧭 Fuente inicial: {{ $empresa->fuente_descubrimiento ?: 'N/A' }}</span>
                </div>
            </div>

            <!-- Estado comercial de la cuenta y próxima acción -->
            <div class="flex flex-col sm:flex-row lg:flex-col gap-3 min-w-[240px]">
                <div class="bg-[#080710] border border-white/5 rounded-xl p-3 space-y-1.5">
                    <label class="block text-[9px] font-black uppercase tracking-wider text-[#b4bcd0]/60">Estado Comercial de Cuenta</label>
                    <select wire:change="actualizarEstadoCuenta($event.target.value)"
                            class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-lg text-xs font-bold text-white focus:outline-none focus:border-[#5e6ad2]">
                        <option value="pendiente" {{ in_array($cuenta->estado_contacto, ['pendiente', 'Nuevo'], true) ? 'selected' : '' }}>🔵 Pendiente</option>
                        <option value="enviado" {{ $cuenta->estado_contacto === 'enviado' ? 'selected' : '' }}>🟡 Contactado</option>
                        <option value="respondido" {{ $cuenta->estado_contacto === 'respondido' ? 'selected' : '' }}>🟢 Conversación</option>
                        <option value="descartado" {{ $cuenta->estado_contacto === 'descartado' ? 'selected' : '' }}>🔴 Descartado</option>
                    </select>
                </div>

                <div class="bg-[#080710] border border-[#5e6ad2]/25 rounded-xl p-3 space-y-1">
                    <p class="text-[9px] font-black uppercase tracking-wider text-[#5e6ad2]">⏭️ Próxima Acción</p>
                    @if($proximaAccion)
                        <p class="text-xs font-bold text-white">{{ $proximaAccion->proxima_accion_texto ?: 'Seguimiento programado' }}</p>
                        @if($proximaAccion->proxima_accion_en)
                            <p class="text-[10px] text-[#b4bcd0]/70">📅 {{ $proximaAccion->proxima_accion_en->format('d M Y, H:i') }}</p>
                        @endif
                    @else
                        <p class="text-[11px] text-[#b4bcd0]/50">Sin próxima acción programada.</p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <!-- GRID PRINCIPAL: IZQUIERDA (HECHOS PÚBLICOS) / DERECHA (INTELIGENCIA PRIVADA DE LA ORG) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- COLUMNA IZQUIERDA (7 cols): SEÑALES, VACANTES Y EVIDENCIAS ORIGINALES -->
        <div class="lg:col-span-7 space-y-6">

            <!-- BLOQUE 2: SEÑALES Y VACANTES -->
            <section class="glow-card overflow-hidden">
                <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02] flex justify-between items-center gap-3">
                    <div>
                        <h2 class="text-xs font-black uppercase tracking-wider text-white">📡 Señales y Vacantes (Hechos Publicados)</h2>
                        <p class="text-[10px] text-[#b4bcd0]/60">Hechos detectados separados de inferencias y estimaciones económicas.</p>
                    </div>
                    <button wire:click="$toggle('showSenalForm')" class="px-3.5 py-2 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-[10px] font-black uppercase tracking-wider rounded-xl">
                        {{ $showSenalForm ? '✕ Cerrar' : '+ Registrar Señal' }}
                    </button>
                </div>

                @if($showSenalForm)
                    <form wire:submit.prevent="registrarSenalManual" class="p-6 bg-[#080710]/80 border-b border-white/5 space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1">Tipo de Señal</label>
                                <select wire:model="senalTipo" class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                                    <option value="vacante_puesto_puente">Vacante Puesto Puente</option>
                                    <option value="dolor_manual">Dolor Manual</option>
                                    <option value="erp_detectado">ERP Detectado</option>
                                    <option value="expansion">Expansión Operativa</option>
                                    <option value="manual">Señal Manual</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1">Título de la Señal *</label>
                                <input type="text" wire:model="senalTitulo" placeholder="Ej: Vacante Controlador de Inventarios" class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                                @error('senalTitulo') <span class="text-red-400 text-[10px]">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1">Hecho Publicado (Resumen objetivo)</label>
                            <textarea wire:model="senalResumenHecho" rows="2" placeholder="Describe únicamente lo publicado por la empresa..." class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white"></textarea>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1">URL Original (Evidencia)</label>
                                <input type="text" wire:model="senalUrlOrigen" placeholder="https://..." class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                            </div>
                            <label class="flex items-center gap-2 pt-5 text-xs font-bold text-[#b4bcd0] cursor-pointer">
                                <input type="checkbox" wire:model.live="incluirVacante" class="rounded bg-[#0c0b14] border-white/20 text-[#5e6ad2]">
                                <span>Adjuntar ficha de vacante estructurada</span>
                            </label>
                        </div>

                        @if($incluirVacante)
                            <div class="p-4 bg-[#0c0b14] border border-white/5 rounded-xl space-y-3">
                                <p class="text-[10px] font-black uppercase text-[#5e6ad2]">Detalle de Vacante</p>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <input type="text" wire:model="vacanteTituloPuesto" placeholder="Título del puesto *" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                    <input type="text" wire:model="vacanteCiudad" placeholder="Ciudad" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                    <input type="text" wire:model="vacantePortal" placeholder="Portal (computrabajo)" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <input type="number" wire:model="vacanteSalarioMin" placeholder="Salario mín MXN" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                    <input type="number" wire:model="vacanteSalarioMax" placeholder="Salario máx MXN" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                    <select wire:model="vacantePeriodicidad" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                        <option value="mensual">Mensual</option>
                                        <option value="quincenal">Quincenal</option>
                                        <option value="semanal">Semanal</option>
                                        <option value="anual">Anual</option>
                                        <option value="desconocida">Periodicidad desconocida</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <input type="text" wire:model="vacanteErps" placeholder="ERPs mencionados (coma): SAP, Odoo" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                    <input type="text" wire:model="vacanteActividadesManuales" placeholder="Actividades manuales (coma): Excel, BUSCARV" class="px-3 py-2 bg-[#080710] border border-white/10 rounded-lg text-xs text-white">
                                </div>
                            </div>
                        @endif

                        <div>
                            <label class="block text-[10px] font-black uppercase text-[#b4bcd0]/60 mb-1">Evidencia Textual Literal</label>
                            <textarea wire:model="senalEvidenciaTextual" rows="2" placeholder="Extracto textual de la publicación o evidencia..." class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white"></textarea>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 bg-[#5e6ad2] text-white rounded-xl text-[10px] font-black uppercase tracking-wider">Guardar Señal</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-white/5">
                    @forelse($senales as $senal)
                        <div class="p-5 space-y-3">
                            <div class="flex flex-wrap justify-between items-start gap-2">
                                <div>
                                    <span class="text-[9px] font-black uppercase tracking-wider text-[#5e6ad2]">{{ str_replace('_', ' ', $senal->tipo) }}</span>
                                    <h3 class="text-sm font-black text-white">{{ $senal->titulo }}</h3>
                                </div>
                                <select wire:change="actualizarVigenciaSenal({{ $senal->id }}, $event.target.value)"
                                        class="px-2.5 py-1 bg-[#080710] border border-white/10 rounded-lg text-[10px] font-black uppercase text-[#b4bcd0]">
                                    @foreach(\App\Models\SenalComercial::ESTADOS_VIGENCIA as $vEstado)
                                        <option value="{{ $vEstado }}" {{ $senal->vigencia_estado === $vEstado ? 'selected' : '' }}>{{ str_replace('_', ' ', $vEstado) }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if($senal->resumen_hecho)
                                <p class="text-xs text-[#b4bcd0]/85 leading-relaxed">{{ $senal->resumen_hecho }}</p>
                            @endif

                            @if($senal->vacante)
                                <div class="p-3 bg-[#080710] border border-white/5 rounded-xl text-[11px] space-y-1.5">
                                    <div class="flex flex-wrap gap-3 text-[#b4bcd0]">
                                        <span>🏷️ <strong>{{ $senal->vacante->titulo_puesto }}</strong> ({{ $senal->vacante->portal }})</span>
                                        @if($senal->vacante->salario_min_mxn || $senal->vacante->salario_max_mxn)
                                            <span class="text-emerald-400">💵 ${{ number_format($senal->vacante->salario_min_mxn ?? $senal->vacante->salario_max_mxn) }}@if($senal->vacante->salario_max_mxn && $senal->vacante->salario_max_mxn !== $senal->vacante->salario_min_mxn) - ${{ number_format($senal->vacante->salario_max_mxn) }}@endif MXN ({{ $senal->vacante->salario_periodicidad }})</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach(($senal->vacante->erps_mencionados ?? []) as $erp)
                                            <span class="px-2 py-0.5 bg-blue-950/50 border border-blue-800/50 text-blue-300 text-[9px] font-black uppercase rounded">ERP: {{ $erp }}</span>
                                        @endforeach
                                        @foreach(($senal->vacante->actividades_manuales_detectadas ?? []) as $act)
                                            <span class="px-2 py-0.5 bg-amber-950/50 border border-amber-800/50 text-amber-300 text-[9px] font-black uppercase rounded">Manual: {{ $act }}</span>
                                        @endforeach
                                    </div>
                                    @if($senal->vacante->url_original)
                                        <a href="{{ $senal->vacante->url_original }}" target="_blank" rel="noopener" class="inline-block text-[10px] text-[#5e6ad2] hover:underline">Ver publicación original ↗</a>
                                    @endif
                                </div>
                            @endif

                            @if($senal->estimaciones_economicas)
                                <div class="p-2.5 bg-amber-950/20 border border-amber-900/40 rounded-lg text-[10px] text-amber-200/80">
                                    <strong>Estimación orientativa (no es hecho comprobado):</strong>
                                    Costo patronal anual estimado ${{ number_format($senal->estimaciones_economicas['costo_patronal_anual_estimado_mxn'] ?? 0) }} MXN.
                                </div>
                            @endif

                            <p class="text-[9px] text-[#b4bcd0]/45 uppercase font-bold">
                                Detectada: {{ optional($senal->detectada_en)->format('d M Y') ?? 'N/A' }} · Última confirmación: {{ optional($senal->ultima_confirmacion_en)->format('d M Y H:i') ?? 'N/A' }}
                            </p>
                        </div>
                    @empty
                        <div class="p-8 text-center text-xs text-[#b4bcd0]/50 font-bold">
                            Aún no hay señales estructuradas registradas para esta empresa.
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- BLOQUE 3: EVIDENCIAS ORIGINALES (APPEND-ONLY) -->
            <section class="glow-card overflow-hidden">
                <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02]">
                    <h2 class="text-xs font-black uppercase tracking-wider text-white">🧾 Evidencias Originales (Historial Inmutable)</h2>
                </div>
                <div class="divide-y divide-white/5 max-h-80 overflow-y-auto">
                    @forelse($evidencias as $ev)
                        <div class="p-4 space-y-1.5">
                            <div class="flex justify-between items-center text-[9px] font-black uppercase">
                                <span class="text-[#5e6ad2]">{{ $ev->fuente }} · {{ str_replace('_', ' ', $ev->categoria_dato) }}</span>
                                <span class="text-[#b4bcd0]/50">{{ optional($ev->capturada_en)->format('d M Y H:i') }}</span>
                            </div>
                            @if($ev->evidencia_textual)
                                <p class="text-[11px] text-[#b4bcd0]/80 leading-relaxed">{{ \Illuminate\Support\Str::limit($ev->evidencia_textual, 280) }}</p>
                            @endif
                            @if($ev->url_origen)
                                <a href="{{ $ev->url_origen }}" target="_blank" rel="noopener" class="text-[10px] text-[#5e6ad2] hover:underline">{{ \Illuminate\Support\Str::limit($ev->url_origen, 80) }}</a>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-[#b4bcd0]/50">Sin evidencias registradas todavía.</div>
                    @endforelse
                </div>
            </section>
        </div>

        <!-- COLUMNA DERECHA (5 cols): CONTACTOS Y OPORTUNIDADES (INTELIGENCIA PRIVADA) -->
        <div class="lg:col-span-5 space-y-6">

            <!-- BLOQUE 4: CONTACTOS EMPRESARIALES -->
            <section class="glow-card overflow-hidden">
                <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02] flex justify-between items-center">
                    <h2 class="text-xs font-black uppercase tracking-wider text-white">👤 Contactos Empresariales</h2>
                    <button wire:click="$toggle('showContactoForm')" class="px-3 py-1.5 bg-white/5 border border-white/10 hover:bg-white/10 text-white text-[10px] font-black uppercase rounded-xl">
                        {{ $showContactoForm ? '✕' : '+ Contacto' }}
                    </button>
                </div>

                @if($showContactoForm)
                    <form wire:submit.prevent="registrarContacto" class="p-5 bg-[#080710]/80 border-b border-white/5 space-y-3">
                        <input type="text" wire:model="contactoNombre" placeholder="Nombre completo *" class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                        @error('contactoNombre') <span class="text-red-400 text-[10px]">{{ $message }}</span> @enderror
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" wire:model="contactoPuesto" placeholder="Puesto" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                            <select wire:model="contactoNivelDecision" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                                <option value="decisor_operativo">Decisor Operativo</option>
                                <option value="direccion">Dirección</option>
                                <option value="compras">Compras</option>
                                <option value="rrhh">RRHH</option>
                                <option value="desconocido">Desconocido</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" wire:model="contactoTelefonoWa" placeholder="WhatsApp" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                            <input type="email" wire:model="contactoCorreo" placeholder="Correo corporativo" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                        </div>
                        <div class="flex justify-between items-center">
                            <label class="flex items-center gap-2 text-[11px] text-[#b4bcd0]">
                                <input type="checkbox" wire:model="contactoEsPrincipal" class="rounded bg-[#0c0b14] border-white/20 text-[#5e6ad2]">
                                <span>Contacto principal</span>
                            </label>
                            <button type="submit" class="px-4 py-1.5 bg-[#5e6ad2] text-white text-[10px] font-black uppercase rounded-xl">Guardar</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-white/5">
                    @forelse($contactos as $c)
                        <div class="p-4 space-y-1">
                            <div class="flex justify-between items-center">
                                <p class="text-xs font-black text-white">{{ $c->nombre }} @if($c->es_principal)<span class="text-[#5e6ad2]">★</span>@endif</p>
                                <span class="text-[9px] font-black uppercase px-2 py-0.5 rounded bg-white/5 text-[#b4bcd0]">{{ str_replace('_', ' ', $c->nivel_decision) }}</span>
                            </div>
                            @if($c->puesto)<p class="text-[11px] text-[#b4bcd0]/70">{{ $c->puesto }}</p>@endif
                            <div class="flex flex-wrap gap-3 text-[10px] text-[#b4bcd0]/80">
                                @if($c->telefono_whatsapp)<span>📱 {{ $c->telefono_whatsapp }}</span>@endif
                                @if($c->correo)<span>✉️ {{ $c->correo }}</span>@endif
                            </div>
                        </div>
                    @empty
                        <div class="p-5 text-xs text-[#b4bcd0]/60">
                            Contacto base en ficha maestra: <strong class="text-white">{{ $empresa->director_nombre ?: 'N/A' }}</strong>
                            @if($empresa->telefono_whatsapp) · 📱 {{ $empresa->telefono_whatsapp }} @endif
                        </div>
                    @endforelse
                </div>
            </section>

            <!-- BLOQUE 5: HIPÓTESIS Y OPORTUNIDADES (PRIVADAS DE LA ORGANIZACIÓN) -->
            <section class="glow-card overflow-hidden">
                <div class="px-6 py-4 border-b border-white/5 bg-white/[0.02] flex justify-between items-center">
                    <div>
                        <h2 class="text-xs font-black uppercase tracking-wider text-white">🎯 Hipótesis y Oportunidades</h2>
                        <p class="text-[10px] text-[#b4bcd0]/60">Inteligencia privada de tu organización.</p>
                    </div>
                    <button wire:click="$toggle('showOportunidadForm')" class="px-3 py-1.5 bg-[#5e6ad2] hover:bg-[#4b55c4] text-white text-[10px] font-black uppercase rounded-xl">
                        {{ $showOportunidadForm ? '✕' : '+ Oportunidad' }}
                    </button>
                </div>

                @if($showOportunidadForm)
                    <form wire:submit.prevent="registrarOportunidad" class="p-5 bg-[#080710]/80 border-b border-white/5 space-y-3">
                        <input type="text" wire:model="opTitulo" placeholder="Título de oportunidad *" class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                        @error('opTitulo') <span class="text-red-400 text-[10px]">{{ $message }}</span> @enderror

                        <textarea wire:model="opHipotesis" rows="2" placeholder="Hipótesis comercial del vendedor..." class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white"></textarea>
                        <textarea wire:model="opNecesidadesConfirmadas" rows="2" placeholder="Necesidades confirmadas en diagnóstico (si aplica)..." class="w-full px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white"></textarea>

                        <div class="grid grid-cols-2 gap-2">
                            <select wire:model="opEtapa" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                                @foreach($etapas as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <select wire:model="opEstadoAlternativo" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                                <option value="">Activa en pipeline</option>
                                @foreach($estadosAlternativos as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if($senales->count() > 0)
                            <div class="p-3 bg-[#0c0b14] border border-white/5 rounded-xl space-y-1.5">
                                <p class="text-[9px] font-black uppercase text-[#b4bcd0]/60">Señales que fundamentan esta oportunidad</p>
                                @foreach($senales as $s)
                                    <label class="flex items-center gap-2 text-[11px] text-[#b4bcd0]">
                                        <input type="checkbox" value="{{ $s->id }}" wire:model="opSenalesIds" class="rounded bg-[#080710] border-white/20 text-[#5e6ad2]">
                                        <span>{{ $s->titulo }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif

                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" wire:model="opProximaAccionTexto" placeholder="Próxima acción" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                            <input type="datetime-local" wire:model="opProximaAccionEn" class="px-3 py-2 bg-[#0c0b14] border border-white/10 rounded-xl text-xs text-white">
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 bg-[#5e6ad2] text-white text-[10px] font-black uppercase rounded-xl">Guardar Oportunidad</button>
                        </div>
                    </form>
                @endif

                <div class="divide-y divide-white/5">
                    @forelse($oportunidades as $op)
                        <div class="p-5 space-y-3">
                            <div class="flex justify-between items-start gap-2">
                                <h3 class="text-xs font-black text-white uppercase">{{ $op->titulo }}</h3>
                                @if($op->estado_alternativo)
                                    <span class="px-2 py-0.5 bg-red-950/50 border border-red-800/50 text-red-300 text-[9px] font-black uppercase rounded">{{ $estadosAlternativos[$op->estado_alternativo] ?? $op->estado_alternativo }}</span>
                                @endif
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <select wire:change="actualizarOportunidadEtapa({{ $op->id }}, $event.target.value, '{{ $op->estado_alternativo ?? '' }}')"
                                        class="px-2.5 py-1.5 bg-[#080710] border border-white/10 rounded-lg text-[10px] font-bold text-white">
                                    @foreach($etapas as $key => $label)
                                        <option value="{{ $key }}" {{ $op->etapa === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <select wire:change="actualizarOportunidadEtapa({{ $op->id }}, '{{ $op->etapa }}', $event.target.value)"
                                        class="px-2.5 py-1.5 bg-[#080710] border border-white/10 rounded-lg text-[10px] font-bold text-[#b4bcd0]">
                                    <option value="">Activa</option>
                                    @foreach($estadosAlternativos as $key => $label)
                                        <option value="{{ $key }}" {{ $op->estado_alternativo === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if($op->hipotesis_comercial)
                                <p class="text-[11px] text-[#b4bcd0]/85"><strong class="text-white">Hipótesis:</strong> {{ $op->hipotesis_comercial }}</p>
                            @endif
                            @if($op->necesidades_confirmadas)
                                <p class="text-[11px] text-emerald-300/90"><strong>Confirmado en diagnóstico:</strong> {{ $op->necesidades_confirmadas }}</p>
                            @endif
                            @if($op->senales->count() > 0)
                                <div class="flex flex-wrap gap-1">
                                    @foreach($op->senales as $s)
                                        <span class="px-2 py-0.5 bg-[#5e6ad2]/15 border border-[#5e6ad2]/30 text-[#a5b0ff] text-[9px] font-bold rounded">📡 {{ $s->titulo }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if($op->proxima_accion_texto)
                                <p class="text-[10px] text-[#b4bcd0]/70">⏭️ {{ $op->proxima_accion_texto }} @if($op->proxima_accion_en) ({{ $op->proxima_accion_en->format('d M H:i') }}) @endif</p>
                            @endif
                        </div>
                    @empty
                        <div class="p-6 text-center text-xs text-[#b4bcd0]/50">Sin oportunidades abiertas aún. Una señal puede existir sin generar oportunidad.</div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</div>
