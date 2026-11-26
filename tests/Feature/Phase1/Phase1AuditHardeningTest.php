<?php

namespace Tests\Feature\Phase1;

use App\Livewire\ExpedienteEmpresa;
use App\Livewire\Prospectos;
use App\Models\Organizacion;
use App\Models\OrganizacionSenalValoracion;
use App\Models\ProspectoMaster;
use App\Models\SenalComercial;
use App\Models\SupresionContacto;
use App\Models\User;
use App\Services\CommercialResetService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class Phase1AuditHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAndUser(string $name, bool $isAdmin = false): array
    {
        $org = Organizacion::create(['nombre' => $name]);
        $user = User::factory()->create([
            'is_admin' => $isAdmin,
            'organizacion_id' => $org->id,
        ]);
        DB::table('organizacion_user')->insert([
            'user_id' => $user->id,
            'organizacion_id' => $org->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$org, $user];
    }

    public function test_middleware_blocks_writes_during_commercial_reset_lock(): void
    {
        [, $user] = $this->createOrgAndUser('Org Lock');
        $lockPath = storage_path('app/commercial_reset.lock');
        @mkdir(dirname($lockPath), 0775, true);
        file_put_contents($lockPath, json_encode(['lote' => 'lock_test']));

        try {
            $this->actingAs($user);
            // Lectura GET sigue permitida
            $this->get('/dashboard')->assertOk();
            // Escritura POST (Livewire/web) es bloqueada con 503
            $this->post('/dashboard')->assertStatus(503);
        } finally {
            @unlink($lockPath);
        }
    }

    public function test_archive_tables_block_insert_update_and_delete_while_allowing_recovery(): void
    {
        [$org] = $this->createOrgAndUser('Org Archive');
        $m = ProspectoMaster::create([
            'empresa' => 'Empresa Archivo Inmutable',
            'telefono_whatsapp' => '524421112233',
        ]);
        $relId = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $m->id,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'respondido',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(CommercialResetService::class);
        $lote = 'imm_01';
        $service->execute($lote, null, true);
        $tables = $service->archiveTableNames($lote);

        // INSERT prohibido tras poblar archivo
        try {
            DB::table($tables['master'])->insert(['empresa' => 'Inyectada']);
            $this->fail('Debió bloquearse INSERT en tabla histórica.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
        }

        // UPDATE prohibido
        try {
            DB::table($tables['master'])->where('id', $m->id)->update(['empresa' => 'Alterada']);
            $this->fail('Debió bloquearse UPDATE en tabla histórica.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
        }

        // DELETE prohibido
        try {
            DB::table($tables['master'])->where('id', $m->id)->delete();
            $this->fail('Debió bloquearse DELETE en tabla histórica.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
        }

        // Recuperación autorizada (SELECT) sigue funcionando
        $rec = $service->recoverSelective($lote, $org->id, [$relId], false);
        $this->assertSame(1, $rec['recovered_relations']);
    }

    public function test_permanent_suppression_blocks_contact_allows_public_signals_and_persists_after_reset(): void
    {
        Mail::fake();
        [$org, $user] = $this->createOrgAndUser('Org Supresion');

        $master = ProspectoMaster::create([
            'empresa' => 'Empresa Restringida SA',
            'telefono_whatsapp' => '524425556677',
            'correo_corporativo' => 'contacto@restringida.mx',
            'identidad_empresa_hash' => hash('sha256', 'restringida'),
        ]);
        $cuentaId = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $master->id,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'alfa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Un descartado_comercial NO bloquea envío expreso (distinción explícita)
        SupresionContacto::create([
            'organizacion_id' => $org->id,
            'tipo_restriccion' => SupresionContacto::TIPO_DESCARTADO,
            'telefono_normalizado' => '524425556677',
            'procedencia' => 'crm_manual',
            'motivo' => 'Sin presupuesto este trimestre',
        ]);
        $this->assertNull(SupresionContacto::buscarBloqueoExpreso($org->id, '524425556677'));

        // 2. Solicitud expresa de no contacto SÍ bloquea WhatsApp y Correo
        $this->actingAs($user);
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaId])
            ->call('registrarNoContactar', 'Pidieron no volver a escribir');

        Livewire::test(Prospectos::class)
            ->call('openWhatsappModal', $cuentaId)
            ->assertSet('showWhatsappModal', false)
            ->call('sendColdEmail', $cuentaId);

        Mail::assertNothingSent();

        // 3. Pero NO impide almacenar una señal pública sobre la empresa
        $senal = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante pública posterior',
            'hash_dedup' => hash('sha256', 'pub-sig-1'),
        ]);
        $this->assertDatabaseHas('senales_comerciales', ['id' => $senal->id]);

        // 4. La restricción permanente persiste intacta tras el reinicio comercial
        $service = app(CommercialResetService::class);
        $service->execute('sup_reset_01', null, true);

        $this->assertNotNull(
            SupresionContacto::buscarBloqueoExpreso($org->id, '524425556677', 'contacto@restringida.mx')
        );
    }

    public function test_selective_exception_recovery_and_collision_safe_rollback_preserving_post_reset_entities(): void
    {
        [$org1] = $this->createOrgAndUser('Org Principal Demo');

        // Insertar empresa de excepción sintética y otro prospecto histórico
        DB::table('prospectos_master')->insert([
            'id' => 1772,
            'empresa' => 'EMPRESA EXCEPCION DEMO',
            'director_nombre' => 'Director Excepcion Demo',
            'correo_corporativo' => '',
            'telefono_whatsapp' => '',
            'ubicacion_local' => 'Puebla, Puebla',
            'fuente_descubrimiento' => 'maps',
            'vacantes_activas' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('prospecto_organizacion')->insert([
            'id' => 1763,
            'prospecto_id' => 1772,
            'organizacion_id' => $org1->id,
            'estado_contacto' => 'respondido',
            'priority' => 'bravo',
            'tracking_uuid' => '00000000-0000-4000-8000-000000001763',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherMaster = DB::table('prospectos_master')->insertGetId([
            'empresa' => 'Empresa Histórica Descartable',
            'telefono_whatsapp' => '524429990000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('prospecto_organizacion')->insert([
            'prospecto_id' => $otherMaster,
            'organizacion_id' => $org1->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'charlie',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(CommercialResetService::class);
        $lote = 'excepcion_01';

        // 1. Reinicio comercial completo
        $service->execute($lote, null, true);
        $this->assertSame(0, DB::table('prospectos_master')->count());

        // 2. Recuperación EXCLUSIVA de la cuenta autorizada (rel_id = 1763)
        $rec = $service->recoverSelective($lote, $org1->id, [1763], false);
        $this->assertSame(1, $rec['recovered_relations']);
        $this->assertDatabaseHas('prospectos_master', ['id' => 1772, 'empresa' => 'EMPRESA EXCEPCION DEMO', 'director_nombre' => 'Director Excepcion Demo']);
        $this->assertDatabaseHas('prospecto_organizacion', ['id' => 1763, 'prospecto_id' => 1772, 'estado_contacto' => 'respondido']);

        // 3. Crear una empresa NUEVA posterior al reinicio junto con señal, contacto y oportunidad
        $newMasterId = DB::table('prospectos_master')->insertGetId([
            'empresa' => 'Empresa Nueva Post Reinicio SA',
            'telefono_whatsapp' => '524428887766',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $newCuentaId = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $newMasterId,
            'organizacion_id' => $org1->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'alfa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $postSenalId = DB::table('senales_comerciales')->insertGetId([
            'prospecto_id' => $newMasterId,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Coordinador de Flota Post Reinicio',
            'hash_dedup' => hash('sha256', 'post-reset-senal-1'),
            'vigencia_estado' => 'activa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $postContactoId = DB::table('contactos')->insertGetId([
            'prospecto_id' => $newMasterId,
            'organizacion_id' => $org1->id,
            'nombre' => 'Decisor Post Reinicio',
            'puesto' => 'Gerente de Operaciones',
            'correo' => 'decisor@postreinicio.mx',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $postOportunidadId = DB::table('oportunidades')->insertGetId([
            'prospecto_id' => $newMasterId,
            'organizacion_id' => $org1->id,
            'prospecto_organizacion_id' => $newCuentaId,
            'titulo' => 'Automatización logística post-reinicio',
            'etapa' => 'calificada',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4. Ejecutar rollback: preserva cuenta de excepción, empresa nueva y sus señales/contactos/oportunidades
        $rb = $service->rollback($lote);
        $this->assertGreaterThanOrEqual(1, $rb['preserved_existing']['prospectos_master']);
        $this->assertDatabaseHas('prospectos_master', ['id' => 1772, 'empresa' => 'EMPRESA EXCEPCION DEMO']);
        $this->assertDatabaseHas('prospecto_organizacion', ['id' => 1763, 'estado_contacto' => 'respondido']);
        $this->assertDatabaseHas('prospectos_master', ['id' => $newMasterId, 'empresa' => 'Empresa Nueva Post Reinicio SA']);
        $this->assertDatabaseHas('prospectos_master', ['empresa' => 'Empresa Histórica Descartable']);
        $this->assertDatabaseHas('senales_comerciales', ['id' => $postSenalId, 'prospecto_id' => $newMasterId]);
        $this->assertDatabaseHas('contactos', ['id' => $postContactoId, 'prospecto_id' => $newMasterId]);
        $this->assertDatabaseHas('oportunidades', ['id' => $postOportunidadId, 'prospecto_organizacion_id' => $newCuentaId]);
    }

    public function test_backup_validation_rejects_invalid_and_accepts_verified_dump(): void
    {
        $service = app(CommercialResetService::class);
        $tmpDir = sys_get_temp_dir() . '/lkn_bkp_test_' . uniqid();
        mkdir($tmpDir, 0775, true);

        try {
            // 1. Archivo arbitrario rechazado
            $badFile = $tmpDir . '/arbitrary.sql';
            file_put_contents($badFile, 'hola mundo');
            try {
                $service->verifyBackupFile($badFile);
                $this->fail('Debió rechazar un archivo arbitrario.');
            } catch (RuntimeException $e) {
                $this->assertTrue(true);
            }

            // 2. Dump gzip válido + comprobante de restauración aislada
            $goodGz = $tmpDir . '/valid.sql.gz';
            $sql = "-- MySQL dump 10.13\nCREATE TABLE prospectos_master (id INT);\nCREATE TABLE prospecto_organizacion (id INT);\n-- Dump completed on 2026-11-26\n";
            file_put_contents($goodGz, gzencode($sql));
            $sha = hash_file('sha256', $goodGz);

            // Marcador con SHA incorrecto -> rechazado
            $badMarker = $tmpDir . '/bad_marker.json';
            file_put_contents($badMarker, json_encode(['status' => 'verified', 'backup_sha256' => str_repeat('0', 64)]));
            try {
                $service->verifyBackupFile($goodGz, $sha, $badMarker);
                $this->fail('Debió rechazar marcador con SHA distinto.');
            } catch (RuntimeException $e) {
                $this->assertTrue(true);
            }

            // Marcador válido -> aceptado
            $goodMarker = $tmpDir . '/good_marker.json';
            file_put_contents($goodMarker, json_encode(['status' => 'verified', 'backup_sha256' => $sha]));
            $meta = $service->verifyBackupFile($goodGz, $sha, $goodMarker);
            $this->assertSame($sha, $meta['sha256']);
        } finally {
            array_map('unlink', glob($tmpDir . '/*') ?: []);
            @rmdir($tmpDir);
        }
    }

    public function test_global_signal_vigencia_is_admin_only_and_org_valuation_is_isolated(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A', false);
        [$orgB, $userB] = $this->createOrgAndUser('Org B', false);

        $master = ProspectoMaster::create(['empresa' => 'Empresa Compartida Señal']);
        $cuentaA = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $master->id,
            'organizacion_id' => $orgA->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cuentaB = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $master->id,
            'organizacion_id' => $orgB->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $senal = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante compartida',
            'hash_dedup' => hash('sha256', 'shared-s1'),
            'vigencia_estado' => 'activa',
        ]);

        // Usuario no-admin de Org A NO puede alterar vigencia global
        $this->actingAs($userA);
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaA])
            ->call('actualizarVigenciaSenal', $senal->id, 'expirada')
            ->assertForbidden();

        // Pero SÍ puede guardar su valoración privada sin afectar el hecho global ni a Org B
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaA])
            ->call('actualizarValoracionSenal', $senal->id, 'descartada', 'baja', 'No encaja con Org A');

        $this->assertSame('activa', $senal->fresh()->vigencia_estado);
        $this->assertDatabaseHas('organizacion_senal_valoraciones', [
            'organizacion_id' => $orgA->id,
            'senal_id' => $senal->id,
            'estado_evaluacion' => 'descartada',
        ]);

        // Org B puede valorar la misma señal de forma independiente
        $this->actingAs($userB);
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaB])
            ->call('actualizarValoracionSenal', $senal->id, 'relevante', 'alta', 'Prioridad para Org B');

        $this->assertSame(2, OrganizacionSenalValoracion::where('senal_id', $senal->id)->count());
        $this->assertSame('activa', $senal->fresh()->vigencia_estado);
    }
}
