<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProspectoMaster extends Model
{
    protected $table = 'prospectos_master';
    protected $guarded = [];

    public const ESTADOS_IDENTIDAD = [
        'verificada',
        'parcial',
        'no_verificada',
    ];

    public function relaciones()
    {
        return $this->hasMany(Prospecto::class, 'prospecto_id');
    }

    public function senales()
    {
        return $this->hasMany(SenalComercial::class, 'prospecto_id');
    }

    public function vacantes()
    {
        return $this->hasMany(Vacante::class, 'prospecto_id');
    }

    public function evidencias()
    {
        return $this->hasMany(EvidenciaFuente::class, 'prospecto_id');
    }

    public function contactos()
    {
        return $this->hasMany(Contacto::class, 'prospecto_id');
    }

    public function oportunidades()
    {
        return $this->hasMany(Oportunidad::class, 'prospecto_id');
    }
}
