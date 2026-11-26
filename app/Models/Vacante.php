<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vacante extends Model
{
    protected $table = 'vacantes';

    public const PERIODICIDADES = [
        'mensual',
        'quincenal',
        'semanal',
        'anual',
        'desconocida',
    ];

    protected $fillable = [
        'senal_id',
        'prospecto_id',
        'external_id',
        'portal',
        'titulo_puesto',
        'puesto_puente_categoria',
        'ciudad',
        'url_original',
        'descripcion_disponible',
        'publicada_en',
        'primera_deteccion_en',
        'ultima_confirmacion_en',
        'salario_min_mxn',
        'salario_max_mxn',
        'salario_periodicidad',
        'erps_mencionados',
        'actividades_manuales_detectadas',
        'vigencia_estado',
        'hash_dedup',
    ];

    protected $casts = [
        'publicada_en' => 'datetime',
        'primera_deteccion_en' => 'datetime',
        'ultima_confirmacion_en' => 'datetime',
        'salario_min_mxn' => 'integer',
        'salario_max_mxn' => 'integer',
        'erps_mencionados' => 'array',
        'actividades_manuales_detectadas' => 'array',
    ];

    public function senal()
    {
        return $this->belongsTo(SenalComercial::class, 'senal_id');
    }

    public function empresa()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function evidencias()
    {
        return $this->hasMany(EvidenciaFuente::class, 'vacante_id');
    }
}
