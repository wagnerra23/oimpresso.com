<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\CashRegister;
use App\Domain\Devolucao\Models\DevolucaoMotivoDestino;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Devolucao\Services\AprovacaoDaDevolucao;
use App\Domain\Devolucao\Services\DescontoDaVendaNaDevolucao;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Domain\Devolucao\Services\InspecaoDaDevolucao;
use App\Domain\Devolucao\Services\NotaDeCreditoDaOcorrencia;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\RazaoDaDevolucao;
use App\Domain\Devolucao\Services\RefacaoDaDevolucao;
use App\Domain\Devolucao\Services\RmaDaDevolucao;
use App\Exceptions\SellReturnExceedsSold;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Sells\PreviaFinanceiraDevolucao;
use App\Services\Sells\ValeTrocaException;
use App\Services\Sells\ValeTrocaService;
use App\Scopes\ScopeByBusiness;
use App\Services\Loja\TrocaDeOutraLoja;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\TransactionUtil;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Telas das ocorrências de devolução de VENDA (ADR 0465, onda 1, passo 3).
 *
 *   GET    /vendas/devolucoes                        lista com abas por estado, KPIs e gaveta (?ver=)
 *          ?estado=anteriores                        devoluções gravadas antes das ocorrências, SÓ LEITURA
 *   GET    /vendas/devolucoes/venda/{venda}          registro: saldo por linha, "já voltou N na DV-x",
 *                                                    motivo e depósito por item (?rascunho= retoma)
 *   POST   /vendas/devolucoes/venda/{venda}/rascunho salva o rascunho no servidor (cria ou atualiza)
 *   POST   /vendas/devolucoes/venda/{venda}/concluir confirma (e recebe, no balcão)
 *   POST   /vendas/devolucoes/{ocorrencia}/confirmar|receber|cancelar
 *   DELETE /vendas/devolucoes/{ocorrencia}           exclui rascunho
 *   POST   /vendas/devolucoes/{ocorrencia}/reembolso paga ao cliente o que falta (aposenta o modal antigo)
 *   POST   /vendas/devolucoes/{ocorrencia}/boleto/{titulo}  reemite o boleto da parcela abatida
 *   POST   /vendas/devolucoes/{ocorrencia}/documentos refaz os documentos pendentes (onda 4)
 *
 * Onda 5 (RMA, 2026-12-09): a gaveta traz o bloco `rma` (itens "Devolver" com o que já foi ao
 * fabricante e os fornecedores); abrir, enviar e resolver o RMA ficam no DevolucaoRmaController.
 *
 * Onda 3 (financeiro da devolução): ao concluir, a pessoa escolhe o que fazer com o valor
 * (FinanceiroDaDevolucao): abater as parcelas, crédito com validade, vale-troca, parcela a pagar,
 * estorno na adquirente ou cobrar normalmente (venda sem nota).
 *
 * Onda 4 (Refazer e Abater): cada item escolhe Não entra, Devolver, Refazer ou Abater. Depois de
 * efetivada a ocorrência, os documentos saem nesta ordem: NF-e de devolução → Nota de Crédito
 * (abatimento de venda com NF-e) → OS de retrabalho (e a venda em rascunho, na refação cobrável).
 * Documento que falhar fica pendente e a gaveta oferece "Gerar documentos pendentes".
 *
 * REGRA MESTRE: este controller NÃO calcula valor nem mexe em estoque. Tudo o que grava passa pelo
 * OcorrenciaDevolucaoVenda (o único que escreve no acumulado da devolução). Os números que a tela
 * mostra antes de salvar são prévia; o total que vale é o do servidor, devolvido ao salvar.
 *
 * Tier 0 (ADR 0093): o business_id vem da SESSÃO e vai explícito ao serviço. Venda e ocorrência
 * são conferidas contra a empresa, contra os locais permitidos ao usuário e, para quem só tem
 * access_own_sell_return, contra o autor da ocorrência. Fora disso: 404.
 */
class DevolucaoVendaController extends Controller
{
    private const POR_PAGINA = 25;

    /**
     * Aba das devoluções anteriores às ocorrências: o `sell_return` que nenhuma ocorrência usa como
     * acumulador (o backfill não rodou para ele). Decisão do [F] em 2026-12-04: dado real de cliente
     * não ganha linha nem muda; a tela LÊ o legado como está, inclusive total negativo herdado.
     */
    public const ANTERIORES = 'anteriores';

    /** Rótulos dos estados da venda (protótipo Devolução V3.2, ESTADOS_DEV). */
    public const ESTADOS = [
        DevolucaoOcorrencia::ESTADO_RASCUNHO => 'Rascunho',
        DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO => 'Aguardando recebimento',
        DevolucaoOcorrencia::ESTADO_NOTA_AUTORIZADA => 'Nota autorizada',
        DevolucaoOcorrencia::ESTADO_FINANCEIRO_PENDENTE => 'Financeiro pendente',
        DevolucaoOcorrencia::ESTADO_EM_PRODUCAO => 'Em produção',
        DevolucaoOcorrencia::ESTADO_CONCLUIDA => 'Concluída',
        DevolucaoOcorrencia::ESTADO_CANCELADA => 'Cancelada',
    ];

    public function __construct(
        private readonly OcorrenciaDevolucaoVenda $ocorrencias,
        private readonly TransactionUtil $transactionUtil,
        private readonly FinanceiroDaDevolucao $financeiro,
        private readonly RefacaoDaDevolucao $refacao,
        private readonly NotaDeCreditoDaOcorrencia $notaDeCredito,
        private readonly RazaoDaDevolucao $razao,
    ) {
    }

    // ── Lista ────────────────────────────────────────────────────────────────────────────────

    public function index(Request $request): InertiaResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);

        $estado = (string) $request->query('estado', '');
        if ($estado !== '' && $estado !== self::ANTERIORES && ! array_key_exists($estado, self::ESTADOS)) {
            $estado = '';
        }
        $q = trim((string) $request->query('q', ''));
        $ver = (int) $request->query('ver', 0);

        return Inertia::render('SellReturn/Ocorrencias/Index', [
            'abas' => fn () => $this->abas($businessId),
            'anteriores' => fn () => $this->baseAnteriores($businessId)->count(),
            'kpis' => fn () => $this->kpis($businessId),
            'ocorrencias' => fn () => $estado === self::ANTERIORES
                ? $this->linhasAnteriores($businessId, $q)
                : $this->linhas($businessId, $estado, $q),
            'detalhe' => fn () => $ver > 0 ? $this->detalhe($businessId, $ver) : null,
            'filtros' => ['estado' => $estado, 'q' => $q],
            'permissions' => [
                'registrar' => true,
                'configurar' => $this->podeConfigurar(),
            ],
        ]);
    }

    /** Base do escopo: ocorrências de venda da empresa, nos locais permitidos, "só as minhas". */
    private function base(int $businessId): Builder
    {
        $query = DB::table('devolucao_ocorrencias as o')
            ->join('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'o.origem_transaction_id')->where('v.business_id', '=', $businessId);
            })
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_VENDA);

        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            // UC-VLOJ-406: a troca da venda de outra loja continua à vista de quem a registrou.
            $deOutraLoja = app(\App\Services\Loja\RegrasDaLoja::class)->ligada($businessId, TrocaDeOutraLoja::CHAVE);
            $query->where(fn ($q) => $q->whereIn('v.location_id', $permitidos)->when($deOutraLoja, fn ($w) => $w->orWhere('o.created_by', (int) auth()->id())));
        }
        if ($this->soAsProprias()) {
            $query->where('o.created_by', (int) auth()->id());
        }

        return $query;
    }

    /** @return list<array{estado:string, rotulo:string, n:int}> */
    private function abas(int $businessId): array
    {
        $contagem = $this->base($businessId)
            ->groupBy('o.estado')
            ->select('o.estado', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'o.estado');

        $abas = [];
        foreach (self::ESTADOS as $codigo => $rotulo) {
            $abas[] = ['estado' => $codigo, 'rotulo' => $rotulo, 'n' => (int) ($contagem[$codigo] ?? 0)];
        }

        return $abas;
    }

    /** @return array{registradas_mes:int, em_andamento:int, valor_mes:float, a_pagar:int} */
    private function kpis(int $businessId): array
    {
        $inicio = now()->startOfMonth();
        $fim = now()->endOfMonth();

        return [
            'registradas_mes' => (int) $this->base($businessId)
                ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_RASCUNHO)
                ->whereBetween('o.created_at', [$inicio, $fim])
                ->count(),
            'em_andamento' => (int) $this->base($businessId)
                ->whereNotIn('o.estado', [DevolucaoOcorrencia::ESTADO_CONCLUIDA, DevolucaoOcorrencia::ESTADO_CANCELADA])
                ->count(),
            // Só o que conta no acumulado (R3): efetivada e não cancelada.
            'valor_mes' => round((float) $this->base($businessId)
                ->whereNotNull('o.efetivada_em')
                ->whereNull('o.cancelada_em')
                ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
                ->whereBetween('o.efetivada_em', [$inicio, $fim])
                ->sum('o.total'), 2),
            // Vendas com devolução ainda não paga ao cliente (situação do pagamento do sell_return).
            'a_pagar' => (int) $this->base($businessId)
                ->join('transactions as sr', function ($j) use ($businessId) {
                    $j->on('sr.id', '=', 'o.acumulador_transaction_id')->where('sr.business_id', '=', $businessId);
                })
                ->where('sr.payment_status', '<>', 'paid')
                ->distinct()
                ->count('sr.id'),
        ];
    }

    private function linhas(int $businessId, string $estado, string $q): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = $this->base($businessId)
            ->leftJoin('contacts as c', 'c.id', '=', 'v.contact_id')
            ->leftJoin('transactions as sr', function ($j) use ($businessId) {
                $j->on('sr.id', '=', 'o.acumulador_transaction_id')->where('sr.business_id', '=', $businessId);
            })
            ->select(
                'sr.payment_status as situacao_pagamento',
                'o.id',
                'o.numero',
                'o.estado',
                'o.canal',
                'o.total',
                'o.created_at',
                'o.efetivada_em',
                'v.id as venda_id',
                'v.invoice_no as venda_numero',
                'c.name as contato_nome',
                'c.supplier_business_name as contato_empresa',
                DB::raw('(SELECT COUNT(*) FROM devolucao_ocorrencia_itens i WHERE i.ocorrencia_id = o.id AND i.business_id = o.business_id) as n_itens'),
                DB::raw('(SELECT MIN(i.motivo) FROM devolucao_ocorrencia_itens i WHERE i.ocorrencia_id = o.id AND i.business_id = o.business_id) as motivo')
            );

        if ($estado !== '') {
            $query->where('o.estado', $estado);
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('o.numero', 'like', $like)
                    ->orWhere('v.invoice_no', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('c.supplier_business_name', 'like', $like);
            });
        }

        return $query->orderByDesc('o.id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => (int) $r->id,
                'numero' => (string) $r->numero,
                'estado' => (string) $r->estado,
                'canal' => (string) $r->canal,
                'data' => (string) $r->created_at,
                'efetivada_em' => $r->efetivada_em === null ? null : (string) $r->efetivada_em,
                'venda_id' => (int) $r->venda_id,
                'venda_numero' => (string) $r->venda_numero,
                'cliente' => $r->contato_empresa ?: $r->contato_nome,
                'itens' => (int) $r->n_itens,
                'motivo' => $r->motivo === null ? null : (DevolucaoOcorrenciaItem::MOTIVOS[$r->motivo]['rotulo'] ?? (string) $r->motivo),
                'total' => round((float) $r->total, 2),
                // Só a ocorrência que entrou no acumulado tem pagamento ao cliente.
                'situacao_pagamento' => $r->efetivada_em === null || $r->estado === DevolucaoOcorrencia::ESTADO_CANCELADA
                    ? null : $r->situacao_pagamento,
            ]);
    }

    /**
     * Devoluções de venda gravadas antes das ocorrências (o `sell_return` sem ocorrência que o use como
     * acumulador). Mesmo escopo da lista: empresa, locais permitidos e "só as minhas" (autor do
     * `sell_return`). SÓ LEITURA: nenhuma consulta aqui grava, e o total é o `final_total` como está.
     */
    private function baseAnteriores(int $businessId): Builder
    {
        $query = DB::table('transactions as sr')
            ->join('transactions as v', function ($j) use ($businessId) {
                $j->on('v.id', '=', 'sr.return_parent_id')->where('v.business_id', '=', $businessId);
            })
            ->where('sr.business_id', $businessId)
            ->where('sr.type', 'sell_return')
            ->whereNotExists(function ($s) use ($businessId) {
                $s->select(DB::raw(1))
                    ->from('devolucao_ocorrencias as o')
                    ->whereColumn('o.acumulador_transaction_id', 'sr.id')
                    ->where('o.business_id', $businessId);
            });

        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $query->whereIn('v.location_id', $permitidos);
        }
        if ($this->soAsProprias()) {
            $query->where('sr.created_by', (int) auth()->id());
        }

        return $query;
    }

    private function linhasAnteriores(int $businessId, string $q): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = $this->baseAnteriores($businessId)
            ->leftJoin('contacts as c', 'c.id', '=', 'v.contact_id')
            ->select(
                'sr.id',
                'sr.invoice_no',
                'sr.transaction_date',
                'sr.final_total',
                'sr.payment_status',
                'v.id as venda_id',
                'v.invoice_no as venda_numero',
                'c.name as contato_nome',
                'c.supplier_business_name as contato_empresa',
                DB::raw('(SELECT COUNT(*) FROM transaction_sell_lines l WHERE l.transaction_id = v.id AND l.quantity_returned > 0 AND l.children_type <> \'combo\') as n_itens')
            );

        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('sr.invoice_no', 'like', $like)
                    ->orWhere('v.invoice_no', 'like', $like)
                    ->orWhere('c.name', 'like', $like)
                    ->orWhere('c.supplier_business_name', 'like', $like);
            });
        }

        return $query->orderByDesc('sr.transaction_date')
            ->orderByDesc('sr.id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => (int) $r->id,
                'numero' => (string) $r->invoice_no,
                'estado' => 'anterior',
                'canal' => 'legado',
                'data' => (string) $r->transaction_date,
                'efetivada_em' => (string) $r->transaction_date,
                'venda_id' => (int) $r->venda_id,
                'venda_numero' => (string) $r->venda_numero,
                'cliente' => $r->contato_empresa ?: $r->contato_nome,
                'itens' => (int) $r->n_itens,
                'motivo' => null,
                // Como está no banco, sem recalcular (pode ser negativo no legado).
                'total' => round((float) $r->final_total, 2),
                'situacao_pagamento' => $r->payment_status === null ? null : (string) $r->payment_status,
            ]);
    }

    /** Gaveta: a ocorrência, os itens e o que cada um gerou. Fora do escopo do usuário: null. */
    private function detalhe(int $businessId, int $id): ?array
    {
        $o = $this->base($businessId)
            ->leftJoin('contacts as c', 'c.id', '=', 'v.contact_id')
            ->leftJoin('business_locations as bl', 'bl.id', '=', 'v.location_id')
            ->leftJoin('transactions as sr', function ($j) use ($businessId) {
                $j->on('sr.id', '=', 'o.acumulador_transaction_id')->where('sr.business_id', '=', $businessId);
            })
            ->where('o.id', $id)
            ->select(
                'o.*',
                'v.invoice_no as venda_numero',
                'v.location_id as venda_location_id',
                'bl.name as venda_local',
                'c.name as contato_nome',
                'c.supplier_business_name as contato_empresa',
                'sr.invoice_no as acumulador_numero'
            )
            ->first();
        if ($o === null) {
            return null;
        }

        $itens = DB::table('devolucao_ocorrencia_itens as i')
            ->join('transaction_sell_lines as l', 'l.id', '=', 'i.transaction_sell_line_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as va', 'va.id', '=', 'l.variation_id')
            ->leftJoin('units as su', 'su.id', '=', 'i.sub_unit_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('business_locations as dl', function ($j) use ($businessId) {
                $j->on('dl.id', '=', 'i.destino_location_id')->where('dl.business_id', '=', $businessId);
            })
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $o->id)
            ->where('p.business_id', $businessId)
            ->orderBy('i.id')
            ->select(
                'i.*',
                'p.name as produto',
                'p.type as produto_tipo',
                'va.name as variacao',
                'va.sub_sku',
                'su.short_name as sub_unidade',
                'su.base_unit_multiplier',
                'u.short_name as unidade',
                'dl.name as destino_local'
            )
            ->get()
            ->map(function ($i) use ($o) {
                $multiplicador = $i->sub_unit_id !== null && (float) $i->base_unit_multiplier > 0 ? (float) $i->base_unit_multiplier : 1.0;

                return [
                    'id' => (int) $i->id,
                    'produto' => $i->produto_tipo === 'variable' && $i->variacao ? "{$i->produto} - {$i->variacao}" : (string) $i->produto,
                    'sku' => $i->sub_sku,
                    'quantidade' => round((float) $i->quantidade / $multiplicador, 4),
                    'unidade' => (string) ($i->sub_unit_id !== null ? $i->sub_unidade : $i->unidade),
                    'total' => round((float) $i->total, 2),
                    'motivo' => $i->motivo === null ? null : (DevolucaoOcorrenciaItem::MOTIVOS[$i->motivo]['rotulo'] ?? (string) $i->motivo),
                    'destino' => $i->destino_tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA
                        ? 'Perdas'
                        : ((int) $i->destino_location_id === (int) $o->venda_location_id ? (string) $o->venda_local : (string) ($i->destino_local ?? '—')),
                    'destino_tipo' => (string) $i->destino_tipo,
                    'movimento_id' => $i->movimento_transaction_id === null ? null : (int) $i->movimento_transaction_id,
                    // Onda 4: devolver, refazer ou abater (com o percentual e a base do abatimento).
                    'resolucao' => (string) ($i->resolucao ?? DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER),
                    'percentual' => $i->percentual_abatimento === null ? null : round((float) $i->percentual_abatimento, 2),
                    'base_abatimento' => $i->base_abatimento === null ? null : round((float) $i->base_abatimento, 2),
                    // Partes: o mesmo item pode ter várias linhas, cada uma com a causa (setor).
                    'parte' => (int) ($i->parte ?? 1),
                    'causa' => isset($i->causa) ? (DevolucaoOcorrenciaItem::CAUSAS[$i->causa] ?? (string) $i->causa) : null,
                    // Onda 5: laudo da inspeção no recebimento (nulo sem laudo).
                    'inspecao' => isset($i->inspecao_condicao) ? [
                        'condicao' => (string) $i->inspecao_condicao,
                        'rotulo' => InspecaoDaDevolucao::CONDICOES[$i->inspecao_condicao] ?? (string) $i->inspecao_condicao,
                        'obs' => $i->inspecao_obs ?? null,
                        'em' => isset($i->inspecionado_em) ? (string) $i->inspecionado_em : null,
                    ] : null,
                ];
            })
            ->all();

        $efetivada = $o->efetivada_em !== null && $o->estado !== DevolucaoOcorrencia::ESTADO_CANCELADA;
        $modelo = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail((int) $o->id);
        $refacao = $this->refacao->resumo($businessId, $modelo);
        $notaCredito = $this->notaDeCreditoDaGaveta($businessId, $modelo, $efetivada);
        $devolucaoVenda = $o->acumulador_transaction_id === null
            ? null
            : $this->devolucaoDaVenda($businessId, (int) $o->acumulador_transaction_id, (int) $o->origem_transaction_id);
        $financeiro = $this->financeiroDaGaveta($businessId, (int) $o->id, (int) $o->origem_transaction_id, $devolucaoVenda, $efetivada);
        $aprovacao = app(AprovacaoDaDevolucao::class)->situacao($businessId, $modelo);
        $rma = $this->rmaDaGaveta($businessId, $modelo);

        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'estado' => (string) $o->estado,
            'canal' => (string) $o->canal,
            'motivo_geral' => $o->motivo_geral,
            'venda_id' => (int) $o->origem_transaction_id,
            'venda_numero' => (string) $o->venda_numero,
            'local' => $o->venda_local,
            'cliente' => $o->contato_empresa ?: $o->contato_nome,
            'acumulador_numero' => $o->acumulador_numero,
            'criada_em' => (string) $o->created_at,
            'efetivada_em' => $o->efetivada_em,
            'cancelada_em' => $o->cancelada_em,
            'motivo_cancelamento' => $o->motivo_cancelamento,
            // 2026-12-23: por que devolveu mais que o valor pago, e quem registrou (UC-DVOC-40).
            'desconto_motivo' => $this->motivoDoDesconto($businessId, $modelo),
            'totais' => [
                'antes_imposto' => round((float) $o->total_antes_imposto, 2),
                'imposto' => round((float) $o->imposto, 2),
                'desconto' => round((float) $o->desconto_valor, 2),
                'total' => round((float) $o->total, 2),
                'abatimento' => round((float) ($o->abatimento_total ?? 0), 2),
            ],
            'itens' => $itens,
            'refacao' => $refacao,
            'nota_credito' => $notaCredito,
            'devolucao_venda' => $devolucaoVenda,
            'nfe' => $this->nfeDaOcorrencia($businessId, (int) $o->id, $efetivada),
            'financeiro' => $financeiro,
            // Aba "Rastro": cada efeito → para onde foi → valor, com links; baixas e totais por causa.
            'rastro' => $this->razao->rastro($businessId, $modelo),
            // Onda 5: alçada (pedido e aprovação) e as opções da inspeção no recebimento.
            'aprovacao' => $aprovacao,
            'inspecao' => $this->inspecaoDaTela($businessId),
            // Onda 5 · RMA: os itens "Devolver" com o que já foi ao fabricante, e os fornecedores.
            'rma' => $rma,
            'acoes' => [
                'vale_troca' => $efetivada && $devolucaoVenda !== null && $devolucaoVenda['a_pagar'] > 0 && $devolucaoVenda['cliente_aceita_vale'],
                'imprimir' => $devolucaoVenda !== null,
                'continuar' => $o->estado === DevolucaoOcorrencia::ESTADO_RASCUNHO,
                'excluir' => $o->estado === DevolucaoOcorrencia::ESTADO_RASCUNHO,
                'receber' => $o->estado === DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO,
                'cancelar' => ! in_array($o->estado, [DevolucaoOcorrencia::ESTADO_RASCUNHO, DevolucaoOcorrencia::ESTADO_CANCELADA], true),
                'reembolsar' => $efetivada && $financeiro['a_pagar_ao_cliente'] > 0 && (bool) auth()->user()?->can('sell.payments'),
                // Onda 4: Nota de Crédito ou OS/venda da refação que não saíram na conclusão.
                'documentos' => $efetivada && (($notaCredito['pendente'] ?? false) || ($refacao['pendente'] ?? false)),
                // Onda 5: rascunho acima do limite, ainda sem aprovação, e o usuário aprova.
                'aprovar' => $o->estado === DevolucaoOcorrencia::ESTADO_RASCUNHO && $aprovacao['exige'] && ! $aprovacao['aprovada'] && $aprovacao['pode_aprovar'],
                // Onda 5: enviar ao fabricante o que ainda não está em RMA (RMA é da empresa: access_sell_return).
                'rma' => $rma !== null && $rma['pode_abrir'],
            ],
        ];
    }

    /**
     * Onda 5 · bloco "Fabricante (RMA)" da gaveta. Null sem item "Devolver" (ou sem a tabela).
     * Quem só tem `access_own_sell_return` vê o que foi, mas não abre RMA.
     *
     * @return array{itens: list<array<string, mixed>>, pode_abrir: bool, fornecedores: list<array{id:int, nome:string}>}|null
     */
    private function rmaDaGaveta(int $businessId, DevolucaoOcorrencia $o): ?array
    {
        $servico = app(RmaDaDevolucao::class);
        $bloco = $servico->daOcorrencia($businessId, $o);
        if ($bloco === null) {
            return null;
        }
        $pode = $bloco['pode_abrir'] && (bool) auth()->user()?->can('access_sell_return');

        return [
            'itens' => $bloco['itens'],
            'pode_abrir' => $pode,
            'fornecedores' => $pode ? $servico->fornecedores($businessId) : [],
        ];
    }

    /**
     * Onda 4 · bloco "Nota de Crédito" da gaveta. Null quando a ocorrência não tem item abatido.
     * `modo`: nota (abate com Nota de Crédito), financeiro (venda sem NF-e 55: só no financeiro) ou
     * bloqueado (a chave da Nota de Crédito foi desligada depois do abatimento, por exemplo).
     *
     * @return array{modo:string, motivo:?string, emitida:?array<string, mixed>, recusa:?string, pendente:bool}|null
     */
    private function notaDeCreditoDaGaveta(int $businessId, DevolucaoOcorrencia $o, bool $efetivada): ?array
    {
        $temAbater = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $o->id)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_ABATER)
            ->exists();
        if (! $temAbater) {
            return null;
        }
        $emitida = $this->notaDeCredito->valendo($businessId, (int) $o->id);
        $situacao = $this->notaDeCredito->situacao($businessId, (int) $o->origem_transaction_id);
        $modo = $emitida !== null ? NotaDeCreditoDaOcorrencia::MODO_NOTA : $situacao['modo'];

        return [
            'modo' => $modo,
            'motivo' => $situacao['motivo'],
            'emitida' => $emitida,
            'recusa' => $emitida === null ? $this->notaDeCredito->ultimaRecusa($businessId, (int) $o->id) : null,
            'pendente' => $efetivada && $emitida === null && $modo === NotaDeCreditoDaOcorrencia::MODO_NOTA,
        ];
    }

    /**
     * Onda 3 · bloco "Financeiro" da gaveta: a escolha da ocorrência e o que ela gravou, as parcelas
     * da venda (com "boleto a reemitir") e o que ainda falta pagar ao cliente, já descontado o que
     * está abatido na venda. Formas e contas do reembolso vêm junto.
     *
     * @param  array<string, mixed>|null  $devolucaoVenda
     * @return array<string, mixed>
     */
    private function financeiroDaGaveta(int $businessId, int $ocorrenciaId, int $vendaId, ?array $devolucaoVenda, bool $efetivada): array
    {
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail($ocorrenciaId);
        $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->find($vendaId);
        $sr = $devolucaoVenda === null ? null : Transaction::where('business_id', $businessId)->where('type', 'sell_return')->find($devolucaoVenda['id']);
        $aPagar = $sr === null ? 0.0 : $this->financeiro->aPagarAoCliente($businessId, $sr);

        $formas = [];
        $contas = [];
        if ($efetivada && $sr !== null && $aPagar > 0) {
            foreach (app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($this->transactionUtil->payment_types($sr->location_id, false, $businessId), $businessId) as $valor => $rotulo) {
                $formas[] = ['valor' => (string) $valor, 'rotulo' => (string) $rotulo];
            }
            $contas = DB::table('accounts')->where('business_id', $businessId)->where('is_closed', 0)
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->all();
        }

        $escolha = $this->financeiro->resumo($businessId, $o);
        if (isset($escolha['titulo']) && ContasDaPessoa::soAsDela($businessId, [['titulo_id' => (int) $escolha['titulo']['id']]]) === []) {
            $escolha = array_merge($escolha, ['titulo' => null, 'agrupamento' => null]);
        }

        return [
            'escolha' => $escolha,
            'parcelas' => $venda === null ? [] : ContasDaPessoa::soAsDela($businessId, $this->financeiro->parcelas($businessId, $venda)),
            'a_pagar_ao_cliente' => $aPagar,
            'formas_reembolso' => $formas,
            'contas' => $contas,
        ];
    }

    // ── Registro ─────────────────────────────────────────────────────────────────────────────

    public function registrar(Request $request, int $venda): InertiaResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $origem = $this->vendaDoUsuario($businessId, $venda);

        $rascunho = null;
        $rascunhoId = (int) $request->query('rascunho', 0);
        if ($rascunhoId > 0) {
            $rascunho = $this->rascunhoDaVenda($businessId, $rascunhoId, (int) $origem->id);
        }

        return Inertia::render('SellReturn/Ocorrencias/Registrar', [
            'venda' => $this->dadosDaVenda($businessId, $origem),
            'motivos' => $this->motivosDaEmpresa($businessId),
            'locais' => $this->locaisPermitidos($businessId),
            'rascunho' => $rascunho,
            // Onda 3: o que fazer com o valor (opções, parcelas da venda, "caixa", cartão, nota).
            'financeiro' => $this->situacaoParaAPessoa($businessId, $origem),
            // Onda 2: a venda pode ter NF-e de devolução ao concluir? Null = flag desligada ou sem
            // permissão fiscal (a opção nem aparece).
            'nfe' => $this->nfeLigadaParaUsuario($businessId)
                ? app(\Modules\NfeBrasil\Services\DevolucaoService::class)->situacaoDaVenda($businessId, (int) $origem->id)
                : null,
            // Onda 4: como esta venda abate (nota, financeiro ou bloqueado) e se a refação está ligada.
            'abatimento' => $this->notaDeCredito->situacao($businessId, (int) $origem->id),
            'refacao' => $this->refacao->situacaoDaVenda($businessId, (int) $origem->id) + [
                'motivos' => DevolucaoOcorrencia::MOTIVOS_REFACAO,
            ],
            // Troca no balcão (2026-12-09): o prazo da troca por desistência e o cliente para a venda
            // nova da troca (o vale vira saldo que o caixa aceita).
            'troca' => app(\App\Domain\Devolucao\Services\PrazoDaTroca::class)->situacao($businessId, $origem) + [
                'motivos_com_prazo' => \App\Domain\Devolucao\Services\PrazoDaTroca::MOTIVOS_COM_PRAZO,
                'contact_id' => $origem->contact_id === null ? null : (int) $origem->contact_id,
                'venda_url' => $this->telaDaVendaDaTroca($businessId),
            ],
            // Onda 5: aprovação por valor (alçada) e inspeção no recebimento do balcão.
            'aprovacao' => app(AprovacaoDaDevolucao::class)->situacao(
                $businessId,
                $rascunho === null ? null : DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->find($rascunho['id'])
            ),
            'inspecao' => $this->inspecaoDaTela($businessId),
            // Revisão do Wagner: a causa (setor responsável) de cada parte, separada do motivo.
            'causas' => array_map(fn ($valor, $rotulo) => ['valor' => $valor, 'rotulo' => $rotulo], array_keys(DevolucaoOcorrenciaItem::CAUSAS), DevolucaoOcorrenciaItem::CAUSAS),
        ]);
    }

    /** US-SELL-090: as peças da venda que ainda podem voltar, para a troca na frente de caixa. Quem grava é `concluir`. */
    public function pecas(Request $request, int $venda): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $origem = $this->vendaDoUsuario($businessId, $venda);
        $dados = $this->dadosDaVenda($businessId, $origem);

        return response()->json([
            'id' => $dados['id'], 'numero' => $dados['numero'], 'cliente' => $dados['cliente'], 'contact_id' => (int) $origem->contact_id,
            'paga' => $origem->getAttribute('payment_status') === 'paid',
            'aceita_vale' => $dados['cliente_aceita_vale'], 'desconto' => $dados['desconto_sugerido'], 'linhas' => $dados['linhas'],
            'motivos' => $this->motivosDaEmpresa($businessId),
            'prazo' => app(\App\Domain\Devolucao\Services\PrazoDaTroca::class)->situacao($businessId, $origem),
        ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Onde abrir a venda da troca sem perder o cliente (UC-DVREG-23). O balcão sem caixa aberto
     * desvia para a abertura de caixa e descarta o cliente da URL; aí a venda abre em /sells/create.
     * Null = o usuário não pode vender: a tela não oferece a opção.
     */
    private function telaDaVendaDaTroca(int $businessId): ?string
    {
        $user = auth()->user();
        $caixaAberto = CashRegister::where('business_id', $businessId)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->exists();

        if ($caixaAberto && $user->can('sell.create')) {
            return '/pos/create';
        }

        return $user->can('direct_sell.access') ? '/sells/create' : null;
    }

    /** @return array<string, mixed> */
    private function dadosDaVenda(int $businessId, Transaction $venda): array
    {
        $saldos = $this->ocorrencias->saldoPorLinha($businessId, (int) $venda->id);
        $porLinha = $this->ocorrenciasPorLinha($businessId, (int) $venda->id);
        // Onda 4 (A1/A2): o que cada unidade já perdeu em abatimentos efetivados.
        $abatidoPorUnidade = $this->ocorrencias->abatidoPorUnidadeBase($businessId, (int) $venda->id);
        $precisao = (int) (DB::table('business')->where('id', $businessId)->value('currency_precision') ?? 2);

        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $venda->contact_id)->first(['name', 'supplier_business_name']);
        $local = DB::table('business_locations')->where('business_id', $businessId)->where('id', $venda->location_id)->value('name');
        $imposto = $venda->tax_id === null ? null : DB::table('tax_rates')->where('business_id', $businessId)->where('id', $venda->tax_id)->first(['name', 'amount']);

        $linhas = [];
        $sellLines = TransactionSellLine::query()
            ->join('transactions as t', 't.id', '=', 'transaction_sell_lines.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('transaction_sell_lines.transaction_id', $venda->id)
            ->where('transaction_sell_lines.children_type', '<>', 'combo') // UC-EST-21: a peça volta com o kit
            ->select('transaction_sell_lines.*')
            ->orderBy('transaction_sell_lines.id')
            ->get();
        foreach ($sellLines as $linha) {
            $produto = DB::table('products as p')
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                ->leftJoin('variations as va', function ($j) use ($linha) {
                    $j->where('va.id', '=', (int) $linha->variation_id);
                })
                ->where('p.business_id', $businessId)
                ->where('p.id', $linha->product_id)
                ->first(['p.name', 'p.type', 'u.short_name', 'u.allow_decimal', 'va.name as variacao', 'va.sub_sku']);

            $multiplicador = 1.0;
            $unidade = (string) ($produto->short_name ?? '');
            $permiteDecimal = (int) ($produto->allow_decimal ?? 1) !== 0;
            $preco = (float) $linha->unit_price_inc_tax;
            if ($linha->sub_unit_id !== null) {
                $sub = DB::table('units')->where('id', $linha->sub_unit_id)->first(['short_name', 'allow_decimal', 'base_unit_multiplier']);
                $multiplicador = (float) ($sub->base_unit_multiplier ?? 1) ?: 1.0;
                $unidade = (string) ($sub->short_name ?? $unidade);
                $permiteDecimal = (int) ($sub->allow_decimal ?? 1) !== 0;
                /** @var TransactionSellLine $naSubUnidade */
                $naSubUnidade = $this->transactionUtil->recalculateSellLineTotals($businessId, clone $linha); // @phpstan-ignore argument.type
                $preco = (float) $naSubUnidade->unit_price_inc_tax;
            }
            // UC-VLOJ-69: a tela mostra o preço que a gravação vai creditar (chave `troca_pelo_valor_pago`).
            $preco *= app(\App\Services\Loja\PrecoPagoDaLinha::class)->fator($businessId, $linha);
            $s = $saldos[(int) $linha->id] ?? ['vendida' => 0.0, 'devolvida' => 0.0, 'reservada' => 0.0, 'saldo' => 0.0];
            $nome = (string) ($produto->name ?? '—');
            if (($produto->type ?? '') === 'variable' && ! empty($produto->variacao)) {
                $nome .= ' - ' . $produto->variacao;
            }

            $linhas[] = [
                'sell_line_id' => (int) $linha->id,
                'produto' => $nome,
                'sku' => $produto->sub_sku ?? null,
                'unidade' => $unidade,
                'permite_decimal' => $permiteDecimal,
                'preco_unitario' => round($preco, $precisao),
                // Onda 4: quanto cada unidade (da linha) já perdeu em abatimentos; a devolução e o
                // próximo abatimento usam o preço que sobrou (preco_unitario − abatido_unitario).
                'abatido_unitario' => round(($abatidoPorUnidade[(int) $linha->id] ?? 0.0) * $multiplicador, $precisao),
                // Na unidade da LINHA (a sub-unidade, quando a venda usou uma), como a pessoa digita.
                'vendida' => round($s['vendida'] / $multiplicador, 4),
                'devolvida' => round($s['devolvida'] / $multiplicador, 4),
                'reservada' => round($s['reservada'] / $multiplicador, 4),
                'saldo' => round($s['saldo'] / $multiplicador, 4),
                'ocorrencias' => array_map(fn ($oc) => [
                    'id' => $oc['id'],
                    'numero' => $oc['numero'],
                    'estado' => $oc['estado'],
                    'quantidade' => round($oc['quantidade'] / $multiplicador, 4),
                ], $porLinha[(int) $linha->id] ?? []),
            ];
        }

        $descontoDaVenda = app(DescontoDaVendaNaDevolucao::class)->situacao($venda);

        return [
            'id' => (int) $venda->id,
            'numero' => (string) $venda->getAttribute('invoice_no'),
            'data' => (string) $venda->getAttribute('transaction_date'),
            'cliente' => $contato === null ? null : ($contato->supplier_business_name ?: $contato->name),
            'local' => $local,
            'location_id' => (int) $venda->location_id,
            // UC-VLOJ-405: venda de loja que não é da pessoa; a peça entra na loja dela. Nulo = como sempre.
            'local_que_recebe' => app(TrocaDeOutraLoja::class)->lojaQueRecebe($businessId, $venda, request()->filled('loja') ? (int) request()->query('loja') : null),
            'imposto' => $imposto === null ? null : ['nome' => (string) $imposto->name, 'percentual' => (float) $imposto->amount],
            // US-VEST-021: vale-troca só para cliente cadastrado; o saldo do Cliente padrão seria de todos.
            'cliente_aceita_vale' => $this->clienteAceitaVale($businessId, (int) $venda->contact_id),
            'devolucao' => $this->devolucaoDaVendaPorOrigem($businessId, (int) $venda->id),
            // 2026-12-23 (DV-0005): o desconto da venda vale para a devolução, em % ou em valor fixo
            // (o fixo vira o percentual do subtotal); ilegível (fora de 0–100%) não sugere nada.
            'desconto_sugerido' => [
                'tipo' => 'percentage',
                'valor' => (float) ($descontoDaVenda['percentual'] ?? 0.0),
            ],
            'desconto_da_venda' => $descontoDaVenda,
            'linhas' => $linhas,
        ];
    }

    /**
     * "Já voltou N na DV-x": por linha, as ocorrências fora de rascunho e não canceladas.
     *
     * @return array<int, list<array{id:int, numero:string, estado:string, quantidade:float}>>
     */
    private function ocorrenciasPorLinha(int $businessId, int $vendaId): array
    {
        $saida = [];
        DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
            ->where('i.business_id', $businessId)
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_VENDA)
            ->where('o.origem_transaction_id', $vendaId)
            ->whereNull('o.cancelada_em')
            ->whereNotIn('o.estado', [DevolucaoOcorrencia::ESTADO_RASCUNHO, DevolucaoOcorrencia::ESTADO_CANCELADA])
            ->where('i.resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER)
            ->whereNotNull('i.transaction_sell_line_id')
            ->groupBy('i.transaction_sell_line_id', 'o.id', 'o.numero', 'o.estado')
            ->orderBy('o.id')
            ->select('i.transaction_sell_line_id', 'o.id', 'o.numero', 'o.estado', DB::raw('SUM(i.quantidade) as soma'))
            ->get()
            ->each(function ($r) use (&$saida) {
                $saida[(int) $r->transaction_sell_line_id][] = [
                    'id' => (int) $r->id,
                    'numero' => (string) $r->numero,
                    'estado' => (string) $r->estado,
                    'quantidade' => (float) $r->soma,
                ];
            });

        return $saida;
    }

    /**
     * Motivos com o depósito que vale HOJE para a empresa ("motivo → depósito", passo 2b).
     * `destino_location_id` nulo = o local da venda.
     *
     * UC-VLOJ-808: sem regra da empresa, "Defeito de fabricação" sugere Perdas. É só a sugestão das telas, que a pessoa vê e
     * troca; pedido que chega sem destino segue a regra gravada ou o padrão do motivo, como antes (DestinoDaDevolucao::resolver).
     *
     * @return list<array{codigo:string, rotulo:string, destino_tipo:string, destino_location_id:int|null, padrao_tipo:string}>
     */
    public static function motivosDaEmpresa(int $businessId): array
    {
        $regras = DevolucaoMotivoDestino::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->get()
            ->keyBy('motivo');

        $saida = [];
        foreach (DevolucaoOcorrenciaItem::MOTIVOS as $codigo => $m) {
            $regra = $regras->get($codigo);
            $tipo = $padrao = $codigo === 'defeito' ? DevolucaoOcorrenciaItem::DESTINO_PERDA : $m['destino_tipo'];
            $local = null;
            if ($regra !== null) {
                $tipo = (string) $regra->destino_tipo;
                $local = $regra->destino_location_id === null ? null : (int) $regra->destino_location_id;
            }
            $saida[] = [
                'codigo' => $codigo,
                'rotulo' => $m['rotulo'],
                'destino_tipo' => $tipo,
                'destino_location_id' => $local,
                'padrao_tipo' => $padrao,
            ];
        }

        return $saida;
    }

    /** @return list<array{id:int, nome:string}> */
    private function locaisPermitidos(int $businessId): array
    {
        $query = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1);
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $query->whereIn('id', $permitidos);
        }

        return $query->orderBy('name')->get(['id', 'name'])
            ->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])
            ->all();
    }

    /** @return array{id:int, numero:string, motivo_geral:mixed, desconto_motivo:mixed, desconto_tipo:string, desconto_valor:float, antes_imposto:float, total:float, itens:array<int, array<string, mixed>>, refacao_tipo:?string, refacao_motivo:?string} */
    private function rascunhoDaVenda(int $businessId, int $id, int $vendaId): array
    {
        $existe = $this->base($businessId)
            ->where('o.id', $id)
            ->where('o.origem_transaction_id', $vendaId)
            ->where('o.estado', DevolucaoOcorrencia::ESTADO_RASCUNHO)
            ->exists();
        if (! $existe) {
            abort(404);
        }
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail($id);
        $itens = DB::table('devolucao_ocorrencia_itens as i')
            ->leftJoin('units as su', 'su.id', '=', 'i.sub_unit_id')
            ->where('i.business_id', $businessId)
            ->where('i.ocorrencia_id', $id)
            ->orderBy('i.id')
            ->get(array_merge(
                ['i.transaction_sell_line_id', 'i.quantidade', 'i.sub_unit_id', 'su.base_unit_multiplier', 'i.motivo', 'i.destino_tipo', 'i.destino_location_id', 'i.resolucao', 'i.percentual_abatimento'],
                $this->razao->temPartes() ? ['i.causa'] : []
            ))
            ->map(function ($i) {
                $multiplicador = $i->sub_unit_id !== null && (float) $i->base_unit_multiplier > 0 ? (float) $i->base_unit_multiplier : 1.0;

                return [
                    'sell_line_id' => (int) $i->transaction_sell_line_id,
                    'quantidade' => round((float) $i->quantidade / $multiplicador, 4),
                    'motivo' => $i->motivo,
                    'destino_tipo' => (string) $i->destino_tipo,
                    'destino_location_id' => $i->destino_location_id === null ? null : (int) $i->destino_location_id,
                    'resolucao' => (string) ($i->resolucao ?? DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER),
                    'percentual' => $i->percentual_abatimento === null ? null : round((float) $i->percentual_abatimento, 2),
                    'causa' => isset($i->causa) ? (string) $i->causa : null,
                ];
            })
            ->all();
        $desconto = (float) $o->desconto_valor;
        $antes = (float) $o->total_antes_imposto;
        $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->find($vendaId);
        $reabrir = $venda === null ? ['tipo' => 'fixed', 'valor' => round($desconto, 2)] : app(DescontoDaVendaNaDevolucao::class)->paraReabrir($venda, $o);

        return [
            'id' => (int) $o->id,
            'numero' => (string) $o->numero,
            'motivo_geral' => $o->getAttribute('motivo_geral'),
            'desconto_motivo' => $o->getAttribute('desconto_motivo'),
            // 2026-12-23: o rascunho guarda o desconto em valor; reabre em % quando é o da venda
            // (acompanha os itens se a quantidade mudar), em valor quando foi mudado à mão.
            'desconto_tipo' => $reabrir['tipo'],
            'desconto_valor' => $reabrir['valor'],
            'antes_imposto' => round($antes, 2),
            'total' => round((float) $o->total, 2),
            'itens' => $itens,
            'refacao_tipo' => $o->refacao_tipo,
            'refacao_motivo' => $o->refacao_motivo,
        ];
    }

    // ── Gravação (tudo pelo serviço) ─────────────────────────────────────────────────────────

    /** Salva o rascunho no servidor: cria na primeira vez, atualiza depois (mesmo DV-xxxx). */
    public function salvarRascunho(Request $request, int $venda): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $origem = $this->vendaDoUsuario($businessId, $venda);
        $dados = $this->validarPedido($request);
        $dados['itens'] = $this->naLojaQueRecebe($businessId, $origem, $dados['itens']);

        // Onda 5: "Pedir aprovação" salva o rascunho e marca o pedido para quem aprova.
        $pedirAprovacao = $request->boolean('pedir_aprovacao');

        return $this->responder(function () use ($businessId, $origem, $dados, $pedirAprovacao) {
            return DB::transaction(function () use ($businessId, $origem, $dados, $pedirAprovacao) {
                if ($dados['rascunho_id'] !== null) {
                    $this->rascunhoDaVenda($businessId, $dados['rascunho_id'], (int) $origem->id);
                    $o = $this->ocorrencias->atualizarRascunho($businessId, $dados['rascunho_id'], $dados['itens'], $dados['opcoes']);
                } else {
                    $o = $this->ocorrencias->criarRascunho($businessId, (int) $origem->id, $dados['itens'], $dados['opcoes'] + [
                        'canal' => DevolucaoOcorrencia::CANAL_TELA,
                        'created_by' => (int) auth()->id(),
                    ]);
                }
                // 2026-12-23: o motivo de devolver mais que o valor pago vai junto; só concluir exige.
                app(DescontoDaVendaNaDevolucao::class)->conferir($origem, $o->refresh(), $dados['desconto_motivo'], false, $dados['opcoes']);

                return $pedirAprovacao ? app(AprovacaoDaDevolucao::class)->pedir($businessId, $o, (int) auth()->id()) : $o;
            });
        }, $pedirAprovacao ? 'Rascunho salvo; aprovação pedida.' : 'Rascunho salvo.');
    }

    /**
     * Conclui o registro: confirma (reserva o saldo) e, com a mercadoria na mão, recebe
     * (efetiva: estoque, acumulado e Financeiro). Sem a mercadoria, fica aguardando o recebimento.
     */
    public function concluir(Request $request, int $venda): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $origem = $this->vendaDoUsuario($businessId, $venda);
        $dados = $this->validarPedido($request);
        $dados['itens'] = $this->naLojaQueRecebe($businessId, $origem, $dados['itens']);
        // Onda 4: sem item "Devolver" não há mercadoria a esperar; a ocorrência efetiva na hora.
        $temDevolver = collect($dados['itens'])->contains(fn (array $i) => $i['resolucao'] === DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER);
        $receberAgora = ! $temDevolver || $request->boolean('receber_agora', true);
        // O vale só existe para o que entrou no acumulado: sem a mercadoria, nada a creditar.
        $valeTroca = $receberAgora && $request->boolean('vale_troca');
        // Onda 2: a NF-e de devolução sai no recebimento, dentro do fluxo (não num passo separado).
        $emitirNfe = $receberAgora && $temDevolver && $request->boolean('emitir_nfe') && $this->nfeLigadaParaUsuario($businessId);

        // Onda 3: com a escolha do financeiro, o vale antigo ("vale_troca") não é mais usado.
        $valeTroca = $valeTroca && $dados['escolha'] === null;

        // Onda 5: laudo da inspeção por linha da venda (só vale com a mercadoria na mão).
        $laudos = $receberAgora ? $this->laudosDoPedido($request) : [];

        $resposta = $this->responder(function () use ($businessId, $origem, $dados, $receberAgora, $laudos) {
            // Prazo da troca por desistência (2026-12-09): fora dele, só o administrador conclui.
            app(\App\Domain\Devolucao\Services\PrazoDaTroca::class)->conferir($businessId, $origem, $dados['itens']);

            return DB::transaction(function () use ($businessId, $origem, $dados, $receberAgora, $laudos) {
                if ($dados['rascunho_id'] !== null) {
                    $this->rascunhoDaVenda($businessId, $dados['rascunho_id'], (int) $origem->id);
                    $ocorrencia = $this->ocorrencias->atualizarRascunho($businessId, $dados['rascunho_id'], $dados['itens'], $dados['opcoes']);
                } else {
                    $ocorrencia = $this->ocorrencias->criarRascunho($businessId, (int) $origem->id, $dados['itens'], $dados['opcoes'] + [
                        'canal' => DevolucaoOcorrencia::CANAL_TELA,
                        'created_by' => (int) auth()->id(),
                    ]);
                }
                $this->financeiro->guardarEscolha($businessId, $ocorrencia, $dados['escolha']);
                // 2026-12-23: devolver mais que o valor pago (desconto menor que o da venda) pede motivo.
                app(DescontoDaVendaNaDevolucao::class)->conferir($origem, $ocorrencia->refresh(), $dados['desconto_motivo'], true, $dados['opcoes']);
                // Onda 5 · alçada: acima do limite, sem aprovação e sem poder aprovar, nada é gravado.
                app(AprovacaoDaDevolucao::class)->conferir($businessId, $ocorrencia->refresh());
                $ocorrencia = $this->ocorrencias->confirmar($businessId, (int) $ocorrencia->id);
                if (! $receberAgora) {
                    return $ocorrencia;
                }
                // Onda 5 · inspeção: o laudo é gravado antes de o estoque andar (Avariado vai para Perdas).
                $inspecao = app(InspecaoDaDevolucao::class);
                $inspecao->registrarPorLinha($businessId, $ocorrencia, $laudos, (int) auth()->id());
                $inspecao->conferirCompleta($businessId, $ocorrencia);

                return $this->ocorrencias->receber($businessId, (int) $ocorrencia->id);
            });
        }, $receberAgora ? 'Devolução registrada.' : 'Devolução confirmada; aguardando o recebimento.');

        if ($resposta->getStatusCode() !== 200) {
            return $resposta;
        }
        // Depois do commit, como na tela antiga: a devolução fica salva mesmo se o vale ou um
        // documento forem recusados, e a resposta diz por quê. Tudo pode ser refeito pela gaveta.
        $dadosResposta = (array) $resposta->getData(true);
        $ocorrenciaId = (int) $dadosResposta['ocorrencia']['id'];
        if ($valeTroca) {
            $dadosResposta['vale'] = $this->creditarVale($businessId, (int) $origem->id);
        }
        // Onda 4 · ordem de emissão: NF-e de devolução → Nota de Crédito → OS de retrabalho.
        $nfe = null;
        if ($emitirNfe) {
            $nfe = $this->emitirNfeDaOcorrencia($businessId, $ocorrenciaId);
            $dadosResposta['nfe'] = $nfe;
        }
        if ($receberAgora) {
            $dadosResposta['documentos'] = $this->gerarDocumentos($businessId, $ocorrenciaId, $nfe);
        }

        return response()->json($dadosResposta);
    }

    /**
     * Onda 4 · os documentos da ocorrência efetivada que ainda faltam, na ordem: Nota de Crédito
     * (só depois da NF-e de devolução, quando ela foi pedida e saiu) e a OS de retrabalho com a venda
     * em rascunho. Idempotente. Nunca lança: a ocorrência já está salva.
     *
     * @param  array{ok:bool, mensagem:string}|null  $nfe  resultado da NF-e pedida agora (null = não pedida)
     * @return array{nota_credito:?array{ok:bool, mensagem:string}, refacao:?array{ok:bool, mensagem:string}}
     */
    private function gerarDocumentos(int $businessId, int $ocorrenciaId, ?array $nfe): array
    {
        $saida = ['nota_credito' => null, 'refacao' => null];
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->find($ocorrenciaId);
        if ($o === null || $o->efetivada_em === null || $o->estado === DevolucaoOcorrencia::ESTADO_CANCELADA) {
            return $saida;
        }

        if ($this->notaDeCredito->precisaDeNota($businessId, $o) && $this->notaDeCredito->valendo($businessId, $ocorrenciaId) === null) {
            if ($nfe !== null && ! $nfe['ok']) {
                $saida['nota_credito'] = ['ok' => false, 'mensagem' => 'A Nota de Crédito sai depois da NF-e de devolução: emita a NF-e e gere os documentos pendentes pela gaveta.'];
            } elseif (! $this->nfeLigadaParaUsuario($businessId)) {
                $saida['nota_credito'] = ['ok' => false, 'mensagem' => 'A Nota de Crédito ficou pendente: quem tem a permissão fiscal gera pela gaveta.'];
            } else {
                $trava = Cache::lock("devolucao:nc:{$businessId}:{$ocorrenciaId}", 120);
                if (! $trava->get()) {
                    $saida['nota_credito'] = ['ok' => false, 'mensagem' => 'A Nota de Crédito desta ocorrência já está sendo emitida.'];
                } else {
                    try {
                        $saida['nota_credito'] = $this->notaDeCredito->emitir($businessId, $ocorrenciaId);
                        $nc = $this->notaDeCredito->valendo($businessId, $ocorrenciaId);
                        if ($nc !== null) {
                            $this->razao->anotarDocumento($businessId, $ocorrenciaId, RazaoDaDevolucao::EFEITO_ABATIMENTO, RazaoDaDevolucao::DOC_NOTA_CREDITO, $nc['id'], $nc['numero']);
                        }
                    } catch (\Throwable $e) {
                        report($e);
                        $saida['nota_credito'] = ['ok' => false, 'mensagem' => 'Não foi possível emitir a Nota de Crédito agora. A ocorrência está salva; tente de novo pela gaveta.'];
                    } finally {
                        $trava->release();
                    }
                }
            }
        }

        $temRefazer = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER)
            ->exists();
        if ($temRefazer) {
            try {
                $r = $this->refacao->abrir($businessId, $ocorrenciaId, (int) auth()->id());
                $this->anotarOrdens($businessId, $o);
                $ordens = count($r['ordens']);
                $saida['refacao'] = [
                    'ok' => true,
                    'mensagem' => ($ordens === 1 ? 'OS de retrabalho aberta' : "{$ordens} OS de retrabalho abertas")
                        . ($r['venda_id'] !== null ? ' e venda nova em rascunho.' : '.'),
                ];
            } catch (SellReturnExceedsSold $e) {
                $saida['refacao'] = ['ok' => false, 'mensagem' => $e->getMessage()];
            } catch (\Throwable $e) {
                report($e);
                $saida['refacao'] = ['ok' => false, 'mensagem' => 'Não foi possível abrir a OS de retrabalho agora. A ocorrência está salva; tente de novo pela gaveta.'];
            }
        }

        return $saida;
    }

    /** Razão: cada parte "refazer" com a OS dela (o número é o id da OS). */
    private function anotarOrdens(int $businessId, DevolucaoOcorrencia $o): void
    {
        $efeito = $o->refacao_tipo === DevolucaoOcorrencia::REFACAO_COBRAVEL ? RazaoDaDevolucao::EFEITO_REFACAO_COBRAVEL : RazaoDaDevolucao::EFEITO_RETRABALHO;
        DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $o->id)
            ->where('resolucao', DevolucaoOcorrenciaItem::RESOLUCAO_REFAZER)
            ->whereNotNull('ordem_id')
            ->get(['id', 'ordem_id'])
            ->each(fn (DevolucaoOcorrenciaItem $i) => $this->razao->anotarDocumento($businessId, (int) $o->id, $efeito, RazaoDaDevolucao::DOC_OS, (int) $i->ordem_id, (string) $i->ordem_id, (int) $i->id));
    }

    /** Onda 4 · "Gerar documentos pendentes" pela gaveta (Nota de Crédito e OS/venda da refação). */
    public function documentos(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        $documentos = $this->gerarDocumentos($businessId, $ocorrencia, null);
        $falhas = array_filter($documentos, fn ($d) => $d !== null && ! $d['ok']);
        $feitos = array_filter($documentos, fn ($d) => $d !== null && $d['ok']);
        $mensagem = $falhas !== []
            ? implode(' ', array_column($falhas, 'mensagem'))
            : ($feitos !== [] ? implode(' ', array_column($feitos, 'mensagem')) : 'Nada pendente nesta ocorrência.');

        return response()->json(['mensagem' => $mensagem, 'documentos' => $documentos], $falhas === [] ? 200 : 422);
    }

    /**
     * Prévia financeira do registro (UC-DVREG-09): o total da ocorrência pela conta do servidor e o
     * que a devolução da venda faz no Financeiro depois de recebida (PreviaFinanceiraDevolucao).
     * Só leitura.
     */
    public function previa(Request $request, int $venda): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $origem = $this->vendaDoUsuario($businessId, $venda);
        $dados = $this->validarPedido($request);

        try {
            $totais = $this->ocorrencias->simular($businessId, (int) $origem->id, $dados['itens'], $dados['opcoes']);
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
        $antes = round((float) (Transaction::where('business_id', $businessId)->where('type', 'sell_return')
            ->where('return_parent_id', $origem->id)->value('final_total') ?? 0), 2);
        $depois = round($antes + (float) $totais['total'], 2);

        $previa = app(PreviaFinanceiraDevolucao::class)->paraTotal($businessId, (int) $origem->id, $depois);
        if (count(ContasDaPessoa::soAsDela($businessId, $previa['financeiro']['parcelas'] ?? [])) < count($previa['financeiro']['parcelas'] ?? [])) {
            $previa['financeiro'] = null; // a soma da venda inclui conta que ela não vê
        }

        return response()->json([
            'ocorrencia_total' => round((float) $totais['total'], 2),
            // Onda 4: a parte do total que é abatimento (o resto é devolução).
            'ocorrencia_abatimento' => round((float) $totais['abatimento_total'], 2),
            'acumulado_antes' => $antes,
        ] + $previa);
    }

    /** @return array<string, mixed> */
    private function situacaoParaAPessoa(int $businessId, Transaction $venda): array
    {
        $s = $this->financeiro->situacao($businessId, $venda);
        $parcelas = ContasDaPessoa::soAsDela($businessId, $s['parcelas']);

        return count($parcelas) === count($s['parcelas']) ? $s : ['parcelas' => $parcelas, 'em_aberto' => round(array_sum(array_column($parcelas, 'aberto')), 2)] + $s;
    }

    /** Vale-troca pela gaveta: o que falta pagar da devolução da venda vira saldo do cliente. */
    public function valeTroca(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->findOrFail($ocorrencia);
        if ($o->efetivada_em === null || $o->estado === DevolucaoOcorrencia::ESTADO_CANCELADA) {
            return response()->json(['mensagem' => 'O vale-troca só vale para devolução recebida.'], 422);
        }

        $vale = $this->creditarVale($businessId, (int) $o->origem_transaction_id);

        return response()->json($vale, $vale['ok'] ? 200 : ($vale['erro'] === 'nao_encontrada' ? 404 : 422));
    }

    /**
     * Credita o vale da devolução da venda (ValeTrocaService, US-VEST-021) e diz o resultado.
     *
     * @return array{ok:bool, erro:?string, mensagem:string, valor:?string, saldo_cliente:?string}
     */
    private function creditarVale(int $businessId, int $vendaId): array
    {
        $devolucaoId = (int) Transaction::where('business_id', $businessId)->where('type', 'sell_return')
            ->where('return_parent_id', $vendaId)->value('id');
        if ($devolucaoId === 0) {
            return ['ok' => false, 'erro' => 'nao_encontrada', 'mensagem' => 'Devolução não encontrada.', 'valor' => null, 'saldo_cliente' => null];
        }
        try {
            $r = app(ValeTrocaService::class)->creditar($businessId, $devolucaoId, (int) auth()->id());
        } catch (ValeTrocaException $e) {
            return ['ok' => false, 'erro' => $e->codigo, 'mensagem' => $e->getMessage(), 'valor' => null, 'saldo_cliente' => null];
        }

        return ['ok' => true, 'erro' => null, 'mensagem' => 'Vale-troca no saldo do cliente.', 'valor' => $r['valor'], 'saldo_cliente' => $r['saldo_cliente']];
    }

    private function clienteAceitaVale(int $businessId, int $contatoId): bool
    {
        $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->first(['is_default']);

        return $contato !== null && ! (bool) $contato->is_default;
    }

    /** @return array{id:int, numero:string, total:float, pago:float, acertado_sem_pagar:float, a_pagar:float, situacao:string, cliente_aceita_vale:bool}|null */
    private function devolucaoDaVendaPorOrigem(int $businessId, int $vendaId): ?array
    {
        $id = (int) Transaction::where('business_id', $businessId)->where('type', 'sell_return')
            ->where('return_parent_id', $vendaId)->orderBy('id')->value('id');

        return $id === 0 ? null : $this->devolucaoDaVenda($businessId, $id, $vendaId);
    }

    /**
     * A devolução da venda (o sell_return que acumula as ocorrências efetivadas): total, quanto já
     * foi pago ao cliente e situação do pagamento. Era a linha da lista antiga /sell-return; uma
     * venda tem uma só. A NF-e de devolução é por ocorrência desde a onda 2 (`nfeDaOcorrencia`).
     *
     * @return array{id:int, numero:string, total:float, pago:float, acertado_sem_pagar:float, a_pagar:float, situacao:string, cliente_aceita_vale:bool}|null
     */
    private function devolucaoDaVenda(int $businessId, int $sellReturnId, int $vendaId): ?array
    {
        $sr = Transaction::where('business_id', $businessId)
            ->where('type', 'sell_return')
            ->where('return_parent_id', $vendaId)
            ->where('id', $sellReturnId)
            ->first(['id', 'invoice_no', 'final_total', 'payment_status', 'contact_id']);
        if ($sr === null) {
            return null;
        }
        // Mesma conta do ValeTrocaService: estorno (is_return) desconta do que foi pago.
        $pago = (float) DB::table('transaction_payments')
            ->where('business_id', $businessId)
            ->where('transaction_id', $sr->id)
            ->sum(DB::raw('IF(is_return = 0, amount, -amount)'));
        $total = (float) $sr->final_total;
        // UC-VLOJ-792: "Cobrar normalmente" e a parcela a pagar fecham a devolução sem ninguém pagar a cliente.
        $semPagar = (float) DB::table('transaction_payments')->where('business_id', $businessId)->where('transaction_id', $sr->id)->where('method', 'other')
            ->where(fn ($q) => $q->where('transaction_no', 'like', FinanceiroDaDevolucao::PREFIXOS[DevolucaoOcorrencia::FIN_COBRAR].'%')
                ->orWhere('transaction_no', 'like', FinanceiroDaDevolucao::PREFIXOS[DevolucaoOcorrencia::FIN_PARCELA].'%'))
            ->sum(DB::raw('IF(is_return = 0, amount, -amount)'));

        return [
            'id' => (int) $sr->id,
            'numero' => (string) $sr->invoice_no,
            'total' => round($total, 2),
            'pago' => round($pago - $semPagar, 2),
            'acertado_sem_pagar' => round($semPagar, 2),
            'a_pagar' => round(max(0.0, $total - $pago), 2),
            'situacao' => (string) $sr->payment_status,
            'cliente_aceita_vale' => $this->clienteAceitaVale($businessId, (int) $sr->contact_id),
        ];
    }

    /**
     * Onda 2 · NF-e de devolução da ocorrência, para a gaveta (ADR 0465 decisão 8). Null esconde a
     * seção: flag NFEBRASIL_DEVOLUCAO_PELA_VENDA desligada para a empresa ou sem permissão fiscal.
     * `disponivel` usa a MESMA checagem da rota de emissão (`planoDaOcorrencia`): a tela não promete
     * o que a rota recusa.
     *
     * @return array{emitida:?array<string, mixed>, recusa:?array<string, mixed>, disponivel:bool, motivo:?string, avisos:list<string>}|null
     */
    private function nfeDaOcorrencia(int $businessId, int $ocorrenciaId, bool $efetivada): ?array
    {
        if (! $this->nfeLigadaParaUsuario($businessId)) {
            return null;
        }
        $servico = app(\Modules\NfeBrasil\Services\DevolucaoService::class);
        $nota = fn (?\Modules\NfeBrasil\Models\NfeEmissao $e) => $e === null ? null : [
            'id' => (int) $e->id,
            'numero' => (string) $e->numero,
            'serie' => (string) $e->serie,
            'status' => (string) $e->status,
            'chave' => $e->chave_44 === null ? null : (string) $e->chave_44,
            'motivo' => $e->motivo === null ? null : (string) $e->motivo,
        ];

        $emitida = $servico->nfeDaOcorrencia($businessId, $ocorrenciaId);
        $base = [
            'emitida' => $nota($emitida),
            'recusa' => $emitida === null ? $nota($servico->ultimaRecusaDaOcorrencia($businessId, $ocorrenciaId)) : null,
            'avisos' => [],
        ];
        if ($emitida !== null) {
            return $base + ['disponivel' => false, 'motivo' => null];
        }
        if (! $efetivada) {
            return $base + ['disponivel' => false, 'motivo' => 'A NF-e de devolução sai depois do recebimento da mercadoria.'];
        }

        try {
            $plano = $servico->planoDaOcorrencia($businessId, $ocorrenciaId);
        } catch (\RuntimeException $e) {
            return $base + ['disponivel' => false, 'motivo' => $e->getMessage()];
        }

        return array_merge($base, [
            'disponivel' => true,
            'motivo' => null,
            'avisos' => $servico->situacaoDaVenda($businessId, (int) $plano['venda_id'])['avisos'],
        ]);
    }

    /** Prévia da NF-e de devolução da ocorrência (itens, totais, texto complementar e XML). Só leitura. */
    public function previaNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->exigirNfe($businessId);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        try {
            return response()->json(app(\Modules\NfeBrasil\Services\DevolucaoService::class)->previaDaOcorrencia($businessId, $ocorrencia));
        } catch (\RuntimeException $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
    }

    /** Emite a NF-e de devolução da ocorrência pela gaveta. */
    public function emitirNfe(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->exigirNfe($businessId);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        $resultado = $this->emitirNfeDaOcorrencia($businessId, $ocorrencia);

        return response()->json(['mensagem' => $resultado['mensagem'], 'nfe' => $resultado], $resultado['ok'] ? 200 : 422);
    }

    /**
     * Emite e traduz o resultado para a tela. A devolução já está salva: falha aqui não desfaz nada.
     * Uma emissão por ocorrência de cada vez (duplo clique não gera duas notas).
     *
     * @return array{ok:bool, mensagem:string, numero:?string, status:?string}
     */
    private function emitirNfeDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        $trava = Cache::lock("devolucao:nfe:{$businessId}:{$ocorrenciaId}", 120);
        if (! $trava->get()) {
            return ['ok' => false, 'mensagem' => 'A NF-e de devolução desta ocorrência já está sendo emitida.', 'numero' => null, 'status' => null];
        }

        try {
            $nota = app(\Modules\NfeBrasil\Services\DevolucaoService::class)->emitirDaOcorrencia($businessId, $ocorrenciaId);
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage(), 'numero' => null, 'status' => null];
        } catch (\Throwable $e) {
            Log::error('Devolucao.nfe_da_ocorrencia falhou', [
                'business_id' => $businessId,
                'ocorrencia_id' => $ocorrenciaId,
                'error' => $e->getMessage(),
            ]);
            report($e);

            return ['ok' => false, 'mensagem' => 'Não foi possível emitir a NF-e de devolução agora. A devolução está salva; tente de novo pela gaveta.', 'numero' => null, 'status' => null];
        } finally {
            $trava->release();
        }

        if (in_array($nota->status, \Modules\NfeBrasil\Services\DevolucaoService::STATUS_QUE_CONSOMEM_SALDO, true)) {
            DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('id', $ocorrenciaId)
                ->update(['modo' => DevolucaoOcorrencia::MODO_COM_NFE]);
            // Razão: as partes "devolver" com a NF-e de devolução.
            $this->razao->anotarDocumento($businessId, $ocorrenciaId, RazaoDaDevolucao::EFEITO_DEVOLUCAO, RazaoDaDevolucao::DOC_NFE,
                $nota->id === null ? null : (int) $nota->id, $nota->numero === null ? null : (string) $nota->numero);
        }
        Log::info('Devolucao.nfe_da_ocorrencia', [
            'business_id' => $businessId,
            'ocorrencia_id' => $ocorrenciaId,
            'nfe_id' => $nota->id,
            'status' => $nota->status,
        ]);

        $autorizada = $nota->status === 'autorizada';

        return [
            'ok' => in_array($nota->status, \Modules\NfeBrasil\Services\DevolucaoService::STATUS_QUE_CONSOMEM_SALDO, true),
            'mensagem' => $autorizada
                ? "NF-e de devolução nº {$nota->numero} autorizada."
                : "NF-e de devolução nº {$nota->numero}: {$nota->status}" . ($nota->motivo ? " · {$nota->motivo}" : '') . '.',
            'numero' => $nota->numero === null ? null : (string) $nota->numero,
            'status' => (string) $nota->status,
        ];
    }

    /** Flag da emissão ligada para a empresa e usuário com a permissão fiscal. */
    private function nfeLigadaParaUsuario(int $businessId): bool
    {
        if (! class_exists(\Modules\NfeBrasil\Services\DevolucaoService::class) || ! \Modules\NfeBrasil\Services\DevolucaoService::ligadaPara($businessId)) {
            return false;
        }
        $user = auth()->user();

        return $user->can('superadmin') || $user->can('fiscal.nfe.acoes');
    }

    private function exigirNfe(int $businessId): void
    {
        if (! class_exists(\Modules\NfeBrasil\Services\DevolucaoService::class) || ! \Modules\NfeBrasil\Services\DevolucaoService::ligadaPara($businessId)) {
            abort(404);
        }
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can('fiscal.nfe.acoes')) {
            abort(403, 'Sem permissão fiscal.nfe.acoes');
        }
    }

    /**
     * Onda 3 · reembolso pela gaveta: paga ao cliente o que a devolução da venda ainda deve, em
     * dinheiro, PIX, transferência... (o que o modal antigo "Pagar devolução" fazia).
     */
    public function reembolso(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        if (! auth()->user()->can('sell.payments')) {
            abort(403, 'Unauthorized action.');
        }
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $v = $request->validate([
            'valor' => ['required', 'numeric', 'gt:0'],
            'metodo' => ['required', 'string', 'max:30'],
            'data' => ['required', 'date_format:Y-m-d'],
            'conta_id' => ['nullable', 'integer', 'min:1'],
            'observacao' => ['nullable', 'string', 'max:255'],
        ]);
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail($ocorrencia);
        $sr = $o->acumulador_transaction_id === null || ! $o->contaNoAcumulado() ? null
            : Transaction::where('business_id', $businessId)->where('type', 'sell_return')->find($o->acumulador_transaction_id);
        if ($sr === null) {
            return response()->json(['mensagem' => 'O reembolso só vale para devolução recebida.'], 422);
        }

        try {
            $pagamento = $this->financeiro->reembolsar($businessId, $sr, [
                'valor' => (float) $v['valor'],
                'metodo' => (string) $v['metodo'],
                'data' => (string) $v['data'],
                'conta_id' => isset($v['conta_id']) ? (int) $v['conta_id'] : null,
                'observacao' => $v['observacao'] ?? null,
            ], (int) auth()->id());
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            'mensagem' => 'Reembolso registrado.',
            'pagamento' => ['id' => (int) $pagamento->id, 'valor' => round((float) $pagamento->amount, 2)],
            'a_pagar_ao_cliente' => $this->financeiro->aPagarAoCliente($businessId, $sr->refresh()),
        ]);
    }

    /**
     * Onda 3 · "Reemitir boleto" da parcela abatida (decisão do Luiz: avisar e botão). Cancela o
     * boleto antigo no banco e emite outro com o valor aberto. Só parcela da venda desta ocorrência.
     */
    public function reemitirBoleto(Request $request, int $ocorrencia, int $titulo): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        if (! class_exists(\Modules\Financeiro\Services\ReemissaoBoletoDoTitulo::class)) {
            abort(404);
        }
        $o = DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail($ocorrencia);
        $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->findOrFail($o->origem_transaction_id);
        $daVenda = array_column(ContasDaPessoa::soAsDela($businessId, $this->financeiro->parcelas($businessId, $venda)), 'titulo_id');
        if (! in_array($titulo, $daVenda, true)) {
            abort(404);
        }

        $r = app(\Modules\Financeiro\Services\ReemissaoBoletoDoTitulo::class)->reemitir($businessId, $titulo);

        return response()->json(['mensagem' => $r['mensagem'], 'linha_digitavel' => $r['linha_digitavel']], $r['ok'] ? 200 : 422);
    }

    public function confirmar(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        return $this->responder(function () use ($businessId, $ocorrencia) {
            // 2026-12-23: o rascunho confirmado pela gaveta também precisa do motivo gravado.
            $modelo = $this->modelo($businessId, $ocorrencia);
            $venda = Transaction::where('business_id', $businessId)->where('type', 'sell')->find((int) $modelo->origem_transaction_id);
            if ($venda !== null) {
                app(DescontoDaVendaNaDevolucao::class)->conferir($venda, $modelo, $modelo->getAttribute('desconto_motivo'));
            }
            // Onda 5 · alçada, como no concluir.
            app(AprovacaoDaDevolucao::class)->conferir($businessId, $this->modelo($businessId, $ocorrencia));

            return $this->ocorrencias->confirmar($businessId, $ocorrencia);
        }, 'Devolução confirmada; aguardando o recebimento.');
    }

    public function receber(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        // Onda 5 · inspeção: o laudo de cada item, por id do item, antes de o estoque andar.
        $laudos = $this->laudosDoPedido($request);
        $resposta = $this->responder(function () use ($businessId, $ocorrencia, $laudos) {
            return DB::transaction(function () use ($businessId, $ocorrencia, $laudos) {
                $inspecao = app(InspecaoDaDevolucao::class);
                $modelo = $this->modelo($businessId, $ocorrencia);
                if ($modelo->estado !== DevolucaoOcorrencia::ESTADO_AGUARDANDO_RECEBIMENTO) {
                    // O serviço recusa com a mensagem certa; o laudo não é gravado fora do recebimento.
                    return $this->ocorrencias->receber($businessId, $ocorrencia);
                }
                $inspecao->registrar($businessId, $modelo, $laudos, (int) auth()->id());
                $inspecao->conferirCompleta($businessId, $modelo);

                return $this->ocorrencias->receber($businessId, $ocorrencia);
            });
        }, 'Mercadoria recebida; devolução concluída.');
        if ($resposta->getStatusCode() !== 200) {
            return $resposta;
        }
        // Onda 4: abatimento e refação da mesma ocorrência efetivam junto; os documentos saem agora.
        $dados = (array) $resposta->getData(true);
        $dados['documentos'] = $this->gerarDocumentos($businessId, $ocorrencia, null);

        return response()->json($dados);
    }

    /** Onda 5 · aprova o rascunho acima do limite (só o administrador ou quem tem `sell_return.aprovar`). */
    public function aprovar(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        return $this->responder(
            fn () => app(AprovacaoDaDevolucao::class)->aprovar($businessId, $this->modelo($businessId, $ocorrencia), (int) auth()->id()),
            'Devolução aprovada: quem registrou já pode concluir.'
        );
    }

    private function modelo(int $businessId, int $id): DevolucaoOcorrencia
    {
        return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->findOrFail($id);
    }

    /**
     * O laudo da inspeção que veio no pedido: `inspecao[<id>] = {condicao, obs}`. No concluir o id é
     * o da linha da venda; no receber, o do item da ocorrência.
     *
     * @return array<int, array{condicao: string, obs: ?string}>
     */
    private function laudosDoPedido(Request $request): array
    {
        $v = $request->validate([
            'inspecao' => ['nullable', 'array'],
            'inspecao.*.condicao' => ['required', 'string', 'in:' . implode(',', array_keys(InspecaoDaDevolucao::CONDICOES))],
            'inspecao.*.obs' => ['nullable', 'string', 'max:255'],
        ]);
        $laudos = [];
        foreach ((array) ($v['inspecao'] ?? []) as $id => $laudo) {
            if ((int) $id > 0) {
                $laudos[(int) $id] = ['condicao' => (string) $laudo['condicao'], 'obs' => isset($laudo['obs']) ? (string) $laudo['obs'] : null];
            }
        }

        return $laudos;
    }

    /** @return array{obrigatoria: bool, condicoes: array<int, array{valor: string, rotulo: string}>} */
    private function inspecaoDaTela(int $businessId): array
    {
        return [
            'obrigatoria' => app(InspecaoDaDevolucao::class)->obrigatoria($businessId),
            'condicoes' => array_map(fn ($valor, $rotulo) => ['valor' => $valor, 'rotulo' => $rotulo], array_keys(InspecaoDaDevolucao::CONDICOES), InspecaoDaDevolucao::CONDICOES),
        ];
    }

    public function cancelar(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);
        $motivo = (string) $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:255']])['motivo'];

        return $this->responder(fn () => $this->ocorrencias->cancelar($businessId, $ocorrencia, $motivo), 'Devolução cancelada.');
    }

    public function excluir(Request $request, int $ocorrencia): JsonResponse
    {
        $this->exigirAcesso();
        $businessId = $this->empresa($request);
        $this->ocorrenciaDoUsuario($businessId, $ocorrencia);

        try {
            $this->ocorrencias->excluirRascunho($businessId, $ocorrencia);
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['mensagem' => 'Rascunho excluído.']);
    }

    /**
     * @return array{rascunho_id:int|null, desconto_motivo:?string, itens:list<array{sell_line_id:int, quantidade:float, resolucao:string, percentual:?float, motivo:?string, causa:?string, destino_tipo?:string, destino_location_id?:int}>, opcoes:array{desconto_tipo:string, desconto_valor:float, motivo_geral:?string, refacao_tipo:?string, refacao_motivo:?string}, escolha:?array{opcao:string, forma:?string, vencimento:?string, autorizacao:?string}}
     */
    private function validarPedido(Request $request): array
    {
        $v = $request->validate([
            'rascunho_id' => ['nullable', 'integer', 'min:1'],
            'itens' => ['required', 'array', 'min:1'],
            'itens.*.sell_line_id' => ['required', 'integer', 'min:1'],
            // Onda 4: "Abater" não tem quantidade (vai o percentual); o serviço confere o resto.
            'itens.*.quantidade' => ['nullable', 'numeric', 'min:0'],
            'itens.*.resolucao' => ['nullable', 'string', 'in:' . implode(',', [...DevolucaoOcorrenciaItem::RESOLUCOES, DevolucaoOcorrenciaItem::RESOLUCAO_NAO_ENTRA])],
            'itens.*.percentual' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'refacao_tipo' => ['nullable', 'string', 'in:' . DevolucaoOcorrencia::REFACAO_GARANTIA . ',' . DevolucaoOcorrencia::REFACAO_COBRAVEL],
            'refacao_motivo' => ['nullable', 'string', 'max:120'],
            'itens.*.motivo' => ['nullable', 'string', 'in:' . implode(',', array_keys(DevolucaoOcorrenciaItem::MOTIVOS))],
            'itens.*.causa' => ['nullable', 'string', 'in:' . implode(',', array_keys(DevolucaoOcorrenciaItem::CAUSAS))],
            'itens.*.destino_tipo' => ['nullable', 'string', 'in:' . DevolucaoOcorrenciaItem::DESTINO_ESTOQUE . ',' . DevolucaoOcorrenciaItem::DESTINO_PERDA],
            'itens.*.destino_location_id' => ['nullable', 'integer', 'min:1'],
            'desconto_tipo' => ['nullable', 'string', 'in:fixed,percentage'],
            'desconto_valor' => ['nullable', 'numeric', 'min:0'],
            'motivo_geral' => ['nullable', 'string', 'max:255'],
            // 2026-12-23: por que devolve mais que o valor pago (DescontoDaVendaNaDevolucao).
            'desconto_motivo' => ['nullable', 'string', 'max:255'],
            // Onda 3: o que fazer com o valor. Sem o campo, o Financeiro segue como sempre.
            'financeiro' => ['nullable', 'array'],
            'financeiro.opcao' => ['required_with:financeiro', 'string', 'in:' . implode(',', array_keys(DevolucaoOcorrencia::FIN_OPCOES))],
            'financeiro.forma' => ['nullable', 'string', 'in:' . implode(',', array_keys(FinanceiroDaDevolucao::FORMAS_PARCELA))],
            'financeiro.vencimento' => ['nullable', 'date_format:Y-m-d'],
            'financeiro.autorizacao' => ['nullable', 'string', 'max:60'],
            'financeiro.metodo' => ['nullable', 'string', 'max:30'],
            // Decisão 8: de qual parcela a receber sai o "abater" (padrão: a próxima em aberto).
            'financeiro.parcela_titulo_id' => ['nullable', 'integer', 'min:1'],
        ]);

        // permitted_locations() devolve 'all' ou a lista de ids (o docblock dele diz só "string").
        $permitidos = auth()->user()->permitted_locations($this->empresa($request));
        $todosOsLocais = $permitidos === 'all';
        $idsPermitidos = $todosOsLocais ? [] : array_map('intval', (array) $permitidos);
        $itens = [];
        foreach ($v['itens'] as $item) {
            $resolucao = isset($item['resolucao']) && $item['resolucao'] !== '' ? (string) $item['resolucao'] : DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER;
            if ($resolucao === DevolucaoOcorrenciaItem::RESOLUCAO_NAO_ENTRA) {
                continue;
            }
            $montado = [
                'sell_line_id' => (int) $item['sell_line_id'],
                'quantidade' => (float) ($item['quantidade'] ?? 0),
                'resolucao' => $resolucao,
                'percentual' => isset($item['percentual']) ? (float) $item['percentual'] : null,
                'motivo' => isset($item['motivo']) && $item['motivo'] !== '' ? (string) $item['motivo'] : null,
                'causa' => isset($item['causa']) && $item['causa'] !== '' ? (string) $item['causa'] : null,
            ];
            if (! empty($item['destino_tipo'])) {
                $montado['destino_tipo'] = (string) $item['destino_tipo'];
            }
            if (! empty($item['destino_location_id'])) {
                $local = (int) $item['destino_location_id'];
                // Depósito fora dos locais permitidos ao usuário: a mesma recusa de local alheio.
                if (! $todosOsLocais && ! in_array($local, $idsPermitidos, true)) {
                    throw new HttpResponseException(response()->json(['mensagem' => 'Você não tem acesso ao depósito escolhido.'], 422));
                }
                $montado['destino_location_id'] = $local;
            }
            $itens[] = $montado;
        }
        if ($itens === []) {
            throw new HttpResponseException(response()->json(['mensagem' => 'Escolha ao menos um item: devolver, refazer ou abater.'], 422));
        }

        return [
            'rascunho_id' => isset($v['rascunho_id']) ? (int) $v['rascunho_id'] : null,
            'itens' => $itens,
            'desconto_motivo' => isset($v['desconto_motivo']) && trim((string) $v['desconto_motivo']) !== '' ? trim((string) $v['desconto_motivo']) : null,
            'opcoes' => [
                'desconto_tipo' => (string) ($v['desconto_tipo'] ?? 'fixed'),
                'desconto_valor' => (float) ($v['desconto_valor'] ?? 0),
                'motivo_geral' => isset($v['motivo_geral']) && $v['motivo_geral'] !== '' ? (string) $v['motivo_geral'] : null,
                'refacao_tipo' => isset($v['refacao_tipo']) && $v['refacao_tipo'] !== '' ? (string) $v['refacao_tipo'] : null,
                'refacao_motivo' => isset($v['refacao_motivo']) && $v['refacao_motivo'] !== '' ? (string) $v['refacao_motivo'] : null,
            ],
            'escolha' => empty($v['financeiro']['opcao']) ? null : [
                'opcao' => (string) $v['financeiro']['opcao'],
                'forma' => isset($v['financeiro']['forma']) ? (string) $v['financeiro']['forma'] : null,
                'vencimento' => isset($v['financeiro']['vencimento']) ? (string) $v['financeiro']['vencimento'] : null,
                'autorizacao' => isset($v['financeiro']['autorizacao']) ? (string) $v['financeiro']['autorizacao'] : null,
                'metodo' => isset($v['financeiro']['metodo']) ? (string) $v['financeiro']['metodo'] : null,
                'parcela_titulo_id' => isset($v['financeiro']['parcela_titulo_id']) ? (int) $v['financeiro']['parcela_titulo_id'] : null,
            ],
        ];
    }

    /**
     * UC-VLOJ-405: troca do que foi comprado em outra loja entra no estoque de quem recebeu, nunca no da outra.
     *
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    private function naLojaQueRecebe(int $businessId, Transaction $origem, array $itens): array
    {
        $loja = app(TrocaDeOutraLoja::class)->lojaQueRecebe($businessId, $origem);

        return $loja === null ? $itens : array_map(fn (array $i) => empty($i['destino_location_id']) && ($i['destino_tipo'] ?? '') !== DevolucaoOcorrenciaItem::DESTINO_PERDA
            ? ['destino_tipo' => DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, 'destino_location_id' => $loja] + $i : $i, $itens);
    }

    /** @param  callable(): DevolucaoOcorrencia  $acao */
    private function responder(callable $acao, string $mensagem): JsonResponse
    {
        try {
            $ocorrencia = $acao();
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            // A exceção se desenha como 200 {success:0} em ajax: a tela leria "registrada" com tudo
            // desfeito pela transação. Aqui ela vira recusa clara, e o detalhe vai para o log.
            report($e);

            return response()->json(['mensagem' => 'O estoque deste produto não fecha com as compras (lote) nesta loja; nada foi gravado. Fale com o suporte.'], 422);
        }

        return response()->json([
            'mensagem' => $mensagem,
            'ocorrencia' => [
                'id' => (int) $ocorrencia->id,
                'numero' => (string) $ocorrencia->numero,
                'estado' => (string) $ocorrencia->estado,
                'antes_imposto' => round((float) $ocorrencia->total_antes_imposto, 2),
                'imposto' => round((float) $ocorrencia->imposto, 2),
                'desconto' => round((float) $ocorrencia->desconto_valor, 2),
                'total' => round((float) $ocorrencia->total, 2),
                'abatimento' => round((float) ($ocorrencia->abatimento_total ?? 0), 2),
            ],
        ]);
    }

    // ── Escopo e permissão ───────────────────────────────────────────────────────────────────

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function exigirAcesso(): void
    {
        $user = auth()->user();
        if (! $user->can('access_sell_return') && ! $user->can('access_own_sell_return')) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function soAsProprias(): bool
    {
        $user = auth()->user();

        return ! $user->can('access_sell_return') && $user->can('access_own_sell_return');
    }

    private function podeConfigurar(): bool
    {
        $user = auth()->user();

        return $user->can('access_sell_return') && $user->can('business_settings.access');
    }

    /** Venda finalizada da empresa, num local permitido ao usuário. Fora disso: 404. */
    private function vendaDoUsuario(int $businessId, int $vendaId): Transaction
    {
        $query = Transaction::where('business_id', $businessId)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->where('id', $vendaId);
        $permitidos = auth()->user()->permitted_locations($businessId);
        // UC-VLOJ-405: a venda de outra loja que a pessoa achou pelo número (chave `troca_de_outra_loja`).
        if ($permitidos !== 'all' && ! app(TrocaDeOutraLoja::class)->liberada($businessId, $vendaId)) {
            $query->whereIn('location_id', $permitidos);
        }

        return $query->firstOrFail();
    }

    /** @return array{motivo:string, por:?string}|null */
    private function motivoDoDesconto(int $businessId, DevolucaoOcorrencia $o): ?array
    {
        $motivo = $o->getAttribute('desconto_motivo');
        if ($motivo === null || $motivo === '') {
            return null;
        }
        $u = $o->created_by === null ? null : DB::table('users')->where('business_id', $businessId)->where('id', (int) $o->created_by)->first(['first_name', 'last_name']);

        return ['motivo' => (string) $motivo, 'por' => $u === null ? null : trim($u->first_name . ' ' . ($u->last_name ?? ''))];
    }

    /** A ocorrência está no escopo do usuário (empresa, local e autor). Fora disso: 404. */
    private function ocorrenciaDoUsuario(int $businessId, int $id): void
    {
        if (! $this->base($businessId)->where('o.id', $id)->exists()) {
            abort(404);
        }
    }
}
