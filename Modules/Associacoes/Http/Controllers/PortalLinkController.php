<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;

/**
 * Gerar e revogar o link da área da associada (ADR 0451 D6 · US-ASSOC-005). Endpoint JSON chamado
 * pelo botão "Área" da tela de associadas (Associadas.tsx, UC-ASSOCI-09).
 *
 * Quem pode: `associacoes.editar` (ou superadmin) E alcance sobre a associação da associada (D4):
 * na empresa da associação, a própria associação; na da plataforma, o representante só a dele. Fora do
 * alcance, ou de outra empresa, é 404 — a associada "não existe" para quem não a enxerga.
 *
 * Gerar devolve link e PIN UMA vez; o banco guarda só os hashes. Gerar de novo revoga o anterior.
 *
 * Um link só (ADR 0488 D1 · US-NP-018 passo a): com `associacoes.portal.link_do_nucleo` ligado, o link
 * gerado é o do app do paciente (`/paciente/{token}`), emitido pelo núcleo. Desligado (padrão até o
 * cartão da associação entrar no app, passo b), segue o link da área. Os links antigos já enviados
 * continuam valendo nos dois casos; com a chave ligada, revogar derruba os dois.
 */
class PortalLinkController extends Controller
{
    public function __construct(
        private readonly PortalAssociadaService $tokens,
        private readonly AssociacoesAcesso $acesso,
        private readonly LinkDoAppDaAssociada $linkDoApp,
    ) {}

    public function store(Request $request, int $id): JsonResponse
    {
        $associada = $this->associadaAlcancavel($request, $id);

        if ((bool) config('associacoes.portal.link_do_nucleo', false)) {
            try {
                $r = $this->linkDoApp->emitir($associada);
            } catch (DomainException) {
                return response()->json(['erro' => 'associada_desligada'], 422);
            }

            return response()->json([
                'link' => $r['link'],
                'pin' => $r['pin'],
                'expira_em' => $r['expires_at']->toDateString(),
            ], 201);
        }

        // Link novo da área: o link do app que nasceu do antigo (passo c) cai junto, com o PIN antigo.
        app(\Modules\Associacoes\Services\Portal\LinkAntigoParaOApp::class)->revogarNascidosDaArea($associada);
        try {
            $r = $this->tokens->emitir($associada, (int) $request->user()->id);
        } catch (DomainException) {
            return response()->json(['erro' => 'associada_desligada'], 422);
        }

        return response()->json([
            'link' => rtrim((string) config('associacoes.portal.url_base', url('/')), '/').'/associacoes/m/'.$r['token'],
            'pin' => $r['pin'],
            'expira_em' => $r['expires_at']->toDateString(),
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $associada = $this->associadaAlcancavel($request, $id);
        $revogados = $this->tokens->revogar($associada);
        // O link do app é um por paciente: se a pessoa também é paciente da Fisio na mesma empresa, revogar
        // aqui derruba o dela também. Por isso só com o link do núcleo ligado (quem o emitiu foi a associação).
        if ((bool) config('associacoes.portal.link_do_nucleo', false)) {
            $this->linkDoApp->revogar($associada);
        } else {
            // ADR 0488 D3: o link do app que nasceu do link antigo (passo c) cai com ele.
            app(\Modules\Associacoes\Services\Portal\LinkAntigoParaOApp::class)->revogarNascidosDaArea($associada);
        }

        return response()->json(['revogados' => $revogados]);
    }

    private function associadaAlcancavel(Request $request, int $id): Associada
    {
        $user = $request->user();
        abort_unless($user->can(AssociacoesAcesso::PERMISSAO_EDITAR) || $user->can('superadmin'), 403);

        // Empresa explícita além do escopo global (que não filtra sem `user.business_id` na sessão);
        // o alcance D4 restringe às associações do usuário.
        $biz = (int) $request->session()->get('user.business_id');
        abort_if($biz <= 0, 403);
        $query = Associada::query()->where('assoc_associadas.business_id', $biz)->whereKey($id);

        /** @var Associada $associada */
        $associada = $this->acesso->restringir($query, $user)->firstOrFail();

        return $associada;
    }
}
