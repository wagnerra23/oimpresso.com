<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Middleware;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;
use Symfony\Component\HttpFoundation\Response;

/**
 * A porta do Financeiro para quem só vê parte das contas: a própria loja, com `por_loja` ligada, ou os centros marcados em
 * Segurança (US-FIN-102). Quem vê a empresa inteira passa direto.
 *
 * 1. Só entra nos endereços de `DA_PESSOA`, que já mostram a parte dela. Os outros somam a empresa, e endereço novo do
 *    Financeiro nasce fechado para ela até entrar nesta lista.
 * 2. Toda conta citada pelo número, no endereço ou no que foi enviado, tem de estar na lista dela. Senão, 404. Na baixa vale
 *    também a conta da venda que ela abre em Vendas: o botão Receber de lá usa este endereço.
 */
final class SomaTodasAsLojas
{
    public const DA_PESSOA = ['dashboard', 'dashboard.alias', 'boletos.index', 'contas-pagar.index', 'contas-receber.index', 'cowork-sidebar-data',
        'caixa.index', 'caixa.lancar', 'caixa.aprovar', 'caixa.movimentos',
        'categorias.index', 'categorias.store', 'categorias.update', 'categorias.destroy', 'categorias.toggle', 'plano-contas.index', 'plano-contas.classe-custo',
        'conciliacao.index', 'conciliacao.ignorar', 'conciliacao.lancar', 'conciliacao.match',
        'configuracoes.contador.index', 'configuracoes.contador.grant', 'configuracoes.contador.revoke',
        'rotinas.index', 'rotinas.arquivo', 'rotinas.store', 'rotinas.previa',
        'unificado.index', 'unificado.novo', 'unificado.store', 'unificado.update', 'unificado.bulk', 'unificado.bulk-update-categoria', 'unificado.buscar-cliente',
        'unificado.sugerir-valor', 'unificado.saldo-sparkline', 'unificado.ocr-boleto', 'unificado.baixar', 'unificado.estornar', 'unificado.perda',
        'unificado.conferir', 'unificado.unconferir', 'unificado.renegociar', 'unificado.acordos.papel', 'unificado.agrupamentos.desfazer',
        'unificado.solicitar-aprovacao', 'unificado.aprovar', 'unificado.rejeitar', 'unificado.audit', 'unificado.comments', 'unificado.comments.add',
        'unificado.emitir-boleto', 'unificado.link-pagamento', 'unificado.anexos.list', 'unificado.anexos.store', 'unificado.anexos.download', 'unificado.anexos.destroy'];

    public function __construct(private readonly TitulosDaPessoa $titulos, private readonly ContasDaLoja $contas)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $quem = $request->user();
        if (! $quem instanceof User || ! $this->titulos->limitada($biz = (int) $quem->business_id, $quem)) {
            return $next($request);
        }
        abort_unless($request->routeIs(array_map(fn (string $t) => "financeiro.{$t}", self::DA_PESSOA)), 403, 'Esta tela soma a empresa inteira, e o seu acesso é só a uma parte.');

        $citadas = $this->citadas($request, $biz);
        $delas = Titulo::query()->where('business_id', $biz)->whereIn('id', $citadas);
        $delas = $request->routeIs('financeiro.unificado.baixar') ? $this->contas->limitarAoReceber($delas, $biz, $quem) : $this->contas->limitar($delas, $biz, $quem);
        abort_if($citadas !== [] && $delas->count() < count($citadas), 404);
        $turno = $request->routeIs('financeiro.caixa.*') ? (int) ($request->route('turno') ?? $request->route('id')) : 0;
        abort_if($turno > 0 && ! $this->contas->turnos(DB::table('cash_registers')->where('business_id', $biz)->where('id', $turno), $biz, $quem)->exists(), 404);

        return $next($request);
    }

    /** @return list<int> os títulos da empresa que o pedido cita, sem repetir */
    private function citadas(Request $request, int $biz): array
    {
        $rota = $request->route();
        $ids = [];
        if ($request->routeIs('financeiro.unificado.acordos.*', 'financeiro.unificado.agrupamentos.*')) {
            $ids = DB::table('fin_titulo_agrupamento_itens')->where('business_id', $biz)->where('agrupamento_id', (int) $rota->parameter('id'))->pluck('titulo_id')->all();
            abort_if($ids === [], 404);
        } elseif ($request->routeIs('financeiro.unificado.*')) {
            $ids = array_filter([$rota->parameter('id'), $rota->parameter('tituloId')]);
        }
        $enviado = $request->all();
        array_walk_recursive($enviado, function ($v, $chave) use (&$ids): void {
            if ($chave === 'titulo_id' && is_numeric($v)) {
                $ids[] = $v;
            }
        });
        if ($request->routeIs('financeiro.unificado.*')) {
            $ids = [...$ids, ...array_filter((array) $request->input('ids', []), is_numeric(...))];
        }

        return array_values(array_unique(array_map(intval(...), $ids)));
    }
}
