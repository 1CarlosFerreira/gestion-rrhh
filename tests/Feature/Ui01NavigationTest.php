<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Ui01NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_destino_visible_responde_para_perfiles_simples_y_multiples(): void
    {
        $this->seed();

        foreach ([
            ['Solicitante'],
            ['Jefatura'],
            ['Gestión de Personas'],
            ['Administrador'],
            ['Solicitante', 'Jefatura'],
            ['Solicitante', 'Gestión de Personas'],
        ] as $roles) {
            $actor = User::factory()->create(['active' => true]);
            $actor->assignRole($roles);
            $html = $this->actingAs($actor)->get(route('dashboard'))->assertOk()->getContent();
            $menu = substr($html, strpos($html, '<aside id="nexo-sidebar"'), strpos($html, '</aside>') - strpos($html, '<aside id="nexo-sidebar"'));
            preg_match_all('/<a href="([^"]+)" title="([^"]+)"/', $menu, $enlaces, PREG_SET_ORDER);

            foreach ($enlaces as [, $href, $nombre]) {
                $ruta = parse_url(html_entity_decode($href), PHP_URL_PATH);
                $respuesta = $this->actingAs($actor)->get($ruta);
                $this->assertSame(200, $respuesta->status(), implode(', ', $roles).": {$nombre} ({$ruta})");
            }
        }
    }

    public function test_acceso_directo_no_amplia_alcance_del_solicitante_sin_unidad(): void
    {
        $this->seed();
        $actor = User::factory()->create(['active' => true]);
        $actor->assignRole(['Solicitante', 'Jefatura']);

        $html = $this->actingAs($actor)->get(route('dashboard'))->assertOk()->getContent();
        $menu = substr($html, strpos($html, '<aside id="nexo-sidebar"'), strpos($html, '</aside>') - strpos($html, '<aside id="nexo-sidebar"'));

        $this->assertStringNotContainsString('title="Dotación"', $menu);
        $this->actingAs($actor)->get(route('admin.dotacion.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('admin.usuarios.index'))->assertForbidden();
        $this->actingAs($actor)->get(route('gestion-personas.reemplazos.index'))->assertForbidden();
    }

    public function test_menu_unico_muestra_solo_destinos_permitidos_y_conserva_rutas_historicas(): void
    {
        $this->seed();
        $solicitante = User::factory()->create(['active' => true]);
        $solicitante->assignRole('Solicitante');

        $html = $this->actingAs($solicitante)->get(route('dashboard'))->assertOk()->getContent();
        $menu = substr($html, strpos($html, '<aside id="nexo-sidebar"'), strpos($html, '</aside>') - strpos($html, '<aside id="nexo-sidebar"'));
        $this->assertSame(1, substr_count($html, 'id="nexo-sidebar"'));
        $this->assertStringContainsString('MI TRABAJO', $menu);
        $this->assertStringContainsString('GESTIÓN RRHH', $menu);
        $this->assertStringNotContainsString('Nueva solicitud de reemplazo', $menu);
        $this->assertStringNotContainsString(route('reemplazos.create'), $menu);
        $this->assertStringNotContainsString('Horas extraordinarias', $menu);
        $this->assertStringNotContainsString('Usuarios y permisos', $menu);
        $this->assertStringContainsString('Contrataciones', $menu);
    }

    public function test_gp_y_administrador_reciben_destinos_distintos_y_el_menu_movil_reutiliza_el_mismo_panel(): void
    {
        $this->seed();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $htmlGp = $this->actingAs($gp)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Banco de respaldos', $htmlGp);
        $this->assertStringContainsString('Contrataciones', $htmlGp);
        $this->assertStringContainsString('Reemplazos V2/V3', $htmlGp);
        $this->assertStringContainsString('aria-controls="nexo-sidebar"', $htmlGp);
        $this->assertSame(1, substr_count($htmlGp, 'id="nexo-sidebar"'));

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $htmlAdmin = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Usuarios y permisos', $htmlAdmin);
        $this->assertStringContainsString('Estructura organizacional', $htmlAdmin);
        $this->assertStringNotContainsString('Horas extraordinarias', $htmlAdmin);
    }
}
