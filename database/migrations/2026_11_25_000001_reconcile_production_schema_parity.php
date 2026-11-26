<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'])) {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
            return count($rows) > 0;
        }
        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $indexName) {
                    return true;
                }
            }
            return false;
        }
        return false;
    }

    public function up(): void
    {
        // 1. Paridad en configuraciones_extraccion (estado ya existía en prod pero no en migraciones)
        if (Schema::hasTable('configuraciones_extraccion')) {
            Schema::table('configuraciones_extraccion', function (Blueprint $table) {
                if (!Schema::hasColumn('configuraciones_extraccion', 'estado')) {
                    $table->boolean('estado')->default(true)->after('ciudad');
                }
            });

            if (!$this->indexExists('configuraciones_extraccion', 'configs_estado_idx')) {
                Schema::table('configuraciones_extraccion', function (Blueprint $table) {
                    $table->index('estado', 'configs_estado_idx');
                });
            }
        }

        // 2. Paridad en historial_extracciones (tipo y estado existían en prod pero no en migraciones)
        if (Schema::hasTable('historial_extracciones')) {
            Schema::table('historial_extracciones', function (Blueprint $table) {
                if (!Schema::hasColumn('historial_extracciones', 'tipo')) {
                    $table->string('tipo')->default('automatica')->after('id');
                }
                if (!Schema::hasColumn('historial_extracciones', 'estado')) {
                    $table->string('estado')->default('ejecutando')->after('leads_nuevos');
                }
            });

            if (!$this->indexExists('historial_extracciones', 'hist_org_created_at_idx')) {
                Schema::table('historial_extracciones', function (Blueprint $table) {
                    $table->index(['organizacion_id', 'created_at'], 'hist_org_created_at_idx');
                });
            }
        }

        // 3. Paridad y rendimiento en prospecto_organizacion (restaurar open_count e índice compuesto)
        if (Schema::hasTable('prospecto_organizacion')) {
            Schema::table('prospecto_organizacion', function (Blueprint $table) {
                if (!Schema::hasColumn('prospecto_organizacion', 'open_count')) {
                    $table->integer('open_count')->default(0)->after('opened_at');
                }
            });

            if (!$this->indexExists('prospecto_organizacion', 'po_org_created_at_idx')) {
                Schema::table('prospecto_organizacion', function (Blueprint $table) {
                    $table->index(['organizacion_id', 'created_at'], 'po_org_created_at_idx');
                });
            }
        }

        // 4. Índices faltantes e identidad empresarial en prospectos_master
        if (Schema::hasTable('prospectos_master')) {
            Schema::table('prospectos_master', function (Blueprint $table) {
                if (!Schema::hasColumn('prospectos_master', 'identidad_empresa_hash')) {
                    $table->string('identidad_empresa_hash', 64)->nullable()->after('empresa');
                }
            });

            if (!$this->indexExists('prospectos_master', 'master_identidad_hash_idx')) {
                Schema::table('prospectos_master', function (Blueprint $table) {
                    $table->index('identidad_empresa_hash', 'master_identidad_hash_idx');
                });
            }
            if (!$this->indexExists('prospectos_master', 'master_fuente_descubrimiento_idx')) {
                Schema::table('prospectos_master', function (Blueprint $table) {
                    $table->index('fuente_descubrimiento', 'master_fuente_descubrimiento_idx');
                });
            }
            if (!$this->indexExists('prospectos_master', 'master_vacantes_activas_idx')) {
                Schema::table('prospectos_master', function (Blueprint $table) {
                    $table->index('vacantes_activas', 'master_vacantes_activas_idx');
                });
            }
            if (!$this->indexExists('prospectos_master', 'master_telefono_fijo_idx')) {
                Schema::table('prospectos_master', function (Blueprint $table) {
                    $table->index('telefono_fijo_oficina', 'master_telefono_fijo_idx');
                });
            }
        }

        // 5. Recrear la vista prospectos_scrapping incluyendo open_count e identidad_empresa_hash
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
                po.open_count,
                po.created_at AS creado_at,
                po.updated_at AS actualizado_at,
                pm.empresa,
                pm.identidad_empresa_hash,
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

        if (Schema::hasTable('prospectos_master')) {
            if ($this->indexExists('prospectos_master', 'master_identidad_hash_idx')) {
                Schema::table('prospectos_master', fn (Blueprint $t) => $t->dropIndex('master_identidad_hash_idx'));
            }
            if ($this->indexExists('prospectos_master', 'master_fuente_descubrimiento_idx')) {
                Schema::table('prospectos_master', fn (Blueprint $t) => $t->dropIndex('master_fuente_descubrimiento_idx'));
            }
            if ($this->indexExists('prospectos_master', 'master_vacantes_activas_idx')) {
                Schema::table('prospectos_master', fn (Blueprint $t) => $t->dropIndex('master_vacantes_activas_idx'));
            }
            if ($this->indexExists('prospectos_master', 'master_telefono_fijo_idx')) {
                Schema::table('prospectos_master', fn (Blueprint $t) => $t->dropIndex('master_telefono_fijo_idx'));
            }
            if (Schema::hasColumn('prospectos_master', 'identidad_empresa_hash')) {
                Schema::table('prospectos_master', fn (Blueprint $t) => $t->dropColumn('identidad_empresa_hash'));
            }
        }

        if (Schema::hasTable('prospecto_organizacion')) {
            if ($this->indexExists('prospecto_organizacion', 'po_org_created_at_idx')) {
                try {
                    Schema::table('prospecto_organizacion', fn (Blueprint $t) => $t->dropIndex('po_org_created_at_idx'));
                } catch (\Throwable $e) {
                    // En MySQL 8.4 puede ser requerido por la FK de organizacion_id si no existe índice individual
                }
            }
            if (Schema::hasColumn('prospecto_organizacion', 'open_count')) {
                Schema::table('prospecto_organizacion', fn (Blueprint $t) => $t->dropColumn('open_count'));
            }
        }

        if (Schema::hasTable('historial_extracciones')) {
            if ($this->indexExists('historial_extracciones', 'hist_org_created_at_idx')) {
                try {
                    Schema::table('historial_extracciones', fn (Blueprint $t) => $t->dropIndex('hist_org_created_at_idx'));
                } catch (\Throwable $e) {
                    // Requerido por FK de organizacion_id en MySQL
                }
            }
        }
    }
};
