<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SenalComercial extends Model
{
    protected $table = 'senales_comerciales';

    public const ESTADOS_VIGENCIA = [
        'activa',
        'pendiente_verificacion',
        'incierta',
        'expirada',
        'historica',
    ];

    public const TIPOS = [
        'vacante_puesto_puente',
        'dolor_manual',
        'erp_detectado',
        'expansion',
        'denue_registro',
        'manual',
    ];

    protected $fillable = [
        'prospecto_id',
        'tipo',
        'titulo',
        'resumen_hecho',
        'inferencias_extractor',
        'estimaciones_economicas',
        'hash_dedup',
        'vigencia_estado',
        'detectada_en',
        'ultima_confirmacion_en',
    ];

    protected $casts = [
        'inferencias_extractor' => 'array',
        'estimaciones_economicas' => 'array',
        'detectada_en' => 'datetime',
        'ultima_confirmacion_en' => 'datetime',
    ];

    public function empresa()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function vacante()
    {
        return $this->hasOne(Vacante::class, 'senal_id');
    }

    public function evidencias()
    {
        return $this->hasMany(EvidenciaFuente::class, 'senal_id');
    }

    public function oportunidades()
    {
        return $this->belongsToMany(Oportunidad::class, 'oportunidad_senal', 'senal_id', 'oportunidad_id')
            ->withPivot('es_principal')
            ->withTimestamps();
    }
}
