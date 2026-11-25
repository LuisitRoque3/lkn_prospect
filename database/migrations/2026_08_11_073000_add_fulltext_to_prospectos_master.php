<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (in_array(\Illuminate\Support\Facades\DB::getDriverName(), ['mysql', 'mariadb'])) {
            Schema::table('prospectos_master', function (Blueprint $table) {
                // Añadir índice FULLTEXT para búsquedas de texto optimizadas en la tabla maestra
                $table->fullText(['empresa', 'director_nombre'], 'master_search_fulltext');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(\Illuminate\Support\Facades\DB::getDriverName(), ['mysql', 'mariadb'])) {
            Schema::table('prospectos_master', function (Blueprint $table) {
                $table->dropFullText('master_search_fulltext');
            });
        }
    }
};
