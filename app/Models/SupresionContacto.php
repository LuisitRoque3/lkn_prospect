<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupresionContacto extends Model
{
    protected $table = 'supresiones_contacto';

    public const TIPO_NO_CONTACTAR = 'no_contactar_expreso';
    public const TIPO_DESCARTADO = 'descartado_comercial';

    public const TIPOS = [
        self::TIPO_NO_CONTACTAR,
        self::TIPO_DESCARTADO,
    ];

    protected $fillable = [
        'organizacion_id',
        'prospecto_id',
        'tipo_restriccion',
        'telefono_normalizado',
        'correo_normalizado',
        'identidad_empresa_hash',
        'procedencia',
        'motivo',
        'user_id',
        'registrada_en',
    ];

    protected $casts = [
        'registrada_en' => 'datetime',
    ];

    public static function normalizarTelefono(?string $tel): ?string
    {
        if (!$tel) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $tel);
        if (!$digits) {
            return null;
        }
        if (strlen($digits) === 10) {
            return '52' . $digits;
        }
        return $digits;
    }

    public static function normalizarCorreo(?string $correo): ?string
    {
        if (!$correo) {
            return null;
        }
        $clean = strtolower(trim($correo));
        return ($clean === '' || $clean === 'n/a') ? null : $clean;
    }

    /**
     * Retorna la restricción activa de no contacto expreso para una organización, si existe.
     * Un descartado comercial no bloquea automáticamente el canal salvo solicitud expresa de no contacto.
     */
    public static function buscarBloqueoExpreso(
        int $organizacionId,
        ?string $telefono = null,
        ?string $correo = null,
        ?string $identidadHash = null,
        ?int $prospectoId = null
    ): ?self {
        $telNorm = self::normalizarTelefono($telefono);
        $correoNorm = self::normalizarCorreo($correo);

        if (!$telNorm && !$correoNorm && !$identidadHash && !$prospectoId) {
            return null;
        }

        return self::where('organizacion_id', $organizacionId)
            ->where('tipo_restriccion', self::TIPO_NO_CONTACTAR)
            ->where(function ($q) use ($telNorm, $correoNorm, $identidadHash, $prospectoId) {
                if ($telNorm) {
                    $q->orWhere('telefono_normalizado', $telNorm);
                }
                if ($correoNorm) {
                    $q->orWhere('correo_normalizado', $correoNorm);
                }
                if ($identidadHash) {
                    $q->orWhere('identidad_empresa_hash', $identidadHash);
                }
                if ($prospectoId) {
                    $q->orWhere('prospecto_id', $prospectoId);
                }
            })
            ->first();
    }
}
