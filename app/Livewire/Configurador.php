<?php

namespace App\Livewire;

use Livewire\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class Configurador extends Component
{
    public $giro = '';
    public $ciudad = '';
    public $estado = true;
    public $organizacion_id = null;
    public $showCreateForm = false;

    // Catálogos estáticos de fallback
    public $girosDisponibles = [
        'Logística y Distribución',
        'Materiales de Construcción',
        'Fabricantes de Muebles',
        'Empresas Eléctricas',
        'Talleres Mecánicos',
        'Empresas de Seguridad Privada',
        'Distribuidoras Químicas',
        'Empaques y Embalajes',
        'Servicios de Limpieza Industrial'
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
        'Chihuahua'
    ];

    protected $rules = [
        'giro' => 'required|string',
        'ciudad' => 'required|string',
        'organizacion_id' => 'required|integer',
    ];

    public function mount()
    {
        if (!Auth::user()->is_admin) {
            abort(403, 'Acción no autorizada.');
        }

        // Asignar primera organización por defecto si la tiene
        $orgs = Auth::user()->organizaciones;
        if ($orgs->isNotEmpty()) {
            $this->organizacion_id = $orgs->first()->id;
        } elseif (Auth::user()->organizacion_id) {
            $this->organizacion_id = Auth::user()->organizacion_id;
        }
    }

    public function toggleEstado($id)
    {
        $config = DB::table('configuraciones_extraccion')->where('id', $id)->first();
        if ($config) {
            DB::table('configuraciones_extraccion')
                ->where('id', $id)
                ->update(['estado' => !$config->estado, 'updated_at' => now()]);
        }
    }

    public function eliminarConfig($id)
    {
        DB::table('configuraciones_extraccion')->where('id', $id)->delete();
    }

    public function crearConfig()
    {
        $this->validate();

        // Guardar como array JSON para compatibilidad con parámetros múltiples
        $giroJson = json_encode([$this->giro]);
        $ciudadJson = json_encode([$this->ciudad]);

        DB::table('configuraciones_extraccion')->insert([
            'user_id' => Auth::id(),
            'organizacion_id' => $this->organizacion_id,
            'giro' => $giroJson,
            'ciudad' => $ciudadJson,
            'estado' => $this->estado,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $this->reset(['giro', 'ciudad', 'estado']);
        $this->showCreateForm = false;
        
        session()->flash('message', '¡Configuración de extracción creada con éxito!');
    }

    public function render()
    {
        // Obtener configuraciones de extracción
        $configsQuery = DB::table('configuraciones_extraccion')
            ->join('organizaciones', 'configuraciones_extraccion.organizacion_id', '=', 'organizaciones.id')
            ->select('configuraciones_extraccion.*', 'organizaciones.nombre as organizacion_nombre');
            
        $configs = $configsQuery->orderBy('created_at', 'desc')->get();

        // Parsear giros y ciudades de JSON para mostrarlos amigables
        foreach ($configs as $c) {
            try {
                $g = json_decode($c->giro, true);
                $c->giro_parsed = is_array($g) ? implode(', ', $g) : $c->giro;
            } catch (\Exception $e) {
                $c->giro_parsed = $c->giro;
            }

            try {
                $cd = json_decode($c->ciudad, true);
                $c->ciudad_parsed = is_array($cd) ? implode(', ', $cd) : $c->ciudad;
            } catch (\Exception $e) {
                $c->ciudad_parsed = $c->ciudad;
            }
        }

        // Calcular dinámicamente combinaciones saturadas
        $historial = DB::table('historial_extracciones')
            ->where('estado', 'completado')
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('created_at', 'desc')
            ->get();

        $grouped = $historial->groupBy(function($item) {
            return $item->giro . '|' . $item->ciudad;
        });

        $saturados = [];
        foreach ($grouped as $key => $runs) {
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
                $encontrados = $run->leads_encontrados;
                $nuevos = $run->leads_nuevos;

                if ($encontrados == 0) {
                    $allSaturated = false;
                    break;
                }

                $duplicados = $encontrados - $nuevos;
                $tasa = $duplicados / $encontrados;
                if ($tasa < 0.90) {
                    $allSaturated = false;
                    break;
                }
                $totalEncontrados += $encontrados;
                $totalNuevos += $nuevos;
            }

            if ($allSaturated) {
                $parts = explode('|', $key);
                $giroName = $parts[0] ?? 'N/A';
                $ciudadName = $parts[1] ?? 'N/A';
                
                $avgTasa = ($totalEncontrados > 0) ? (($totalEncontrados - $totalNuevos) / $totalEncontrados) * 100 : 100;
                
                $saturados[] = [
                    'giro' => $giroName,
                    'ciudad' => $ciudadName,
                    'tasa_duplicados' => round($avgTasa, 1),
                    'ultima_ejecucion' => $ultimaEjecucion,
                ];
            }
        }

        // Obtener historial de extracciones recientes (últimas 10)
        $historialReciente = DB::table('historial_extracciones')
            ->leftJoin('organizaciones', 'historial_extracciones.organizacion_id', '=', 'organizaciones.id')
            ->select('historial_extracciones.*', 'organizaciones.nombre as organizacion_nombre')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return view('livewire.configurador', [
            'configs' => $configs,
            'saturados' => $saturados,
            'historialReciente' => $historialReciente,
            'organizaciones' => Auth::user()->organizaciones
        ]);
    }
}
