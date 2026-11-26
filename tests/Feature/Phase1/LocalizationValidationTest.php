<?php

namespace Tests\Feature\Phase1;

use App\Models\Organizacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class LocalizationValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_locale_is_spanish_and_validation_messages_are_localized(): void
    {
        $this->assertSame('es', App::getLocale());

        Organizacion::create(['nombre' => 'Organización Duplicada']);

        // 1. Campo obligatorio
        $vRequired = Validator::make(['empresa' => ''], ['empresa' => 'required']);
        $this->assertTrue($vRequired->fails());
        $this->assertSame('El campo empresa es obligatorio.', $vRequired->errors()->first('empresa'));

        // 2. Formato incorrecto con nombre de atributo traducido
        $vEmail = Validator::make(
            ['correo_corporativo' => 'correo-invalido'],
            ['correo_corporativo' => 'email']
        );
        $this->assertTrue($vEmail->fails());
        $this->assertSame('El campo correo corporativo debe ser un correo electrónico válido.', $vEmail->errors()->first('correo_corporativo'));

        // 3. Valor duplicado (unique) con atributo traducido
        $vUnique = Validator::make(
            ['orgNombre' => 'Organización Duplicada'],
            ['orgNombre' => 'unique:organizaciones,nombre']
        );
        $this->assertTrue($vUnique->fails());
        $this->assertSame('El valor del campo nombre de la organización ya está registrado.', $vUnique->errors()->first('orgNombre'));

        // 4. Atributo de señal traducido
        $vSenal = Validator::make(['senalTitulo' => ''], ['senalTitulo' => 'required']);
        $this->assertSame('El campo título de la señal es obligatorio.', $vSenal->errors()->first('senalTitulo'));
    }
}
