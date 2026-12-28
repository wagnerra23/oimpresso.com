<?php

namespace Modules\Cms\Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Tests\TestCase;

class SitePricingDinamicoTest extends TestCase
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

    public function test_pricing_passa_packages_pra_inertia(): void
    {
        $response = $this->get('/pricing', $this->inertia());

        $response->assertStatus(200);
        $payload = $response->json();
        $this->assertSame('Site/Pricing', $payload['component'] ?? null);

        $props = $payload['props'] ?? [];
        $this->assertArrayHasKey('packages', $props);
        $this->assertArrayHasKey('permissions', $props);
    }
}
