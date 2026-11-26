<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contacto extends Model
{
    protected $table = 'contactos';

    public const NIVELES_DECISION = [
        'decisor_operativo',
        'direccion',
        'compras',
        'rrhh',
        'desconocido',
    ];

    protected $fillable = [
        'prospecto_id',
        'organizacion_id',
        'nombre',
        'puesto',
        'nivel_decision',
        'telefono_whatsapp',
        'tiene_whatsapp',
        'telefono_fijo',
        'correo',
        'linkedin_url',
        'es_principal',
        'no_contactar',
        'fuente',
    ];

    protected $casts = [
        'tiene_whatsapp' => 'boolean',
        'es_principal' => 'boolean',
        'no_contactar' => 'boolean',
    ];

    public function empresa()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function organizacion()
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }
}
