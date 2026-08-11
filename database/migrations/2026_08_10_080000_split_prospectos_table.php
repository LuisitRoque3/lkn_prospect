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
        // 1. Crear la tabla prospectos_master
        if (!Schema::hasTable('prospectos_master')) {
            Schema::create('prospectos_master', function (Blueprint $table) {
                $table->id();
                $table->string('empresa')->nullable();
                $table->string('director_nombre')->nullable();
                $table->string('correo_corporativo')->nullable();
                $table->string('telefono_whatsapp')->nullable();
                $table->boolean('tiene_whatsapp')->nullable()->default(null);
                $table->string('fuente_descubrimiento')->nullable()->default('maps');
                $table->integer('vacantes_activas')->default(0);
                $table->text('puestos_buscados')->nullable();
                $table->string('tamano_empresa')->nullable();
                $table->text('origen_detalles')->nullable();
                $table->string('tamano_estimado')->nullable();
                $table->string('ubicacion_local')->nullable();
                $table->string('url_origen')->nullable();
                $table->string('giro_negocio')->nullable();
                $table->timestamps();

                $table->unique('telefono_whatsapp', 'master_telefono_whatsapp_unique');
                $table->index('giro_negocio', 'master_giro_negocio_idx');
            });
        }

        // 2. Crear la tabla pivote prospecto_organizacion
        if (!Schema::hasTable('prospecto_organizacion')) {
            Schema::create('prospecto_organizacion', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('prospecto_id');
                $table->unsignedBigInteger('organizacion_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('estado_contacto')->nullable()->default('Nuevo');
                $table->string('priority')->nullable()->default('charlie');
                $table->string('tracking_uuid')->nullable();
                $table->timestamp('opened_at')->nullable();
                $table->timestamps();

                $table->foreign('prospecto_id')->references('id')->on('prospectos_master')->onDelete('cascade');
                $table->foreign('organizacion_id')->references('id')->on('organizaciones')->onDelete('cascade');
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');

                $table->unique(['prospecto_id', 'organizacion_id'], 'prospecto_org_unique');
                $table->unique('tracking_uuid', 'po_tracking_uuid_unique');
                
                $table->index('estado_contacto', 'po_estado_contacto_idx');
                $table->index('priority', 'po_priority_idx');
            });
        }

        // 3. Migrar los datos existentes
        if (Schema::hasTable('prospectos_scrapping') && !Schema::hasTable('prospectos_scrapping_old')) {
            $rows = DB::table('prospectos_scrapping')->get();

            // Agrupar por teléfono
            $grouped = $rows->groupBy('telefono_whatsapp');

            foreach ($grouped as $phone => $records) {
                // Si el teléfono está vacío o nulo, le generamos un ID/temporal único o lo agrupamos temporalmente
                if (empty($phone)) {
                    continue;
                }

                // Usamos el primer registro para llenar los datos maestros
                $first = $records->first();

                // Insertar en prospectos_master
                $masterId = DB::table('prospectos_master')->insertGetId([
                    'empresa' => $first->empresa,
                    'director_nombre' => $first->director_nombre,
                    'correo_corporativo' => $first->correo_corporativo,
                    'telefono_whatsapp' => $phone,
                    'tiene_whatsapp' => $first->tiene_whatsapp ?? null,
                    'fuente_descubrimiento' => $first->fuente_descubrimiento ?? 'maps',
                    'vacantes_activas' => $first->vacantes_activas ?? 0,
                    'puestos_buscados' => $first->puestos_buscados ?? null,
                    'tamano_empresa' => $first->tamano_empresa ?? null,
                    'origen_detalles' => $first->origen_detalles ?? null,
                    'tamano_estimado' => $first->tamano_estimado ?? null,
                    'ubicacion_local' => $first->ubicacion_local ?? null,
                    'url_origen' => $first->url_origen ?? null,
                    'giro_negocio' => $first->giro_negocio ?? null,
                    'created_at' => $first->creado_at ?? now(),
                    'updated_at' => $first->actualizado_at ?? now()
                ]);

                // Insertar las relaciones correspondientes
                foreach ($records as $r) {
                    // Evitar duplicados de la misma organización para el mismo prospecto
                    $exists = DB::table('prospecto_organizacion')
                        ->where('prospecto_id', $masterId)
                        ->where('organizacion_id', $r->organizacion_id)
                        ->exists();

                    if (!$exists) {
                        DB::table('prospecto_organizacion')->insert([
                            'prospecto_id' => $masterId,
                            'organizacion_id' => $r->organizacion_id,
                            'user_id' => $r->user_id,
                            'estado_contacto' => $r->estado_contacto ?? 'Nuevo',
                            'priority' => $r->priority ?? 'charlie',
                            'tracking_uuid' => $r->tracking_uuid ?? null,
                            'opened_at' => $r->opened_at ?? null,
                            'created_at' => $r->creado_at ?? now(),
                            'updated_at' => $r->actualizado_at ?? now()
                        ]);
                    }
                }
            }

            // 4. Renombrar la tabla original para respaldo y crear vista de compatibilidad
            Schema::rename('prospectos_scrapping', 'prospectos_scrapping_old');

            // Crear la vista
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
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS prospectos_scrapping');
        
        if (Schema::hasTable('prospectos_scrapping_old')) {
            Schema::rename('prospectos_scrapping_old', 'prospectos_scrapping');
        }

        Schema::dropIfExists('prospecto_organizacion');
        Schema::dropIfExists('prospectos_master');
    }
};
