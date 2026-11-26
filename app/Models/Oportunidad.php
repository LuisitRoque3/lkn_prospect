<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Oportunidad extends Model
{
    protected $table = 'oportunidades';

    public const ETAPAS = [
        'detectado' => 'Detectado',
        'calificado' => 'Calificado',
        'contactado' => 'Contactado',
        'conversacion' => 'Conversación',
        'reunion_agendada' => 'Reunión agendada',
        'diagnostico' => 'Diagnóstico',
        'demostracion' => 'Demostración',
        'propuesta' => 'Propuesta',
        'negociacion' => 'Negociación',
        'ganado' => 'Ganado',
    ];

    public const ESTADOS_ALTERNATIVOS = [
        'en_pausa' => 'En pausa',
        'perdido' => 'Perdido',
        'descartado' => 'Descartado',
    ];

    protected $fillable = [
        'prospecto_organizacion_id',
        'organizacion_id',
        'prospecto_id',
        'contacto_principal_id',
        'owner_user_id',
        'titulo',
        'hipotesis_comercial',
        'necesidades_confirmadas',
        'estimacion_economica_mxn',
        'etapa',
        'estado_alternativo',
        'motivo_cierre',
        'proxima_accion_texto',
        'proxima_accion_en',
        'cerrada_en',
    ];

    protected $casts = [
        'estimacion_economica_mxn' => 'integer',
        'proxima_accion_en' => 'datetime',
        'cerrada_en' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Oportunidad $op) {
            if (!array_key_exists($op->etapa, self::ETAPAS)) {
                throw new InvalidArgumentException("Etapa de oportunidad inválida: {$op->etapa}");
            }
            if ($op->estado_alternativo !== null && !array_key_exists($op->estado_alternativo, self::ESTADOS_ALTERNATIVOS)) {
                throw new InvalidArgumentException("Estado alternativo inválido: {$op->estado_alternativo}");
            }

            $cuenta = DB::table('prospecto_organizacion')
                ->where('id', $op->prospecto_organizacion_id)
                ->first();

            if (!$cuenta || (int) $cuenta->organizacion_id !== (int) $op->organizacion_id || (int) $cuenta->prospecto_id !== (int) $op->prospecto_id) {
                throw new InvalidArgumentException('La cuenta comercial no corresponde a la organización o empresa indicada.');
            }

            if ($op->contacto_principal_id) {
                $contacto = Contacto::find($op->contacto_principal_id);
                if (
                    !$contacto
                    || (int) $contacto->prospecto_id !== (int) $op->prospecto_id
                    || ($contacto->organizacion_id !== null && (int) $contacto->organizacion_id !== (int) $op->organizacion_id)
                ) {
                    throw new InvalidArgumentException('El contacto principal no pertenece a la empresa u organización autorizada.');
                }
            }
        });
    }

    public function empresa()
    {
        return $this->belongsTo(ProspectoMaster::class, 'prospecto_id');
    }

    public function organizacion()
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function contactoPrincipal()
    {
        return $this->belongsTo(Contacto::class, 'contacto_principal_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function senales()
    {
        return $this->belongsToMany(SenalComercial::class, 'oportunidad_senal', 'oportunidad_id', 'senal_id')
            ->withPivot('es_principal')
            ->withTimestamps();
    }
}
