<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Prospecto extends Model
{
    protected $table = 'prospectos_scrapping';
    protected $guarded = [];

    const CREATED_AT = 'creado_at';
    const UPDATED_AT = 'actualizado_at';

    protected $casts = [
        'opened_at' => 'datetime',
        'open_count' => 'integer',
    ];

    public function getCleanPhoneAttribute()
    {
        $phone = $this->telefono_whatsapp;
        if (empty($phone)) return null;
        $numero = preg_replace('/[^0-9]/', '', $phone);
        if (strlen($numero) == 10) {
            $numero = '52' . $numero;
        }
        return $numero;
    }

    public function getWhatsappUrlAttribute()
    {
        $phone = $this->clean_phone;
        if (!$phone) return '#';
        
        $empresa = $this->empresa;
        if ($this->vacantes_activas && !empty($this->puestos_buscados) && $this->puestos_buscados !== 'N/A') {
            $puesto = $this->puestos_buscados;
            $mensaje = "Hola, vi que en {$empresa} están buscando personal para la vacante de {$puesto}. ¿Sigue disponible? Me gustaría presentarte una solución de control operativo para tu equipo.";
        } else {
            $mensaje = "Hola, me comunico de Locknode. He analizado el crecimiento operativo de {$empresa} y me gustaría compartirles nuestro modelo de control. ¿Con quién podría rebotar esto brevemente?";
        }
        return "https://wa.me/{$phone}?text=" . urlencode($mensaje);
    }

    public function master()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function organizacion()
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function senales()
    {
        return $this->hasMany(SenalComercial::class, 'prospecto_id', 'prospecto_id');
    }

    public function oportunidades()
    {
        return $this->hasMany(Oportunidad::class, 'prospecto_organizacion_id', 'id');
    }

    // --- REESCRITURA DE GUARDADO PARA LA VISTA COMPUESTA (SELECT DE LECTURA) ---

    public function save(array $options = [])
    {
        // Campos que pertenecen a la tabla maestra (prospectos_master)
        $masterFields = [
            'empresa', 'identidad_empresa_hash', 'estado_identidad', 'director_nombre', 'correo_corporativo', 'telefono_whatsapp', 'telefono_fijo_oficina',
            'tiene_whatsapp', 'fuente_descubrimiento', 'vacantes_activas', 'puestos_buscados',
            'tamano_empresa', 'origen_detalles', 'tamano_estimado', 'ubicacion_local',
            'url_origen', 'giro_negocio'
        ];

        $skipMasterUpdate = (bool) ($options['skip_master_update'] ?? false);

        $attributes = $this->getAttributes();

        // Extraer datos para la tabla maestra y normalizar cadenas vacías a NULL
        // (evita colisiones en el índice único de telefono_whatsapp con '')
        $masterData = array_intersect_key($attributes, array_flip($masterFields));
        foreach (['telefono_whatsapp', 'telefono_fijo_oficina', 'correo_corporativo', 'ubicacion_local', 'director_nombre', 'url_origen', 'giro_negocio'] as $nullableCol) {
            if (array_key_exists($nullableCol, $masterData) && is_string($masterData[$nullableCol]) && trim($masterData[$nullableCol]) === '') {
                $masterData[$nullableCol] = null;
            }
        }
        
        // Extraer datos para la relación pivote
        $pivotData = array_diff_key($attributes, array_flip($masterFields));
        unset($pivotData['id']); // El ID de la relación es auto-incremental

        // Mapear campos de timestamps si existen
        if (isset($pivotData['creado_at'])) {
            $pivotData['created_at'] = $pivotData['creado_at'];
            unset($pivotData['creado_at']);
        }
        if (isset($pivotData['actualizado_at'])) {
            $pivotData['updated_at'] = $pivotData['actualizado_at'];
            unset($pivotData['actualizado_at']);
        }

        DB::transaction(function () use ($masterData, &$pivotData, $skipMasterUpdate) {
            $phone = $masterData['telefono_whatsapp'] ?? null;
            $masterId = $this->prospecto_id ?? null;

            if (!$masterId && $phone) {
                // Intentar buscar si ya existe por teléfono para evitar duplicar en maestra
                $master = DB::table('prospectos_master')->where('telefono_whatsapp', $phone)->first();
                if ($master) {
                    $masterId = $master->id;
                }
            }

            if ($masterId) {
                // Actualizar master existente solo si no está protegido por compartición entre orgs
                if (!$skipMasterUpdate && !empty($masterData)) {
                    DB::table('prospectos_master')->where('id', $masterId)->update(array_merge($masterData, ['updated_at' => now()]));
                }
            } else {
                // Insertar nuevo master
                $masterId = DB::table('prospectos_master')->insertGetId(array_merge($masterData, [
                    'created_at' => now(),
                    'updated_at' => now()
                ]));
            }

            $pivotData['prospecto_id'] = $masterId;

            // Insertar o actualizar la relación pivote
            if ($this->exists) {
                DB::table('prospecto_organizacion')->where('id', $this->id)->update(array_merge($pivotData, ['updated_at' => now()]));
            } else {
                // Intentar buscar si ya existe una relación de esta organización para evitar duplicado
                $orgId = $pivotData['organizacion_id'] ?? null;
                $existingRelation = null;
                
                if ($orgId) {
                    $existingRelation = DB::table('prospecto_organizacion')
                        ->where('prospecto_id', $masterId)
                        ->where('organizacion_id', $orgId)
                        ->first();
                }

                if ($existingRelation) {
                    DB::table('prospecto_organizacion')->where('id', $existingRelation->id)->update(array_merge($pivotData, ['updated_at' => now()]));
                    $this->setAttribute('id', $existingRelation->id);
                } else {
                    $pivotId = DB::table('prospecto_organizacion')->insertGetId(array_merge($pivotData, [
                        'created_at' => now(),
                        'updated_at' => now()
                    ]));
                    $this->setAttribute('id', $pivotId);
                }
            }
        });

        // Marcar el estado del modelo para Eloquent
        $this->exists = true;
        $this->syncOriginal();
        
        return true;
    }
}
