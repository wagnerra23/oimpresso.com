<?php

namespace Modules\Cms\Utils;

use App\Utils\Util;
use Modules\Cms\Entities\CmsPage;

class CmsUtil extends Util
{
    public function findIdFromGivenUrl($url)
    {
        return last(explode('-', $url));
    }

    public function getPageByType($type = 'page')
    {
        $posts = CmsPage::where('type', $type)
                ->where('is_enabled', 1)
                ->orderBy('priority', 'desc')
                ->get();

        return $posts;
    }

    /**
     * Página de sistema (`home`, `contact`) para o site público. Despublicada volta null: quem chama
     * abre assim mesmo, com o texto padrão da tela. O painel não usa este método.
     */
    public function getPageByLayout($layout)
    {
        $page = CmsPage::with(['pageMeta'])
                ->where('type', 'page')
                ->where('layout', $layout)
                ->where('is_enabled', 1)
                ->first();

        return $page;
    }

    /**
     * Buscar página pelo slug (slug = strtolower(replace(' ', '-', title))).
     * Usado pelas rotas /c/page/{slug}.
     */
    public function getPageBySlug($slug)
    {
        $title = str_replace('-', ' ', $slug);

        return CmsPage::with(['pageMeta'])
                ->where('title', $title)
                ->where('is_enabled', 1)
                ->first();
    }
}
