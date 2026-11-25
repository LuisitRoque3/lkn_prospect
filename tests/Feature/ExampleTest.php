<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * La ruta raíz redirige al panel principal (/dashboard), que exige autenticación.
     */
    public function test_the_application_redirects_root_to_dashboard_and_protects_it(): void
    {
        $response = $this->get('/');
        $response->assertRedirect(route('dashboard'));

        $dashboardResponse = $this->get(route('dashboard'));
        $dashboardResponse->assertRedirect(route('login'));
    }
}
