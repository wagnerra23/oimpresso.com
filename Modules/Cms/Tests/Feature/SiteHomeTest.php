<?php

namespace Modules\Cms\Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Tests\TestCase;

class SiteHomeTest extends TestCase
{
    /**
     * Cabeçalhos do cliente Inertia. A versão vai junto: sem ela, ou com outra, o servidor responde 409
     * para o navegador recarregar a página, e o teste nem chega à tela.
     */
    private function inertia(array $extra = []): array
    {
        return $extra + [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ];
    }

    public function test_home_publica_responde_200_sem_auth(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_home_renderiza_componente_inertia_site_home(): void
    {
        $response = $this->get('/', $this->inertia());

        $response->assertStatus(200);
        $response->assertHeader('X-Inertia', 'true');

        $payload = $response->json();
        $this->assertSame('Site/Home', $payload['component'] ?? null);
        $this->assertArrayHasKey('props', $payload);
    }

    public function test_home_passa_props_esperadas_para_o_react(): void
    {
        // As quatro chegam depois da tela (Inertia::defer): o navegador pede de novo, só por elas.
        $response = $this->get('/', $this->inertia([
            'X-Inertia-Partial-Component' => 'Site/Home',
            'X-Inertia-Partial-Data' => 'page,testimonials,faqs,statistics',
        ]));
        $response->assertStatus(200);
        $props = $response->json('props');

        $this->assertArrayHasKey('testimonials', $props);
        $this->assertArrayHasKey('page', $props);
        $this->assertArrayHasKey('faqs', $props);
        $this->assertArrayHasKey('statistics', $props);
    }

    public function test_rota_old_mantem_blade_legado_funcionando(): void
    {
        $response = $this->get('/old');

        $response->assertStatus(200);
    }

    public function test_pricing_publico_renderiza_componente_inertia_site_pricing(): void
    {
        $response = $this->get('/pricing', $this->inertia());

        $response->assertStatus(200);
        $payload = $response->json();
        $this->assertSame('Site/Pricing', $payload['component'] ?? null);
        $this->assertArrayHasKey('packages', $payload['props']);
        $this->assertArrayHasKey('permissions', $payload['props']);
    }

    public function test_pricing_old_mantem_blade_legado_funcionando(): void
    {
        $response = $this->get('/pricing/old');

        $response->assertStatus(200);
    }
}
