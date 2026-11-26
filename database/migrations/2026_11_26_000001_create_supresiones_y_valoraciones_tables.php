<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Registro permanente de restricciones de contacto (persiste tras reinicios comerciales)
        if (!Schema::hasTable('supresiones_contacto')) {
            Schema::create('supresiones_contacto', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organizacion_id')->constrained('organizaciones')->onDelete('cascade');
                $table->unsignedBigInteger('prospecto_id')->nullable();
                // no_contactar_expreso (bloquea contacto/envío) | descartado_comercial (registro comercial)
                $table->string('tipo_restriccion', 40)->default('no_contactar_expreso');
                $table->string('telefono_normalizado', 30)->nullable();
                $table->string('correo_normalizado', 191)->nullable();
                $table->string('identidad_empresa_hash', 64)->nullable();
                $table->string('procedencia', 50)->default('crm_manual');
                $table->text('motivo')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('registrada_en')->useCurrent();
                $table->timestamps();

                $table->index(['organizacion_id', 'tipo_restriccion'], 'sup_org_tipo_idx');
                $table->index(['organizacion_id', 'telefono_normalizado'], 'sup_org_tel_idx');
                $table->index(['organizacion_id', 'correo_normalizado'], 'sup_org_correo_idx');
                $table->index(['organizacion_id', 'identidad_empresa_hash'], 'sup_org_hash_idx');
            });
        }

        // 2. Valoración privada de señales por organización (separa hechos globales de evaluación comercial privada)
        if (!Schema::hasTable('organizacion_senal_valoraciones')) {
            Schema::create('organizacion_senal_valoraciones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organizacion_id')->constrained('organizaciones')->onDelete('cascade');
                $table->foreignId('senal_id')->constrained('senales_comerciales')->onDelete('cascade');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
                $table->string('relevancia', 20)->default('media');
                $table->string('estado_evaluacion', 30)->default('pendiente');
                $table->text('nota_privada')->nullable();
                $table->timestamps();

                $table->unique(['organizacion_id', 'senal_id'], 'org_senal_val_unique');
                $table->index(['organizacion_id', 'estado_evaluacion'], 'org_senal_val_estado_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('organizacion_senal_valoraciones');
        Schema::dropIfExists('supresiones_contacto');
    }
};
