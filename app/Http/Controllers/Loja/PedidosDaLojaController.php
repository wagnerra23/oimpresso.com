<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Http\Controllers\ConsignacaoController;
use App\Services\Loja\Condicional;
use App\Services\Loja\LinkDaVendedora;
use App\Services\Loja\LojaException;
use App\Services\Loja\PedidosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Vendas › Reservas e pedidos (/loja/pedidos), UC-VLOJ-350 a 357. Chaves `reserva_com_sinal` e `pedido_online`: as duas
 * desligadas, 404. Herda da consignação a busca de peças e clientes e a regra de loja permitida; o número da rota é o da
 * remessa de tipo reserva.
 *
 * Permissões: ver = sell.view; reservar, separar, concluir e cancelar deixando o sinal de crédito = sell.create;
 * devolver ou reter o sinal e desfazer a venda = sell.delete.
 */
class PedidosDaLojaController extends ConsignacaoController
{
    private const FILTROS = [
        'abertos' => ['Abertos', ['reservado', 'separado']],
        'vencidos' => ['Prazo vencido', ['reservado', 'separado']],
        'entrega' => ['Em entrega', ['saiu']],
        'concluidos' => ['Concluídos', ['entregue']],
        'encerrados' => ['Cancelados', ['cancelado', 'vencido']],
    ];

    public function __construct(ConsignacaoDaVenda $consignacao, VendaDoAcerto $venda, private readonly PedidosDaLoja $pedidos, private readonly Condicional $condicional,
        private readonly LinkDaVendedora $links)
    {
        parent::__construct($consignacao, $venda);
    }

    protected function tipo(): string
    {
        return ConsignacaoRemessa::TIPO_RESERVA;
    }

    protected function ligada(int $businessId): bool
    {
        return $this->pedidos->ligada($businessId);
    }

    protected function precosDeHoje(int $businessId, int $localId, array $variacoes, int $contatoId): array
    {
        return $variacoes === [] ? [] : $this->condicional->precos($businessId, $localId, $variacoes, $contatoId);
    }

    public function index(Request $request): InertiaResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.view');
        $f = $request->validate(['ver' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60'], 'estado' => ['nullable', 'string', 'max:15'],
            'cliente' => ['nullable', 'integer']]);
        $estado = array_key_exists((string) ($f['estado'] ?? ''), self::FILTROS) ? (string) $f['estado'] : 'abertos';
        $q = trim((string) ($f['q'] ?? ''));
        $cliente = empty($f['cliente']) ? null : DB::table('contacts')->where('business_id', $biz)->where('id', $f['cliente'])->whereNull('deleted_at')->first(['id', 'name', 'mobile']);

        return Inertia::render('Loja/Pedidos/Index', [
            'filtros' => ['estado' => $estado, 'q' => $q],
            'abas' => array_map(fn (string $k) => ['estado' => $k, 'rotulo' => self::FILTROS[$k][0], 'n' => $this->filtrados($biz, $k, '')->count()], array_keys(self::FILTROS)),
            'pedidos' => $this->filtrados($biz, $estado, $q)->limit(100)->get($this->colunas())->map(fn (object $p) => $this->linha($p))->all(),
            'detalhe' => empty($f['ver']) ? null : $this->doPedido($biz, (int) $f['ver']),
            'sinaisDeHoje' => $this->sinaisDeHoje($biz),
            'origens' => $this->pedidos->origens($biz),
            'formas' => PedidosDaLoja::FORMAS,
            'formasDoSinal' => array_intersect_key(PedidosDaLoja::FORMAS, PedidosDaLoja::FORMAS_DO_SINAL),
            'locais' => $this->locais($biz),
            'vendedoras' => collect($this->condicional->vendedoras($biz))->map(fn (string $nome, int $id) => ['id' => $id, 'nome' => $nome])->values()->all(),
            'prazoPadrao' => $this->pedidos->prazoPadrao($biz),
            'hoje' => Carbon::today()->toDateString(),
            'cliente' => $cliente === null ? null : ['id' => (int) $cliente->id, 'nome' => (string) $cliente->name],
            'permissoes' => ['criar' => auth()->user()->can('sell.create'), 'dinheiro' => auth()->user()->can('sell.delete')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.create');
        $d = $request->validate([
            'contact_id' => ['nullable', 'integer'],
            'cliente.nome' => ['nullable', 'string', 'max:180'],
            'cliente.celular' => ['nullable', 'string', 'max:30'],
            'location_id' => ['required', 'integer', Rule::in(array_column($this->locais($biz), 'id'))],
            'origem' => ['required', Rule::in(array_keys($this->pedidos->origens($biz)))],
            'devolver_ate' => ['required', 'date_format:Y-m-d'],
            'vendedora_id' => ['nullable', 'integer'],
            'entrega' => ['required', 'in:retirada,entrega'],
            'endereco' => ['nullable', 'string', 'max:300'],
            'frete' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'forma_combinada' => ['nullable', Rule::in(array_keys(PedidosDaLoja::FORMAS))],
            'sinal' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'sinal_forma' => ['nullable', Rule::in(array_keys(PedidosDaLoja::FORMAS_DO_SINAL))],
            'observacao' => ['nullable', 'string', 'max:1000'],
            'chave' => ['required', 'string', 'min:8', 'max:64'], // sem ela, o clique duplo reservava e cobrava o sinal de novo
            'itens' => ['required', 'array', 'min:1', 'max:100'],
            'itens.*.variation_id' => ['required', 'integer'],
            'itens.*.quantidade' => ['required', 'numeric', 'gt:0'],
            'itens.*.preco_unitario' => ['required', 'numeric', 'min:0'],
        ], ['itens.required' => 'Inclua ao menos uma peça.', 'devolver_ate.required' => 'Informe até quando a peça fica guardada.']);
        if (empty($d['contact_id']) && ! auth()->user()->can('customer.create')) {
            return response()->json(['message' => 'Seu papel não cadastra cliente. Escolha um cliente já cadastrado.'], 422);
        }
        $d['location_id'] = (int) $d['location_id'];
        $d['vendedora_id'] = isset($d['vendedora_id']) ? (int) $d['vendedora_id'] : null;
        $d['itens'] = array_values(array_map(fn (array $i) => ['variation_id' => (int) $i['variation_id'], 'quantidade' => (float) $i['quantidade'],
            'preco_unitario' => (float) $i['preco_unitario']], $d['itens']));

        return $this->responder(function () use ($biz, $d) {
            $r = $this->pedidos->criar($biz, $d, (int) auth()->id());

            return ['id' => (int) $r->id, 'numero' => $r->numero];
        });
    }

    /** "Colar a mensagem do cliente": acha as peças pelos códigos, com preço e saldo de hoje. */
    public function lerMensagem(Request $request): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.create');
        $d = $request->validate(['texto' => ['required', 'string', 'max:5000'], 'location_id' => ['required', 'integer', Rule::in(array_column($this->locais($biz), 'id'))]]);
        $loja = (int) $d['location_id'];
        $achadas = array_column($this->pedidos->lerMensagem($biz, $loja, $d['texto']), 'quantidade', 'variation_id');
        $precos = $this->precosDeHoje($biz, $loja, array_keys($achadas), 0);

        return response()->json(['vendedora_id' => $this->links->daMensagem($biz, $d['texto']), 'pecas' => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $loja))
            ->where('p.business_id', $biz)->whereIn('v.id', array_keys($achadas))->orderBy('v.id')->get(['v.id', 'v.name as grade', 'p.name', 'p.enable_stock', 's.qty_available'])
            ->map(fn (object $v) => ['variation_id' => (int) $v->id, 'nome' => $v->name.($v->grade === 'DUMMY' ? '' : ' — '.$v->grade), 'quantidade' => $achadas[(int) $v->id],
                'estoque' => (int) $v->enable_stock === 1 ? round((float) $v->qty_available, 4) : null, 'preco' => $precos[(int) $v->id] ?? 0.0])->all()], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Link do catálogo de cada vendedora (UC-VLOJ-560 e 561): a gerente vê todos; a vendedora, só o dela. */
    public function links(Request $request): JsonResponse
    {
        $biz = $this->comLinks($request);

        return response()->json([
            'vendedoras' => $this->links->lista($biz, $this->cuidaDosLinks() ? null : (int) auth()->id()),
            'catalogos' => array_map(fn (array $l) => ['id' => $l['id'], 'nome' => $l['nome'], 'url' => url("/catalogue/{$biz}/{$l['id']}")], $this->locais($biz)),
            'comissao' => ! empty(DB::table('business')->where('id', $biz)->value('sales_cmsn_agnt')),
        ]);
    }

    public function gerarLink(Request $request, int $vendedora): JsonResponse
    {
        $biz = $this->comLinks($request, $vendedora);
        try {
            return response()->json(['codigo' => $this->links->gerar($biz, $vendedora, (int) auth()->id())]);
        } catch (LojaException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function desligarLink(Request $request, int $vendedora): JsonResponse
    {
        $this->links->desligar($this->comLinks($request, $vendedora), $vendedora);

        return response()->json(['ok' => true]);
    }

    private function comLinks(Request $request, ?int $vendedora = null): int
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.create');
        abort_unless(app(RegrasDaLoja::class)->ligada($biz, 'pedido_online'), 404);
        abort_if($vendedora !== null && $vendedora !== (int) auth()->id() && ! $this->cuidaDosLinks(), 403);

        return $biz;
    }

    private function cuidaDosLinks(): bool
    {
        return auth()->user()->canAny(['commission_agent.manage', 'business_settings.access']);
    }

    public function separar(Request $request, int $remessa): JsonResponse
    {
        return $this->mover($request, $remessa, 'sell.create', fn (int $biz) => $this->pedidos->separar($biz, $remessa));
    }

    public function concluir(Request $request, int $remessa): JsonResponse
    {
        $d = $request->validate(['forma' => ['required', Rule::in(array_keys(PedidosDaLoja::FORMAS))], 'vencimento' => ['nullable', 'date_format:Y-m-d'], 'chave' => ['nullable', 'string', 'max:64']]);

        return $this->mover($request, $remessa, 'sell.create', fn (int $biz) => $this->pedidos->concluir($biz, $remessa, $d['forma'], $d['vencimento'] ?? null, $d['chave'] ?? null, (int) auth()->id()));
    }

    public function entregue(Request $request, int $remessa): JsonResponse
    {
        return $this->mover($request, $remessa, 'sell.create', fn (int $biz) => $this->pedidos->entregue($biz, $remessa));
    }

    public function desfazer(Request $request, int $remessa): JsonResponse
    {
        $motivo = $this->texto($request, 'motivo');

        return $this->mover($request, $remessa, 'sell.delete', fn (int $biz) => $this->pedidos->desfazer($biz, $remessa, $motivo));
    }

    public function cancelar(Request $request, int $remessa): JsonResponse
    {
        $d = $this->destino($request);

        return $this->mover($request, $remessa, $d['destino'] === 'credito' ? 'sell.create' : 'sell.delete',
            fn (int $biz) => $this->pedidos->cancelar($biz, $remessa, $d['destino'], $d['forma'] ?? null, (int) auth()->id()));
    }

    public function sinal(Request $request, int $remessa): JsonResponse
    {
        $d = $this->destino($request);

        return $this->mover($request, $remessa, 'sell.delete', fn (int $biz) => $this->pedidos->destinoDoSinal($biz, $remessa, $d['destino'], $d['forma'] ?? null, (int) auth()->id()));
    }

    /** Comprovante para o cliente: ?papel=80 (padrão, bobina) ou a4. */
    public function comprovante(Request $request, int $remessa): View
    {
        $biz = $this->empresa($request);
        $this->exigir('sell.view');
        $this->remessaVisivel($biz, $remessa);
        $p = $this->doPedido($biz, $remessa);
        abort_if($p === null, 404);

        return view('vendas.reserva_comprovante', ['p' => $p, 'bobina' => $request->query('papel') !== 'a4', 'empresa' => (string) DB::table('business')->where('id', $biz)->value('name'),
            'loja' => DB::table('business_locations')->where('business_id', $biz)->where('id', $p['location_id'])->first(['name', 'landmark', 'city', 'state', 'mobile'])]);
    }

    /** @return array{destino: string, forma?: ?string} */
    private function destino(Request $request): array
    {
        return $request->validate(['destino' => ['required', 'in:credito,devolvido,retido'], 'forma' => ['nullable', Rule::in(array_keys(PedidosDaLoja::FORMAS_DO_SINAL))]]);
    }

    private function mover(Request $request, int $remessa, string $permissao, callable $acao): JsonResponse
    {
        $biz = $this->empresa($request);
        $this->exigir($permissao);
        $this->remessaVisivel($biz, $remessa);
        abort_if(DB::table('loja_pedidos')->where('business_id', $biz)->where('remessa_id', $remessa)->where('origem', PedidosDaLoja::DO_TERMINAL)->exists(), 404);

        return $this->responder(fn () => (array) ($acao($biz) ?? []) + ['ok' => true]);
    }

    private function responder(callable $acao): JsonResponse
    {
        try {
            return response()->json($acao(), 200, [], JSON_PRESERVE_ZERO_FRACTION);
        } catch (ConsignacaoRecusada $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function filtrados(int $biz, string $estado, string $q): Builder
    {
        $hoje = Carbon::today()->toDateString();

        return $this->pedidosDaEmpresa($biz)->whereIn('p.etapa', self::FILTROS[$estado][1])
            ->when($estado === 'vencidos', fn (Builder $w) => $w->where('r.devolver_ate', '<', $hoje))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('r.numero', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('c.name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when(in_array($estado, ['abertos', 'vencidos'], true), fn (Builder $w) => $w->orderBy('r.devolver_ate')->orderBy('r.id'), fn (Builder $w) => $w->orderByDesc('r.id'));
    }

    private function pedidosDaEmpresa(int $biz): Builder
    {
        // O pedido do terminal tem conferência e Pix próprios: só se mexe nele na tela Autoatendimento.
        return $this->base($biz)->join('loja_pedidos as p', fn ($j) => $j->on('p.remessa_id', '=', 'r.id')->where('p.origem', '<>', PedidosDaLoja::DO_TERMINAL))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->where('c.business_id', $biz));
    }

    /** @return list<mixed> */
    private function colunas(): array
    {
        return ['r.id', 'r.numero', 'r.devolver_ate', 'r.location_id', 'r.contact_id', 'r.vendedora_id', 'r.observacao', 'r.saida_em', 'c.name as cliente', 'c.mobile as celular', 'p.origem', 'p.etapa', 'p.entrega',
            'p.endereco', 'p.frete', 'p.forma_combinada', 'p.sinal', 'p.sinal_forma', 'p.sinal_destino', 'p.venda_id',
            DB::raw('(SELECT COALESCE(SUM(i.quantidade * i.preco_unitario), 0) FROM consignacao_remessa_itens i WHERE i.remessa_id = r.id AND i.business_id = r.business_id) as pecas')];
    }

    /** @return array<string, mixed> */
    private function linha(object $p): array
    {
        $total = round((float) $p->pecas + (float) $p->frete, 2);
        $aberto = in_array($p->etapa, ['reservado', 'separado'], true);

        return ['id' => (int) $p->id, 'numero' => (string) $p->numero, 'cliente' => (string) $p->cliente, 'origem' => PedidosDaLoja::ORIGENS[$p->origem] ?? $p->origem,
            'etapa' => (string) $p->etapa, 'etapa_nome' => PedidosDaLoja::ETAPAS[$p->etapa] ?? $p->etapa, 'entrega' => $p->entrega === 'entrega', 'ate' => $p->devolver_ate,
            'vencido' => $aberto && $p->devolver_ate !== null && $p->devolver_ate < Carbon::today()->toDateString(), 'total' => $total, 'sinal' => round((float) $p->sinal, 2),
            'falta' => $aberto ? round($total - (float) $p->sinal, 2) : 0.0];
    }

    /** @return array<string, mixed>|null */
    private function doPedido(int $biz, int $id): ?array
    {
        $p = $this->pedidosDaEmpresa($biz)->where('r.id', $id)->first($this->colunas());
        if ($p === null) {
            return null;
        }
        $itens = DB::table('consignacao_remessa_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as d', 'd.id', '=', 'i.product_id')
            ->where('i.business_id', $biz)->where('i.remessa_id', $id)->orderBy('i.id')->get(['d.name', 'v.name as grade', 'v.sub_sku', 'i.quantidade', 'i.preco_unitario'])
            ->map(fn (object $i) => ['nome' => $i->name.($i->grade === 'DUMMY' ? '' : ' — '.$i->grade), 'sku' => (string) $i->sub_sku, 'quantidade' => round((float) $i->quantidade, 4), 'preco' => round((float) $i->preco_unitario, 2)])->all();
        $linha = $this->linha($p);
        $qtd = fn (float $q) => rtrim(rtrim(number_format($q, 4, ',', ''), '0'), ',');
        $venda = $p->venda_id === null ? null : DB::table('transactions')->where('business_id', $biz)->where('id', $p->venda_id)->first(['id', 'invoice_no', 'payment_status']);

        return $linha + ['itens' => $itens, 'location_id' => (int) $p->location_id, 'celular' => $p->celular, 'endereco' => $p->endereco, 'frete' => round((float) $p->frete, 2), 'observacao' => $p->observacao,
            'reservado_em' => (string) $p->saida_em, 'forma_combinada' => $p->forma_combinada === null ? null : (PedidosDaLoja::FORMAS[$p->forma_combinada] ?? null), 'forma_combinada_codigo' => $p->forma_combinada,
            'sinal_forma' => $p->sinal_forma === null ? null : (PedidosDaLoja::FORMAS[$p->sinal_forma] ?? null), 'sinal_destino' => $p->sinal_destino,
            'venda' => $venda === null ? null : ['id' => (int) $venda->id, 'numero' => (string) $venda->invoice_no, 'paga' => $venda->payment_status === 'paid'],
            'mensagem' => $this->pedidos->mensagem($p->etapa, (string) $p->cliente, (string) DB::table('business')->where('id', $biz)->value('name'), (string) $p->numero,
                array_map(fn (array $i) => $qtd($i['quantidade']).' x '.$i['nome'], $itens), $linha['total'], $linha['sinal'], $p->devolver_ate, $p->entrega === 'entrega')];
    }

    /** Sinal de hoje, por forma, recebido por quem não tinha turno aberto: esse não aparece no fechamento do caixa. @return list<array{forma: string, valor: float}> */
    private function sinaisDeHoje(int $biz): array
    {
        $formas = array_flip(PedidosDaLoja::FORMAS_DO_SINAL);

        $noTurno = DB::table('loja_pedidos as p')->join('cash_register_transactions as m', fn ($j) => $j->on('m.id', '=', 'p.sinal_turno_id')->orOn('m.id', '=', 'p.sinal_volta_turno_id'))
            ->where('p.business_id', $biz)->where('m.created_at', '>=', Carbon::today())->groupBy('m.pay_method')->selectRaw("m.pay_method, SUM(IF(m.type = 'credit', m.amount, -1 * m.amount)) as valor")->pluck('valor', 'pay_method');

        return DB::table('transaction_payments')->where('business_id', $biz)->whereNull('transaction_id')->where('paid_on', '>=', Carbon::today())
            ->where(fn (Builder $w) => $w->where('note', 'like', 'Sinal da reserva RS-%')->orWhere('note', 'like', 'Devolução do sinal da reserva RS-%'))
            ->groupBy('method')->selectRaw('method, SUM(IF(is_return = 1, -1 * amount, amount)) as valor')->get()
            ->map(fn (object $r) => ['forma' => PedidosDaLoja::FORMAS[$formas[$r->method] ?? ''] ?? (string) $r->method, 'valor' => round((float) $r->valor - (float) ($noTurno[$r->method] ?? 0), 2)])
            ->filter(fn (array $s) => abs($s['valor']) > 0.004)->values()->all();
    }
}
