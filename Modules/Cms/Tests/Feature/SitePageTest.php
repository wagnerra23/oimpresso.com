<?php

namespace Modules\Cms\Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Modules\Cms\Entities\CmsPage;
use Tests\TestCase;

class SitePageTest extends TestCase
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

    public function test_c_page_slug_retorna_inertia_component_site_page(): void
    {
        $page = CmsPage::create([
            'type' => 'page',
            'title' => 'Sobre nos teste',
            'content' => '<p>Conteúdo de teste</p>',
            'is_enabled' => 1,
        ]);

        try {
            $response = $this->get('/c/page/sobre-nos-teste', $this->inertia());

            $response->assertStatus(200);
            $payload = $response->json();
            $this->assertSame('Site/Page', $payload['component'] ?? null);
            $this->assertArrayHasKey('page', $payload['props']);
            $this->assertSame('Sobre nos teste', $payload['props']['page']['title']);
        } finally {
            $page->delete();
        }
    }

    public function test_c_blogs_retorna_inertia_component_site_blogs(): void
    {
        $response = $this->get('/c/blogs', $this->inertia());

        $response->assertStatus(200);
        $payload = $response->json();
        $this->assertSame('Site/Blogs', $payload['component'] ?? null);
        $this->assertArrayHasKey('posts', $payload['props']);
    }

    public function test_rota_old_de_blogs_continua_blade(): void
    {
        $blogs = $this->get('/c/blogs/old');

        $blogs->assertStatus(200);
        $blogs->assertViewIs('cms::frontend.blogs.index');
    }
}
