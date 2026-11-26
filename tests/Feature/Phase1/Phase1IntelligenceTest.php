<?php

namespace Tests\Feature\Phase1;

use App\Livewire\ExpedienteEmpresa;
use App\Models\Contacto;
use App\Models\EvidenciaFuente;
use App\Models\Oportunidad;
use App\Models\Organizacion;
use App\Models\PlantillaWhatsapp;
use App\Models\ProspectoMaster;
use App\Models\SenalComercial;
use App\Models\User;
use App\Models\Vacante;
use App\Services\CommercialResetService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class Phase1IntelligenceTest extends TestCase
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

    private function createCompanyAndAccount(Organizacion $org, array $masterOverrides = [], array $relOverrides = []): array
    {
        $master = ProspectoMaster::create(array_merge([
            'empresa' => 'Industrias Norte SA de CV',
            'estado_identidad' => 'verificada',
            'ubicacion_local' => 'Monterrey, NL',
            'url_origen' => 'industriasnorte.mx',
            'giro_negocio' => 'transporte y logística',
            'fuente_descubrimiento' => 'empleo',
            'vacantes_activas' => 1,
        ], $masterOverrides));

        $cuentaId = DB::table('prospecto_organizacion')->insertGetId(array_merge([
            'prospecto_id' => $master->id,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ], $relOverrides));

        return [$master, $cuentaId];
    }

    public function test_existing_company_can_generate_multiple_vacancies_without_duplicating_master(): void
    {
        [$org] = $this->createOrgAndUser('Org 1');
        [$master] = $this->createCompanyAndAccount($org);

        $s1 = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante: Controlador de inventarios',
            'hash_dedup' => hash('sha256', 'v1'),
            'vigencia_estado' => 'activa',
        ]);
        Vacante::create([
            'senal_id' => $s1->id,
            'prospecto_id' => $master->id,
            'portal' => 'computrabajo',
            'external_id' => 'EXT001',
            'titulo_puesto' => 'Controlador de inventarios',
            'salario_min_mxn' => 14000,
            'salario_periodicidad' => 'mensual',
            'hash_dedup' => hash('sha256', 'v1'),
        ]);

        $s2 = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante: Analista de cobranza',
            'hash_dedup' => hash('sha256', 'v2'),
            'vigencia_estado' => 'activa',
        ]);
        Vacante::create([
            'senal_id' => $s2->id,
            'prospecto_id' => $master->id,
            'portal' => 'computrabajo',
            'external_id' => 'EXT002',
            'titulo_puesto' => 'Analista de cobranza',
            'salario_min_mxn' => 9500,
            'salario_periodicidad' => 'mensual',
            'hash_dedup' => hash('sha256', 'v2'),
        ]);

        $this->assertSame(1, ProspectoMaster::count());
        $this->assertSame(2, $master->senales()->count());
        $this->assertSame(2, $master->vacantes()->count());
    }

    public function test_company_without_phone_preserves_signals_and_historical_evidences(): void
    {
        [$org] = $this->createOrgAndUser('Org 1');
        [$master] = $this->createCompanyAndAccount($org, [
            'telefono_whatsapp' => null,
            'telefono_fijo_oficina' => null,
            'identidad_empresa_hash' => hash('sha256', 'sin-tel'),
        ]);

        $senal = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante: Auxiliar de compras',
            'hash_dedup' => hash('sha256', 'vac-sin-tel'),
            'vigencia_estado' => 'activa',
        ]);

        EvidenciaFuente::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'fuente' => 'computrabajo',
            'categoria_dato' => 'hecho_publicado',
            'evidencia_textual' => 'Versión 1: manejo de Excel y tablas dinámicas',
            'hash_contenido' => hash('sha256', 'ev-v1'),
        ]);

        // Actualización de la señal + nueva evidencia NO elimina la evidencia histórica
        $senal->update(['ultima_confirmacion_en' => now()->addDay()]);
        EvidenciaFuente::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'fuente' => 'computrabajo',
            'categoria_dato' => 'hecho_publicado',
            'evidencia_textual' => 'Versión 2: manejo de SAP y conciliación diaria',
            'hash_contenido' => hash('sha256', 'ev-v2'),
        ]);

        $this->assertNull($master->telefono_whatsapp);
        $this->assertSame(2, $senal->evidencias()->count());
    }

    public function test_opportunity_links_multiple_signals_and_enforces_pipeline_and_org_isolation(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A');
        [$orgB] = $this->createOrgAndUser('Org B');

        [$master, $cuentaA] = $this->createCompanyAndAccount($orgA);
        $cuentaB = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $master->id,
            'organizacion_id' => $orgB->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'charlie',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $s1 = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Señal 1',
            'hash_dedup' => hash('sha256', 's1'),
        ]);
        $s2 = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'erp_detectado',
            'titulo' => 'Señal 2',
            'hash_dedup' => hash('sha256', 's2'),
        ]);

        $contactoPrivadoB = Contacto::create([
            'prospecto_id' => $master->id,
            'organizacion_id' => $orgB->id,
            'nombre' => 'Contacto Privado Org B',
        ]);

        // Oportunidad de Org A NO puede asociar contacto privado de Org B
        try {
            Oportunidad::create([
                'prospecto_organizacion_id' => $cuentaA,
                'organizacion_id' => $orgA->id,
                'prospecto_id' => $master->id,
                'contacto_principal_id' => $contactoPrivadoB->id,
                'owner_user_id' => $userA->id,
                'titulo' => 'Intento cruzado',
                'etapa' => 'detectado',
            ]);
            $this->fail('Debió bloquearse contacto privado de otra organización.');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue(true);
        }

        // Oportunidad válida de Org A vinculada a 2 señales
        $opA = Oportunidad::create([
            'prospecto_organizacion_id' => $cuentaA,
            'organizacion_id' => $orgA->id,
            'prospecto_id' => $master->id,
            'owner_user_id' => $userA->id,
            'titulo' => 'Control operativo inventarios',
            'hipotesis_comercial' => 'Cruzan inventarios manualmente en Excel',
            'etapa' => 'calificado',
        ]);
        $opA->senales()->attach([$s1->id => ['es_principal' => true], $s2->id => ['es_principal' => false]]);
        $this->assertSame(2, $opA->senales()->count());

        // Org A no puede acceder al expediente de la cuenta de Org B
        $this->actingAs($userA);
        $this->get(route('empresas.expediente', $cuentaB))->assertForbidden();
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaB])->assertForbidden();
    }

    public function test_expediente_allows_manual_registration_of_signals_contacts_and_opportunities(): void
    {
        [$org, $user] = $this->createOrgAndUser('Org Locknode');
        [$master, $cuentaId] = $this->createCompanyAndAccount($org);

        $this->actingAs($user);

        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaId])
            ->assertOk()
            ->assertSee($master->empresa)
            ->set('senalTipo', 'vacante_puesto_puente')
            ->set('senalTitulo', 'Vacante manual: Ejecutivo de tráfico')
            ->set('senalResumenHecho', 'Publicada en Computrabajo pidiendo Excel avanzado')
            ->set('incluirVacante', true)
            ->set('vacanteTituloPuesto', 'Ejecutivo de tráfico')
            ->set('vacanteSalarioMin', 15000)
            ->set('vacantePeriodicidad', 'mensual')
            ->set('vacanteErps', 'SAP, Microsip')
            ->set('vacanteActividadesManuales', 'Excel avanzado, conciliación')
            ->call('registrarSenalManual')
            ->set('contactoNombre', 'Carlos Méndez')
            ->set('contactoPuesto', 'Gerente de Operaciones')
            ->set('contactoNivelDecision', 'decisor_operativo')
            ->call('registrarContacto');

        $senal = SenalComercial::where('prospecto_id', $master->id)->first();
        $contacto = Contacto::where('prospecto_id', $master->id)->first();
        $this->assertNotNull($senal);
        $this->assertNotNull($contacto);
        $this->assertSame(1, EvidenciaFuente::where('senal_id', $senal->id)->count());

        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaId])
            ->set('opTitulo', 'Proyecto control tráfico')
            ->set('opHipotesis', 'Retrabajo en seguimiento de unidades')
            ->set('opEtapa', 'reunion_agendada')
            ->set('opContactoId', $contacto->id)
            ->set('opSenalesIds', [$senal->id])
            ->set('opProximaAccionTexto', 'Llamada de confirmación 15 min')
            ->call('registrarOportunidad');

        $op = Oportunidad::where('prospecto_organizacion_id', $cuentaId)->first();
        $this->assertNotNull($op);
        $this->assertSame('reunion_agendada', $op->etapa);
        $this->assertSame(1, $op->senales()->count());
    }

    public function test_commercial_reset_is_immutable_reversible_and_supports_selective_recovery(): void
    {
        [$org1] = $this->createOrgAndUser('Org 1', true);
        [$org2] = $this->createOrgAndUser('Org 2', false);

        PlantillaWhatsapp::create(['titulo' => 'Base', 'mensaje' => 'Hola']);

        [$m1, $rel1] = $this->createCompanyAndAccount($org1, ['empresa' => 'Empresa Activa 1', 'telefono_whatsapp' => '524421111111'], ['estado_contacto' => 'respondido']);
        [$m2, $rel2] = $this->createCompanyAndAccount($org1, ['empresa' => 'Empresa No Contactar', 'telefono_whatsapp' => '524422222222'], ['estado_contacto' => 'descartado']);
        [$m3, $rel3] = $this->createCompanyAndAccount($org2, ['empresa' => 'Empresa Org 2', 'telefono_whatsapp' => '524423333333'], ['estado_contacto' => 'enviado']);

        $service = app(CommercialResetService::class);
        $lote = 'test_reset_01';

        // 1. Dry-run no altera datos
        $dry = $service->dryRun($lote);
        $this->assertSame(3, $dry['counts_to_archive']['prospectos_master']);
        $this->assertSame(1, $dry['counts_to_archive']['no_contacto_descartados']);

        // 2. Execute archiva, protege inmutabilidad y vacía CRM activo conservando infra
        $exec = $service->execute($lote, null, true);
        $this->assertSame(3, $exec['archived']['prospectos_master']);
        $this->assertSame(0, $exec['active_after_reset']['prospectos_master']);
        $this->assertSame(0, $exec['active_after_reset']['prospecto_organizacion']);
        $this->assertSame(2, Organizacion::count());
        $this->assertSame(1, PlantillaWhatsapp::count());

        // 3. Protección efectiva contra modificaciones en tablas históricas (trigger)
        $tables = $service->archiveTableNames($lote);
        try {
            DB::table($tables['master'])->where('id', $m1->id)->update(['empresa' => 'Hackeada']);
            $this->fail('El trigger de inmutabilidad debió bloquear UPDATE en tabla histórica.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
        }

        try {
            DB::table($tables['master'])->where('id', $m1->id)->delete();
            $this->fail('El trigger de inmutabilidad debió bloquear DELETE en tabla histórica.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
        }

        // 4. Protección contra ejecución repetida
        try {
            $service->execute($lote, null, true);
            $this->fail('Debió bloquear ejecución repetida del mismo lote.');
        } catch (RuntimeException $e) {
            $this->assertTrue(true);
        }

        // 5. Recuperación selectiva por organización:
        //    - $rel1 (Org 1, respondido) -> SÍ se recupera
        //    - $rel2 (Org 1, descartado / no contactar) -> bloqueado por supresión
        //    - $rel3 (Org 2) -> ignorado por aislamiento de organización
        $rec = $service->recoverSelective($lote, $org1->id, [$rel1, $rel2, $rel3], false);
        $this->assertSame(1, $rec['recovered_relations']);
        $this->assertSame(1, $rec['skipped_no_contact']);
        $this->assertDatabaseHas('prospecto_organizacion', ['id' => $rel1, 'organizacion_id' => $org1->id]);
        $this->assertDatabaseMissing('prospecto_organizacion', ['id' => $rel2]);
        $this->assertDatabaseMissing('prospecto_organizacion', ['id' => $rel3]);

        // 6. Limpiar recuperación selectiva y probar rollback íntegro
        DB::table('prospecto_organizacion')->delete();
        DB::table('prospectos_master')->delete();

        $rb = $service->rollback($lote);
        $this->assertSame(3, $rb['restored']['prospectos_master']);
        $this->assertSame(3, $rb['restored']['prospecto_organizacion']);
        $this->assertDatabaseHas('prospectos_master', ['id' => $m1->id, 'empresa' => 'Empresa Activa 1']);
        $this->assertDatabaseHas('prospecto_organizacion', ['id' => $rel3, 'organizacion_id' => $org2->id]);
    }
}
