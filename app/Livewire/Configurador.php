<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Configurador extends Component
{
    public $activeSection = 'extractor';

    // Formulario de tareas de extracción (soporta múltiples giros/ciudades)
    public $showCreateForm = false;
    #[Locked]
    public $editingConfigId = null;
    public $selectedGiros = [];
    public $selectedCiudades = [];
    public $nuevoGiro = '';
    public $nuevaCiudad = '';
    public $estado = true;
    public $organizacion_id = null;

    // Gestión de organizaciones
    public $orgNombre = '';

    // Gestión de usuarios y asignación a organizaciones
    public $userToAssign = '';
    public $orgsToAssign = [];

    // Filtros de historial
    public $searchHistorial = '';
    public $filterTipo = '';
    public $filterEstado = '';

    // Catálogos base + personalizados
    public $girosDisponibles = [
        'transporte y logística',
        'Logística y Distribución',
        'Materiales de Construcción',
        'Fabricantes de Muebles',
        'Empresas Eléctricas',
        'Talleres Mecánicos',
        'Empresas de Seguridad Privada',
        'Distribuidoras Químicas',
        'Empaques y Embalajes',
        'Servicios de Limpieza Industrial',
    ];

    public $ciudadesDisponibles = [
        'CDMX',
        'Monterrey',
        'Guadalajara',
        'Puebla',
        'Tijuana',
        'Leon',
        'Querétaro',
        'Toluca',
        'San Luis Potosí',
        'Mérida',
        'Aguascalientes',
        'Saltillo',
        'Hermosillo',
        'Mexicali',
        'Culiacán',
        'Chihuahua',
    ];

    private function ensureAdmin(): void
    {
        if (!Auth::check() || !Auth::user()->is_admin) {
            abort(403, 'Acción no autorizada.');
        }
    }

    public function mount(): void
    {
        $this->ensureAdmin();

        $orgs = Auth::user()->organizaciones;
        if ($orgs->isNotEmpty()) {
            $this->organizacion_id = $orgs->first()->id;
        } elseif (Auth::user()->organizacion_id) {
            $this->organizacion_id = Auth::user()->organizacion_id;
        } else {
            $firstOrg = DB::table('organizaciones')->orderBy('id')->first();
            $this->organizacion_id = $firstOrg?->id;
        }

        $this->cargarCatalogosDesdeBD();
    }

    private function cargarCatalogosDesdeBD(): void
    {
        try {
            $configs = DB::table('configuraciones_extraccion')->select('giro', 'ciudad')->get();
            foreach ($configs as $c) {
                $giros = json_decode($c->giro, true);
                if (is_array($giros)) {
                    foreach ($giros as $g) {
                        if ($g && !in_array($g, $this->girosDisponibles, true)) {
                            $this->girosDisponibles[] = $g;
                        }
                    }
                }
                $ciudades = json_decode($c->ciudad, true);
                if (is_array($ciudades)) {
                    foreach ($ciudades as $cd) {
                        if ($cd && !in_array($cd, $this->ciudadesDisponibles, true)) {
                            $this->ciudadesDisponibles[] = $cd;
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            // Mantener catálogos base si la tabla aún no existe
        }
    }

    public function changeSection(string $section): void
    {
        $this->ensureAdmin();
        if (in_array($section, ['extractor', 'organizaciones', 'usuarios', 'historial'], true)) {
            $this->activeSection = $section;
        }
    }

    public function agregarGiroPersonalizado(): void
    {
        $this->ensureAdmin();
        $giro = trim($this->nuevoGiro);
        if ($giro !== '') {
            if (!in_array($giro, $this->girosDisponibles, true)) {
                $this->girosDisponibles[] = $giro;
            }
            if (!in_array($giro, $this->selectedGiros, true)) {
                $this->selectedGiros[] = $giro;
            }
            $this->nuevoGiro = '';
        }
    }

    public function agregarCiudadPersonalizada(): void
    {
        $this->ensureAdmin();
        $ciudad = trim($this->nuevaCiudad);
        if ($ciudad !== '') {
            if (!in_array($ciudad, $this->ciudadesDisponibles, true)) {
                $this->ciudadesDisponibles[] = $ciudad;
            }
            if (!in_array($ciudad, $this->selectedCiudades, true)) {
                $this->selectedCiudades[] = $ciudad;
            }
            $this->nuevaCiudad = '';
        }
    }

    public function seleccionarTodosGiros(): void
    {
        $this->ensureAdmin();
        $this->selectedGiros = $this->girosDisponibles;
    }

    public function seleccionarTodasCiudades(): void
    {
        $this->ensureAdmin();
        $this->selectedCiudades = $this->ciudadesDisponibles;
    }

    public function editarTarea($id): void
    {
        $this->ensureAdmin();
        $config = DB::table('configuraciones_extraccion')->where('id', $id)->first();
        if (!$config) {
            return;
        }

        $giros = json_decode($config->giro, true);
        $ciudades = json_decode($config->ciudad, true);

        $this->editingConfigId = $config->id;
        $this->selectedGiros = is_array($giros) ? $giros : [$config->giro];
        $this->selectedCiudades = is_array($ciudades) ? $ciudades : [$config->ciudad];
        $this->organizacion_id = $config->organizacion_id;
        $this->estado = (bool) $config->estado;
        $this->showCreateForm = true;
    }

    public function cancelarEdicionTarea(): void
    {
        $this->ensureAdmin();
        $this->reset(['editingConfigId', 'selectedGiros', 'selectedCiudades', 'nuevoGiro', 'nuevaCiudad', 'showCreateForm']);
        $this->estado = true;
    }

    public function toggleEstado($id): void
    {
        $this->ensureAdmin();
        $config = DB::table('configuraciones_extraccion')->where('id', $id)->first();
        if ($config) {
            DB::table('configuraciones_extraccion')
                ->where('id', $id)
                ->update(['estado' => !$config->estado, 'updated_at' => now()]);
        }
    }

    public function eliminarConfig($id): void
    {
        $this->ensureAdmin();
        DB::table('configuraciones_extraccion')->where('id', $id)->delete();
        session()->flash('message', 'Configuración eliminada.');
    }

    public function crearConfig(): void
    {
        $this->ensureAdmin();

        $this->validate([
            'selectedGiros' => 'required|array|min:1',
            'selectedCiudades' => 'required|array|min:1',
            'organizacion_id' => 'required|integer|exists:organizaciones,id',
        ]);

        $giroJson = json_encode(array_values(array_unique($this->selectedGiros)), JSON_UNESCAPED_UNICODE);
        $ciudadJson = json_encode(array_values(array_unique($this->selectedCiudades)), JSON_UNESCAPED_UNICODE);

        if ($this->editingConfigId) {
            DB::table('configuraciones_extraccion')
                ->where('id', $this->editingConfigId)
                ->update([
                    'organizacion_id' => $this->organizacion_id,
                    'giro' => $giroJson,
                    'ciudad' => $ciudadJson,
                    'estado' => (bool) $this->estado,
                    'updated_at' => now(),
                ]);
            session()->flash('message', 'Configuración de extracción actualizada.');
        } else {
            DB::table('configuraciones_extraccion')->insert([
                'user_id' => Auth::id(),
                'organizacion_id' => $this->organizacion_id,
                'giro' => $giroJson,
                'ciudad' => $ciudadJson,
                'estado' => (bool) $this->estado,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            session()->flash('message', 'Configuración de extracción creada con éxito.');
        }

        $this->cancelarEdicionTarea();
    }

    public function crearOrganizacion(): void
    {
        $this->ensureAdmin();
        $this->validate([
            'orgNombre' => 'required|string|max:255',
        ]);

        DB::table('organizaciones')->insert([
            'nombre' => trim($this->orgNombre),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->orgNombre = '';
        session()->flash('message', 'Organización creada correctamente.');
    }

    public function eliminarOrganizacion($id): void
    {
        $this->ensureAdmin();
        DB::table('organizaciones')->where('id', $id)->delete();
        session()->flash('message', 'Organización eliminada.');
    }

    public function updatedUserToAssign($value): void
    {
        $this->ensureAdmin();
        if ($value) {
            $this->orgsToAssign = DB::table('organizacion_user')
                ->where('user_id', $value)
                ->pluck('organizacion_id')
                ->map(fn ($id) => (string) $id)
                ->toArray();
        } else {
            $this->orgsToAssign = [];
        }
    }

    public function asignarUsuario(): void
    {
        $this->ensureAdmin();
        $this->validate([
            'userToAssign' => 'required|integer|exists:users,id',
            'orgsToAssign' => 'array',
            'orgsToAssign.*' => 'integer|exists:organizaciones,id',
        ]);

        DB::transaction(function () {
            DB::table('organizacion_user')->where('user_id', $this->userToAssign)->delete();

            $orgIds = array_values(array_unique(array_map('intval', $this->orgsToAssign)));
            foreach ($orgIds as $orgId) {
                DB::table('organizacion_user')->insert([
                    'user_id' => $this->userToAssign,
                    'organizacion_id' => $orgId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('users')
                ->where('id', $this->userToAssign)
                ->update(['organizacion_id' => $orgIds[0] ?? null, 'updated_at' => now()]);
        });

        session()->flash('message', 'Asignación de organizaciones actualizada.');
    }

    public function getMotorStatusProperty(): array
    {
        $statusPath = storage_path('app/motor_status.txt');
        $quotaPath = storage_path('app/google_places_quota.json');

        $status = ['estado' => 'sin_datos', 'timestamp' => null];
        if (is_readable($statusPath)) {
            $raw = trim((string) @file_get_contents($statusPath));
            if ($raw !== '') {
                $parts = explode('|', $raw, 2);
                $status['estado'] = $parts[0] ?: 'desconocido';
                $status['timestamp'] = $parts[1] ?? null;
            }
        }

        $quota = ['fecha' => null, 'llamadas' => 0];
        if (is_readable($quotaPath)) {
            $decoded = json_decode((string) @file_get_contents($quotaPath), true);
            if (is_array($decoded)) {
                $quota['fecha'] = $decoded['fecha'] ?? null;
                $quota['llamadas'] = (int) ($decoded['llamadas'] ?? 0);
            }
        }

        return [
            'estado' => $status['estado'],
            'timestamp' => $status['timestamp'],
            'quota_fecha' => $quota['fecha'],
            'quota_llamadas' => $quota['llamadas'],
        ];
    }

    public function render()
    {
        $this->ensureAdmin();

        $configs = DB::table('configuraciones_extraccion')
            ->leftJoin('organizaciones', 'configuraciones_extraccion.organizacion_id', '=', 'organizaciones.id')
            ->select('configuraciones_extraccion.*', 'organizaciones.nombre as organizacion_nombre')
            ->orderBy('configuraciones_extraccion.created_at', 'desc')
            ->get();

        foreach ($configs as $c) {
            $g = json_decode($c->giro, true);
            $c->giro_parsed = is_array($g) ? implode(', ', $g) : $c->giro;
            $cd = json_decode($c->ciudad, true);
            $c->ciudad_parsed = is_array($cd) ? implode(', ', $cd) : $c->ciudad;
        }

        // Mapa de saturación (últimos 30 días, solo corridas completadas)
        $historial30 = DB::table('historial_extracciones')
            ->where('estado', 'completado')
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('created_at', 'desc')
            ->get();

        $saturados = [];
        foreach ($historial30->groupBy(fn ($item) => $item->giro . '|' . $item->ciudad) as $key => $runs) {
            if ($runs->count() < 3) {
                continue;
            }
            $last3 = $runs->take(3);
            $allSaturated = true;
            $totalEncontrados = 0;
            $totalNuevos = 0;
            $ultimaEjecucion = null;

            foreach ($last3 as $idx => $run) {
                if ($idx === 0) {
                    $ultimaEjecucion = $run->created_at;
                }
                if ($run->leads_encontrados == 0) {
                    $allSaturated = false;
                    break;
                }
                $tasa = ($run->leads_encontrados - $run->leads_nuevos) / $run->leads_encontrados;
                if ($tasa < 0.90) {
                    $allSaturated = false;
                    break;
                }
                $totalEncontrados += $run->leads_encontrados;
                $totalNuevos += $run->leads_nuevos;
            }

            if ($allSaturated) {
                [$giroName, $ciudadName] = array_pad(explode('|', $key, 2), 2, 'N/A');
                $avgTasa = ($totalEncontrados > 0) ? (($totalEncontrados - $totalNuevos) / $totalEncontrados) * 100 : 100;
                $saturados[] = [
                    'giro' => $giroName,
                    'ciudad' => $ciudadName,
                    'tasa_duplicados' => round($avgTasa, 1),
                    'ultima_ejecucion' => $ultimaEjecucion,
                ];
            }
        }

        // Historial filtrado
        $historialQuery = DB::table('historial_extracciones')
            ->leftJoin('organizaciones', 'historial_extracciones.organizacion_id', '=', 'organizaciones.id')
            ->select('historial_extracciones.*', 'organizaciones.nombre as organizacion_nombre');

        if ($this->searchHistorial !== '') {
            $term = '%' . trim($this->searchHistorial) . '%';
            $historialQuery->where(function ($q) use ($term) {
                $q->where('historial_extracciones.giro', 'like', $term)
                  ->orWhere('historial_extracciones.ciudad', 'like', $term);
            });
        }
        if ($this->filterTipo !== '') {
            $historialQuery->where('historial_extracciones.tipo', $this->filterTipo);
        }
        if ($this->filterEstado !== '') {
            $historialQuery->where('historial_extracciones.estado', $this->filterEstado);
        }

        $historialReciente = $historialQuery
            ->orderBy('historial_extracciones.created_at', 'desc')
            ->limit(25)
            ->get();

        $metricas = [
            'total' => DB::table('historial_extracciones')->count(),
            'completados' => DB::table('historial_extracciones')->where('estado', 'completado')->count(),
            'omitidos' => DB::table('historial_extracciones')->where('estado', 'omitido')->count(),
            'errores' => DB::table('historial_extracciones')->where('estado', 'error')->count(),
            'encontrados' => (int) DB::table('historial_extracciones')->sum('leads_encontrados'),
            'nuevos' => (int) DB::table('historial_extracciones')->sum('leads_nuevos'),
        ];

        $organizaciones = DB::table('organizaciones')->orderBy('nombre')->get();

        $usuarios = DB::table('users')->orderBy('name')->get();
        $pivots = DB::table('organizacion_user')
            ->join('organizaciones', 'organizacion_user.organizacion_id', '=', 'organizaciones.id')
            ->select('organizacion_user.user_id', 'organizaciones.nombre')
            ->get()
            ->groupBy('user_id');

        foreach ($usuarios as $u) {
            $u->orgs = isset($pivots[$u->id]) ? $pivots[$u->id]->pluck('nombre')->all() : [];
        }

        return view('livewire.configurador', [
            'configs' => $configs,
            'saturados' => $saturados,
            'historialReciente' => $historialReciente,
            'metricas' => $metricas,
            'organizaciones' => $organizaciones,
            'usuarios' => $usuarios,
            'motorStatus' => $this->motorStatus,
        ]);
    }
}
