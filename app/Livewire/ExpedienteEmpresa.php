<?php

namespace App\Livewire;

use App\Models\Contacto;
use App\Models\EvidenciaFuente;
use App\Models\Oportunidad;
use App\Models\OrganizacionSenalValoracion;
use App\Models\Prospecto;
use App\Models\ProspectoMaster;
use App\Models\SenalComercial;
use App\Models\SupresionContacto;
use App\Models\Vacante;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ExpedienteEmpresa extends Component
{
    #[Locked]
    public int $cuentaId;
    #[Locked]
    public int $prospectoId;
    #[Locked]
    public int $organizacionId;

    // Formulario manual: Señal + Vacante + Evidencia
    public bool $showSenalForm = false;
    public string $senalTipo = 'vacante_puesto_puente';
    public string $senalTitulo = '';
    public string $senalResumenHecho = '';
    public string $senalUrlOrigen = '';
    public string $senalEvidenciaTextual = '';
    public bool $incluirVacante = true;
    public string $vacantePortal = 'computrabajo';
    public string $vacanteTituloPuesto = '';
    public string $vacanteCiudad = '';
    public ?int $vacanteSalarioMin = null;
    public ?int $vacanteSalarioMax = null;
    public string $vacantePeriodicidad = 'mensual';
    public string $vacanteErps = '';
    public string $vacanteActividadesManuales = '';

    // Formulario manual: Contacto empresarial (privado de la organización)
    public bool $showContactoForm = false;
    public string $contactoNombre = '';
    public string $contactoPuesto = '';
    public string $contactoNivelDecision = 'decisor_operativo';
    public string $contactoTelefonoWa = '';
    public string $contactoTelefonoFijo = '';
    public string $contactoCorreo = '';
    public bool $contactoEsPrincipal = false;

    // Formulario manual: Oportunidad comercial (privada de la organización)
    public bool $showOportunidadForm = false;
    public string $opTitulo = '';
    public string $opHipotesis = '';
    public string $opNecesidadesConfirmadas = '';
    public ?int $opEstimacionMxn = null;
    public string $opEtapa = 'detectado';
    public string $opEstadoAlternativo = '';
    public ?int $opContactoId = null;
    public array $opSenalesIds = [];
    public string $opProximaAccionTexto = '';
    public string $opProximaAccionEn = '';

    public function getUserOrgIds(): array
    {
        $ids = Auth::user()->organizaciones->pluck('id')->map(fn ($id) => (int) $id)->toArray();
        if (empty($ids) && Auth::user()->organizacion_id) {
            $ids = [(int) Auth::user()->organizacion_id];
        }
        return $ids;
    }

    private function assertAccountAuthorized(): Prospecto
    {
        $cuenta = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->find($this->cuentaId);
        if (!$cuenta) {
            abort(403, 'No tienes autorización para acceder al expediente de esta organización.');
        }
        $this->prospectoId = (int) $cuenta->prospecto_id;
        $this->organizacionId = (int) $cuenta->organizacion_id;
        return $cuenta;
    }

    public function mount(int $cuentaId): void
    {
        $this->cuentaId = $cuentaId;
        $cuenta = $this->assertAccountAuthorized();
        $this->prospectoId = (int) $cuenta->prospecto_id;
        $this->organizacionId = (int) $cuenta->organizacion_id;
    }

    public function actualizarEstadoCuenta(string $estado): void
    {
        $cuenta = $this->assertAccountAuthorized();
        if (!in_array($estado, Prospectos::ALLOWED_STATUSES, true)) {
            return;
        }
        DB::table('prospecto_organizacion')
            ->where('id', $cuenta->id)
            ->where('organizacion_id', $this->organizacionId)
            ->update(['estado_contacto' => $estado, 'updated_at' => now()]);
        session()->flash('message', 'Estado comercial de la cuenta actualizado.');
    }

    public function registrarSenalManual(): void
    {
        $this->assertAccountAuthorized();

        $this->validate([
            'senalTipo' => 'required|in:' . implode(',', SenalComercial::TIPOS),
            'senalTitulo' => 'required|string|max:255',
            'senalResumenHecho' => 'nullable|string|max:3000',
            'senalUrlOrigen' => 'nullable|string|max:1000',
            'senalEvidenciaTextual' => 'nullable|string|max:4000',
            'vacanteTituloPuesto' => $this->incluirVacante ? 'required|string|max:255' : 'nullable|string|max:255',
            'vacantePeriodicidad' => 'required|in:' . implode(',', Vacante::PERIODICIDADES),
            'vacanteSalarioMin' => 'nullable|integer|min:0|max:2000000',
            'vacanteSalarioMax' => 'nullable|integer|min:0|max:2000000',
        ]);

        DB::transaction(function () {
            $hashSeed = strtolower(trim($this->senalTipo . '|' . $this->senalTitulo . '|' . $this->senalUrlOrigen . '|' . $this->vacanteTituloPuesto));
            $hashDedup = hash('sha256', $hashSeed);

            $senal = SenalComercial::updateOrCreate(
                [
                    'prospecto_id' => $this->prospectoId,
                    'hash_dedup' => $hashDedup,
                ],
                [
                    'tipo' => $this->senalTipo,
                    'titulo' => trim($this->senalTitulo),
                    'resumen_hecho' => trim($this->senalResumenHecho) ?: null,
                    'vigencia_estado' => 'activa',
                    'ultima_confirmacion_en' => now(),
                ]
            );

            $vacanteId = null;
            if ($this->incluirVacante && trim($this->vacanteTituloPuesto) !== '') {
                $erps = array_values(array_filter(array_map('trim', explode(',', $this->vacanteErps))));
                $manuales = array_values(array_filter(array_map('trim', explode(',', $this->vacanteActividadesManuales))));

                $vacante = Vacante::updateOrCreate(
                    [
                        'prospecto_id' => $this->prospectoId,
                        'portal' => trim($this->vacantePortal) ?: 'manual',
                        'hash_dedup' => $hashDedup,
                    ],
                    [
                        'senal_id' => $senal->id,
                        'titulo_puesto' => trim($this->vacanteTituloPuesto),
                        'ciudad' => trim($this->vacanteCiudad) ?: null,
                        'url_original' => trim($this->senalUrlOrigen) ?: null,
                        'descripcion_disponible' => trim($this->senalEvidenciaTextual) ?: null,
                        'salario_min_mxn' => $this->vacanteSalarioMin,
                        'salario_max_mxn' => $this->vacanteSalarioMax,
                        'salario_periodicidad' => $this->vacantePeriodicidad,
                        'erps_mencionados' => $erps,
                        'actividades_manuales_detectadas' => $manuales,
                        'vigencia_estado' => 'activa',
                        'ultima_confirmacion_en' => now(),
                    ]
                );
                $vacanteId = $vacante->id;
            }

            // Append-only evidencia (nunca sobrescribe evidencias previas)
            $evTexto = trim($this->senalEvidenciaTextual) ?: trim($this->senalResumenHecho) ?: trim($this->senalTitulo);
            $hashEv = hash('sha256', 'manual|hecho_publicado|' . trim($this->senalUrlOrigen) . '|' . $evTexto);
            $existsEv = EvidenciaFuente::where('prospecto_id', $this->prospectoId)
                ->where('senal_id', $senal->id)
                ->where('hash_contenido', $hashEv)
                ->exists();

            if (!$existsEv) {
                EvidenciaFuente::create([
                    'prospecto_id' => $this->prospectoId,
                    'senal_id' => $senal->id,
                    'vacante_id' => $vacanteId,
                    'fuente' => 'manual',
                    'categoria_dato' => 'hecho_publicado',
                    'url_origen' => trim($this->senalUrlOrigen) ?: null,
                    'evidencia_textual' => $evTexto,
                    'hash_contenido' => $hashEv,
                    'capturada_en' => now(),
                ]);
            }
        });

        $this->reset([
            'showSenalForm', 'senalTitulo', 'senalResumenHecho', 'senalUrlOrigen',
            'senalEvidenciaTextual', 'vacanteTituloPuesto', 'vacanteCiudad',
            'vacanteSalarioMin', 'vacanteSalarioMax', 'vacanteErps', 'vacanteActividadesManuales',
        ]);
        session()->flash('message', 'Señal y evidencia registradas en el expediente.');
    }

    public function actualizarVigenciaSenal(int $senalId, string $estado): void
    {
        $this->assertAccountAuthorized();
        if (!Auth::user()->is_admin) {
            abort(403, 'Solo procesos autorizados o administradores pueden modificar la vigencia global de un hecho.');
        }
        if (!in_array($estado, SenalComercial::ESTADOS_VIGENCIA, true)) {
            return;
        }
        $senal = SenalComercial::where('prospecto_id', $this->prospectoId)->findOrFail($senalId);
        $senal->update(['vigencia_estado' => $estado]);
        if ($senal->vacante) {
            $senal->vacante->update(['vigencia_estado' => $estado]);
        }
    }

    public function actualizarValoracionSenal(int $senalId, string $estadoEvaluacion, string $relevancia = 'media', ?string $nota = null): void
    {
        $this->assertAccountAuthorized();
        if (!in_array($estadoEvaluacion, OrganizacionSenalValoracion::ESTADOS_EVALUACION, true)) {
            return;
        }
        if (!in_array($relevancia, OrganizacionSenalValoracion::RELEVANCIAS, true)) {
            return;
        }
        $senal = SenalComercial::where('prospecto_id', $this->prospectoId)->findOrFail($senalId);

        OrganizacionSenalValoracion::updateOrCreate(
            [
                'organizacion_id' => $this->organizacionId,
                'senal_id' => $senal->id,
            ],
            [
                'user_id' => Auth::id(),
                'estado_evaluacion' => $estadoEvaluacion,
                'relevancia' => $relevancia,
                'nota_privada' => $nota !== null ? trim($nota) : null,
            ]
        );
    }

    public function registrarNoContactar(string $motivo = ''): void
    {
        $this->assertAccountAuthorized();
        $empresa = ProspectoMaster::findOrFail($this->prospectoId);

        SupresionContacto::create([
            'organizacion_id' => $this->organizacionId,
            'prospecto_id' => $this->prospectoId,
            'tipo_restriccion' => SupresionContacto::TIPO_NO_CONTACTAR,
            'telefono_normalizado' => SupresionContacto::normalizarTelefono($empresa->telefono_whatsapp),
            'correo_normalizado' => SupresionContacto::normalizarCorreo($empresa->correo_corporativo),
            'identidad_empresa_hash' => $empresa->identidad_empresa_hash,
            'procedencia' => 'crm_manual',
            'motivo' => trim($motivo) ?: 'Solicitud expresa de no contacto',
            'user_id' => Auth::id(),
            'registrada_en' => now(),
        ]);

        session()->flash('message', 'Restricción permanente de no contacto registrada para tu organización.');
    }

    public function registrarContacto(): void
    {
        $this->assertAccountAuthorized();

        $this->validate([
            'contactoNombre' => 'required|string|max:255',
            'contactoPuesto' => 'nullable|string|max:255',
            'contactoNivelDecision' => 'required|in:' . implode(',', Contacto::NIVELES_DECISION),
            'contactoTelefonoWa' => 'nullable|string|max:50',
            'contactoTelefonoFijo' => 'nullable|string|max:50',
            'contactoCorreo' => 'nullable|email|max:255',
        ]);

        Contacto::create([
            'prospecto_id' => $this->prospectoId,
            'organizacion_id' => $this->organizacionId,
            'nombre' => trim($this->contactoNombre),
            'puesto' => trim($this->contactoPuesto) ?: null,
            'nivel_decision' => $this->contactoNivelDecision,
            'telefono_whatsapp' => trim($this->contactoTelefonoWa) ?: null,
            'telefono_fijo' => trim($this->contactoTelefonoFijo) ?: null,
            'correo' => trim($this->contactoCorreo) ?: null,
            'es_principal' => $this->contactoEsPrincipal,
            'fuente' => 'manual',
        ]);

        $this->reset([
            'showContactoForm', 'contactoNombre', 'contactoPuesto',
            'contactoTelefonoWa', 'contactoTelefonoFijo', 'contactoCorreo', 'contactoEsPrincipal',
        ]);
        session()->flash('message', 'Contacto empresarial guardado para tu organización.');
    }

    public function registrarOportunidad(): void
    {
        $this->assertAccountAuthorized();

        $this->validate([
            'opTitulo' => 'required|string|max:255',
            'opHipotesis' => 'nullable|string|max:3000',
            'opNecesidadesConfirmadas' => 'nullable|string|max:3000',
            'opEstimacionMxn' => 'nullable|integer|min:0|max:50000000',
            'opEtapa' => 'required|in:' . implode(',', array_keys(Oportunidad::ETAPAS)),
            'opEstadoAlternativo' => 'nullable|in:,' . implode(',', array_keys(Oportunidad::ESTADOS_ALTERNATIVOS)),
            'opContactoId' => 'nullable|integer',
            'opSenalesIds' => 'array',
            'opProximaAccionTexto' => 'nullable|string|max:255',
            'opProximaAccionEn' => 'nullable|date',
        ]);

        // Validar que el contacto pertenezca a esta empresa y sea público o de esta organización
        $contactoId = null;
        if ($this->opContactoId) {
            $contacto = Contacto::where('prospecto_id', $this->prospectoId)
                ->where(function ($q) {
                    $q->whereNull('organizacion_id')
                      ->orWhere('organizacion_id', $this->organizacionId);
                })
                ->findOrFail($this->opContactoId);
            $contactoId = $contacto->id;
        }

        // Validar que las señales pertenezcan a esta empresa
        $validSenalIds = [];
        if (!empty($this->opSenalesIds)) {
            $validSenalIds = SenalComercial::where('prospecto_id', $this->prospectoId)
                ->whereIn('id', array_map('intval', $this->opSenalesIds))
                ->pluck('id')
                ->all();
        }

        DB::transaction(function () use ($contactoId, $validSenalIds) {
            $op = Oportunidad::create([
                'prospecto_organizacion_id' => $this->cuentaId,
                'organizacion_id' => $this->organizacionId,
                'prospecto_id' => $this->prospectoId,
                'contacto_principal_id' => $contactoId,
                'owner_user_id' => Auth::id(),
                'titulo' => trim($this->opTitulo),
                'hipotesis_comercial' => trim($this->opHipotesis) ?: null,
                'necesidades_confirmadas' => trim($this->opNecesidadesConfirmadas) ?: null,
                'estimacion_economica_mxn' => $this->opEstimacionMxn,
                'etapa' => $this->opEtapa,
                'estado_alternativo' => $this->opEstadoAlternativo !== '' ? $this->opEstadoAlternativo : null,
                'proxima_accion_texto' => trim($this->opProximaAccionTexto) ?: null,
                'proxima_accion_en' => $this->opProximaAccionEn !== '' ? $this->opProximaAccionEn : null,
            ]);

            foreach ($validSenalIds as $idx => $sid) {
                $op->senales()->syncWithoutDetaching([
                    $sid => ['es_principal' => $idx === 0],
                ]);
            }
        });

        $this->reset([
            'showOportunidadForm', 'opTitulo', 'opHipotesis', 'opNecesidadesConfirmadas',
            'opEstimacionMxn', 'opEstadoAlternativo', 'opContactoId', 'opSenalesIds',
            'opProximaAccionTexto', 'opProximaAccionEn',
        ]);
        $this->opEtapa = 'detectado';
        session()->flash('message', 'Oportunidad comercial registrada.');
    }

    public function actualizarOportunidadEtapa(int $oportunidadId, string $etapa, ?string $estadoAlternativo = null): void
    {
        $this->assertAccountAuthorized();
        if (!array_key_exists($etapa, Oportunidad::ETAPAS)) {
            return;
        }
        $alt = ($estadoAlternativo !== null && $estadoAlternativo !== '') ? $estadoAlternativo : null;
        if ($alt !== null && !array_key_exists($alt, Oportunidad::ESTADOS_ALTERNATIVOS)) {
            return;
        }

        $op = Oportunidad::where('organizacion_id', $this->organizacionId)
            ->where('prospecto_organizacion_id', $this->cuentaId)
            ->findOrFail($oportunidadId);

        $op->update([
            'etapa' => $etapa,
            'estado_alternativo' => $alt,
            'cerrada_en' => in_array($etapa, ['ganado'], true) || in_array($alt, ['perdido', 'descartado'], true) ? now() : null,
        ]);
    }

    public function render()
    {
        $cuenta = $this->assertAccountAuthorized();
        $empresa = ProspectoMaster::findOrFail($this->prospectoId);

        $senales = SenalComercial::with(['vacante', 'evidencias'])
            ->where('prospecto_id', $this->prospectoId)
            ->orderByDesc('ultima_confirmacion_en')
            ->get();

        $evidencias = EvidenciaFuente::where('prospecto_id', $this->prospectoId)
            ->orderByDesc('capturada_en')
            ->limit(30)
            ->get();

        $contactos = Contacto::where('prospecto_id', $this->prospectoId)
            ->where(function ($q) {
                $q->whereNull('organizacion_id')
                  ->orWhere('organizacion_id', $this->organizacionId);
            })
            ->orderByDesc('es_principal')
            ->orderBy('id')
            ->get();

        $oportunidades = Oportunidad::with(['senales', 'contactoPrincipal', 'owner'])
            ->where('organizacion_id', $this->organizacionId)
            ->where('prospecto_organizacion_id', $this->cuentaId)
            ->orderByDesc('updated_at')
            ->get();

        $proximaAccion = $oportunidades
            ->filter(fn ($o) => $o->proxima_accion_texto || $o->proxima_accion_en)
            ->sortBy('proxima_accion_en')
            ->first();

        $decisorPrincipal = $contactos->first();
        $bloqueoNoContactar = SupresionContacto::buscarBloqueoExpreso(
            $this->organizacionId,
            $decisorPrincipal?->telefono_whatsapp ?: $empresa->telefono_whatsapp,
            $decisorPrincipal?->correo ?: $empresa->correo_corporativo,
            $empresa->identidad_empresa_hash,
            $this->prospectoId
        );

        return view('livewire.expediente-empresa', [
            'cuenta' => $cuenta,
            'empresa' => $empresa,
            'senales' => $senales,
            'evidencias' => $evidencias,
            'contactos' => $contactos,
            'decisorPrincipal' => $decisorPrincipal,
            'bloqueoNoContactar' => $bloqueoNoContactar,
            'oportunidades' => $oportunidades,
            'proximaAccion' => $proximaAccion,
            'etapas' => Oportunidad::ETAPAS,
            'estadosAlternativos' => Oportunidad::ESTADOS_ALTERNATIVOS,
        ]);
    }
}
