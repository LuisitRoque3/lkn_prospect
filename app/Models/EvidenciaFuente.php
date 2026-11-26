<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvidenciaFuente extends Model
{
    protected $table = 'evidencias_fuente';

    public const CATEGORIAS = [
        'hecho_publicado',
        'inferencia_extractor',
        'estimacion_economica',
        'necesidad_confirmada',
    ];

    protected $fillable = [
        'prospecto_id',
        'senal_id',
        'vacante_id',
        'fuente',
        'categoria_dato',
        'url_origen',
        'evidencia_textual',
        'payload_resumen',
        'hash_contenido',
        'capturada_en',
    ];

    protected $casts = [
        'payload_resumen' => 'array',
        'capturada_en' => 'datetime',
    ];

    public function empresa()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function senal()
    {
        return $this->belongsTo(SenalComercial::class, 'senal_id');
    }

    public function vacante()
    {
        return $this->belongsTo(Vacante::class, 'vacante_id');
    }
}
