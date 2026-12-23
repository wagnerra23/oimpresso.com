<?php

declare(strict_types=1);

namespace Modules\Cms\Services;

use App\Util\OtelHelper;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;

/**
 * CmsRenderService — códigos de rastreio do site público, lidos de Cms › Detalhes do site.
 *
 * Só saem com aceite de cookies (decisão [W] 2026-12-22), lido do cookie do aviso (ADR 0191):
 * o Analytics pede a categoria análise, o Pixel pede marketing, e o JavaScript livre, que pode
 * ser qualquer coisa, pede as duas. Sem resposta, ou com recusa, nada sai.
 *
 * Quem emite é a ação da rota pública. Tela do ERP não chama este service, então nunca recebe.
 * `cms_site_details` é global (sem business_id): o site é da instalação, não de uma empresa.
 */
class CmsRenderService
{
    /** Chave em `cms_site_details` => categorias que o visitante precisa ter aceitado. */
    private const EXIGE = [
        'google_analytics' => ['analytics'],
        'fb_pixel' => ['marketing'],
        'custom_js' => ['analytics', 'marketing'],
    ];

    /**
     * Códigos configurados, sem olhar o aceite. Serve para saber se o aviso de cookies é necessário.
     * O valor é HTML gravado por superadmin em Detalhes do site; não é sanitizado aqui.
     *
     * @return array<string, string>
     */
    public function trackingSnippets(): array
    {
        return OtelHelper::spanBiz('cms.render.tracking_snippets', function () {
            // O endereço da associação (dado de saúde) usa o mesmo app e as mesmas rotas: nada vai a terceiros.
            $daAssociacao = array_change_key_case(
                (array) config('uniafibro.sites', []) + (array) config('uniafibro.apps', [])
            );
            if (isset($daAssociacao[strtolower(request()->getHost())])) {
                return [];
            }

            $snippets = [];
            foreach (array_keys(self::EXIGE) as $chave) {
                $snippets[$chave] = trim((string) (CmsSiteDetail::getValue($chave) ?? ''));
            }

            return array_filter($snippets, fn (string $v) => $v !== '');
        });
    }

    /**
     * Códigos que podem sair nesta requisição: configurados e aceitos pelo visitante.
     *
     * @return array<string, string>
     */
    public function rastreioAceito(Request $request): array
    {
        $cookie = $request->cookie((string) config('services.consent.cookie_name', 'oimpresso_consent_v1'));
        $aceite = is_string($cookie) ? json_decode($cookie, true) : null;
        if (! is_array($aceite)) {
            return [];
        }

        return array_filter($this->trackingSnippets(), function (string $chave) use ($aceite) {
            foreach (self::EXIGE[$chave] as $categoria) {
                if (($aceite[$categoria] ?? false) !== true) {
                    return false;
                }
            }

            return true;
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Tela pública Inertia: `rastreio` liga o aviso de cookies e `rastreioDoSite` leva ao layout
     * raiz os códigos aceitos. Sem nada configurado, a resposta sai como entrou.
     */
    public function comRastreio(Response $tela, Request $request): Response
    {
        if ($this->trackingSnippets() === []) {
            return $tela;
        }

        return $tela->with('rastreio', true)->withViewData('rastreioDoSite', $this->rastreioAceito($request));
    }

    /**
     * Resolve metadados <head> (SEO) de uma página pra inject server-side.
     *
     * Retorna array compatível com helper `<Head>` Inertia:
     *   ['title' => ..., 'description' => ..., 'tags' => [...]]
     *
     * Pega title da página + fallback pro site default + meta_description
     * limitada (Google trunca em 160 chars). Span:
     * `cms.render.meta_for_page`.
     *
     * @param  int  $pageId  CmsPage id
     * @return array{title: string, description: string, tags: array<int, string>}
     */
    public function metaForPage(int $pageId): array
    {
        return OtelHelper::spanBiz('cms.render.meta_for_page', function () use ($pageId) {
            $page = CmsPage::find($pageId);

            if ($page === null) {
                return $this->siteDefaultMeta();
            }

            return [
                'title'       => (string) ($page->title ?: $this->siteDefaultMeta()['title']),
                'description' => $this->truncateMeta((string) ($page->meta_description ?? '')),
                'tags'        => array_values(array_filter(
                    array_map('trim', explode(',', (string) ($page->tags ?? '')))
                )),
            ];
        }, ['page_id' => $pageId]);
    }

    /**
     * Resolve metadados default do site (fallback quando página não tem).
     * Span: `cms.render.site_default_meta`.
     *
     * @return array{title: string, description: string, tags: array<int, string>}
     */
    public function siteDefaultMeta(): array
    {
        return OtelHelper::spanBiz('cms.render.site_default_meta', function () {
            $title = (string) (CmsSiteDetail::getValue('site_title') ?? 'oimpresso');
            $desc  = $this->truncateMeta((string) (CmsSiteDetail::getValue('site_description') ?? ''));

            return [
                'title'       => $title,
                'description' => $desc,
                'tags'        => [],
            ];
        });
    }

    /**
     * Trunca meta_description ≤160 chars (limite SEO). Helper interno.
     */
    protected function truncateMeta(string $text): string
    {
        $text = trim(strip_tags($text));
        if (mb_strlen($text) <= 160) {
            return $text;
        }

        return mb_substr($text, 0, 157) . '...';
    }
}
