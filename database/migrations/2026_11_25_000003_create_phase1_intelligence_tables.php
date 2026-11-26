<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Evolución aditiva de prospectos_master (entidad empresarial maestra)
        if (Schema::hasTable('prospectos_master')) {
            Schema::table('prospectos_master', function (Blueprint $table) {
                if (!Schema::hasColumn('prospectos_master', 'estado_identidad')) {
                    $table->string('estado_identidad', 30)->default('parcial')->after('identidad_empresa_hash');
                }
                if (!Schema::hasColumn('prospectos_master', 'legacy_archive_id')) {
                    $table->unsignedBigInteger('legacy_archive_id')->nullable()->after('estado_identidad');
                }
            });
        }

        // 2. senales_comerciales (hechos / eventos empresariales, 1:N sobre prospectos_master)
        if (!Schema::hasTable('senales_comerciales')) {
            Schema::create('senales_comerciales', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prospecto_id')->constrained('prospectos_master')->onDelete('cascade');
                $table->string('tipo', 50)->default('vacante_puesto_puente');
                $table->string('titulo');
                $table->text('resumen_hecho')->nullable();
                // Separación explícita: inferencias y estimaciones separadas de hechos publicados
                $table->json('inferencias_extractor')->nullable();
                $table->json('estimaciones_economicas')->nullable();
                $table->string('hash_dedup', 64);
                // Estados de vigencia: activa, pendiente_verificacion, incierta, expirada, historica
                $table->string('vigencia_estado', 30)->default('activa');
                $table->timestamp('detectada_en')->useCurrent();
                $table->timestamp('ultima_confirmacion_en')->useCurrent();
                $table->timestamps();

                $table->unique(['prospecto_id', 'hash_dedup'], 'senales_prospecto_hash_unique');
                $table->index(['prospecto_id', 'vigencia_estado'], 'senales_prospecto_vigencia_idx');
                $table->index('tipo', 'senales_tipo_idx');
                $table->index('detectada_en', 'senales_detectada_idx');
            });
        }

        // 3. vacantes (detalle estructurado de vacante ligada a una señal)
        if (!Schema::hasTable('vacantes')) {
            Schema::create('vacantes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('senal_id')->constrained('senales_comerciales')->onDelete('cascade');
                $table->foreignId('prospecto_id')->constrained('prospectos_master')->onDelete('cascade');
                $table->string('external_id', 191)->nullable();
                $table->string('portal', 50)->default('computrabajo');
                $table->string('titulo_puesto');
                $table->string('puesto_puente_categoria', 120)->nullable();
                $table->string('ciudad', 120)->nullable();
                $table->text('url_original')->nullable();
                $table->text('descripcion_disponible')->nullable();
                $table->timestamp('publicada_en')->nullable();
                $table->timestamp('primera_deteccion_en')->useCurrent();
                $table->timestamp('ultima_confirmacion_en')->useCurrent();
                $table->integer('salario_min_mxn')->nullable();
                $table->integer('salario_max_mxn')->nullable();
                $table->string('salario_periodicidad', 30)->default('desconocida');
                $table->json('erps_mencionados')->nullable();
                $table->json('actividades_manuales_detectadas')->nullable();
                $table->string('vigencia_estado', 30)->default('activa');
                $table->string('hash_dedup', 64);
                $table->timestamps();

                $table->unique(['prospecto_id', 'portal', 'hash_dedup'], 'vacantes_prospecto_portal_hash_unique');
                $table->index(['portal', 'external_id'], 'vacantes_portal_ext_idx');
                $table->index(['prospecto_id', 'vigencia_estado'], 'vacantes_prospecto_vigencia_idx');
            });
        }

        // 4. evidencias_fuente (historial append-only de evidencias por señal/vacante/empresa)
        if (!Schema::hasTable('evidencias_fuente')) {
            Schema::create('evidencias_fuente', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prospecto_id')->constrained('prospectos_master')->onDelete('cascade');
                $table->foreignId('senal_id')->nullable()->constrained('senales_comerciales')->onDelete('cascade');
                $table->foreignId('vacante_id')->nullable()->constrained('vacantes')->onDelete('cascade');
                $table->string('fuente', 50);
                // hecho_publicado | inferencia_extractor | estimacion_economica | necesidad_confirmada
                $table->string('categoria_dato', 40)->default('hecho_publicado');
                $table->text('url_origen')->nullable();
                $table->text('evidencia_textual')->nullable();
                $table->json('payload_resumen')->nullable();
                $table->string('hash_contenido', 64)->nullable();
                $table->timestamp('capturada_en')->useCurrent();
                $table->timestamps();

                $table->index(['prospecto_id', 'senal_id'], 'evidencias_prospecto_senal_idx');
                $table->index(['vacante_id', 'hash_contenido'], 'evidencias_vacante_hash_idx');
                $table->index('categoria_dato', 'evidencias_categoria_idx');
            });
        }

        // 5. contactos (públicos con organizacion_id NULL o privados por organización)
        if (!Schema::hasTable('contactos')) {
            Schema::create('contactos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prospecto_id')->constrained('prospectos_master')->onDelete('cascade');
                $table->unsignedBigInteger('organizacion_id')->nullable();
                $table->foreign('organizacion_id')->references('id')->on('organizaciones')->onDelete('cascade');
                $table->string('nombre');
                $table->string('puesto')->nullable();
                $table->string('nivel_decision', 40)->default('desconocido');
                $table->string('telefono_whatsapp')->nullable();
                $table->boolean('tiene_whatsapp')->nullable();
                $table->string('telefono_fijo')->nullable();
                $table->string('correo')->nullable();
                $table->string('linkedin_url')->nullable();
                $table->boolean('es_principal')->default(false);
                $table->boolean('no_contactar')->default(false);
                $table->string('fuente', 50)->default('manual');
                $table->timestamps();

                $table->index(['prospecto_id', 'organizacion_id'], 'contactos_prospecto_org_idx');
                $table->index('telefono_whatsapp', 'contactos_telefono_wa_idx');
            });
        }

        // 6. oportunidades (inteligencia comercial privada por organización)
        if (!Schema::hasTable('oportunidades')) {
            Schema::create('oportunidades', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prospecto_organizacion_id')->constrained('prospecto_organizacion')->onDelete('cascade');
                $table->foreignId('organizacion_id')->constrained('organizaciones')->onDelete('cascade');
                $table->foreignId('prospecto_id')->constrained('prospectos_master')->onDelete('cascade');
                $table->unsignedBigInteger('contacto_principal_id')->nullable();
                $table->foreign('contacto_principal_id')->references('id')->on('contactos')->onDelete('set null');
                $table->unsignedBigInteger('owner_user_id')->nullable();
                $table->foreign('owner_user_id')->references('id')->on('users')->onDelete('set null');
                $table->string('titulo');
                $table->text('hipotesis_comercial')->nullable();
                $table->text('necesidades_confirmadas')->nullable();
                $table->integer('estimacion_economica_mxn')->nullable();
                // Pipeline: detectado, calificado, contactado, conversacion, reunion_agendada, diagnostico, demostracion, propuesta, negociacion, ganado
                $table->string('etapa', 40)->default('detectado');
                // Estados alternativos: en_pausa, perdido, descartado (null si activa en pipeline)
                $table->string('estado_alternativo', 30)->nullable();
                $table->text('motivo_cierre')->nullable();
                $table->string('proxima_accion_texto')->nullable();
                $table->timestamp('proxima_accion_en')->nullable();
                $table->timestamp('cerrada_en')->nullable();
                $table->timestamps();

                $table->index(['organizacion_id', 'etapa'], 'oportunidades_org_etapa_idx');
                $table->index(['organizacion_id', 'prospecto_id'], 'oportunidades_org_prospecto_idx');
                $table->index(['organizacion_id', 'proxima_accion_en'], 'oportunidades_org_proxima_idx');
            });
        }

        // 7. oportunidad_senal (N:M — una oportunidad puede fundamentarse en múltiples señales)
        if (!Schema::hasTable('oportunidad_senal')) {
            Schema::create('oportunidad_senal', function (Blueprint $table) {
                $table->id();
                $table->foreignId('oportunidad_id')->constrained('oportunidades')->onDelete('cascade');
                $table->foreignId('senal_id')->constrained('senales_comerciales')->onDelete('cascade');
                $table->boolean('es_principal')->default(false);
                $table->timestamps();

                $table->unique(['oportunidad_id', 'senal_id'], 'oportunidad_senal_unique');
            });
        }

        // Actualizar vista prospectos_scrapping para exponer estado_identidad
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
                pm.estado_identidad,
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
        Schema::dropIfExists('oportunidad_senal');
        Schema::dropIfExists('oportunidades');
        Schema::dropIfExists('contactos');
        Schema::dropIfExists('evidencias_fuente');
        Schema::dropIfExists('vacantes');
        Schema::dropIfExists('senales_comerciales');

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

        if (Schema::hasTable('prospectos_master')) {
            Schema::table('prospectos_master', function (Blueprint $table) {
                if (Schema::hasColumn('prospectos_master', 'legacy_archive_id')) {
                    $table->dropColumn('legacy_archive_id');
                }
                if (Schema::hasColumn('prospectos_master', 'estado_identidad')) {
                    $table->dropColumn('estado_identidad');
                }
            });
        }
    }
};
