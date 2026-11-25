<?php

namespace Tests\Feature\Phase0;

use App\Livewire\Configurador;
use App\Livewire\Prospectos;
use App\Models\Organizacion;
use App\Models\PlantillaWhatsapp;
use App\Models\Prospecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class Phase0StabilizationTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAndUser(string $orgName, bool $isAdmin = false): array
    {
        $org = Organizacion::create(['nombre' => $orgName]);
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

    private function createProspectForOrg(Organizacion $org, array $masterOverrides = [], array $pivotOverrides = []): array
    {
        $masterId = DB::table('prospectos_master')->insertGetId(array_merge([
            'empresa' => 'Empresa Demo ' . uniqid(),
            'director_nombre' => 'Director Original',
            'correo_corporativo' => 'contacto@demo.com',
            'telefono_whatsapp' => '52442' . random_int(1000000, 9999999),
            'fuente_descubrimiento' => 'empleo',
            'vacantes_activas' => 1,
            'puestos_buscados' => 'Controlador de inventarios',
            'created_at' => now(),
            'updated_at' => now(),
        ], $masterOverrides));

        $pivotId = DB::table('prospecto_organizacion')->insertGetId(array_merge([
            'prospecto_id' => $masterId,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'tracking_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'open_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $pivotOverrides));

        return [$masterId, $pivotId];
    }

    public function test_fresh_migrations_complete_and_include_parity_columns_and_view(): void
    {
        $this->assertTrue(Schema::hasColumn('configuraciones_extraccion', 'estado'));
        $this->assertTrue(Schema::hasColumn('historial_extracciones', 'tipo'));
        $this->assertTrue(Schema::hasColumn('historial_extracciones', 'estado'));
        $this->assertTrue(Schema::hasColumn('prospecto_organizacion', 'open_count'));
        $this->assertTrue(Schema::hasColumn('prospectos_master', 'identidad_empresa_hash'));
        $this->assertTrue(Schema::hasColumn('plantillas_whatsapp', 'organizacion_id'));

        [$org] = $this->createOrgAndUser('Org Parity');
        [, $pivotId] = $this->createProspectForOrg($org);

        $row = Prospecto::find($pivotId);
        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->open_count);
    }

    public function test_user_cannot_access_or_modify_prospects_of_another_organization(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A');
        [$orgB] = $this->createOrgAndUser('Org B');

        [, $pivotA] = $this->createProspectForOrg($orgA, ['empresa' => 'Empresa Visible A']);
        [, $pivotB] = $this->createProspectForOrg($orgB, ['empresa' => 'Empresa Secreta B']);

        $this->actingAs($userA);

        // Lectura aislada: ve Org A, NO ve Org B ni intentando forzar orgFilter = Org B
        Livewire::test(Prospectos::class)
            ->assertSee('Empresa Visible A')
            ->assertDontSee('Empresa Secreta B')
            ->set('orgFilter', $orgB->id)
            ->assertSee('Empresa Visible A')
            ->assertDontSee('Empresa Secreta B');

        // Escritura aislada: no puede abrir edición de Org B
        try {
            Livewire::test(Prospectos::class)->call('edit', $pivotB);
            $this->fail('edit() debió lanzar ModelNotFoundException para prospecto de otra organización.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertTrue(true);
        }

        // No puede abrir modal WhatsApp de otra organización (cierra IDOR)
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(Prospectos::class)->call('openWhatsappModal', $pivotB);
    }

    public function test_user_cannot_update_status_or_priority_of_another_organization(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A');
        [$orgB] = $this->createOrgAndUser('Org B');

        [, $pivotB] = $this->createProspectForOrg($orgB);

        $this->actingAs($userA);

        Livewire::test(Prospectos::class)
            ->call('updateStatus', $pivotB, 'descartado')
            ->call('updatePriority', $pivotB, 'alfa');

        $rel = DB::table('prospecto_organizacion')->where('id', $pivotB)->first();
        $this->assertSame('pendiente', $rel->estado_contacto);
        $this->assertSame('bravo', $rel->priority);
    }

    public function test_shared_master_is_protected_from_cross_org_edits_by_non_admin(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A', false);
        [$orgB] = $this->createOrgAndUser('Org B', false);

        [$masterId, $pivotA] = $this->createProspectForOrg($orgA, ['empresa' => 'Empresa Compartida SA']);
        DB::table('prospecto_organizacion')->insert([
            'prospecto_id' => $masterId,
            'organizacion_id' => $orgB->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'charlie',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($userA);

        Livewire::test(Prospectos::class)
            ->call('edit', $pivotA)
            ->set('empresa', 'Nombre Alterado Ilegalmente')
            ->set('estado_contacto', 'respondido')
            ->set('priority', 'alfa')
            ->call('save');

        // Estado comercial de Org A sí cambió
        $relA = DB::table('prospecto_organizacion')->where('id', $pivotA)->first();
        $this->assertSame('respondido', $relA->estado_contacto);
        $this->assertSame('alfa', $relA->priority);

        // Maestro compartido no fue alterado por no-admin
        $master = DB::table('prospectos_master')->where('id', $masterId)->first();
        $this->assertSame('Empresa Compartida SA', $master->empresa);
    }

    public function test_non_admin_cannot_access_configurador(): void
    {
        [, $normalUser] = $this->createOrgAndUser('Org Normal', false);

        $this->actingAs($normalUser);

        Livewire::test(Configurador::class)->assertForbidden();
    }

    public function test_configurador_has_single_active_implementation_and_manages_orgs_and_users(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/configurador.blade.php'));

        [$org, $admin] = $this->createOrgAndUser('Org Admin', true);
        [, $targetUser] = $this->createOrgAndUser('Org Extra', false);

        $this->actingAs($admin);

        Livewire::test(Configurador::class)
            ->assertOk()
            ->set('orgNombre', 'Nueva Org Comercial')
            ->call('crearOrganizacion')
            ->set('selectedGiros', ['transporte y logística'])
            ->set('selectedCiudades', ['Querétaro'])
            ->set('organizacion_id', $org->id)
            ->call('crearConfig')
            ->set('userToAssign', $targetUser->id)
            ->set('orgsToAssign', [(string) $org->id])
            ->call('asignarUsuario');

        $this->assertDatabaseHas('organizaciones', ['nombre' => 'Nueva Org Comercial']);
        $this->assertDatabaseHas('configuraciones_extraccion', ['organizacion_id' => $org->id]);
        $this->assertDatabaseHas('organizacion_user', [
            'user_id' => $targetUser->id,
            'organizacion_id' => $org->id,
        ]);
    }

    public function test_input_validation_blocks_invalid_status_priority_and_sort_fields(): void
    {
        [$org, $user] = $this->createOrgAndUser('Org Validation');
        [, $pivotId] = $this->createProspectForOrg($org);

        $this->actingAs($user);

        Livewire::test(Prospectos::class)
            ->call('updateStatus', $pivotId, 'estado_invalido')
            ->call('updatePriority', $pivotId, 'omega')
            ->call('sortBy', 'columna_inexistente; DROP TABLE users;--')
            ->set('search', '+(test) -@*"')
            ->assertSet('sortField', 'creado_at')
            ->assertOk();

        $rel = DB::table('prospecto_organizacion')->where('id', $pivotId)->first();
        $this->assertSame('pendiente', $rel->estado_contacto);
        $this->assertSame('bravo', $rel->priority);
    }

    public function test_bulk_delete_only_deletes_authorized_relations_and_preserves_master_and_other_orgs(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A');
        [$orgB] = $this->createOrgAndUser('Org B');

        [$masterId, $pivotA] = $this->createProspectForOrg($orgA, ['empresa' => 'Empresa MultiOrg']);
        $pivotB = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $masterId,
            'organizacion_id' => $orgB->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($userA);

        Livewire::test(Prospectos::class)
            ->set('statusFilter', 'pendiente')
            ->call('ejecutarEliminacionMasiva');

        $this->assertDatabaseMissing('prospecto_organizacion', ['id' => $pivotA]);
        $this->assertDatabaseHas('prospecto_organizacion', ['id' => $pivotB]);
        $this->assertDatabaseHas('prospectos_master', ['id' => $masterId]);
    }

    public function test_whatsapp_templates_are_isolated_by_organization(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org A', false);
        [$orgB] = $this->createOrgAndUser('Org B', false);

        $tplGlobal = PlantillaWhatsapp::create([
            'organizacion_id' => null,
            'titulo' => 'Base Global',
            'mensaje' => 'Hola {empresa}',
        ]);

        $tplB = PlantillaWhatsapp::create([
            'organizacion_id' => $orgB->id,
            'titulo' => 'Privada B',
            'mensaje' => 'Hola {empresa}',
        ]);

        $this->actingAs($userA);

        // Lectura: Org A ve la global pero NO ve la privada de Org B
        $component = Livewire::test(Prospectos::class);
        $idsVisibles = collect($component->get('plantillasList'))->pluck('id')->all();
        $this->assertContains($tplGlobal->id, $idsVisibles);
        $this->assertNotContains($tplB->id, $idsVisibles);

        // Escritura: Org A no puede editar ni eliminar plantilla de Org B ni la global
        Livewire::test(Prospectos::class)->call('editTemplate', $tplB->id)->assertForbidden();
        Livewire::test(Prospectos::class)->call('deleteTemplate', $tplB->id)->assertForbidden();
        Livewire::test(Prospectos::class)->call('editTemplate', $tplGlobal->id)->assertForbidden();
        Livewire::test(Prospectos::class)->call('deleteTemplate', $tplGlobal->id)->assertForbidden();

        $this->assertDatabaseHas('plantillas_whatsapp', ['id' => $tplB->id]);
        $this->assertDatabaseHas('plantillas_whatsapp', ['id' => $tplGlobal->id]);
    }

    public function test_email_tracking_increments_open_count_without_column_errors(): void
    {
        [$org] = $this->createOrgAndUser('Org Tracking');
        $uuid = 'track-test-uuid-123';
        [, $pivotId] = $this->createProspectForOrg($org, [], ['tracking_uuid' => $uuid, 'open_count' => 0]);

        $this->get('/track/' . $uuid)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');

        $this->get('/track/' . $uuid)->assertOk();

        // UUID inexistente no genera error
        $this->get('/track/non-existent-uuid')->assertOk();

        $rel = DB::table('prospecto_organizacion')->where('id', $pivotId)->first();
        $this->assertSame(2, (int) $rel->open_count);
        $this->assertNotNull($rel->opened_at);
    }

    public function test_phase0_migrations_are_idempotent_and_reversible_on_production_like_schema(): void
    {
        // Simula el escenario de producción previo a Fase 0:
        // - prospecto_organizacion SIN open_count
        // - prospectos_master SIN identidad_empresa_hash
        // - plantillas_whatsapp SIN organizacion_id
        // - configuraciones_extraccion YA con columna estado
        // - historial_extracciones YA con tipo y estado
        // - datos representativos: 1 lead 'Nuevo', 1 lead huérfano (organizacion_id NULL), 1 plantilla global
        $mig1 = require database_path('migrations/2026_11_25_000001_reconcile_production_schema_parity.php');
        $mig2 = require database_path('migrations/2026_11_25_000002_add_organizacion_id_to_plantillas_whatsapp.php');

        // Revertir primero para quedar en el estado exacto pre-Fase 0 de producción
        $mig2->down();
        $mig1->down();

        [$org] = $this->createOrgAndUser('Org Prod Sim');
        $masterId = DB::table('prospectos_master')->insertGetId([
            'empresa' => 'Empresa Histórica Prod',
            'telefono_whatsapp' => '524429998877',
            'fuente_descubrimiento' => 'empleo',
            'vacantes_activas' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('prospecto_organizacion')->insert([
            'prospecto_id' => $masterId,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'Nuevo',
            'priority' => 'charlie',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('prospecto_organizacion')->insert([
            'prospecto_id' => $masterId,
            'organizacion_id' => null,
            'estado_contacto' => 'pendiente',
            'priority' => 'bravo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plantillas_whatsapp')->insert([
            'titulo' => 'Plantilla Histórica',
            'mensaje' => 'Hola {empresa}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Aplicar migraciones Fase 0 sobre el esquema estilo producción
        $mig1->up();
        $mig2->up();

        $this->assertTrue(Schema::hasColumn('prospecto_organizacion', 'open_count'));
        $this->assertTrue(Schema::hasColumn('prospectos_master', 'identidad_empresa_hash'));
        $this->assertTrue(Schema::hasColumn('plantillas_whatsapp', 'organizacion_id'));

        // Verificar que todos los datos históricos y estados se conservaron intactos
        $this->assertDatabaseHas('prospecto_organizacion', ['prospecto_id' => $masterId, 'estado_contacto' => 'Nuevo']);
        $this->assertDatabaseHas('prospecto_organizacion', ['prospecto_id' => $masterId, 'organizacion_id' => null]);
        $this->assertDatabaseHas('plantillas_whatsapp', ['titulo' => 'Plantilla Histórica', 'organizacion_id' => null]);

        // Verificar idempotencia (re-ejecutar up no falla)
        $mig1->up();
        $mig2->up();

        // Verificar reversibilidad limpia sin perder filas existentes
        $mig2->down();
        $mig1->down();
        $this->assertDatabaseHas('prospectos_master', ['id' => $masterId]);
        $this->assertDatabaseHas('plantillas_whatsapp', ['titulo' => 'Plantilla Histórica']);

        // Restaurar para dejar la BD de prueba consistente
        $mig1->up();
        $mig2->up();
    }
}
