<?php

namespace Modules\Cms\Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;
use Tests\TestCase;

class SiteHomeDinamicoTest extends TestCase
{
    use DatabaseTransactions; // o banco do CT 100 persiste entre execuções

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

    /** As seções da home, pedidas como o navegador pede a parte diferida. */
    private function secoes(): array
    {
        $response = $this->get('/', $this->inertia([
            'X-Inertia-Partial-Component' => 'Site/Home',
            'X-Inertia-Partial-Data' => 'page,testimonials,faqs,statistics',
        ]));

        $response->assertStatus(200);
        $this->assertSame('Site/Home', $response->json('component'));

        return (array) $response->json('props');
    }

    public function test_home_passa_props_que_o_react_consome_em_pr3(): void
    {
        CmsPage::query()->delete();
        CmsPage::create(['type' => 'page', 'layout' => 'home', 'title' => 'Inicio dinamico', 'content' => 'x', 'is_enabled' => 1]);
        CmsPage::create(['type' => 'testimonial', 'title' => 'Depoimento dinamico', 'content' => 'x', 'is_enabled' => 1]);
        CmsSiteDetail::createOrUpdateSiteDetails([
            'faqs' => [['question' => 'Pergunta dinamica', 'answer' => 'Resposta']],
            'statistics' => ['title' => 'Numeros dinamicos'],
        ]);

        $props = $this->secoes();

        $this->assertSame('Inicio dinamico', $props['page']['title']);
        $this->assertSame(['Depoimento dinamico'], array_column($props['testimonials'], 'title'));
        $this->assertSame('Pergunta dinamica', $props['faqs'][0]['question']);
        $this->assertSame('Numeros dinamicos', $props['statistics']['title']);
    }

    public function test_home_funciona_quando_cms_pages_estao_vazias_usando_fallback(): void
    {
        CmsPage::query()->delete();
        CmsSiteDetail::whereIn('site_key', ['faqs', 'statistics'])->delete();

        $this->get('/')->assertStatus(200);

        // Vazias, e não ausentes: é com isso que a tela escolhe o texto padrão.
        $props = $this->secoes();
        $this->assertSame([], $props['testimonials']);
        foreach (['page', 'faqs', 'statistics'] as $secao) {
            $this->assertArrayHasKey($secao, $props);
            $this->assertNull($props[$secao]);
        }
    }
}
