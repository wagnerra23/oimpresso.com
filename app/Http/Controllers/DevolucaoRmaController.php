<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\Financeiro\TitulosDaPessoa;
use App\Domain\Devolucao\Models\DevolucaoRma;
use App\Domain\Devolucao\Services\RmaDaDevolucao;
use App\Exceptions\SellReturnExceedsSold;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Acesso\LojasPermitidas;
use App\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * RMA — envio ao fabricante (Devolução V3.2, onda 5, 2026-12-09, decisão do Luiz "rma OK").
 *
 *   GET  /vendas/devolucoes/rma                    lista com abas por estado e gaveta (?ver=)
 *   POST /vendas/devolucoes/rma                    abre o RMA (fornecedor + itens das ocorrências)
 *   POST /vendas/devolucoes/rma/{rma}/enviar       aberto → enviado (o estoque sai do local)
 *   POST /vendas/devolucoes/rma/{rma}/resolver     substituído | creditado | recusado
 *   POST /vendas/devolucoes/rma/{rma}/cancelar     aberto ou enviado → cancelado
 *
 * REGRA MESTRE: este controller NÃO mexe em estoque nem em valor; tudo o que grava passa pelo
 * RmaDaDevolucao. Respostas JSON `{mensagem, rma}`; regra recusada = 422 com a mensagem.
 *
 * Permissão: `access_sell_return` (o RMA é da empresa, não de quem registrou a devolução: quem só
 * tem `access_own_sell_return` não abre nem vê RMA). Tier 0 (ADR 0093): a empresa vem da SESSÃO e
 * vai explícita ao serviço; RMA de outra empresa = 404.
 */
class DevolucaoRmaController extends Controller
{
    private const POR_PAGINA = 25;

    public function __construct(private readonly RmaDaDevolucao $rmas)
    {
    }

    public function index(Request $request): InertiaResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->exigirTabela();

        $estado = (string) $request->query('estado', '');
        if ($estado !== '' && ! array_key_exists($estado, DevolucaoRma::ESTADOS)) {
            $estado = '';
        }
        $q = trim((string) $request->query('q', ''));
        $ver = (int) $request->query('ver', 0);

        return Inertia::render('SellReturn/Rma/Index', [
            'abas' => fn () => $this->abas($businessId),
            'rmas' => fn () => $this->linhas($businessId, $estado, $q),
            'detalhe' => fn () => $ver > 0 ? $this->detalhe($businessId, $ver) : null,
            'filtros' => ['estado' => $estado, 'q' => $q],
            'financeiro' => $this->temFinanceiro(),
        ]);
    }

    public function abrir(Request $request): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->exigirTabela();
        $v = $request->validate([
            'fornecedor_id' => ['required', 'integer', 'min:1'],
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.ocorrencia_item_id' => ['required', 'integer', 'min:1'],
            'itens.*.quantidade' => ['required', 'numeric', 'gt:0'],
            'observacao' => ['nullable', 'string', 'max:1000'],
        ]);
        $itens = [];
        foreach ($v['itens'] as $i) {
            $itens[] = ['ocorrencia_item_id' => (int) $i['ocorrencia_item_id'], 'quantidade' => (float) $i['quantidade']];
        }
        $observacao = isset($v['observacao']) ? (string) $v['observacao'] : null;
        foreach (DB::table('devolucao_ocorrencia_itens as i')->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')->join('transactions as v', 'v.id', '=', 'o.origem_transaction_id')
            ->where('i.business_id', $businessId)->whereIn('i.id', array_column($itens, 'ocorrencia_item_id'))->selectRaw('COALESCE(i.destino_location_id, v.location_id) as loja')->distinct()->pluck('loja') as $loja) {
            app(\App\Services\Loja\LojaDoUsuario::class)->exigir($businessId, 'RMA', $loja); // UC-VLOJ-776
        }

        return $this->responder(
            fn () => $this->rmas->abrir($businessId, (int) $v['fornecedor_id'], $itens, $observacao, (int) auth()->id()),
            'RMA aberto. Envie ao fabricante quando a mercadoria sair.'
        );
    }

    public function enviar(Request $request, int $rma): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->rmaDaEmpresa($businessId, $rma);

        return $this->responder(
            fn () => $this->rmas->enviar($businessId, $rma, (int) auth()->id()),
            'RMA enviado: a mercadoria saiu do estoque.'
        );
    }

    public function resolver(Request $request, int $rma): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->rmaDaEmpresa($businessId, $rma);
        $v = $request->validate([
            'resultado' => ['required', 'string', 'in:' . implode(',', DevolucaoRma::RESULTADOS)],
            'valor_credito' => ['nullable', 'numeric', 'min:0'],
            'vencimento' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $resultado = (string) $v['resultado'];
        $valor = isset($v['valor_credito']) ? (float) $v['valor_credito'] : null;
        $vencimento = isset($v['vencimento']) ? (string) $v['vencimento'] : null;

        $mensagens = [
            DevolucaoRma::ESTADO_SUBSTITUIDO => 'RMA substituído: a mercadoria voltou ao estoque.',
            DevolucaoRma::ESTADO_CREDITADO => 'RMA creditado: o título a receber do fornecedor está no Financeiro.',
            DevolucaoRma::ESTADO_RECUSADO => 'RMA recusado pelo fabricante.',
        ];

        return $this->responder(
            fn () => $this->rmas->resolver($businessId, $rma, $resultado, $valor, $vencimento, (int) auth()->id()),
            $mensagens[$resultado]
        );
    }

    public function cancelar(Request $request, int $rma): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->rmaDaEmpresa($businessId, $rma);
        $motivo = (string) $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']])['motivo'];

        return $this->responder(
            fn () => $this->rmas->cancelar($businessId, $rma, $motivo, (int) auth()->id()),
            'RMA cancelado.'
        );
    }

    // ── Lista e gaveta ───────────────────────────────────────────────────────────────────────

    private function base(int $businessId): Builder
    {
        $quem = auth()->user();
        // Um RMA é de um local só: o da prateleira ou, nas perdas, o da venda. Limita quem só vê a própria loja (US-FIN-102 ou `conferir_loja`).
        $lojas = $quem instanceof User ? (app()->bound(TitulosDaPessoa::class) ? app(TitulosDaPessoa::class)->lojas($businessId, $quem) : null) ?? LojasPermitidas::de($quem) : null;

        return DB::table('devolucao_rmas as r')
            ->leftJoin('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', '=', $businessId);
            })
            ->where('r.business_id', $businessId)
            ->when($lojas !== null, fn ($q) => $q->where(fn ($w) => $w->where('r.created_by', (int) $quem->id)->orWhereExists(fn ($e) => $e->selectRaw('1')->from('devolucao_rma_itens as li')
                ->join('devolucao_ocorrencia_itens as lo', 'lo.id', '=', 'li.ocorrencia_item_id')->join('devolucao_ocorrencias as oc', 'oc.id', '=', 'lo.ocorrencia_id')->join('transactions as lv', 'lv.id', '=', 'oc.origem_transaction_id')
                ->whereColumn('li.rma_id', 'r.id')->where('li.business_id', $businessId)->whereIn(DB::raw('COALESCE(li.location_id, lv.location_id)'), $lojas))));
    }

    /** @return list<array{estado:string, rotulo:string, n:int}> */
    private function abas(int $businessId): array
    {
        $contagem = $this->base($businessId)
            ->groupBy('r.estado')
            ->select('r.estado', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'r.estado');

        $abas = [];
        foreach (DevolucaoRma::ESTADOS as $codigo => $rotulo) {
            $abas[] = ['estado' => $codigo, 'rotulo' => $rotulo, 'n' => (int) ($contagem[$codigo] ?? 0)];
        }

        return $abas;
    }

    private function linhas(int $businessId, string $estado, string $q): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = $this->base($businessId)->select(
            'r.id',
            'r.numero',
            'r.estado',
            'r.created_at',
            'r.enviado_em',
            'r.resolvido_em',
            'r.valor_credito',
            'r.titulo_id',
            'c.name as fornecedor_nome',
            'c.supplier_business_name as fornecedor_empresa',
            DB::raw('(SELECT COUNT(*) FROM devolucao_rma_itens ri WHERE ri.rma_id = r.id AND ri.business_id = r.business_id) as n_itens'),
            DB::raw('(SELECT COALESCE(SUM(ri.quantidade * ri.custo), 0) FROM devolucao_rma_itens ri WHERE ri.rma_id = r.id AND ri.business_id = r.business_id) as custo_total')
        );
        if ($estado !== '') {
            $query->where('r.estado', $estado);
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('r.numero', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('c.supplier_business_name', 'like', $like);
            });
        }

        $pagina = $query->orderByDesc('r.id')->paginate(self::POR_PAGINA)->withQueryString();
        $fora = $this->contasDeFora($businessId, collect($pagina->items())->pluck('titulo_id')->filter()->all());

        return $pagina->through(fn ($r) => [
                'id' => (int) $r->id,
                'numero' => (string) $r->numero,
                'estado' => (string) $r->estado,
                'data' => (string) $r->created_at,
                'enviado_em' => $r->enviado_em === null ? null : (string) $r->enviado_em,
                'resolvido_em' => $r->resolvido_em === null ? null : (string) $r->resolvido_em,
                'fornecedor' => $r->fornecedor_empresa ?: $r->fornecedor_nome,
                'itens' => (int) $r->n_itens,
                'custo' => round((float) $r->custo_total, 2),
                'valor_credito' => $r->valor_credito === null || in_array((int) $r->titulo_id, $fora, true) ? null : round((float) $r->valor_credito, 2),
            ]);
    }

    /**
     * Dos títulos, os que a pessoa não vê no Financeiro.
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function contasDeFora(int $businessId, array $ids): array
    {
        $ids = array_values(array_map('intval', $ids));

        return $ids === [] || ! ContasDaPessoa::limitada($businessId) ? []
            : array_values(array_diff($ids, ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $ids), $businessId)->pluck('id')->map(fn ($i) => (int) $i)->all()));
    }

    /** Gaveta: o RMA, os itens com a ocorrência de onde vieram e as ações do estado. */
    private function detalhe(int $businessId, int $id): ?array
    {
        $r = $this->base($businessId)
            ->leftJoin('users as u', 'u.id', '=', 'r.created_by')
            ->where('r.id', $id)
            ->first(['r.*', 'c.name as fornecedor_nome', 'c.supplier_business_name as fornecedor_empresa', 'u.first_name as autor']);
        if ($r === null) {
            return null;
        }

        $itens = DB::table('devolucao_rma_itens as ri')
            ->join('devolucao_ocorrencia_itens as i', function ($j) use ($businessId) {
                $j->on('i.id', '=', 'ri.ocorrencia_item_id')->where('i.business_id', '=', $businessId);
            })
            ->join('devolucao_ocorrencias as o', function ($j) use ($businessId) {
                $j->on('o.id', '=', 'i.ocorrencia_id')->where('o.business_id', '=', $businessId);
            })
            ->join('products as p', function ($j) use ($businessId) {
                $j->on('p.id', '=', 'ri.product_id')->where('p.business_id', '=', $businessId);
            })
            ->leftJoin('variations as va', 'va.id', '=', 'ri.variation_id')
            ->leftJoin('units as un', 'un.id', '=', 'p.unit_id')
            ->leftJoin('business_locations as bl', function ($j) use ($businessId) {
                $j->on('bl.id', '=', 'ri.location_id')->where('bl.business_id', '=', $businessId);
            })
            ->where('ri.business_id', $businessId)
            ->where('ri.rma_id', $r->id)
            ->orderBy('ri.id')
            ->get(['ri.*', 'o.id as ocorrencia_id', 'o.numero as ocorrencia_numero', 'p.name as produto', 'p.type as produto_tipo', 'va.name as variacao', 'va.sub_sku', 'un.short_name as unidade', 'bl.name as local'])
            ->map(fn ($i) => [
                'id' => (int) $i->id,
                'produto' => $i->produto_tipo === 'variable' && $i->variacao ? "{$i->produto} - {$i->variacao}" : (string) $i->produto,
                'sku' => $i->sub_sku,
                'unidade' => (string) ($i->unidade ?? ''),
                'quantidade' => round((float) $i->quantidade, 4),
                'custo' => round((float) $i->custo, 2),
                'onde' => $i->location_id === null ? 'Perdas' : (string) ($i->local ?? '—'),
                'em_perdas' => $i->location_id === null,
                'ocorrencia_id' => (int) $i->ocorrencia_id,
                'ocorrencia_numero' => (string) $i->ocorrencia_numero,
            ])
            ->all();

        $titulo = null;
        if ($r->titulo_id !== null && Schema::hasTable('fin_titulos')) {
            $t = ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $r->titulo_id), $businessId)->first(['id', 'numero', 'vencimento', 'valor_total', 'valor_aberto', 'status']);
            $titulo = $t === null ? null : [
                'id' => (int) $t->id,
                'numero' => (string) $t->numero,
                'vencimento' => (string) $t->vencimento,
                'valor' => round((float) $t->valor_total, 2),
                'aberto' => round((float) $t->valor_aberto, 2),
                'status' => (string) $t->status,
            ];
        }
        $ajuste = $r->ajuste_transaction_id === null ? null : DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'stock_adjustment')
            ->where('id', $r->ajuste_transaction_id)
            ->first(['id', 'ref_no']);

        $temPerdas = (bool) array_filter($itens, fn (array $i) => $i['em_perdas']);

        return [
            'id' => (int) $r->id,
            'numero' => (string) $r->numero,
            'estado' => (string) $r->estado,
            'fornecedor' => $r->fornecedor_empresa ?: $r->fornecedor_nome,
            'observacao' => $r->observacao,
            'autor' => $r->autor,
            'criado_em' => (string) $r->created_at,
            'enviado_em' => $r->enviado_em === null ? null : (string) $r->enviado_em,
            'resolvido_em' => $r->resolvido_em === null ? null : (string) $r->resolvido_em,
            'motivo_cancelamento' => $r->motivo_cancelamento,
            'valor_credito' => $r->valor_credito === null || ($r->titulo_id !== null && $this->contasDeFora($businessId, [$r->titulo_id]) !== []) ? null : round((float) $r->valor_credito, 2),
            'custo' => round(array_sum(array_map(fn (array $i) => $i['quantidade'] * $i['custo'], $itens)), 2),
            'itens' => $itens,
            'ajuste' => $ajuste === null ? null : ['id' => (int) $ajuste->id, 'numero' => (string) $ajuste->ref_no],
            'titulo' => $titulo,
            'tem_perdas' => $temPerdas,
            'acoes' => [
                'enviar' => $r->estado === DevolucaoRma::ESTADO_ABERTO,
                'resolver' => $r->estado === DevolucaoRma::ESTADO_ENVIADO,
                'substituir' => $r->estado === DevolucaoRma::ESTADO_ENVIADO && ! $temPerdas,
                'creditar' => $r->estado === DevolucaoRma::ESTADO_ENVIADO && $this->temFinanceiro(),
                'cancelar' => in_array($r->estado, [DevolucaoRma::ESTADO_ABERTO, DevolucaoRma::ESTADO_ENVIADO], true),
            ],
        ];
    }

    // ── Peças ────────────────────────────────────────────────────────────────────────────────

    /** @param  callable(): DevolucaoRma  $acao */
    private function responder(callable $acao, string $mensagem): JsonResponse
    {
        try {
            $rma = $acao();
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            // A exceção se desenha como 200 {success:0} em ajax: a tela leria "registrada" com tudo
            // desfeito pela transação. Aqui ela vira recusa clara, e o detalhe vai para o log.
            report($e);

            return response()->json(['mensagem' => 'O estoque deste produto não fecha com as compras (lote) neste local; nada foi gravado. Fale com o suporte.'], 422);
        }

        return response()->json([
            'mensagem' => $mensagem,
            'rma' => [
                'id' => (int) $rma->id,
                'numero' => (string) $rma->numero,
                'estado' => (string) $rma->estado,
                'ajuste_transaction_id' => $rma->ajuste_transaction_id,
                'titulo_id' => $rma->titulo_id,
                'valor_credito' => $rma->valor_credito === null ? null : round((float) $rma->valor_credito, 2),
            ],
        ]);
    }

    /** O título do crédito precisa do Financeiro (opcional: FQCN + class_exists). */
    private function temFinanceiro(): bool
    {
        return interface_exists(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
            && app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
            && Schema::hasTable('fin_titulos');
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    /** Mesma checagem das telas da devolução, sem o "só as minhas": o RMA é da empresa. */
    private function exigirAcesso(): void
    {
        $user = auth()->user();
        if (! $user->can('access_sell_return')) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function exigirTabela(): void
    {
        if (! Schema::hasTable('devolucao_rmas')) {
            abort(404);
        }
    }

    /** O RMA é desta empresa. Fora disso: 404. */
    private function rmaDaEmpresa(int $businessId, int $id): void
    {
        $this->exigirTabela();
        if (! $this->base($businessId)->where('r.id', $id)->exists()) {
            abort(404);
        }
        // UC-VLOJ-776: um RMA é de um local só, e mexe no estoque dele.
        if (! request()->isMethod('get')) {
            app(\App\Services\Loja\LojaDoUsuario::class)->exigir($businessId, 'RMA', DB::table('devolucao_rma_itens')->where('rma_id', $id)->whereNotNull('location_id')->value('location_id'));
        }
    }
}
