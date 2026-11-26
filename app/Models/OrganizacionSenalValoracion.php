<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrganizacionSenalValoracion extends Model
{
    protected $table = 'organizacion_senal_valoraciones';

    public const RELEVANCIAS = ['alta', 'media', 'baja', 'descartada'];
    public const ESTADOS_EVALUACION = ['pendiente', 'relevante', 'en_seguimiento', 'descartada', 'historica'];

    protected $fillable = [
        'organizacion_id',
        'senal_id',
        'user_id',
        'relevancia',
        'estado_evaluacion',
        'nota_privada',
    ];

    public function organizacion()
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function senal()
    {
        return $this->belongsTo(SenalComercial::class, 'senal_id');
    }
}
