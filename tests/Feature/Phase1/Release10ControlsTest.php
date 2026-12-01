<?php

namespace Tests\Feature\Phase1;

use App\Livewire\ExpedienteEmpresa;
use App\Models\Contacto;
use App\Models\EvidenciaFuente;
use App\Models\Oportunidad;
use App\Models\Organizacion;
use App\Models\ProspectoMaster;
use App\Models\SenalComercial;
use App\Models\User;
use App\Models\Vacante;
use App\Services\CommercialResetService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class Release10ControlsTest extends TestCase
{
    use RefreshDatabase;

    private function createOrgAndUser(string $orgName, bool $isAdmin = false): array
    {
        $org = Organizacion::create(['nombre' => $orgName]);
        $user = User::create([
            'name' => "User {$orgName}",
            'email' => strtolower(str_replace(' ', '_', $orgName)) . '@example.test',
            'password' => Hash::make('secret123'),
        ]);
        $user->is_admin = $isAdmin;
        $user->save();

        DB::table('organizacion_user')->insert([
            'user_id' => $user->id,
            'organizacion_id' => $org->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$org, $user];
    }

    public function test_commercial_reset_archives_populated_intelligence_tables_immutably(): void
    {
        [$org, $user] = $this->createOrgAndUser('Org Intel');

        $master = ProspectoMaster::create(['empresa' => 'Empresa Con Inteligencia SA']);
        $cuentaId = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $master->id,
            'organizacion_id' => $org->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'alfa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $senal = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante previa al reinicio',
            'hash_dedup' => hash('sha256', 'intel-senal-1'),
            'vigencia_estado' => 'activa',
        ]);
        Vacante::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'titulo_puesto' => 'Auxiliar de compras',
            'hash_dedup' => hash('sha256', 'intel-vac-1'),
        ]);
        EvidenciaFuente::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'fuente' => 'computrabajo',
            'categoria_dato' => 'hecho_publicado',
            'evidencia_textual' => 'Texto literal previo',
            'hash_contenido' => hash('sha256', 'intel-ev-1'),
        ]);
        $contacto = Contacto::create([
            'prospecto_id' => $master->id,
            'organizacion_id' => $org->id,
            'nombre' => 'Decisor Previo',
        ]);
        Oportunidad::create([
            'prospecto_organizacion_id' => $cuentaId,
            'organizacion_id' => $org->id,
            'prospecto_id' => $master->id,
            'contacto_principal_id' => $contacto->id,
            'owner_user_id' => $user->id,
            'titulo' => 'Oportunidad previa',
            'etapa' => 'detectado',
        ]);

        $lote = 'intel_arch_01';
        $result = app(CommercialResetService::class)->execute($lote, null, true);

        $this->assertSame(1, $result['archived']['senales_comerciales']);
        $this->assertSame(1, $result['archived']['vacantes']);
        $this->assertSame(1, $result['archived']['evidencias_fuente']);
        $this->assertSame(1, $result['archived']['contactos']);
        $this->assertSame(1, $result['archived']['oportunidades']);

        $archSenales = "archive_{$lote}_senales_comerciales";
        $this->assertTrue(Schema::hasTable($archSenales));
        $this->assertSame(1, DB::table($archSenales)->count());

        // Verificar inmutabilidad contra INSERT, UPDATE y DELETE en archivo de señales
        foreach (['insert', 'update', 'delete'] as $op) {
            try {
                if ($op === 'insert') {
                    DB::table($archSenales)->insert(['id' => 999, 'prospecto_id' => 1, 'tipo' => 'manual', 'titulo' => 'Ilegal', 'hash_dedup' => 'abc', 'vigencia_estado' => 'activa']);
                } elseif ($op === 'update') {
                    DB::table($archSenales)->where('id', $senal->id)->update(['titulo' => 'Alterado']);
                } else {
                    DB::table($archSenales)->where('id', $senal->id)->delete();
                }
                $this->fail("El archivo {$archSenales} permitió {$op}.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('inmutable', strtolower($e->getMessage()));
            }
        }
    }

    public function test_livewire_locked_identifiers_prevent_cross_organization_tampering(): void
    {
        [$orgA, $userA] = $this->createOrgAndUser('Org Alpha');
        [$orgB, $userB] = $this->createOrgAndUser('Org Beta');

        $masterA = ProspectoMaster::create(['empresa' => 'Cuenta Alpha']);
        $cuentaA = DB::table('prospecto_organizacion')->insertGetId([
            'prospecto_id' => $masterA->id,
            'organizacion_id' => $orgA->id,
            'estado_contacto' => 'pendiente',
            'priority' => 'alfa',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Usuario de Org B recibe 403 al intentar abrir el expediente de Org A
        $this->actingAs($userB);
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaA])
            ->assertForbidden();

        // Usuario de Org A NO puede manipular organizacionId ni prospectoId en el componente
        $this->actingAs($userA);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(ExpedienteEmpresa::class, ['cuentaId' => $cuentaA])
            ->set('organizacionId', $orgB->id);
    }

    public function test_evidencias_fuente_unique_index_prevents_duplicate_evidences(): void
    {
        $master = ProspectoMaster::create(['empresa' => 'Empresa Evidencia Única']);
        $senal = SenalComercial::create([
            'prospecto_id' => $master->id,
            'tipo' => 'vacante_puesto_puente',
            'titulo' => 'Vacante única',
            'hash_dedup' => hash('sha256', 'ev-uniq-s1'),
            'vigencia_estado' => 'activa',
        ]);
        $hash = hash('sha256', 'contenido-evidencia-1');

        EvidenciaFuente::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'fuente' => 'computrabajo',
            'categoria_dato' => 'hecho_publicado',
            'evidencia_textual' => 'Texto literal',
            'hash_contenido' => $hash,
        ]);

        $this->expectException(QueryException::class);
        EvidenciaFuente::create([
            'prospecto_id' => $master->id,
            'senal_id' => $senal->id,
            'fuente' => 'computrabajo',
            'categoria_dato' => 'hecho_publicado',
            'evidencia_textual' => 'Texto literal',
            'hash_contenido' => $hash,
        ]);
    }

    public function test_creating_multiple_companies_with_empty_whatsapp_normalizes_to_null(): void
    {
        [$org, $user] = $this->createOrgAndUser('Org Manual');
        $this->actingAs($user);

        // Simula registro previo con telefono_whatsapp = '' (como registro histórico)
        DB::table('prospectos_master')->insert([
            'empresa' => 'Historica Vacia SA',
            'telefono_whatsapp' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Crear dos empresas nuevas consecutivas sin WhatsApp (cadena vacía desde Livewire)
        Livewire::test(\App\Livewire\Prospectos::class)
            ->set('empresa', 'Empresa Fijo Uno SA')
            ->set('telefono_whatsapp', '')
            ->set('telefono_fijo_oficina', '8119907062')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(\App\Livewire\Prospectos::class)
            ->set('empresa', 'Empresa Fijo Dos SA')
            ->set('telefono_whatsapp', '   ')
            ->set('telefono_fijo_oficina', '4421112233')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('prospectos_master', [
            'empresa' => 'Empresa Fijo Uno SA',
            'telefono_whatsapp' => null,
            'telefono_fijo_oficina' => '8119907062',
        ]);
        $this->assertDatabaseHas('prospectos_master', [
            'empresa' => 'Empresa Fijo Dos SA',
            'telefono_whatsapp' => null,
            'telefono_fijo_oficina' => '4421112233',
        ]);
    }
}
