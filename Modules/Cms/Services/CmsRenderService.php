<?php

declare(strict_types=1);

namespace Modules\Cms\Services;

use App\Util\OtelHelper;
use Modules\Cms\Entities\CmsSiteDetail;

/**
 * CmsRenderService — códigos de rastreio do site público, lidos de Cms › Detalhes do site.
 *
 * `cms_site_details` é global (sem business_id): o site é da instalação, não de uma empresa.
 */
class CmsRenderService
{
    /**
     * Resolve snippets de tracking aprovados pra <head> (GA/Pixel/custom_js).
     *
     * Retorna apenas snippets NÃO vazios — caller faz `@inject` no template.
     * Span: `cms.render.tracking_snippets`.
     *
     * **Segurança:** este service NÃO sanitiza HTML — apenas LÊ valores já
     * salvos por superadmin em `StoreCmsSettingsRequest` (que limita tamanho). Caller
     * tem responsabilidade de @raw apenas em contexto superadmin-approved.
     *
     * @return array<string, string>
     */
    public function trackingSnippets(): array
    {
        return OtelHelper::spanBiz('cms.render.tracking_snippets', function () {
            $snippets = [
                'google_analytics' => (string) (CmsSiteDetail::getValue('google_analytics') ?? ''),
                'fb_pixel'         => (string) (CmsSiteDetail::getValue('fb_pixel') ?? ''),
                'custom_js'        => (string) (CmsSiteDetail::getValue('custom_js') ?? ''),
                'custom_css'       => (string) (CmsSiteDetail::getValue('custom_css') ?? ''),
            ];

            return array_filter($snippets, fn ($v) => $v !== '');
        });
    }
}
