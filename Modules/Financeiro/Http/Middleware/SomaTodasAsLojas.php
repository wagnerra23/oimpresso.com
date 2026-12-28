<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Middleware;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Telas do Financeiro que somam a empresa inteira (US-FIN-102): com `por_loja` ligada, quem só vê a própria loja não entra,
 * porque o total mostraria o das outras. Sem a função, ou com todas as lojas, nada muda.
 */
final class SomaTodasAsLojas
{
    private const TELAS = ['fluxo.*', 'impostos.*', 'dre.*', 'exportacao-contabil.*', 'custeio-rkw.*', 'relatorios.*', 'cobranca.*', 'extrato.*',
        'contas-bancarias.*', 'conciliacao.upload', 'conciliacao.aplicar-regras', 'conciliacao.reabrir'];

    public function __construct(private readonly TitulosDaPessoa $titulos)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $quem = $request->user();
        abort_if($request->routeIs(array_map(fn (string $t) => "financeiro.{$t}", self::TELAS)) && $quem instanceof User && $this->titulos->limitada((int) $quem->business_id, $quem),
            403, 'Esta tela soma a empresa inteira, e o seu acesso é só a uma parte.');

        return $next($request);
    }
}
