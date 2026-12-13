<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Contracts\Producao\ProducaoDaVenda;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Núcleo da gráfica V3, frente F3 (US-SELL-083): o que a gaveta da venda mostra da produção.
 *
 *   GET /sells/{id}/producao            → painel das OS do PCP da venda (UC-SH-01..04)
 *   GET /sells/{id}/cartoes-do-gerente  → cartões abertos do gerente sobre a venda e as OS dela
 *
 * Só leitura. Gerar o link da prova é o endpoint da Produção (`POST /producao/ordens/{id}/aprovacao-arte`),
 * que a tela chama direto; aprovar cartão é na tela do motor.
 *
 * Quem vê: a mesma permissão de abrir a venda na gaveta (`direct_sell.view`, `view_own_sell_only`
 * ou `view_commission_agent_sell`); quem só vê as próprias, só as próprias. A empresa vem da sessão
 * e venda de outra empresa = 404 sem dizer se o id existe (ADR 0093). Os cartões, além disso, só o
 * dono vê (regra da tela do motor, dentro do contrato); os outros recebem lista vazia.
 */
class ProducaoDaVendaController extends Controller
{
    /** Cartões que a gaveta mostra no máximo, somando a venda e as OS dela. */
    public const LIMITE_CARTOES = 5;

    public function producao(Request $request, int $id, ProducaoDaVenda $producao): JsonResponse
    {
        $businessId = $this->vendaVisivel($request, $id);
        $painel = $producao->painel($businessId, $id);
        $user = $request->user();

        return response()->json($painel + [
            // O botão só aparece para quem a Produção deixaria gerar o link; ela confere de novo (e o pacote).
            'pode_gerar_prova' => $user !== null && ($user->can('producao.access') || $user->can('superadmin')),
        ]);
    }

    public function cartoes(Request $request, int $id, ProducaoDaVenda $producao, CartoesDoTrabalho $motor): JsonResponse
    {
        $businessId = $this->vendaVisivel($request, $id);
        $user = $request->user();
        abort_if($user === null, 403);

        $cartoes = $motor->cartoes($businessId, $user, 'venda', $id);
        foreach ($producao->ordens($businessId, $id) as $ordemId) {
            if (count($cartoes) >= self::LIMITE_CARTOES) {
                break;
            }
            array_push($cartoes, ...$motor->cartoes($businessId, $user, 'op', $ordemId));
        }

        // Propostas (esperando o dono) antes das aprovadas; a ordem de cada grupo é a do motor.
        usort($cartoes, static fn (array $a, array $b): int => ($a['estado'] === 'proposta' ? 0 : 1) <=> ($b['estado'] === 'proposta' ? 0 : 1));

        return response()->json(['cartoes' => array_slice($cartoes, 0, self::LIMITE_CARTOES)]);
    }

    /** Empresa da sessão, se o usuário vê esta venda; senão 403 (sem permissão) ou 404 (não é dele). */
    private function vendaVisivel(Request $request, int $id): int
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $todas = $user->can('direct_sell.view');
        $proprias = $user->can('view_own_sell_only');
        $doComissionado = $user->can('view_commission_agent_sell');
        abort_unless($todas || $proprias || $doComissionado, 403);

        $businessId = (int) $request->session()->get('user.business_id');
        abort_if($businessId <= 0 || $id <= 0, 404);

        $venda = DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')->where('id', $id)
            ->first(['id', 'created_by', 'commission_agent']);
        abort_if($venda === null, 404);

        if (! $todas) {
            $userId = (int) $user->getAuthIdentifier();
            $minha = ($proprias && (int) $venda->created_by === $userId)
                || ($doComissionado && (int) ($venda->commission_agent ?? 0) === $userId);
            abort_unless($minha, 404);
        }

        return $businessId;
    }
}
