<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evidencias_fuente')) {
            Schema::table('evidencias_fuente', function (Blueprint $table) {
                $table->unique(['prospecto_id', 'senal_id', 'hash_contenido'], 'evidencias_prospecto_senal_hash_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('evidencias_fuente')) {
            try {
                Schema::table('evidencias_fuente', function (Blueprint $table) {
                    $table->dropUnique('evidencias_prospecto_senal_hash_unique');
                });
            } catch (\Throwable $e) {
                // Índice ya inexistente o requerido por restricción
            }
        }
    }
};
