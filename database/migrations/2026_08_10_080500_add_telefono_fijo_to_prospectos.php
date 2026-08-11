<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Añadir la columna a prospectos_master
        Schema::table('prospectos_master', function (Blueprint $table) {
            if (!Schema::hasColumn('prospectos_master', 'telefono_fijo_oficina')) {
                $table->string('telefono_fijo_oficina')->nullable()->after('telefono_whatsapp');
            }
        });

        // 2. Recrear la vista de compatibilidad incluyendo la nueva columna
        DB::statement('DROP VIEW IF EXISTS prospectos_scrapping');
        
        DB::statement("CREATE VIEW prospectos_scrapping AS 
            SELECT 
                po.id,
                po.prospecto_id,
                po.organizacion_id,
                po.user_id,
                po.estado_contacto,
                po.priority,
                po.tracking_uuid,
                po.opened_at,
                po.created_at AS creado_at,
                po.updated_at AS actualizado_at,
                pm.empresa,
                pm.director_nombre,
                pm.correo_corporativo,
                pm.telefono_whatsapp,
                pm.telefono_fijo_oficina,
                pm.tiene_whatsapp,
                pm.fuente_descubrimiento,
                pm.vacantes_activas,
                pm.puestos_buscados,
                pm.tamano_empresa,
                pm.origen_detalles,
                pm.tamano_estimado,
                pm.ubicacion_local,
                pm.url_origen,
                pm.giro_negocio
            FROM prospecto_organizacion po
            JOIN prospectos_master pm ON po.prospecto_id = pm.id");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS prospectos_scrapping');

        DB::statement("CREATE VIEW prospectos_scrapping AS 
            SELECT 
                po.id,
                po.prospecto_id,
                po.organizacion_id,
                po.user_id,
                po.estado_contacto,
                po.priority,
                po.tracking_uuid,
                po.opened_at,
                po.created_at AS creado_at,
                po.updated_at AS actualizado_at,
                pm.empresa,
                pm.director_nombre,
                pm.correo_corporativo,
                pm.telefono_whatsapp,
                pm.tiene_whatsapp,
                pm.fuente_descubrimiento,
                pm.vacantes_activas,
                pm.puestos_buscados,
                pm.tamano_empresa,
                pm.origen_detalles,
                pm.tamano_estimado,
                pm.ubicacion_local,
                pm.url_origen,
                pm.giro_negocio
            FROM prospecto_organizacion po
            JOIN prospectos_master pm ON po.prospecto_id = pm.id");

        Schema::table('prospectos_master', function (Blueprint $table) {
            if (Schema::hasColumn('prospectos_master', 'telefono_fijo_oficina')) {
                $table->dropColumn('telefono_fijo_oficina');
            }
        });
    }
};
