<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Vendas › Consignações (roteiro Devolução V3.2, onda 8): remessa ao revendedor e acerto.
 *
 *   GET  /vendas/consignacoes                        lista das remessas, KPIs e gaveta (?ver=)
 *   GET  /vendas/consignacoes/produtos?local=&q=     produtos do local (nova remessa)
 *   GET  /vendas/consignacoes/revendedores?q=        clientes da empresa (nova remessa)
 *   POST /vendas/consignacoes                        cria a remessa (o estoque da loja baixa)
 *   POST /vendas/consignacoes/{remessa}/cancelar     cancela a remessa sem acerto (o estoque volta)
 *   GET  /vendas/consignacoes/{remessa}/acerto       tela do acerto (protótipo renderAcerto)
 *   POST /vendas/consignacoes/{remessa}/acerto       fecha o acerto (venda do vendido + volta ao estoque)
 *   POST /vendas/consignacoes/acertos/{ocorrencia}/cancelar  cancela o acerto
 *
 * A condicional da loja (/vendas/condicionais) é o `CondicionalController`, que herda este e troca o tipo, a chave e os
 * textos. Cada um só enxerga o seu tipo de remessa.
 *
 * Atrás da chave `sells.consignacao` (VENDAS_CONSIGNACAO, desligada): desligada, tudo responde 404.
 * Permissões: ver = sell.view; remessa e acerto = sell.create; cancelar = sell.delete.
 *
 * REGRA MESTRE: este controller não calcula valor nem mexe em estoque; tudo passa pelo
 * ConsignacaoDaVenda. Tier 0 (ADR 0093): business_id da SESSÃO, explícito em toda consulta; remessa de
 * outra empresa ou de local não permitido → 404.
 */
class ConsignacaoController extends Controller
{
    use \App\Http\Controllers\Loja\CampoDeTexto;

    protected const POR_PAGINA = 25;

    public const ESTADOS = [
        ConsignacaoRemessa::ESTADO_ABERTA => 'Aberta',
        ConsignacaoRemessa::ESTADO_ENCERRADA => 'Encerrada',
        ConsignacaoRemessa::ESTADO_CANCELADA => 'Cancelada',
    ];

    public const FORMAS = [
        'dinheiro' => 'Dinheiro',
        'pix' => 'PIX',
        'prazo' => 'A prazo',
        'credito' => 'Crédito do revendedor',
    ];

    public function __construct(
        protected readonly ConsignacaoDaVenda $consignacao,
        protected readonly VendaDoAcerto $venda,
    ) {
    }

    /** Tipo de remessa que este controller enxerga. */
    protected function tipo(): string
    {
        return ConsignacaoRemessa::TIPO_CONSIGNACAO;
    }

    /** @return list<string> estados que o filtro da lista aceita */
    protected function estados(): array
    {
        return array_keys(self::ESTADOS);
    }

    protected function ligada(int $businessId): bool
    {
        return ConsignacaoDaVenda::ligadaPara($businessId);
    }

    /** @return array<string, string> forma => rótulo */
    protected function formas(): array
    {
        return self::FORMAS;
    }

    // ── Lista ────────────────────────────────────────────────────────────────────────────────

    public function index(Request $request): InertiaResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.view');
        $this->semLista($request, ['estado']);
        $estado = (string) $request->query('estado', ConsignacaoRemessa::ESTADO_ABERTA);
        if ($estado !== 'todas' && ! in_array($estado, $this->estados(), true)) {
            $estado = ConsignacaoRemessa::ESTADO_ABERTA;
        }
        $q = mb_substr($this->texto($request, 'q'), 0, 60);
        $ver = (int) $request->query('ver', 0);

        return Inertia::render('Sells/Consignacao/Index', [
            'filtros' => ['estado' => $estado, 'q' => $q],
            'abas' => fn () => $this->abas($businessId),
            'kpis' => fn () => $this->kpis($businessId),
            'remessas' => fn () => $this->linhas($businessId, $estado, $q),
            'detalhe' => fn () => $ver > 0 ? $this->detalhe($businessId, $ver) : null,
            'locais' => fn () => $this->locais($businessId),
            'permissions' => [
                'criar' => auth()->user()->can('sell.create'),
                'cancelar' => auth()->user()->can('sell.delete'),
            ],
        ] + $this->extrasDaLista($businessId));
    }

    /** @return array<string, mixed> props só do tipo (a consignação não manda nenhuma) */
    protected function extrasDaLista(int $businessId): array
    {
        return [];
    }

    public function produtos(Request $request): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.create');
        $localId = (int) $request->query('local', 0);
        if (! in_array($localId, array_column($this->locais($businessId), 'id'), true)) {
            return response()->json(['produtos' => []]);
        }
        $q = mb_substr($this->texto($request, 'q'), 0, 60);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $linhas = DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', '=', $localId))
            ->leftJoin('variation_location_details as vld', fn ($j) => $j->on('vld.variation_id', '=', 'v.id')->where('vld.location_id', '=', $localId))
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $businessId)
            ->where('p.is_inactive', 0)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('v.deleted_at')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('p.name', 'like', $like)->orWhere('v.sub_sku', 'like', $like)->orWhere('v.ean', 'like', $like)->orWhere('p.sku', 'like', $like)))
            ->orderBy('p.name')
            ->limit(20)
            ->get(['v.id', 'v.name as variacao', 'v.sub_sku', 'p.name', 'p.type', 'p.enable_stock', 'v.sell_price_inc_tax', 'vld.qty_available', 'u.short_name as unidade']);

        $precos = $this->precosDeHoje($businessId, $localId, array_values(array_map('intval', $linhas->pluck('id')->all())), (int) $request->query('cliente', 0));

        return response()->json(['produtos' => $linhas->map(fn ($l) => [
            'variation_id' => (int) $l->id,
            'nome' => $l->type === 'variable' && $l->variacao !== 'DUMMY' ? $l->name.' — '.$l->variacao : (string) $l->name,
            'sku' => (string) $l->sub_sku,
            'unidade' => (string) ($l->unidade ?? 'UN'),
            'estoque' => (int) $l->enable_stock === 1 ? round((float) ($l->qty_available ?? 0), 4) : null,
            'preco' => $precos[(int) $l->id] ?? round((float) $l->sell_price_inc_tax, 2),
        ])->values()]);
    }

    /**
     * Preço que muda o do cadastro (a promoção, na condicional).
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    protected function precosDeHoje(int $businessId, int $localId, array $variacoes, int $contatoId): array
    {
        return [];
    }

    public function revendedores(Request $request): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.create');
        $q = mb_substr($this->texto($request, 'q'), 0, 60);
        $like = '%'.addcslashes($q, '%_\\').'%';
        $linhas = DB::table('contacts')
            ->where('business_id', $businessId)
            ->whereIn('type', ['customer', 'both'])
            ->where('is_default', 0)
            ->whereNull('deleted_at')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('supplier_business_name', 'like', $like)->orWhere('contact_id', 'like', $like)))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'supplier_business_name', 'city', 'balance']);

        return response()->json(['revendedores' => $linhas->map(fn ($c) => [
            'id' => (int) $c->id,
            'nome' => (string) ($c->supplier_business_name ?: $c->name),
            'cidade' => $c->city,
        ])->values()]);
    }

    // ── Remessa ──────────────────────────────────────────────────────────────────────────────

    public function store(Request $request): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.create');
        $dados = $request->validate([
            'contact_id' => ['required', 'integer'],
            'location_id' => ['required', 'integer'],
            'rota' => ['nullable', 'string', 'max:120'],
            'com_nota' => ['nullable', 'boolean'],
            'observacao' => ['nullable', 'string', 'max:1000'],
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.variation_id' => ['required', 'integer'],
            'itens.*.quantidade' => ['required', 'numeric', 'gt:0'],
            'itens.*.preco_unitario' => ['required', 'numeric', 'min:0'],
            'chave' => ['nullable', 'string', 'max:64'],
        ] + $this->regrasDaSaida());

        try {
            $remessa = $this->consignacao->criarRemessa($businessId, [
                'tipo' => $this->tipo(),
                'devolver_ate' => $dados['devolver_ate'] ?? null,
                'vendedora_id' => isset($dados['vendedora_id']) ? (int) $dados['vendedora_id'] : null,
                'chave' => $dados['chave'] ?? null,
                'contact_id' => (int) $dados['contact_id'],
                'location_id' => (int) $dados['location_id'],
                'rota' => $dados['rota'] ?? null,
                'com_nota' => (bool) ($dados['com_nota'] ?? false),
                'observacao' => $dados['observacao'] ?? null,
                'itens' => array_values(array_map(fn ($i) => [
                    'variation_id' => (int) $i['variation_id'],
                    'quantidade' => (float) $i['quantidade'],
                    'preco_unitario' => (float) $i['preco_unitario'],
                ], $dados['itens'])),
            ], (int) auth()->id());
        } catch (ConsignacaoRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['remessa' => ['id' => (int) $remessa->id, 'numero' => $remessa->numero]]);
    }

    public function cancelarRemessa(Request $request, int $remessa): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.delete');
        $this->remessaVisivel($businessId, $remessa);
        try {
            $r = $this->consignacao->cancelarRemessa($businessId, $remessa);
        } catch (ConsignacaoRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['remessa' => ['id' => (int) $r->id, 'numero' => $r->numero, 'estado' => $r->estado]]);
    }

    // ── Acerto ───────────────────────────────────────────────────────────────────────────────

    public function acerto(Request $request, int $remessa): InertiaResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.create');
        $r = $this->remessaVisivel($businessId, $remessa);
        $detalhe = $this->detalhe($businessId, (int) $r->id);
        if ($detalhe === null) {
            abort(404);
        }

        return Inertia::render('Sells/Consignacao/Acerto', [
            'remessa' => $detalhe['remessa'],
            'itens' => $detalhe['itens'],
            'acertos' => $detalhe['acertos'],
            'depositos' => $this->locais($businessId),
            'credito' => $this->venda->creditoDisponivel($businessId, (int) $r->contact_id),
            'formas' => array_map(fn ($k, $v) => ['value' => $k, 'label' => $v], array_keys($this->formas()), $this->formas()),
            'hoje' => Carbon::today()->toDateString(),
            'vencimento_padrao' => Carbon::today()->addDays(30)->toDateString(),
        ] + $this->extrasDoAcerto());
    }

    public function fecharAcerto(Request $request, int $remessa): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.create');
        $this->remessaVisivel($businessId, $remessa);
        $dados = $request->validate([
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.item_id' => ['required', 'integer'],
            'itens.*.vendeu' => ['required', 'numeric', 'min:0'],
            'itens.*.volta' => ['required', 'numeric', 'min:0'],
            'deposito_location_id' => ['nullable', 'integer'],
            'observacao' => ['nullable', 'string', 'max:1000'],
            'forma' => ['nullable', 'string', 'in:'.implode(',', VendaDoAcerto::FORMAS)],
            'vencimento' => ['nullable', 'date_format:Y-m-d'],
            'emitir_nfe' => ['nullable', 'boolean'],
            'chave' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $o = $this->consignacao->fecharAcerto($businessId, $remessa, [
                'itens' => array_values(array_map(fn ($i) => [
                    'item_id' => (int) $i['item_id'],
                    'vendeu' => (float) $i['vendeu'],
                    'volta' => (float) $i['volta'],
                ], $dados['itens'])),
                'deposito_location_id' => isset($dados['deposito_location_id']) ? (int) $dados['deposito_location_id'] : null,
                'observacao' => $dados['observacao'] ?? null,
                'forma' => $dados['forma'] ?? null,
                'vencimento' => $dados['vencimento'] ?? null,
                'emitir_nfe' => (bool) ($dados['emitir_nfe'] ?? false),
                'chave' => $dados['chave'] ?? null,
            ], (int) auth()->id());
        } catch (ConsignacaoRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }
        $r = $this->consignacao->remessa($businessId, $remessa);

        return response()->json([
            'ocorrencia' => $this->resumoAcerto($o),
            'remessa' => ['id' => (int) $r->id, 'numero' => $r->numero, 'estado' => $r->estado],
        ]);
    }

    public function cancelarAcerto(Request $request, int $ocorrencia): JsonResponse
    {
        $businessId = $this->empresa($request);
        $this->exigir('sell.delete');
        $remessaId = (int) DB::table('devolucao_ocorrencias')->where('business_id', $businessId)
            ->where('area', DevolucaoOcorrencia::AREA_CONSIGNACAO)->where('id', $ocorrencia)->value('consignacao_remessa_id');
        if ($remessaId === 0) {
            abort(404);
        }
        $this->remessaVisivel($businessId, $remessaId);
        $motivo = $this->texto($request, 'motivo');
        try {
            $o = $this->consignacao->cancelarAcerto($businessId, $ocorrencia, $motivo);
        } catch (ConsignacaoRecusada $e) {
            return response()->json(['mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['ocorrencia' => $this->resumoAcerto($o)]);
    }

    // ── Leitura ──────────────────────────────────────────────────────────────────────────────

    /**
     * Remessa da empresa num local permitido ao usuário; fora disso, 404.
     */
    protected function remessaVisivel(int $businessId, int $remessaId): ConsignacaoRemessa
    {
        try {
            $r = $this->consignacao->remessa($businessId, $remessaId);
        } catch (ConsignacaoRecusada) {
            abort(404);
        }
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all' && ! in_array((int) $r->location_id, array_map('intval', (array) $permitidos), true)) {
            abort(404);
        }
        if ($r->tipo !== $this->tipo()) {
            abort(404);
        }

        return $r;
    }

    protected function base(int $businessId): Builder
    {
        $q = DB::table('consignacao_remessas as r')->where('r.business_id', $businessId)->where('r.tipo', $this->tipo());
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $q->whereIn('r.location_id', array_map('intval', (array) $permitidos));
        }

        return $q;
    }

    /** @return list<array{estado:string, rotulo:string, n:int}> */
    protected function abas(int $businessId): array
    {
        $n = $this->base($businessId)->groupBy('r.estado')->select('r.estado', DB::raw('COUNT(*) as n'))->pluck('n', 'r.estado');
        $abas = [];
        foreach (self::ESTADOS as $codigo => $rotulo) {
            $abas[] = ['estado' => $codigo, 'rotulo' => $rotulo, 'n' => (int) ($n[$codigo] ?? 0)];
        }
        $abas[] = ['estado' => 'todas', 'rotulo' => 'Todas', 'n' => (int) $n->sum()];

        return $abas;
    }

    /** @return array{abertas:int, revendedores:int, unidades_em_poder:float, valor_em_poder:float, acertado_mes:float} */
    protected function kpis(int $businessId): array
    {
        $emPoder = $this->base($businessId)
            ->join('consignacao_remessa_itens as i', fn ($j) => $j->on('i.remessa_id', '=', 'r.id')->where('i.business_id', '=', $businessId))
            ->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)
            ->selectRaw('COALESCE(SUM(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida), 0) as un, COALESCE(SUM((i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) * i.preco_unitario), 0) as valor')
            ->first();
        $acertado = DB::table('devolucao_ocorrencias as o')
            ->joinSub($this->base($businessId)->select('r.id'), 'rv', 'rv.id', '=', 'o.consignacao_remessa_id')
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
            ->where('o.estado', '<>', DevolucaoOcorrencia::ESTADO_CANCELADA)
            ->whereBetween('o.efetivada_em', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('o.total');

        return [
            'abertas' => (int) $this->base($businessId)->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)->count(),
            'revendedores' => (int) $this->base($businessId)->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)->distinct()->count('r.contact_id'),
            'unidades_em_poder' => round((float) ($emPoder->un ?? 0), 4),
            'valor_em_poder' => round((float) ($emPoder->valor ?? 0), 2),
            'acertado_mes' => round((float) $acertado, 2),
        ];
    }

    protected function linhas(int $businessId, string $estado, string $q): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = $this->base($businessId)
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('business_locations as l', fn ($j) => $j->on('l.id', '=', 'r.location_id')->where('l.business_id', '=', $businessId))
            ->select(
                'r.id', 'r.numero', 'r.estado', 'r.rota', 'r.com_nota', 'r.saida_em', 'r.devolver_ate', 'r.encerrada_em',
                'c.name as contato_nome', 'c.supplier_business_name as contato_empresa', 'l.name as local',
                DB::raw('(SELECT COALESCE(SUM(i.quantidade), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as saiu'),
                DB::raw('(SELECT COALESCE(SUM(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as em_poder'),
                DB::raw('(SELECT COALESCE(SUM((i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) * i.preco_unitario), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as valor_em_poder'),
                DB::raw("(SELECT COUNT(*) FROM devolucao_ocorrencias o WHERE o.consignacao_remessa_id = r.id AND o.business_id = r.business_id AND o.area = 'consig' AND o.estado <> 'cancelada') as acertos")
            );
        $this->filtrarEstado($query, $estado);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(fn ($w) => $w->where('r.numero', 'like', $like)->orWhere('c.name', 'like', $like)
                ->orWhere('c.supplier_business_name', 'like', $like)->orWhere('r.rota', 'like', $like));
        }

        return $this->ordenar($query, $estado)
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn ($r) => [
                'id' => (int) $r->id,
                'numero' => (string) $r->numero,
                'estado' => (string) $r->estado,
                'revendedor' => (string) ($r->contato_empresa ?: $r->contato_nome),
                'rota' => $r->rota,
                'com_nota' => (bool) $r->com_nota,
                'local' => (string) $r->local,
                'saida_em' => (string) $r->saida_em,
                'saiu' => round((float) $r->saiu, 4),
                'em_poder' => round((float) $r->em_poder, 4),
                'valor_em_poder' => round((float) $r->valor_em_poder, 2),
                'acertos' => (int) $r->acertos,
            ] + $this->extrasDaLinha($r));
    }

    protected function filtrarEstado(Builder $query, string $estado): void
    {
        if ($estado !== 'todas') {
            $query->where('r.estado', $estado);
        }
    }

    protected function ordenar(Builder $query, string $estado): Builder
    {
        return $query->orderByDesc('r.id');
    }

    /** @return array<string, mixed> */
    protected function extrasDaLinha(object $r): array
    {
        return [];
    }

    /** @return array<string, list<string>> validação dos campos só deste tipo */
    protected function regrasDaSaida(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    protected function extrasDoAcerto(): array
    {
        return [];
    }

    /**
     * Remessa, itens (saiu, já acertado, em poder) e acertos.
     *
     * @return array{remessa: array<string, mixed>, itens: list<array<string, mixed>>, acertos: list<array<string, mixed>>}|null
     */
    protected function detalhe(int $businessId, int $remessaId): ?array
    {
        $r = $this->base($businessId)
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('business_locations as l', fn ($j) => $j->on('l.id', '=', 'r.location_id')->where('l.business_id', '=', $businessId))
            ->where('r.id', $remessaId)
            ->first(['r.*', 'c.name as contato_nome', 'c.supplier_business_name as contato_empresa', 'l.name as local']);
        if ($r === null) {
            return null;
        }
        $itens = DB::table('consignacao_remessa_itens as i')
            ->join('variations as v', 'v.id', '=', 'i.variation_id')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'i.product_id')->where('p.business_id', '=', $businessId))
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('i.business_id', $businessId)
            ->where('i.remessa_id', $remessaId)
            ->orderBy('i.id')
            ->get(['i.*', 'p.name', 'p.type', 'v.name as variacao', 'v.sub_sku', 'u.short_name as unidade']);
        $acertos = DB::table('devolucao_ocorrencias as o')
            ->leftJoin('transactions as v', fn ($j) => $j->on('v.id', '=', 'o.acumulador_transaction_id')->where('v.business_id', '=', $businessId))
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_CONSIGNACAO)
            ->where('o.consignacao_remessa_id', $remessaId)
            ->orderBy('o.id')
            ->get(['o.id', 'o.numero', 'o.estado', 'o.total', 'o.efetivada_em', 'o.cancelada_em', 'o.financeiro_opcao', 'o.financeiro_dados',
                'v.id as venda_id', 'v.invoice_no as venda_numero', 'v.payment_status',
                DB::raw('(SELECT COALESCE(SUM(x.quantidade_vendida), 0) FROM devolucao_ocorrencia_itens x WHERE x.ocorrencia_id = o.id AND x.business_id = o.business_id) as vendeu'),
                DB::raw('(SELECT COALESCE(SUM(x.quantidade), 0) FROM devolucao_ocorrencia_itens x WHERE x.ocorrencia_id = o.id AND x.business_id = o.business_id) as voltou')]);

        $situacoes = app(\App\Services\Sells\SituacaoPagamentoVenda::class)
            ->dasVendas($businessId, array_values(array_map('intval', $acertos->pluck('venda_id')->filter()->all())));

        return [
            'remessa' => [
                'id' => (int) $r->id,
                'numero' => (string) $r->numero,
                'estado' => (string) $r->estado,
                'revendedor' => (string) ($r->contato_empresa ?: $r->contato_nome),
                'contact_id' => (int) $r->contact_id,
                'rota' => $r->rota,
                'com_nota' => (bool) $r->com_nota,
                'local' => (string) $r->local,
                'location_id' => (int) $r->location_id,
                'saida_em' => (string) $r->saida_em,
                'observacao' => $r->observacao,
                'encerrada_em' => $r->encerrada_em,
                'pode_cancelar' => $r->estado !== ConsignacaoRemessa::ESTADO_CANCELADA && $this->consignacao->acertosValendo($businessId, (int) $r->id) === 0,
            ],
            'itens' => $itens->map(fn ($i) => [
                'id' => (int) $i->id,
                'produto' => $i->type === 'variable' && $i->variacao !== 'DUMMY' ? $i->name.' — '.$i->variacao : (string) $i->name,
                'sku' => (string) $i->sub_sku,
                'unidade' => (string) ($i->unidade ?? 'UN'),
                'saiu' => round((float) $i->quantidade, 4),
                'vendido' => round((float) $i->quantidade_vendida, 4),
                'devolvido' => round((float) $i->quantidade_devolvida, 4),
                'em_poder' => round((float) $i->quantidade - (float) $i->quantidade_vendida - (float) $i->quantidade_devolvida, 4),
                'preco' => round((float) $i->preco_unitario, 4),
            ] + $this->extrasDoItem($i))->values()->all(),
            'acertos' => $acertos->map(function ($a) use ($situacoes) {
                $dados = is_string($a->financeiro_dados) ? (array) json_decode($a->financeiro_dados, true) : [];

                return [
                    'id' => (int) $a->id,
                    'numero' => (string) $a->numero,
                    'estado' => ConsignacaoDaVenda::estadoDoAcerto((string) $a->estado, $a->payment_status, $situacoes[(int) $a->venda_id]['situacao'] ?? ''),
                    'data' => (string) $a->efetivada_em,
                    'vendeu' => round((float) $a->vendeu, 4),
                    'voltou' => round((float) $a->voltou, 4),
                    'valor' => round((float) $a->total, 2),
                    'forma' => $a->financeiro_opcao === null ? null : ($this->formas()[$a->financeiro_opcao] ?? $a->financeiro_opcao),
                    'documento' => $a->venda_id === null ? 'Sem venda (tudo voltou)'
                        : (! empty($dados['emitir_nfe']) ? 'NF-e de venda (a emitir)' : 'Sem documento fiscal'),
                    'venda_id' => $a->venda_id === null ? null : (int) $a->venda_id,
                    'venda_numero' => $a->venda_numero,
                    'situacao_pagamento' => $a->payment_status,
                ];
            })->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function extrasDoItem(object $i): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    protected function resumoAcerto(DevolucaoOcorrencia $o): array
    {
        return [
            'id' => (int) $o->id,
            'numero' => $o->numero,
            'estado' => $o->estado,
            'total' => round((float) $o->total, 2),
            'venda_id' => $o->acumulador_transaction_id,
            'financeiro' => $o->financeiro_dados,
        ];
    }

    /** @return list<array{id:int, nome:string}> */
    protected function locais(int $businessId): array
    {
        $q = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1);
        $permitidos = auth()->user()->permitted_locations($businessId);
        if ($permitidos !== 'all') {
            $q->whereIn('id', array_map('intval', (array) $permitidos));
        }

        return $q->orderBy('name')->get(['id', 'name'])->map(fn ($l) => ['id' => (int) $l->id, 'nome' => (string) $l->name])->values()->all();
    }

    protected function exigir(string $permissao): void
    {
        if (! auth()->user()->can($permissao)) {
            abort(403, 'Unauthorized action.');
        }
    }

    /** Empresa da sessão, com a chave da onda 8 ligada para ela (desligada: 404). */
    protected function empresa(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        if (! $this->ligada($businessId)) {
            abort(404);
        }

        return $businessId;
    }
}
