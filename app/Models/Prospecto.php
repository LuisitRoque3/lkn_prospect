<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prospecto extends Model
{
    protected $table = 'prospecto_organizacion';
    protected $guarded = [];

    const CREATED_AT = 'created_at';
    const UPDATED_AT = 'updated_at';

    protected $casts = [
        'opened_at' => 'datetime',
    ];

    public function master()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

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
        
        $empresa = urlencode($this->empresa);
        $mensaje = "Hola, me comunico de Locknode. He analizado el crecimiento operativo de {$empresa} y me gustaría compartirles nuestro modelo de control. ¿Con quién podría rebotar esto brevemente?";
        return "https://wa.me/{$phone}?text={$mensaje}";
    }

    public function organizacion()
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    // --- DELEGACIÓN MÁGICA PARA MANTENER COMPATIBILIDAD CON VISTAS/CONTROLADORES ---

    protected static $masterFields = [
        'empresa', 'director_nombre', 'correo_corporativo', 'telefono_whatsapp', 'telefono_fijo_oficina',
        'tiene_whatsapp', 'fuente_descubrimiento', 'vacantes_activas', 'puestos_buscados', 
        'tamano_empresa', 'origen_detalles', 'tamano_estimado', 'ubicacion_local', 
        'url_origen', 'giro_negocio'
    ];

    public function getAttribute($key)
    {
        if (in_array($key, self::$masterFields)) {
            // Cargar relación si no está cargada
            if (!$this->relationLoaded('master')) {
                $this->load('master');
            }
            return $this->master ? $this->master->getAttribute($key) : null;
        }
        return parent::getAttribute($key);
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, self::$masterFields)) {
            if (!$this->relationLoaded('master') || !$this->master) {
                $this->setRelation('master', $this->prospecto_id ? ProspectoMaster::find($this->prospecto_id) : new ProspectoMaster());
            }
            if (!$this->master) {
                $this->setRelation('master', new ProspectoMaster());
            }
            $this->master->setAttribute($key, $value);
            return $this;
        }
        return parent::setAttribute($key, $value);
    }

    public function save(array $options = [])
    {
        if (!$this->prospecto_id && (!$this->relationLoaded('master') || !$this->master)) {
            $this->setRelation('master', new ProspectoMaster());
        }

        if ($this->master && $this->master->isDirty()) {
            $phone = $this->master->telefono_whatsapp;
            if ($phone) {
                $existingMaster = ProspectoMaster::where('telefono_whatsapp', $phone)->first();
                if ($existingMaster) {
                    $existingMaster->fill(array_filter($this->master->toArray(), function($val) {
                        return $val !== null;
                    }));
                    $existingMaster->save();
                    $this->prospecto_id = $existingMaster->id;
                    $this->setRelation('master', $existingMaster);
                } else {
                    $this->master->save();
                    $this->prospecto_id = $this->master->id;
                }
            } else {
                $this->master->save();
                $this->prospecto_id = $this->master->id;
            }
        }
        return parent::save($options);
    }
}
