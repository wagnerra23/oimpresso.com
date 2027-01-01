<?php

namespace Modules\Direitos\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Direitos\Http\Middleware\MenuParaQuemEntrou;
use Modules\Direitos\Services\ChecklistDireitos;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\Direitos\Services\GuiaDireitos;

/**
 * Guia e checklist GRATUITOS (US-DIREITOS-001/002). Página pública: sem login, sem pacote, sem dado pessoal. Quem entrou
 * no sistema vê a mesma página dentro dele ({@see MenuParaQuemEntrou}).
 * As respostas do checklist ficam no navegador (as regras vêm daqui e são as mesmas do teste de contrato).
 */
class GuiaController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $biz = $request->hasSession() ? $request->session()->get('user.business_id') : null;

        return Inertia::render('Direitos/Public/Guia', [
            'secoes' => GuiaDireitos::secoes(),
            'perguntas' => ChecklistDireitos::perguntas(),
            'direitos' => ChecklistDireitos::direitos(),
            'links' => GuiaDireitos::linksPublicos(),
            'aviso' => (string) config('direitos.aviso_educativo'),
            'versao' => ['guia' => GuiaDireitos::VERSAO, 'checklist' => ChecklistDireitos::VERSAO],
            // Só decide se mostra o atalho para o dossiê; o premium continua barrado no middleware.
            'no_sistema' => (bool) $request->attributes->get(MenuParaQuemEntrou::NO_SISTEMA, false),
            'premium' => $user !== null && app(DireitosAcesso::class)->liberado($user, $biz),
        ]);
    }
}
