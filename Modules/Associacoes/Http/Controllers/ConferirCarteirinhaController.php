<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CarteirinhaConferivel;

/**
 * Conferência da carteirinha digital pelo QR (C2 · US-ASSOC-027). Mesmo desenho da conferência
 * de documento do Fisio (`fisio/conferir/{codigo}`): página própria, sem layout do sistema,
 * throttle na rota, `noindex` e `no-store`.
 *
 * De fora, só "confere", a associação, as iniciais e desde quando. Logado na MESMA empresa da
 * carteirinha, com `associacoes.access` (a associação conferindo), também o nome completo.
 * Código adulterado, associada desligada ou empresa sem o pacote: 404 com "não confere".
 */
class ConferirCarteirinhaController extends Controller
{
    private const VIEW = __DIR__.'/../../Resources/views/conferir-carteirinha.blade.php';

    public function __construct(
        private readonly CarteirinhaConferivel $carteirinhas,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function show(Request $request, string $codigo): Response
    {
        $r = $this->carteirinhas->conferir($codigo);
        if ($r === null) {
            return response(view()->file(self::VIEW, ['confere' => false])->render(), 404)
                ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
        }

        $u = $request->user();
        $daAssociacao = $u !== null
            && (int) $request->session()->get('user.business_id') === $r['business_id']
            && (int) ($u->business_id ?? 0) === $r['business_id']
            && $this->acesso->liberado($u, $r['business_id']);

        return response(view()->file(self::VIEW, [
            'confere' => true,
            'associacao' => $r['associacao'],
            'nome' => $daAssociacao ? $r['nome'] : null,
            'iniciais' => CarteirinhaConferivel::iniciais($r['nome']),
            'numero' => CarteirinhaConferivel::numero($r['associada']),
            'desde' => $r['associada']->entrou_em?->format('d/m/Y'),
        ])->render())->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }
}
