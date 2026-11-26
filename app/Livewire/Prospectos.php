<?php

namespace App\Livewire;

use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Prospecto;
use App\Models\PlantillaWhatsapp;
use App\Models\SupresionContacto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use App\Mail\ColdOutreachMail;

class Prospectos extends Component
{
    use WithPagination;

    public const ALLOWED_STATUSES = ['pendiente', 'enviado', 'respondido', 'descartado'];
    public const ALLOWED_PRIORITIES = ['alfa', 'bravo', 'charlie'];
    public const ALLOWED_SORT_FIELDS = ['creado_at', 'empresa', 'estado_contacto', 'priority'];

    public $search = '';
    public $statusFilter = '';
    public $priorityFilter = '';
    public $fuenteFilter = '';
    public $giroFilter = '';
    public $vacantesFilter = '';
    public $orgFilter = '';
    public $sortField = 'creado_at';
    public $sortDirection = 'desc';
    public $showDeleteConfirmModal = false;
    public $deleteCount = 0;

    // Propiedades optimizadas para evitar consultas repetitivas
    public $girosDisponibles = [];
    public $plantillasList = [];

    // Create/Edit Modal Properties
    public $showCreateModal = false;
    #[Locked]
    public $prospectoId;
    public $empresa = '';
    public $ubicacion_local = '';
    public $director_nombre = '';
    public $correo_corporativo = '';
    public $telefono_whatsapp = '';
    public $telefono_fijo_oficina = '';
    public $estado_contacto = 'pendiente';
    public $priority = 'charlie';

    // WhatsApp Modal Properties
    public $showWhatsappModal = false;
    public $selectedProspectForWhatsapp = null;
    public $whatsappMessage = '';
    public $selectedTemplate = null;
    public $whatsappTriggered = false;

    // WhatsApp Template CRUD Properties
    public $showTemplateManager = false;
    #[Locked]
    public $tempTemplateId = null;
    public $tempTemplateTitulo = '';
    public $tempTemplateMensaje = '';

    protected $rules = [
        'empresa' => 'required|string|max:255',
        'ubicacion_local' => 'nullable|string|max:255',
        'director_nombre' => 'nullable|string|max:255',
        'correo_corporativo' => 'nullable|email|max:255',
        'telefono_whatsapp' => 'nullable|string|max:255',
        'telefono_fijo_oficina' => 'nullable|string|max:255',
        'estado_contacto' => 'required|in:pendiente,enviado,respondido,descartado',
        'priority' => 'required|in:alfa,bravo,charlie',
    ];

    public function getUserOrgIds()
    {
        $ids = Auth::user()->organizaciones->pluck('id')->toArray();
        if (empty($ids) && Auth::user()->organizacion_id) {
            $ids = [Auth::user()->organizacion_id];
        }
        return $ids;
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    public function updatingPriorityFilter()
    {
        $this->resetPage();
    }

    public function updatingFuenteFilter()
    {
        $this->resetPage();
    }

    public function updatingGiroFilter()
    {
        $this->resetPage();
    }

    public function updatingVacantesFilter()
    {
        $this->resetPage();
    }

    public function sortBy($field)
    {
        if (!in_array($field, self::ALLOWED_SORT_FIELDS, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
    }

    public function openCreateModal()
    {
        $this->resetErrorBag();
        $this->reset(['prospectoId', 'empresa', 'ubicacion_local', 'director_nombre', 'correo_corporativo', 'telefono_whatsapp', 'telefono_fijo_oficina', 'estado_contacto', 'priority']);
        $this->estado_contacto = 'pendiente';
        $this->priority = 'charlie';
        $this->showCreateModal = true;
    }

    public function edit($id)
    {
        $this->resetErrorBag();
        $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->findOrFail($id);
        
        $this->prospectoId = $prospecto->id;
        $this->empresa = $prospecto->empresa;
        $this->ubicacion_local = $prospecto->ubicacion_local;
        $this->director_nombre = $prospecto->director_nombre;
        $this->correo_corporativo = $prospecto->correo_corporativo;
        $this->telefono_whatsapp = $prospecto->telefono_whatsapp;
        $this->telefono_fijo_oficina = $prospecto->telefono_fijo_oficina;
        $this->estado_contacto = $prospecto->estado_contacto;
        $this->priority = $prospecto->priority;
        
        $this->showCreateModal = true;
    }

    public function closeCreateModal()
    {
        $this->showCreateModal = false;
    }

    public function mount()
    {
        // Si no hay plantillas en la base de datos, creamos las 3 por defecto
        try {
            if (\App\Models\PlantillaWhatsapp::count() === 0) {
                \App\Models\PlantillaWhatsapp::create([
                    'titulo' => 'Modelo de Control y Optimización (Flotas)',
                    'mensaje' => 'Hola, me comunico de Locknode. Analizando el crecimiento operativo de {empresa}, nos gustaría compartirles nuestro modelo de control y optimización de flotas. ¿Con quién podría revisar esto brevemente?'
                ]);
                \App\Models\PlantillaWhatsapp::create([
                    'titulo' => 'Reducir combustible y mermas (Propuesta Rápida)',
                    'mensaje' => 'Hola, en Locknode ayudamos a empresas en el sector de logística a reducir mermas de combustible y eficientar rutas de entrega. Nos interesaría presentarle una propuesta rápida para {empresa}. ¿Tendría 5 minutos esta semana?'
                ]);
                \App\Models\PlantillaWhatsapp::create([
                    'titulo' => 'Alianzas y Automatización (Ubicación/Sector)',
                    'mensaje' => 'Hola, veo que manejan logística y transporte en {ubicacion}. En Locknode estamos haciendo alianzas para automatizar operaciones de {empresa}. ¿A qué correo podría enviarle nuestra presentación?'
                ]);
            }
        } catch (\Exception $e) {
            // Silencioso en caso de que la migración no se haya ejecutado aún
        }

        // Cargar listas una sola vez en el ciclo de vida del componente
        $this->cargarGirosDisponibles();
        $this->cargarPlantillas();
    }

    public function cargarGirosDisponibles()
    {
        try {
            $orgIds = $this->getUserOrgIds();
            sort($orgIds);
            $cacheKey = "giros_disponibles_orgs_" . implode('_', $orgIds);

            // Almacenar en caché por 1 hora (3600 segundos) para evitar costosos table scans
            $this->girosDisponibles = \Illuminate\Support\Facades\Cache::remember(
                $cacheKey, 
                3600, 
                function() use ($orgIds) {
                    return \Illuminate\Support\Facades\DB::table('prospectos_scrapping')
                        ->whereIn('organizacion_id', $orgIds)
                        ->whereNotNull('giro_negocio')
                        ->where('giro_negocio', '!=', '')
                        ->distinct()
                        ->pluck('giro_negocio')
                        ->toArray();
                }
            );
        } catch (\Exception $e) {
            $this->girosDisponibles = [];
        }
    }

    public function cargarPlantillas()
    {
        try {
            $orgIds = $this->getUserOrgIds();
            $this->plantillasList = PlantillaWhatsapp::where(function ($q) use ($orgIds) {
                $q->whereNull('organizacion_id');
                if (!empty($orgIds)) {
                    $q->orWhereIn('organizacion_id', $orgIds);
                }
            })->orderBy('id')->get()->toArray();
        } catch (\Exception $e) {
            $this->plantillasList = [];
        }
    }

    private function canManageTemplate(PlantillaWhatsapp $template): bool
    {
        if (is_null($template->organizacion_id)) {
            return (bool) Auth::user()->is_admin;
        }

        return in_array((int) $template->organizacion_id, array_map('intval', $this->getUserOrgIds()), true);
    }

    public function getTemplates()
    {
        // Retornar la lista en caché local en lugar de consultar BD
        return collect(json_decode(json_encode($this->plantillasList)));
    }

    public function saveTemplate()
    {
        $this->validate([
            'tempTemplateTitulo' => 'required|string|max:255',
            'tempTemplateMensaje' => 'required|string',
        ]);

        $orgIds = $this->getUserOrgIds();
        $defaultOrgId = $orgIds[0] ?? null;

        if ($this->tempTemplateId) {
            $template = PlantillaWhatsapp::findOrFail($this->tempTemplateId);
            if (!$this->canManageTemplate($template)) {
                abort(403, 'No tienes permiso para editar esta plantilla.');
            }
            $template->update([
                'titulo' => $this->tempTemplateTitulo,
                'mensaje' => $this->tempTemplateMensaje,
            ]);
            session()->flash('message', 'Plantilla actualizada.');
        } else {
            PlantillaWhatsapp::create([
                'organizacion_id' => $defaultOrgId,
                'titulo' => $this->tempTemplateTitulo,
                'mensaje' => $this->tempTemplateMensaje,
            ]);
            session()->flash('message', 'Plantilla creada.');
        }

        $this->cargarPlantillas(); // Recargar caché
        $this->reset(['tempTemplateId', 'tempTemplateTitulo', 'tempTemplateMensaje']);
    }

    public function editTemplate($id)
    {
        $template = PlantillaWhatsapp::findOrFail($id);
        if (!$this->canManageTemplate($template)) {
            abort(403, 'No tienes permiso para editar esta plantilla.');
        }
        $this->tempTemplateId = $template->id;
        $this->tempTemplateTitulo = $template->titulo;
        $this->tempTemplateMensaje = $template->mensaje;
    }

    public function deleteTemplate($id)
    {
        $template = PlantillaWhatsapp::findOrFail($id);
        if (!$this->canManageTemplate($template)) {
            abort(403, 'No tienes permiso para eliminar esta plantilla.');
        }
        $template->delete();
        $this->cargarPlantillas(); // Recargar caché
        session()->flash('message', 'Plantilla eliminada.');
    }

    public function cancelTemplateEdit()
    {
        $this->reset(['tempTemplateId', 'tempTemplateTitulo', 'tempTemplateMensaje', 'showTemplateManager']);
    }

    public function openWhatsappModal($id)
    {
        $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->findOrFail($id);

        if ($prospecto->organizacion_id) {
            $bloqueo = SupresionContacto::buscarBloqueoExpreso(
                (int) $prospecto->organizacion_id,
                $prospecto->telefono_whatsapp,
                $prospecto->correo_corporativo,
                $prospecto->identidad_empresa_hash ?? null,
                (int) $prospecto->prospecto_id
            );
            if ($bloqueo) {
                session()->flash('error', 'Contacto bloqueado por solicitud expresa de no contacto: ' . ($bloqueo->motivo ?: 'Restricción activa'));
                return;
            }
        }

        $this->selectedProspectForWhatsapp = $prospecto;
        $this->whatsappMessage = '';
        $this->selectedTemplate = null;
        $this->showWhatsappModal = true;
    }

    public function updatedSelectedTemplate($templateId)
    {
        if ($templateId) {
            $template = collect($this->plantillasList)->firstWhere('id', $templateId);
            if ($template) {
                $mensaje = is_array($template) ? $template['mensaje'] : $template->mensaje;
                $this->whatsappMessage = $this->parseTemplate($mensaje, $this->selectedProspectForWhatsapp->empresa, $this->selectedProspectForWhatsapp->ubicacion_local);
            }
        } else {
            $this->whatsappMessage = '';
        }
    }

    private function parseTemplate($template, $empresa, $ubicacion)
    {
        if (!$ubicacion) {
            $ubicacion = 'México';
        }
        
        // Limpiar dirección muy larga para el mensaje
        if (strlen($ubicacion) > 30) {
            $parts = explode(',', $ubicacion);
            if (count($parts) > 1) {
                // Tomar ciudad y estado
                $ubicacion = trim($parts[count($parts) - 3] ?? $parts[0]);
            }
        }

        return str_replace(['{empresa}', '{ubicacion}'], [$empresa, $ubicacion], $template);
    }

    public function closeWhatsappModal()
    {
        $this->showWhatsappModal = false;
        $this->reset(['selectedProspectForWhatsapp', 'whatsappMessage', 'selectedTemplate', 'showTemplateManager', 'tempTemplateId', 'tempTemplateTitulo', 'tempTemplateMensaje', 'whatsappTriggered']);
    }

    public function triggerWhatsapp()
    {
        $this->whatsappTriggered = true;
    }

    public function confirmWhatsappStatus($hasWhatsapp)
    {
        if ($this->selectedProspectForWhatsapp) {
            $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())
                ->findOrFail($this->selectedProspectForWhatsapp->id);

            $sharedCount = DB::table('prospecto_organizacion')
                ->where('prospecto_id', $prospecto->prospecto_id)
                ->distinct()
                ->count('organizacion_id');

            $skipMaster = ($sharedCount > 1 && !Auth::user()->is_admin);
            if (!$skipMaster) {
                $prospecto->tiene_whatsapp = (bool) $hasWhatsapp;
            }
            if ($hasWhatsapp) {
                $prospecto->estado_contacto = 'enviado';
            }
            $prospecto->save(['skip_master_update' => $skipMaster]);
        }
        $this->closeWhatsappModal();
    }

    public function save()
    {
        $this->validate();

        $orgIds = $this->getUserOrgIds();
        $defaultOrgId = $orgIds[0] ?? null;

        if ($this->prospectoId) {
            $prospecto = Prospecto::whereIn('organizacion_id', $orgIds)->findOrFail($this->prospectoId);

            $sharedCount = DB::table('prospecto_organizacion')
                ->where('prospecto_id', $prospecto->prospecto_id)
                ->distinct()
                ->count('organizacion_id');

            $skipMaster = ($sharedCount > 1 && !Auth::user()->is_admin);

            if ($skipMaster) {
                $prospecto->fill([
                    'estado_contacto' => $this->estado_contacto,
                    'priority' => $this->priority,
                ]);
                $prospecto->save(['skip_master_update' => true]);
                session()->flash('message', 'Estado comercial actualizado. Los datos maestros compartidos entre organizaciones solo pueden ser editados por un administrador.');
            } else {
                $prospecto->fill([
                    'empresa' => $this->empresa,
                    'ubicacion_local' => $this->ubicacion_local,
                    'director_nombre' => $this->director_nombre,
                    'correo_corporativo' => $this->correo_corporativo,
                    'telefono_whatsapp' => $this->telefono_whatsapp,
                    'telefono_fijo_oficina' => $this->telefono_fijo_oficina,
                    'estado_contacto' => $this->estado_contacto,
                    'priority' => $this->priority,
                ]);
                $prospecto->save();
                session()->flash('message', 'Prospecto actualizado exitosamente.');
            }
        } else {
            // Generar uuid para tracking solo al crear
            $uuid = (string) \Illuminate\Support\Str::uuid();
            Prospecto::create([
                'empresa' => $this->empresa,
                'ubicacion_local' => $this->ubicacion_local,
                'director_nombre' => $this->director_nombre,
                'correo_corporativo' => $this->correo_corporativo,
                'telefono_whatsapp' => $this->telefono_whatsapp,
                'telefono_fijo_oficina' => $this->telefono_fijo_oficina,
                'estado_contacto' => $this->estado_contacto,
                'priority' => $this->priority,
                'tracking_uuid' => $uuid,
                'user_id' => Auth::id(),
                'organizacion_id' => $defaultOrgId,
            ]);
            session()->flash('message', 'Prospecto creado exitosamente.');
        }

        foreach ($orgIds as $orgId) {
            \Illuminate\Support\Facades\Cache::forget("giros_disponibles_org_" . ($orgId ?? 'null'));
        }
        sort($orgIds);
        \Illuminate\Support\Facades\Cache::forget("giros_disponibles_orgs_" . implode('_', $orgIds));
        $this->cargarGirosDisponibles(); // Recargar si se creó nuevo giro
        $this->showCreateModal = false;
        $this->reset(['prospectoId', 'empresa', 'ubicacion_local', 'director_nombre', 'correo_corporativo', 'telefono_whatsapp', 'telefono_fijo_oficina', 'estado_contacto', 'priority']);
    }

    public function updateStatus($id, $status)
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            return;
        }

        $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->find($id);
        if ($prospecto) {
            $prospecto->estado_contacto = $status;
            $prospecto->save(['skip_master_update' => true]);
        }
    }

    public function updatePriority($id, $priority)
    {
        if (!in_array($priority, self::ALLOWED_PRIORITIES, true)) {
            return;
        }

        $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->find($id);
        if ($prospecto) {
            $prospecto->priority = $priority;
            $prospecto->save(['skip_master_update' => true]);
        }
    }

    public function sendColdEmail($id)
    {
        $prospecto = Prospecto::whereIn('organizacion_id', $this->getUserOrgIds())->find($id);
        if ($prospecto && $prospecto->organizacion_id) {
            $bloqueo = SupresionContacto::buscarBloqueoExpreso(
                (int) $prospecto->organizacion_id,
                $prospecto->telefono_whatsapp,
                $prospecto->correo_corporativo,
                $prospecto->identidad_empresa_hash ?? null,
                (int) $prospecto->prospecto_id
            );
            if ($bloqueo) {
                session()->flash('error', 'Envío bloqueado por solicitud expresa de no contacto: ' . ($bloqueo->motivo ?: 'Restricción activa'));
                return;
            }
        }

        if ($prospecto && $prospecto->correo_corporativo) {
            // Generar UUID si es un prospecto viejo que no lo tiene
            if (!$prospecto->tracking_uuid) {
                $prospecto->tracking_uuid = (string) \Illuminate\Support\Str::uuid();
            }
            
            // Enviar correo
            Mail::to($prospecto->correo_corporativo)->send(new ColdOutreachMail($prospecto));
            
            // Actualizar estado a enviado automáticamente
            $prospecto->estado_contacto = 'enviado';
            $prospecto->save();
            
            session()->flash('message', 'Correo de prospección enviado a ' . $prospecto->empresa);
        } elseif ($prospecto) {
            session()->flash('error', 'El prospecto ' . $prospecto->empresa . ' no tiene un correo registrado.');
        }
    }

    public function getUserOrgsProperty()
    {
        return Auth::user()->organizaciones;
    }

    public function getFilteredQuery()
    {
        $query = Prospecto::query()->with('organizacion');

        // Filtrar leads: Solo los de la organización del usuario autenticado (soporta asignación múltiple y filtro específico)
        if ($this->orgFilter && in_array((int)$this->orgFilter, $this->getUserOrgIds())) {
            $query->where('organizacion_id', $this->orgFilter);
        } else {
            $query->whereIn('organizacion_id', $this->getUserOrgIds());
        }

        if ($this->search) {
            $term = trim($this->search);
            $cleanTerm = trim(preg_replace('/[+\-><()~*"@]+/', ' ', $term));
            $isMysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

            if ($isMysql && strlen($cleanTerm) >= 3) {
                $booleanQuery = collect(preg_split('/\s+/', $cleanTerm))
                    ->filter(fn ($w) => strlen($w) >= 2)
                    ->map(fn ($w) => '+' . $w . '*')
                    ->implode(' ');

                if ($booleanQuery !== '') {
                    $query->whereIn('prospecto_id', function ($q) use ($booleanQuery) {
                        $q->select('id')
                          ->from('prospectos_master')
                          ->whereRaw("MATCH(empresa, director_nombre) AGAINST(? IN BOOLEAN MODE)", [$booleanQuery]);
                    });
                } else {
                    $query->where(function ($q) use ($term) {
                        $q->where('empresa', 'like', '%' . $term . '%')
                          ->orWhere('director_nombre', 'like', '%' . $term . '%');
                    });
                }
            } else {
                $query->where(function ($q) use ($term) {
                    $q->where('empresa', 'like', '%' . $term . '%')
                      ->orWhere('director_nombre', 'like', '%' . $term . '%');
                });
            }
        }

        if ($this->statusFilter) {
            if ($this->statusFilter === 'pendiente') {
                $query->whereIn('estado_contacto', ['pendiente', 'Nuevo']);
            } else {
                $query->where('estado_contacto', $this->statusFilter);
            }
        }

        if ($this->priorityFilter) {
            $query->where('priority', $this->priorityFilter);
        }

        if ($this->fuenteFilter) {
            $query->where('fuente_descubrimiento', $this->fuenteFilter);
        }

        if ($this->giroFilter) {
            $query->where('giro_negocio', $this->giroFilter);
        }

        if ($this->vacantesFilter !== '') {
            $query->where('vacantes_activas', $this->vacantesFilter);
        }

        return $query;
    }

    public function abrirConfirmarMasiva()
    {
        $this->deleteCount = $this->getFilteredQuery()->count();
        if ($this->deleteCount > 0) {
            $this->showDeleteConfirmModal = true;
        } else {
            session()->flash('error', 'No hay prospectos que coincidan con los filtros seleccionados.');
        }
    }

    public function cerrarConfirmarMasiva()
    {
        $this->showDeleteConfirmModal = false;
    }

    public function ejecutarEliminacionMasiva()
    {
        $orgIds = $this->getUserOrgIds();
        $relationIds = $this->getFilteredQuery()->pluck('id')->all();
        $count = count($relationIds);

        if ($count > 0 && !empty($orgIds)) {
            $deleted = DB::table('prospecto_organizacion')
                ->whereIn('organizacion_id', $orgIds)
                ->whereIn('id', $relationIds)
                ->delete();

            session()->flash('message', "Se eliminaron {$deleted} relaciones comerciales de tu organización.");
        }

        $this->showDeleteConfirmModal = false;

        // Limpiar caché
        foreach ($orgIds as $orgId) {
            \Illuminate\Support\Facades\Cache::forget("giros_disponibles_org_" . ($orgId ?? 'null'));
        }
        sort($orgIds);
        \Illuminate\Support\Facades\Cache::forget("giros_disponibles_orgs_" . implode('_', $orgIds));

        $this->cargarGirosDisponibles();
    }

    public function limpiarFiltros(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->priorityFilter = '';
        $this->fuenteFilter = '';
        $this->giroFilter = '';
        $this->vacantesFilter = '';
        $this->orgFilter = '';
        $this->resetPage();
    }

    public function render()
    {
        $sortField = in_array($this->sortField, self::ALLOWED_SORT_FIELDS, true) ? $this->sortField : 'creado_at';
        $sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';

        $activeFiltersCount = collect([
            trim((string) $this->search) !== '',
            $this->statusFilter !== '',
            $this->priorityFilter !== '',
            $this->fuenteFilter !== '',
            $this->giroFilter !== '',
            $this->vacantesFilter !== '',
            $this->orgFilter !== '',
        ])->filter()->count();

        return view('livewire.prospectos', [
            'prospectos' => $this->getFilteredQuery()->orderBy($sortField, $sortDirection)->paginate(15),
            'girosDisponibles' => $this->girosDisponibles,
            'hasActiveFilters' => $activeFiltersCount > 0,
            'activeFiltersCount' => $activeFiltersCount,
        ]);
    }
}
