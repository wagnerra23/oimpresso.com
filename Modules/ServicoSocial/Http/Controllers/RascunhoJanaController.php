<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\RascunhoIa;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Services\RascunhoDaJana;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * Rascunho da Jana numa seção do laudo conjunto (E1-04 · ADR 0478). Mesmo portão do laudo:
 * laudo da empresa e plano no alcance do LinhaCuidado (senão 404); cada ação só pelo profissional
 * da seção (senão 403). As regras moram no {@see RascunhoDaJana}.
 */
class RascunhoJanaController extends Controller
{
    public function __construct(private readonly ServicoSocialAcesso $acesso, private readonly RascunhoDaJana $jana) {}

    public function gerar(Request $request, int $id, int $secao): RedirectResponse
    {
        [$laudo, $plano, $s] = $this->alvo($request, $id, $secao);
        $this->jana->gerar($plano, $laudo, $s, $request->user());

        return back()->with('success', 'A Jana escreveu um rascunho. Leia, use o que servir e revise antes de assinar.');
    }

    public function usar(Request $request, int $id, int $secao, int $rascunho): RedirectResponse
    {
        [$laudo, $plano, $s] = $this->alvo($request, $id, $secao);
        $this->jana->usar($plano, $laudo, $s, $this->rascunho($s, $rascunho), $request->user());

        return back()->with('success', 'Texto da Jana levado para a seção. Ajuste e marque "Revisei" para poder assinar.');
    }

    public function revisei(Request $request, int $id, int $secao, int $rascunho): RedirectResponse
    {
        [, $plano, $s] = $this->alvo($request, $id, $secao);
        $request->validate(['confirmo' => ['accepted']], ['confirmo.accepted' => 'Confirme que leu e concorda com o texto da seção.']);
        $this->jana->revisei($plano, $s, $this->rascunho($s, $rascunho), $request->user());

        return back()->with('success', 'Revisão registrada. A seção já pode ser assinada.');
    }

    public function descartar(Request $request, int $id, int $secao, int $rascunho): RedirectResponse
    {
        [, $plano, $s] = $this->alvo($request, $id, $secao);
        $this->jana->descartar($plano, $s, $this->rascunho($s, $rascunho), $request->user());

        return back()->with('success', 'Rascunho descartado.');
    }

    /** @return array{0: Laudo, 1: Plano, 2: Secao} */
    private function alvo(Request $request, int $id, int $secaoId): array
    {
        $biz = (int) $request->session()->get('user.business_id');
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $laudo = Laudo::query()->where('business_id', $biz)->whereKey($id)->firstOrFail();
        $plano = $this->acesso->planoOuFalha((int) $laudo->plano_id, $request->user());
        $secao = Secao::query()->where('business_id', $biz)->where('laudo_id', $laudo->id)->whereKey($secaoId)->firstOrFail();

        return [$laudo, $plano, $secao];
    }

    private function rascunho(Secao $secao, int $id): RascunhoIa
    {
        return RascunhoIa::query()->where('business_id', $secao->business_id)->where('secao_id', $secao->id)->whereKey($id)->firstOrFail();
    }
}
