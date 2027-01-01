<?php

namespace App\Http\Controllers;

use App\Contracts\Fiscal\NaturezaDoProduto;
use App\Business;
use App\Category;
use App\Contact;
use App\Contracts\Compras\CodigosDeFabrica;
use App\Domain\Fsm\Models\SaleProcess;
use App\Scopes\ScopeByBusiness;
use App\Services\Sells\AcessoEdicaoVenda;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Services\Sells\EnvioDoOrcamento;
use App\Services\Sells\IniciarPipelineVendaV3;
use App\Services\Sells\MedidasDaLinhaV3;
use App\Services\Sells\ValoresGravadosV3;
use App\BusinessLocation;
use App\SellingPriceGroup;
use App\Support\BR\CasasDecimais;
use App\Transaction;
use App\TransactionSellLine;
use App\Transportadora;
use App\Services\FeatureFlagService;
use App\User;
use App\Utils\BusinessUtil;
use App\Utils\ContactUtil;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\NfeBrasil\Exceptions\NcmObrigatorioException;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Services\Tributacao\PreviaTributariaDoItem;

/**
 * Tela de venda V3 — PREVIEW DE DESIGN, paralela e isolada.
 *
 * POR QUE EXISTE (Luiz [L], 2026-08-06)
 * A tela de cadastro de venda de produção (`Sells/Create.tsx`, servida por
 * SellPosController@create em /pos/create) NÃO pode ser alterada: ROTA LIVRE
 * (biz=4 — Larissa/Guilherme) opera nela e mudança quebra contrato comercial.
 * Então o redesenho nasce em ARQUIVO NOVO + ROTA NOVA, sem encostar em nada
 * que a tela viva consome.
 *
 * O QUE ESTE CONTROLLER DELIBERADAMENTE NÃO FAZ
 * - não monta as ~24 props reais de SellPosController@create (duplicar 200
 *   linhas de orquestração garantiria drift);
 * - não grava por conta própria: não há store() aqui. Com a flag `useV3SellsGravar`
 *   (desligada por padrão) a tela posta em `/pos` — SellPosController@store, o mesmo
 *   caminho do Create.tsx — e este controller só entrega o local e o cliente padrão
 *   (UC-V380/V382). Total, linhas e estoque saem do store que já está em produção;
 * - com a flag desligada não consulta tabela de negócio: a cena é estática. Com ela
 *   ligada, as duas consultas (local e cliente padrão) filtram por business_id;
 * - reabrir orçamento (`editar`, sem flag desde 2026-12-13, US-SELL-081) também só lê: a tela
 *   grava pelo PUT /pos/{id} — SellPosController@update, o mesmo do editor atual.
 *
 * A CENA ESPELHA O HANDOFF `design_handoff_cadastro_venda/design/sells-data.js`.
 * Os valores monetários vão como STRING já em pt-BR de propósito: quem formata
 * é quem tem locale, e mandar float locale-ambíguo pro front foi exatamente o
 * vetor do incidente `num_uf` de 2026-06-05 (final_total inflado ~×100.000 em
 * 16 vendas do biz=4). Ligar dados reais é decisão separada — e aí volta a
 * valer a REGRA MESTRE de valor/estoque.
 *
 * Refs: ADR 0093 (multi-tenant) · ADR 0143 (FSM) · ADR 0104 (MWART).
 */
class SellsV3Controller extends Controller
{
    public function create()
    {
        $businessId = request()->session()->get('user.business_id');

        // Mesma alçada da tela de venda real — preview não afrouxa permissão.
        if (! (auth()->user()->can('superadmin') || auth()->user()->can('sell.create'))) {
            abort(403, 'Unauthorized action.');
        }

        $props = ['businessId' => $businessId, 'cena' => $this->dadosDeCena()];

        $grava = app(FeatureFlagService::class)->isOn(self::FLAG_GRAVAR, ['business_id' => $businessId]);
        $gravacao = $grava ? $this->dadosDeGravacao((int) $businessId, $this->lojaEscolhida()) : null;
        // A empresa grava por aqui e a pessoa não tem loja: a tela diz o que pedir, em vez de parecer demonstração (UC-V385).
        $props['semLoja'] = $grava && $gravacao === null && collect(BusinessLocation::forDropdown($businessId))->isEmpty();
        if ($gravacao !== null) {
            $cliente = $gravacao['cliente'];
            unset($gravacao['cliente']);
            $props['gravacao'] = $gravacao;
            $props['cena'] = $this->cenaGravando($cliente, (int) $businessId, (bool) $gravacao['permissoes']['editarPreco'], []);
            $props['vendaSalva'] = $this->vendaSalva((int) $businessId, (int) session('venda_salva'));
        }

        return Inertia::render('Sells/CreateV3', $props);
    }

    /** A loja trocada na tela (UC-V470) vale para as próximas vendas da sessão. Quem confere se a pessoa vende nela é `dadosDeGravacao`. */
    private function lojaEscolhida(): ?int
    {
        if (request()->filled('loja')) {
            session(['venda_v3_loja' => (int) request()->input('loja')]);
        }

        return session('venda_v3_loja') !== null ? (int) session('venda_v3_loja') : null;
    }

    /**
     * A venda que acabou de ser gravada, para a tela oferecer o papel e já receber a próxima (UC-V463).
     *
     * `producao` (UC-V466): 'aprovada' = as OS dos itens abrem em seguida; 'aguarda' = quem gravou não pode aprovar, e a
     * produção só começa quando alguém aprovar; null = a empresa não produz por OS.
     *
     * @return array{id: int, numero: string, total: float, ordemDeEntrega: string|null, recibo: string|null, producao: string|null}|null
     */
    private function vendaSalva(int $businessId, int $id): ?array
    {
        $venda = $id > 0 ? DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')->where('id', $id)->first(['id', 'invoice_no', 'final_total', 'status', 'current_stage_id']) : null;

        return $venda === null ? null : [
            'id' => $id,
            'numero' => (string) $venda->invoice_no,
            'total' => (float) $venda->final_total,
            'ordemDeEntrega' => \App\Services\Sells\OrdemDeEntregaDaVendaEmPdf::endereco($businessId, $id, (string) $venda->status),
            'recibo' => (string) $venda->status === 'final' ? "/sells/{$id}/print" : null, // UC-V476
            'producao' => (string) $venda->status === 'final' ? app(IniciarPipelineVendaV3::class)->situacaoNaProducao($businessId, (int) $venda->current_stage_id) : null,
        ];
    }

    /**
     * Categoria e código de fábrica dos produtos que a busca da venda encontrou — colunas
     * "Categoria" (UC-V426) e "Cód. fábrica" (UC-V454) do "Consultar produto… F3".
     *
     * Só leitura e só do business da sessão. A busca de produtos continua sendo o `/products/list`
     * de sempre (preço, estoque e variação saem de lá, sem mudança): esta rota só completa o que
     * o `ProductUtil::filterProduct` não seleciona.
     *
     * Entrada: `ids[]` (produtos) e `variacoes[]`, no máximo 50 de cada. Saída: `{ categorias:
     * { <produto>: <nome> }, fabricas: { <variação>: [<código>, …] } }`, só com o que existe no
     * business da sessão; o código mais recente vem primeiro.
     */
    public function categoriasDosProdutos()
    {
        $businessId = (int) request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || auth()->user()->can('sell.create'))) {
            abort(403, 'Unauthorized action.');
        }

        $doPedido = fn (string $campo): array => collect((array) request()->query($campo, []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->take(50)
            ->values()
            ->all();
        $ids = $doPedido('ids');
        $variacoes = $doPedido('variacoes');

        if ($businessId <= 0 || ($ids === [] && $variacoes === [])) {
            return response()->json(['categorias' => (object) [], 'fabricas' => (object) []]);
        }

        $categorias = DB::table('products')
            ->join('categories', function ($join) use ($businessId) {
                $join->on('categories.id', '=', 'products.category_id')
                    ->where('categories.business_id', '=', $businessId)
                    ->whereNull('categories.deleted_at');
            })
            ->where('products.business_id', $businessId)
            ->whereIn('products.id', $ids)
            ->pluck('categories.name', 'products.id');
        $fabricas = app()->bound(CodigosDeFabrica::class) ? app(CodigosDeFabrica::class)->dasVariacoes($businessId, $variacoes) : [];

        return response()->json(['categorias' => (object) $categorias->all(), 'fabricas' => (object) $fabricas]);
    }

    /**
     * Impostos do item — aba Tributação do detalhe do item, só leitura (UC-V407).
     *
     * Quem vende não troca a natureza fiscal do item (decisão [W] 2026-11-19, #11191), mas vê o que
     * a nota vai destacar e o que falta no cadastro do produto. O número vem de
     * `PreviaTributariaDoItem`, a mesma montagem do simulador do Fiscal e da emissão da NF-e: esta
     * rota não calcula nada e não grava nada. Não muda o total da venda.
     *
     * Permissão de quem vende (`sell.create`), não a de quem configura a tributação: só leitura.
     * Tier 0: o produto é do business da sessão; de outra empresa é 404.
     *
     * Entrada: `quantidade`, `valor_unitario`, `uf_destino` (opcional; sem ela, operação interna),
     * `location_id` e `contact_id` (opcionais; com o cliente, a conta é a da NF-e para ele).
     * Saída: a prévia, ou `{ bloqueio }` 422 quando a emissão recusaria o item (ex. sem NCM padrão). Produto
     * decidido como serviço sai na NFS-e: `{ natureza: 'servico', codigo_servico }`, sem ICMS (UC-V474).
     */
    public function impostosDoItem(int $id)
    {
        if (! (auth()->user()->can('superadmin') || auth()->user()->can('sell.create'))) {
            abort(403, 'Unauthorized action.');
        }

        $dados = request()->validate([
            'quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'valor_unitario' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'uf_destino' => ['nullable', 'string', 'size:2'],
            'location_id' => ['nullable', 'integer'],
            'contact_id' => ['nullable', 'integer'],
        ]);

        $businessId = (int) request()->session()->get('user.business_id');
        abort_if($businessId <= 0, 404);

        if (isset(app(\App\Services\Sells\ServicoNaVenda::class)->produtos($businessId, [$id])[$id])) {
            abort_unless(DB::table('products')->where('business_id', $businessId)->where('id', $id)->exists(), 404);
            $natureza = app()->bound(NaturezaDoProduto::class) ? (app(NaturezaDoProduto::class)->dosProdutos($businessId, [$id])[$id] ?? null) : null;

            return response()->json(['natureza' => 'servico', 'codigo_servico' => $natureza['codigo_servico'] ?? null]);
        }

        try {
            $previa = app(PreviaTributariaDoItem::class)->calcular(
                $businessId,
                $id,
                (float) $dados['quantidade'],
                (float) $dados['valor_unitario'],
                isset($dados['uf_destino']) ? strtoupper((string) $dados['uf_destino']) : null,
                isset($dados['location_id']) ? (int) $dados['location_id'] : null,
                isset($dados['contact_id']) ? (int) $dados['contact_id'] : null,
            );
        } catch (NcmObrigatorioException|TributacaoNaoConfiguradaException|\RuntimeException $e) {
            return response()->json(['bloqueio' => $e->getMessage()], 422);
        }
        abort_if($previa === null, 404);

        return response()->json($previa);
    }

    /**
     * Dados fiscais do cliente da venda — detalhe do destinatário da V3 (UC-V428).
     *
     * A busca de clientes (`/contacts/customers`, a mesma da tela viva) não traz CPF/CNPJ, IE,
     * inscrição municipal, situação de ICMS, e-mails nem ISS retido, e a tela mostrava travessão
     * mesmo com o cadastro preenchido. Esta rota só LÊ esses campos de um cliente do business da
     * sessão; cliente de outra empresa, ou que não é cliente, é 404. Nada é gravado.
     */
    public function dadosDoCliente(int $id)
    {
        $businessId = (int) request()->session()->get('user.business_id');

        if (! (auth()->user()->can('superadmin') || auth()->user()->can('sell.create'))) {
            abort(403, 'Unauthorized action.');
        }

        $contato = Contact::where('business_id', $businessId)
            ->whereIn('type', ['customer', 'both'])
            ->where('id', $id)
            ->first();
        abort_if($contato === null, 404);

        return response()->json(self::dadosFiscaisDoContato($contato->toArray()));
    }

    /**
     * Campos fiscais do cadastro para a grade "Detalhes do destinatário". Vazio vira `—`, nunca
     * inventado. `indicador_ie` segue a NF-e: 1 contribuinte, 2 isento, 9 (ou vazio) não contribuinte.
     *
     * @return array{doc:string, ie:string, im:string, contrib:string, email:string, emailNfe:string, issRetido:bool|null}
     */
    public static function dadosFiscaisDoContato(array $contato): array
    {
        $texto = fn ($v): string => $v === null || trim((string) $v) === '' ? '—' : trim((string) $v);
        $indicador = (int) ($contato['indicador_ie'] ?? 0);
        $contrib = $indicador === 1 ? 'sim' : ($indicador === 2 ? 'isento' : 'nao');
        $iss = $contato['iss_retido'] ?? null;

        return [
            // O primeiro preenchido: `cpf_cnpj` (campo BR) ou `tax_number` (padrão do UltimatePOS).
            'doc' => $texto(trim((string) ($contato['cpf_cnpj'] ?? '')) !== '' ? $contato['cpf_cnpj'] : ($contato['tax_number'] ?? null)),
            'ie' => $texto($contato['inscricao_estadual'] ?? null),
            'im' => $texto($contato['inscricao_municipal'] ?? null),
            'contrib' => $contrib,
            'email' => $texto($contato['email'] ?? null),
            'emailNfe' => $texto($contato['email_nfe'] ?? null),
            'issRetido' => $iss === null || $iss === '' ? null : ((int) $iss) === 1,
        ];
    }

    /**
     * Reabre na V3 o orçamento gravado por ela, com as medidas de cada linha (US-SELL-081 · UC-V419).
     *
     * Só leitura, como `create`: a tela grava pelo PUT /pos/{id} (SellPosController@update, o mesmo
     * caminho do editor atual) com `origem_tela`, e é lá que as medidas voltam ao banco. A base do
     * update vem de `BaseEdicaoVendaV3` (o que a tela não controla volta intacto).
     *
     * Sem flag: [W] 2026-12-13 ligou o núcleo da gráfica para todas as empresas. As pré-condições são as do editor atual
     * (`AcessoEdicaoVenda`: tenant, `direct_sell.update`/`so.update`, prazo de edição, devolução).
     * O que a V3 ainda não edita vai para o editor atual: pedido de venda, subunidade, combo e modificador. Desconto
     * da linha em R$ já abre aqui (UC-V441), e a venda fechada também, quando é por medida (UC-V467, `editaFechada`):
     * as travas de nota, recebimento e outra loja são as do editor atual (`TravaDaVenda`), que o update confere de novo.
     */
    public function editar(int $id)
    {
        $businessId = (int) request()->session()->get('user.business_id');

        $venda = app(AcessoEdicaoVenda::class)->carregar($id, $businessId, request()->session()->get('business.transaction_edit_days'));

        $linhas = TransactionSellLine::where('transaction_id', $venda->id)
            ->whereNull('parent_sell_line_id')
            ->orderBy('id')
            ->get();
        ['produtos' => $produtos, 'variacoes' => $variacoes] = self::cadastroDasLinhas($businessId, $linhas);
        $temFilhas = TransactionSellLine::where('transaction_id', $venda->id)->whereNotNull('parent_sell_line_id')->exists();
        // Recém-gravado que a V3 não reabre vai para a lista, com o aviso de gravação (UC-V448). O aviso é
        // deste orçamento e só enquanto for orçamento: outra venda aberta em seguida segue para o editor dela.
        $recemSalvo = (int) session('orcamento_salvo') === (int) $venda->id;
        $editorAtual = $recemSalvo && (string) $venda->getRawOriginal('status') === 'draft'
            ? redirect()->action([SellController::class, 'getQuotations'])->with('status', session('status'))
            : redirect()->action([SellController::class, 'edit'], [$id, 'editor' => 'atual']);
        $fechada = self::editaFechada($businessId, $venda);
        if ((string) $venda->getRawOriginal('type') !== 'sell' || ((string) $venda->getRawOriginal('status') !== 'draft' && ! $fechada)
            || $temFilhas || $linhas->isEmpty()
            || $linhas->contains(fn (TransactionSellLine $l) => ! self::linhaSimples($l, $produtos[(int) $l->product_id] ?? null, $variacoes[(int) $l->variation_id] ?? null))) {
            return $editorAtual;
        }

        $gravacao = $this->dadosDeGravacao($businessId);
        // UC-V457: null = imposto que a V3 não sabe refazer. O editor atual mantém o que está gravado.
        $valores = app(ValoresGravadosV3::class)->daVenda($venda, $linhas);
        if ($gravacao === null || $valores === null) {
            return $editorAtual;
        }
        // O local é o da venda, e tem de estar entre os permitidos ao usuário (forDropdown).
        $locationId = (int) $venda->location_id;
        if (! collect(BusinessLocation::forDropdown($businessId))->has($locationId)) {
            abort(403, 'Unauthorized action.');
        }

        unset($gravacao['cliente']);
        $contato = Contact::where('business_id', $businessId)->where('id', $venda->contact_id)->first();
        $cliente = self::clientePadrao($contato ? $contato->toArray() : []);
        $cliente['padrao'] = (bool) ($contato?->is_default ?? false);
        $tabelas = self::tabelasDePreco($businessId, $locationId);
        $grupo = (int) ($venda->selling_price_group_id ?? 0);

        $gravacao['locationId'] = $locationId;
        // A loja da venda gravada não muda por aqui: só aparece.
        $gravacao['lojas'] = array_values(array_filter($gravacao['locaisEstoque'], fn (array $l): bool => $l['id'] === $locationId || count($gravacao['lojas']) > 1));
        $gravacao['contactId'] = (int) $venda->contact_id;
        $gravacao['clienteNome'] = (string) $cliente['nome'];
        $gravacao['prazo'] = ['numero' => $venda->pay_term_number, 'tipo' => $venda->pay_term_type];
        $gravacao['tabelas'] = $tabelas['tabelas'];
        // A tabela é a que o orçamento gravou; sem tabela, preço padrão (não a do local, que trocaria o preço).
        $gravacao['tabelaPadraoId'] = $grupo > 0 && collect($tabelas['tabelas'])->contains('id', $grupo) ? $grupo : null;

        $medidas = MedidasDaLinhaV3::daVenda($businessId, (int) $venda->id);
        $nomes = collect($gravacao['funcionarios'])->pluck('nome', 'id')->all();
        $itens = $linhas->map(fn (TransactionSellLine $l) => self::itemDaLinha(
            $l, $produtos[(int) $l->product_id], $variacoes[(int) $l->variation_id], $medidas[(int) $l->id] ?? null, $nomes,
        ) + ['gravado' => ValoresGravadosV3::daLinha($l)])->values()->all();

        $base = app(BaseEdicaoVendaV3::class)->daVenda($venda);
        $user = auth()->user();

        return Inertia::render('Sells/CreateV3', [
            'businessId' => $businessId,
            'cena' => $this->cenaGravando($cliente, $businessId, (bool) $gravacao['permissoes']['editarPreco'], $itens),
            'gravacao' => $gravacao,
            'edicao' => [
                'saleId' => (int) $venda->id,
                'numero' => (string) $venda->invoice_no,
                'status' => (string) $base['status'],
                // Virar venda é criar venda: a alçada do store (SellPosController@store).
                'podeConverter' => (bool) ($user->can('superadmin') || $user->can('sell.create') || $user->can('direct_sell.access')),
                'base' => $base,
                'bonificacao' => $venda->getRawOriginal('sub_type') === 'bonificacao', // UC-V472
                'duplicadaDe' => $this->duplicadaDe($businessId, $venda), // UC-V473
                // UC-V457: embalagem, despesas, imposto, pontos e arredondamento entram no total e aparecem nele.
                'valores' => $valores,
                // UC-V448: acabou de gravar, e o que vai ao cliente (o link do PDF e o texto).
                'recemSalvo' => $recemSalvo,
                'envio' => $base['status'] === 'quotation' ? EnvioDoOrcamento::dados($venda, $contato) : null,
                // UC-V467: a venda fechada abre com as travas, o que já entrou, as parcelas e a impressão do que foi lido.
                ...($fechada ? ['fechada' => $this->vendaFechada($venda)] : []),
                'inicio' => [
                    'descTipo' => $venda->discount_type === 'percentage' ? 'percentual' : 'fixo',
                    'descVal' => self::decimalBR($venda->getRawOriginal('discount_amount'), 2),
                    'frete' => self::decimalBR($venda->getRawOriginal('shipping_charges'), 2),
                    'acrescimo' => ValoresGravadosV3::acrescimoEditavel($venda), // UC-V477
                    'notaVenda' => (string) ($venda->additional_notes ?? ''),
                    'notaInterna' => (string) ($venda->staff_note ?? ''),
                    'comissionadoId' => $venda->commission_agent ? (int) $venda->commission_agent : null,
                    // O transporte gravado volta para a gaveta (UC-V429). Sem isto ela abria no
                    // padrão, e salvar o orçamento trocava o que estava gravado pelo padrão.
                    'transporte' => self::transporteGravado($venda->getAttributes())
                        + self::entregadorForaDaLista($businessId, (int) $venda->delivery_person, $nomes),
                ],
            ],
        ]);
    }

    /** @return array{id: int, numero: string}|null a venda de onde esta foi copiada, da mesma empresa */
    private function duplicadaDe(int $businessId, Transaction $venda): ?array
    {
        $origem = $venda->getRawOriginal('duplicated_from_id');
        $de = empty($origem) ? null : DB::table('transactions')->where('business_id', $businessId)->where('id', $origem)->first(['id', 'invoice_no']);

        return $de === null ? null : ['id' => (int) $de->id, 'numero' => (string) $de->invoice_no];
    }

    /** A cópia abre na V3? Só onde a V3 grava, e só a que tem medidas: o editor atual não as conhece (UC-V473). */
    public static function abreACopia(int $businessId, Transaction $copia): bool
    {
        return app(FeatureFlagService::class)->isOn(self::FLAG_GRAVAR, ['business_id' => $businessId])
            && MedidasDaLinhaV3::daVenda($businessId, (int) $copia->id) !== [];
    }

    /**
     * A V3 edita esta venda já fechada? Só a que tem medidas gravadas e só onde a V3 grava venda: o editor atual não
     * conhece as medidas, e mudar a quantidade por lá as deixava velhas (UC-V462). O resto segue no editor atual.
     */
    public static function editaFechada(int $businessId, Transaction $venda): bool
    {
        return (int) $venda->business_id === $businessId
            && (string) $venda->getRawOriginal('type') === 'sell' && (string) $venda->getRawOriginal('status') === 'final'
            && in_array((string) $venda->getRawOriginal('sub_type'), ['', 'bonificacao'], true)
            && app(FeatureFlagService::class)->isOn(self::FLAG_GRAVAR, ['business_id' => $businessId])
            && MedidasDaLinhaV3::daVenda($businessId, (int) $venda->id) !== [];
    }

    /** @return array{trava: array{itensValores: bool, tudo: bool, motivo: ?string}, recebido: float, carne: array<string, mixed>|null, versao: string} */
    private function vendaFechada(Transaction $venda): array
    {
        $biz = (int) $venda->business_id;
        $trava = app(\App\Services\Sells\TravaDaVenda::class)->estado($venda);
        $pago = (float) DB::table('transaction_payments')->where('business_id', $biz)->where('transaction_id', $venda->id)
            ->selectRaw('SUM(IF(is_return = 1, -1 * amount, amount)) AS pago')->value('pago');

        return [
            // `tudo`: com nota ou acerto o servidor grava só os textos livres (`TravaDaVenda::CAMPOS_LIVRES`).
            'trava' => ['itensValores' => $trava['itens_valores'], 'tudo' => $trava['cliente'], 'motivo' => $trava['motivo']],
            'recebido' => app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->pago($biz, (int) $venda->id, $pago),
            'carne' => app(\App\Services\Sells\RefazerParcelasDaVenda::class)->paraTela($venda, true),
            'versao' => \App\Support\MesmaVersao::doLancamento($biz, (int) $venda->id),
        ];
    }

    /**
     * Transporte da venda como a gaveta de entrega o usa (UC-V429). Pesos em número, a NF-e grava 3
     * casas. Venda que nunca teve transporte (colunas no default) volta "sem ocorrência" (9).
     *
     * @param  array<string, mixed>  $v  atributos crus de `transactions`
     * @return array<string, mixed>
     */
    public static function transporteGravado(array $v): array
    {
        $texto = fn (string $k): string => trim((string) ($v[$k] ?? ''));
        $mod = isset($v['mod_frete']) && $v['mod_frete'] !== '' ? (int) $v['mod_frete'] : 9;

        return [
            'modFrete' => in_array($mod, [0, 1, 2, 3, 4, 9], true) ? $mod : 9,
            'transportadoraId' => ! empty($v['transportadora_id']) ? (int) $v['transportadora_id'] : null,
            'placa' => $texto('placa'),
            'uf' => $texto('uf'),
            'qtdVolumes' => (int) ($v['qtd_volumes'] ?? 0),
            'numeracao' => $texto('numeracao_volumes'),
            'especie' => $texto('especie'),
            'pesoBruto' => round((float) ($v['peso_bruto'] ?? 0), 3),
            'pesoLiquido' => round((float) ($v['peso_liquido'] ?? 0), 3),
            'statusRemessa' => $texto('shipping_status'),
            'rastreio' => $texto('shipping_details'),
            'enderecoEntrega' => $texto('shipping_address'),
            'recebedor' => $texto('delivered_to'),
            // Complementar (UC-V430): não é da NF-e. A data volta como a tela mostra, dd/mm/aaaa.
            'renavam' => $texto('renavam'),
            'modalidade' => $texto('modalidade_transporte'),
            'ufDestino' => $texto('uf_destino_transporte'),
            'codigoColeta' => $texto('codigo_coleta'),
            'dataColeta' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto('data_coleta'), $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : '',
            // UC-V434: ANTT e marca são da NF-e; a previsão é a coluna padrão `delivery_date`.
            'rntc' => $texto('rntc'),
            'marca' => $texto('marca_volumes'),
            'previsaoEntrega' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $texto('delivery_date'), $p) ? "{$p[3]}/{$p[2]}/{$p[1]}" : '',
            // UC-V435: o usuário da empresa que leva a remessa; texto, como os ids de `funcionarios`.
            'entregadorId' => ! empty($v['delivery_person']) ? (string) (int) $v['delivery_person'] : '',
        ];
    }

    /**
     * Nome do entregador gravado que não está mais na lista de usuários (excluído, por exemplo), para
     * a gaveta mostrá-lo em vez de trocar por "—" (UC-V435). Só usuário desta empresa (ADR 0093).
     *
     * @param  array<int|string, string>  $nomes  id => nome da lista que a tela já recebe
     * @return array{entregadorNome?: string}
     */
    private static function entregadorForaDaLista(int $businessId, int $id, array $nomes): array
    {
        if ($id <= 0 || isset($nomes[$id])) {
            return [];
        }
        $usuario = User::withTrashed()->where('business_id', $businessId)->whereKey($id)
            ->first(['id', 'surname', 'first_name', 'last_name']);

        return $usuario === null ? [] : [
            'entregadorNome' => implode(' ', array_filter([$usuario->surname, $usuario->first_name, $usuario->last_name])),
        ];
    }

    /**
     * Cena da tela gravando (UC-V404): nada da demonstração vai. O cliente é o desta empresa, lido
     * do cadastro; catálogo, executantes, tabelas e o pipeline de 7 etapas vão vazios. A busca passa
     * a ser /products/list (a mesma do Create), as tabelas vêm de `gravacao.tabelas` e a venda entra
     * no pipeline real ao gravar. `itens` só vem preenchido no orçamento reaberto (UC-V419).
     *
     * @param  array<string, mixed>  $cliente
     * @param  list<array<string, mixed>>  $itens
     * @return array<string, mixed>
     */
    private function cenaGravando(array $cliente, int $businessId, bool $editarPreco, array $itens): array
    {
        return [
            'cliente' => $cliente,
            'clientes' => [$cliente],
            'itens' => $itens,
            'catalogo' => [],
            'tabelas' => [],
            'fsm' => [],
            'papeisDoUsuario' => [],
            'executantes' => [],
            // A permissão de preço da cena (sempre true) dá lugar à do usuário (UC-V384).
            'permissoes' => ['editarPrecoItem' => $editarPreco],
            // As transportadoras do cadastro DESTA empresa (UC-V409), não as da cena.
            'transportadoras' => $this->transportadorasDaEmpresa($businessId),
        ];
    }

    /**
     * Produto (com a unidade) e variação das linhas, lidos do cadastro desta empresa. Consulta direta em
     * vez das relações do `TransactionSellLine`, que não declaram tipo de retorno e o Larastan não enxerga.
     * Variação e unidade excluídas (SoftDeletes) ficam de fora, como no relacionamento; o produto não tem
     * o trait, então segue como o relacionamento o traria.
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     * @return array{produtos: array<int, object>, variacoes: array<int, object>}
     */
    private static function cadastroDasLinhas(int $businessId, Collection $linhas): array
    {
        $produtos = DB::table('products as p')
            ->leftJoin('units as u', fn ($j) => $j->on('u.id', '=', 'p.unit_id')->whereNull('u.deleted_at'))
            ->where('p.business_id', $businessId)
            ->whereIn('p.id', $linhas->pluck('product_id')->map(fn ($v) => (int) $v)->unique()->values()->all())
            ->get(['p.id', 'p.name', 'p.type', 'p.enable_stock', 'u.short_name as unidade'])
            ->keyBy(fn (object $p) => (int) $p->id)->all();
        $variacoes = DB::table('variations as v')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $businessId)
            ->whereNull('v.deleted_at')
            ->whereIn('v.id', $linhas->pluck('variation_id')->map(fn ($v) => (int) $v)->unique()->values()->all())
            ->get(['v.id', 'v.name', 'v.sub_sku', 'v.default_sell_price'])
            ->keyBy(fn (object $v) => (int) $v->id)->all();

        return ['produtos' => $produtos, 'variacoes' => $variacoes];
    }

    /**
     * Linha que a V3 sabe editar: produto simples ou variável, sem subunidade, desconto em % ou em
     * R$ por unidade (UC-V441). Desconto sem tipo gravado é ambíguo e segue para o editor atual.
     */
    private static function linhaSimples(TransactionSellLine $l, ?object $produto, ?object $variacao): bool
    {
        return $produto !== null && $variacao !== null
            && in_array($produto->type, ['single', 'variable'], true)
            && empty($l->sub_unit_id) && self::tipoDoDescontoDaLinha($l) !== null;
    }

    /**
     * Tipo do desconto da linha na tela: 'percentual', 'fixo' (R$ por unidade, como o
     * TransactionUtil grava: unit_price = antes − desconto) ou null quando o tipo não está gravado
     * e há desconto — aí não dá para saber o que o número quer dizer.
     */
    private static function tipoDoDescontoDaLinha(TransactionSellLine $l): ?string
    {
        if ($l->line_discount_type === 'fixed') {
            return 'fixo';
        }
        if ($l->line_discount_type === 'percentage' || (float) $l->line_discount_amount == 0.0) {
            return 'percentual';
        }

        return null;
    }

    /** "3 peças de 0,73 × 2,37 m", como a tela escreve ao lançar (`calculo-item.ts`). A terceira casa aparece quando não é zero. */
    private static function medidaPorExtenso(int $pecas, ?float $altura, float $largura): string
    {
        $m = fn (float $v): string => number_format($v, (int) round($v * 1000) % 10 === 0 ? 2 : 3, ',', '.');

        return $pecas.($pecas === 1 ? ' peça' : ' peças').' de '.($altura !== null ? $m($altura).' × ' : '').$m($largura).' m';
    }

    /**
     * Linha gravada → linha da tela, no formato do lançamento: textos pt-BR sem passar por float
     * (o DECIMAL cru vira vírgula, como no BaseEdicaoVendaV3), ids do cadastro para regravar e as
     * medidas de `sell_line_producao`.
     *
     * @param  array{transaction_sell_line_id:int, pecas:int, altura:float|null, largura:float|null, area:float|null, tipo_impressao:string|null, local_aplicacao:string|null, funcionario_id:int|null, composicao:array<string, mixed>|null}|null  $medida
     * @param  array<string, string>  $nomes  funcionário (id em texto) → nome
     * @return array<string, mixed>
     */
    private static function itemDaLinha(TransactionSellLine $l, object $produto, object $variacao, ?array $medida, array $nomes): array
    {
        $nomeVariacao = trim((string) ($variacao->name ?? ''));
        $nome = (string) $produto->name.($nomeVariacao !== '' && $nomeVariacao !== 'DUMMY' ? ' — '.$nomeVariacao : '');
        $sku = (string) ($variacao->sub_sku ?? '');
        $dimensoes = null;
        $resumo = null;
        if ($medida !== null && ($medida['largura'] !== null || $medida['altura'] !== null || $medida['area'] !== null)) {
            $dimensoes = ['pecas' => $medida['pecas'], 'altura' => $medida['altura'], 'largura' => $medida['largura'], 'area' => $medida['area']];
            if ($medida['largura'] !== null) {
                $resumo = self::medidaPorExtenso((int) $medida['pecas'], $medida['altura'], (float) $medida['largura']);
            }
        }
        $funcionario = $medida['funcionario_id'] ?? null;
        $composicao = $medida['composicao'] ?? null;

        return [
            'k' => (int) $l->id,
            'sku' => $sku,
            'nome' => $nome,
            'un' => (string) ($produto->unidade ?? ''),
            'medidas' => $resumo,
            'qtd' => self::decimalBR($l->getRawOriginal('quantity'), 0),
            'preco' => self::decimalBR($l->getRawOriginal('unit_price_before_discount') ?? $l->getRawOriginal('unit_price'), 2),
            // UC-V441: em R$ o desconto é dinheiro (2 casas, como o preço); em %, como antes.
            'desc' => self::decimalBR($l->getRawOriginal('line_discount_amount'), self::tipoDoDescontoDaLinha($l) === 'fixo' ? 2 : 0),
            'descTipo' => self::tipoDoDescontoDaLinha($l) ?? 'percentual',
            'acr' => '0',
            'estoque' => null,
            'ids' => [
                'productId' => (int) $l->product_id,
                'variationId' => (int) $l->variation_id,
                'enableStock' => (bool) $produto->enable_stock,
                'tipoProduto' => (string) $produto->type,
                // Na linha da gráfica o piso é o preço por m² com que ela foi orçada, não o do produto.
                'precoVenda' => (float) ($composicao['preco_m2'] ?? $variacao->default_sell_price ?? 0),
                'termo' => $sku !== '' ? $sku : (string) $produto->name,
            ],
            'sellLineId' => (int) $l->id,
            'dimensoes' => $dimensoes,
            // UC-V445: o retrato do preço da linha da gráfica; com ele a linha não se edita célula a célula.
            'composicao' => $composicao,
            'executante' => $funcionario !== null ? ($nomes[(string) $funcionario] ?? null) : null,
            'executanteId' => $funcionario !== null ? (string) $funcionario : null,
            'local' => (string) ($medida['local_aplicacao'] ?? ''),
            'impressao' => (string) ($medida['tipo_impressao'] ?? ''),
            // UC-V449/V450: instruções de produção e observação interna, para reabrir e regravar.
            'instrucoes' => self::instrucoesDaLinha($medida),
            // UC-V433: a observação do item que sai no documento do cliente, para reabrir e regravar.
            'nota' => (string) ($l->sell_line_note ?? ''),
        ];
    }

    /**
     * DECIMAL cru do banco ("12.5000") → texto pt-BR ("12,50"), sem float: corta zeros à direita até
     * `$minimo` casas. Sem separador de milhar, que a tela lê sem ambiguidade.
     */
    private static function decimalBR(mixed $cru, int $minimo): string
    {
        $texto = trim((string) ($cru ?? '0'));
        if ($texto === '') {
            $texto = '0';
        }
        [$inteiro, $decimais] = str_contains($texto, '.') ? explode('.', $texto, 2) : [$texto, ''];
        $decimais = str_pad(rtrim($decimais, '0'), $minimo, '0');

        return $decimais === '' ? $inteiro : $inteiro.','.$decimais;
    }

    /**
     * Funcionários do serviço (UC-V417): os usuários desta empresa, sem agentes de comissão. O id vai
     * em texto porque o lançamento usa a forma do executante da cena; grava em `funcionario_id`.
     *
     * @return list<array{id:string, nome:string, papel:string}>
     */
    private static function funcionarios(int $businessId): array
    {
        return collect(User::forDropdown($businessId, false))
            ->map(fn ($nome, $id) => ['id' => (string) $id, 'nome' => trim(preg_replace('/\s+/', ' ', (string) $nome) ?? ''), 'papel' => 'funcionario'])
            ->values()
            ->all();
    }

    /** Desligada por padrão (fora do fallbackDefaults): ligar é decisão [W] no GrowthBook. */
    public const FLAG_GRAVAR = 'useV3SellsGravar';

    /**
     * Local e cliente padrão para gravar, os dois DESTA empresa: o local vem de
     * `forDropdown` (que respeita os locais permitidos ao usuário) e o cliente de
     * `getWalkInCustomer`; ambos filtram por business_id (ADR 0093).
     *
     * As permissões são as da venda direta no Blade (`SellController`, tela de venda):
     * `edit_product_*_from_sale_screen` e o teto `users.max_sales_discount_percent`, o
     * mesmo que o Create.tsx lê. A trava é na tela — o store de /pos não as confere,
     * nem para o Create (medido em 2026-10-30).
     *
     * @return array{locationId:int, contactId:int, clienteNome:string, cliente:array<string, mixed>, permissoes:array{editarPreco:bool, editarDesconto:bool, descontoMaximo:float|null, criarCliente:bool, registrarPagamento:bool}, prazo:array{numero:mixed, tipo:mixed}, config:array<string, mixed>, comissionados:list<array{id:int, nome:string}>, tabelas:list<array{id:int, nome:string}>, tabelaPadraoId:int|null}|null
     */
    /**
     * Etapas do processo em que a venda da V3 entra ao gravar (UC-V414).
     *
     * O processo é o de `IniciarPipelineVendaV3` (`venda_com_producao`), não o modelo de fluxo
     * escolhido em /fluxos: é ali que a venda gravada pela V3 de fato entra. Sem o processo ativo,
     * a lista vem vazia e a tela mantém o texto (a empresa sem o processo ganha o processo ao
     * gravar, e quem o desativou grava sem pipeline).
     *
     * "Em espera" (`on_hold`) é desvio da produção e "Cancelada" (`cancelled`) é saída de qualquer
     * etapa: o protótipo (`CAMINHO` em venda-v3.jsx) não as mostra como passos do caminho.
     *
     * Tier 0: o escopo é declarado na query (`business_id`), porque o global scope do modelo lê a
     * sessão; o mesmo padrão do `IniciarPipelineVendaV3::processo`.
     *
     * @return list<array{key: string, label: string}>
     */
    private static function etapasDaVenda(int $businessId): array
    {
        $processo = SaleProcess::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('key', app(IniciarPipelineVendaV3::class)->chaveDoProcesso($businessId))
            ->where('active', true)
            ->first();
        if (! $processo) {
            return [];
        }

        // `toBase()`: só duas colunas, sem hidratar o modelo. A relação já filtra pelo processo,
        // que acima foi achado com o business_id desta empresa.
        return $processo->stages()->toBase()
            ->whereNotIn('key', ['on_hold', 'cancelled'])
            ->orderBy('sort_order')
            ->get(['key', 'name'])
            ->map(fn (object $e) => ['key' => (string) $e->key, 'label' => (string) $e->name])
            ->values()
            ->all();
    }

    /**
     * As formas que quitam na hora, com o código que o store grava (UC-V460). Boleto e crediário ficam de fora: são a prazo,
     * e aqui marcariam a venda como paga; entram por "Parcelar". Cheque e "outro" pedem dados que esta tela não tem.
     *
     * @return list<array{codigo: string, nome: string}>
     */
    private static function formasDePagamento(int $businessId): array
    {
        $formas = app(\App\Services\Sells\FormaDePagamento::class);
        $nomeadas = array_filter($formas->nomesDaEmpresa($businessId), fn (string $nome): bool => trim($nome) !== '');
        $lista = [];
        foreach ($formas->nomesParaEscolher(app(\App\Utils\Util::class)->payment_types(null, false, $businessId), $businessId) as $codigo => $nome) {
            $livre = str_starts_with((string) $codigo, 'custom_pay_') && (isset($nomeadas[$codigo]) || $nome === 'PIX');
            if (($codigo === 'bank_transfer' || $livre) && ! preg_match('/boleto|credi[áa]rio/iu', (string) $nome)) {
                $lista[] = ['codigo' => (string) $codigo, 'nome' => $codigo === 'bank_transfer' ? 'Transferência' : (string) $nome];
            }
        }

        return $lista;
    }

    private function dadosDeGravacao(int $businessId, ?int $loja = null): ?array
    {
        $user = auth()->user();
        $locais = collect(BusinessLocation::forDropdown($businessId));
        // US-ESTOQUE-020: abre num local que vende; sem nenhum, a tela abre como antes e o servidor recusa ao salvar.
        $queVendem = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->soOsQueVendem($businessId, $locais);
        $locationId = $loja !== null && $queVendem->has($loja) ? $loja : ($queVendem->keys()->first() ?? $locais->keys()->first());
        $cliente = app(ContactUtil::class)->getWalkInCustomer($businessId);
        if (empty($locationId) || empty($cliente['id'])) {
            return null;
        }

        return [
            'locationId' => (int) $locationId,
            // UC-V470: as lojas em que a pessoa vende; com uma só, a tela não pergunta.
            'lojas' => $queVendem->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()->all(),
            'contactId' => (int) $cliente['id'],
            'clienteNome' => (string) ($cliente['name'] ?? 'Consumidor final'),
            'cliente' => self::clientePadrao($cliente),
            'permissoes' => [
                'editarPreco' => (bool) $user->can('edit_product_price_from_sale_screen'),
                'editarDesconto' => (bool) $user->can('edit_product_discount_from_sale_screen'),
                'descontoMaximo' => $user->max_sales_discount_percent !== null ? (float) $user->max_sales_discount_percent : null,
                // "Novo cliente" na consulta: o Blade mostra o + só com customer.create (SellPosController:1358).
                'criarCliente' => (bool) $user->can('customer.create'),
                // Seção de pagamento: o Blade só a mostra com sell.payments (sell/create.blade.php:775).
                'registrarPagamento' => (bool) $user->can('sell.payments'),
                // UC-V471: sem ela o campo do número não aparece e o servidor recusa.
                'numeroDaVenda' => (bool) $user->can(\App\Services\Sells\NumeroDaVendaV3::PERMISSAO),
            ],
            // Material da gráfica ligado ao produto (US-SELL-087); null = a linha de m² segue como era.
            'porMedida' => app(\App\Contracts\Grafica\PrecoPorMedida::class)->catalogo($businessId),
            // Prazo do cliente padrão: o Blade preenche pay_term com o do cliente (sell/create.blade.php:181).
            'prazo' => [
                'numero' => $cliente['pay_term_number'] ?? null,
                'tipo' => $cliente['pay_term_type'] ?? null,
            ],
            'config' => self::configDaVenda($business = Business::findOrFail($businessId)),
            'comissionados' => self::comissionados($businessId, $business->sales_cmsn_agnt),
            ...self::tabelasDePreco($businessId, (int) $locationId),
            // Situação (UC-V414): as etapas do processo em que a venda vai entrar ao gravar.
            'etapas' => self::etapasDaVenda($businessId),
            // Funcionário do serviço (UC-V417): grava na linha, em sell_line_producao.
            'funcionarios' => self::funcionarios($businessId),
            // Aba Produção do item (UC-V449): equipamento = posto da Produção; estoque = local da empresa.
            'postos' => self::postosDaProducao($businessId),
            'locaisEstoque' => collect(BusinessLocation::forDropdown($businessId))
                ->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()->all(),
            // Conta de destino das parcelas (UC-V436): as contas do Financeiro desta empresa.
            'contas' => self::contasDoFinanceiro($businessId),
            // Formas de receber na hora além de dinheiro e cartão (UC-V460): Pix, transferência e as que a empresa nomeou.
            'formasDePagamento' => self::formasDePagamento($businessId),
            // Filtro por categoria do "Consultar produto… F3" (UC-V455): as principais, como na coluna.
            'categorias' => Category::where('business_id', $businessId)->where('category_type', 'product')->onlyParent()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Category $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values()->all(),
            'icmsStNaVenda' => \App\Services\Sells\IcmsStDaVenda::podeTer($businessId),
            // UC-V459: a busca mostra o nome que a empresa deu ao campo personalizado.
            'nomesDosCampos' => \App\Domain\Produto\NomesDosCampos::daBusca(),
        ];
    }

    /**
     * Instruções de produção e observação interna gravadas na linha (UC-V449/V450), no formato da
     * tela; null quando a linha não tem nenhuma.
     *
     * @return array<string, int|string|null>|null
     */
    private static function instrucoesDaLinha(?array $medida): ?array
    {
        if ($medida === null) {
            return null;
        }
        $i = [
            'acabamento' => $medida['acabamento'] ?? null,
            'postoId' => $medida['posto_id'] ?? null,
            'prioridade' => $medida['prioridade'] ?? null,
            'localEstoqueId' => $medida['local_estoque_id'] ?? null,
            // A tela mostra dd/mm/aaaa (gravacao-dominio.ts converte de volta ao gravar).
            'prazoEquipe' => self::dataDaTela($medida['prazo_equipe'] ?? null),
            'prazoEtapa' => self::dataDaTela($medida['prazo_etapa'] ?? null),
            'obsProducao' => $medida['obs_producao'] ?? null,
            'arquivoArte' => $medida['arquivo_arte'] ?? null,
            'obsInterna' => $medida['obs_interna'] ?? null,
        ];

        return array_filter($i, fn ($v) => $v !== null) === [] ? null : $i;
    }

    /** `aaaa-mm-dd` → `dd/mm/aaaa`; o resto, null. */
    private static function dataDaTela(?string $iso): ?string
    {
        return $iso !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : null;
    }

    /**
     * Postos da Produção (`pcp_postos`) ativos desta empresa, para o "Equipamento / setor" do item
     * (UC-V449). Sem o módulo instalado, lista vazia e o campo não aparece. Tier 0: só desta empresa.
     *
     * @return list<array{id: int, nome: string}>
     */
    public static function postosDaProducao(int $businessId): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('pcp_postos')) {
            return [];
        }

        return DB::table('pcp_postos')->where('business_id', $businessId)->where('ativo', true)
            ->orderBy('nome')->get(['id', 'nome', 'setor'])
            ->map(fn (object $p) => ['id' => (int) $p->id, 'nome' => trim((string) $p->nome.($p->setor ? ' · '.$p->setor : ''))])
            ->values()->all();
    }

    /**
     * Contas bancárias do Financeiro (`fin_contas_bancarias`) com o nome do cadastro de contas do
     * núcleo. `id` é o que a parcela grava; `accountId` é o `accounts.id`, que vai no pagamento da
     * parcela já recebida. Sem o módulo instalado, lista vazia. Tier 0: só desta empresa.
     *
     * @return list<array{id: int, accountId: int|null, nome: string}>
     */
    public static function contasDoFinanceiro(int $businessId): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('fin_contas_bancarias')) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('fin_contas_bancarias as f')
            ->leftJoin('accounts as a', function ($j) use ($businessId) {
                $j->on('a.id', '=', 'f.account_id')->where('a.business_id', '=', $businessId);
            })
            ->where('f.business_id', $businessId)
            ->whereNull('f.deleted_at')
            ->orderBy('f.id')
            ->get(['f.id', 'f.account_id', 'a.id as conta_nucleo', 'a.name'])
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'accountId' => $c->conta_nucleo === null ? null : (int) $c->conta_nucleo,
                'nome' => (string) ($c->name ?? 'Conta ' . $c->id),
            ])->values()->all();
    }

    /**
     * O cliente padrão no cartão do cliente (UC-V404), com a MESMA regra de `clienteDaBusca`
     * (`_components/v3/cliente-gravacao-dominio.ts`), que traduz qualquer outro cliente da busca:
     * o que o cadastro tem vai como está, o que a tela não lê dele vai como `—`, nunca inventado.
     * Até 2026-11-23 só o nome vinha do cadastro e o resto era da cena: o endereço e a cidade de
     * demonstração (Termas do Gravatal/SC) apareciam para o consumidor final de qualquer empresa.
     *
     * @param  array<string, mixed>  $contato  a linha de `ContactUtil::getWalkInCustomer`, já desta empresa
     * @return array<string, mixed>
     */
    public static function clientePadrao(array $contato): array
    {
        $texto = fn ($v): ?string => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        // O cadastro padrão nasce em inglês ("Walk-In Customer"); quem não o renomeou lê em português.
        $nome = $texto($contato['name'] ?? null) ?? 'Consumidor final';
        $nome = strcasecmp($nome, 'Walk-In Customer') === 0 ? 'Consumidor final' : $nome;
        $tipo = in_array($contato['pay_term_type'] ?? null, ['days', 'months'], true) ? $contato['pay_term_type'] : null;
        $prazo = $texto($contato['pay_term_number'] ?? null);
        $endereco = implode(' · ', array_filter([$texto($contato['address_line_1'] ?? null), $texto($contato['zip_code'] ?? null)]));

        return [
            'cod' => $texto($contato['contact_id'] ?? null) ?? (string) ($contato['id'] ?? ''),
            'nome' => $nome,
            'padrao' => true,
            'doc' => '—',
            'ie' => '—',
            'contrib' => 'nao',
            'regime' => '—',
            'fone' => $texto($contato['mobile'] ?? null) ?? '—',
            'email' => '—',
            'emailNfe' => '—',
            'contato' => $texto($contato['supplier_business_name'] ?? null) ?? $nome,
            'endereco' => $endereco !== '' ? $endereco : '—',
            'cidade' => $texto($contato['city'] ?? null) ?? '—',
            'uf' => $texto($contato['state'] ?? null) ?? '—',
            'grupo' => '—',
            'prazo' => $prazo === null || $tipo === null ? 'À vista' : $prazo.' '.($tipo === 'days' ? 'dias' : 'meses'),
            'tabela' => null,
        ];
    }

    /**
     * Tabelas de preço da venda (UC-V397), como o `SellPosController@create`: a lista é
     * `SellingPriceGroup::forDropdown`, que só traz as permitidas (`selling_price_group.{id}`) e o
     * preço padrão (id 0) só com `access_default_selling_price`; a tabela inicial é a do local, se
     * estiver na lista. As duas consultas filtram por business_id (ADR 0093).
     *
     * @return array{tabelas:list<array{id:int, nome:string}>, tabelaPadraoId:int|null}
     */
    public static function tabelasDePreco(int $businessId, int $locationId): array
    {
        $lista = SellingPriceGroup::forDropdown($businessId);
        $doLocal = BusinessLocation::where('business_id', $businessId)->where('id', $locationId)->value('selling_price_group_id');

        return [
            'tabelas' => collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()->all(),
            'tabelaPadraoId' => ! empty($doLocal) && array_key_exists($doLocal, $lista) ? (int) $doLocal : null,
        ];
    }

    /**
     * Quem pode ser o comissionado da venda (UC-V395), a mesma lista do `SellPosController@create`:
     * usuários com `sales_cmsn_agnt` = user, agentes com `cmsn_agnt`; nos demais não há select.
     * As duas consultas filtram por business_id (ADR 0093).
     *
     * @return list<array{id:int, nome:string}>
     */
    public static function comissionados(int $businessId, ?string $tipo): array
    {
        $lista = match ($tipo) {
            'user' => User::forDropdown($businessId, false),
            'cmsn_agnt' => User::saleCommissionAgentsDropdown($businessId, false),
            default => [],
        };

        return collect($lista)->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values()->all();
    }

    /**
     * Configurações do business que a tela de venda obedece (UC-V386), lidas como o
     * `SellPosController@create` e o Blade leem: `pos_settings` (JSON, com o default de
     * `BusinessUtil::defaultPosSettings`) e colunas de `business`. Só dados, nenhuma regra:
     * a regra mora em `config-business-dominio.ts`.
     *
     * @return array<string, mixed>
     */
    public static function configDaVenda(Business $business): array
    {
        $pos = empty($business->pos_settings)
            ? app(BusinessUtil::class)->defaultPosSettings()
            : (json_decode((string) $business->pos_settings, true) ?: []);
        $liga = fn (string $k): bool => ! empty($pos[$k]);

        return [
            'dataEditavel' => $liga('enable_transaction_date'),
            'descontoDaVenda' => ! $liga('disable_discount'),
            'descontoPadrao' => (float) ($business->default_sales_discount ?? 0),
            'impostoDoPedido' => ! $liga('disable_order_tax'),
            'precoMinimo' => $liga('enable_msp'),
            'venderSemEstoque' => $liga('allow_overselling'),
            'comissionado' => [
                'tipo' => $business->sales_cmsn_agnt ?: null,
                'obrigatorio' => $liga('is_commission_agent_required'),
            ],
            'prazoObrigatorio' => $liga('is_pay_term_required'),
            'rascunho' => ! $liga('disable_draft'),
            'aPrazo' => ! $liga('disable_credit_sale_button'),
            'recorrente' => ! $liga('disable_recurring_invoice'),
            'arredondamento' => (float) ($pos['amount_rounding_method'] ?? 0),
            // 1 = lançar o mesmo produto soma na linha; 0 = linha nova (pos.js, pos_product_row).
            'somaNaLinha' => (int) $business->item_addition_method === 1,
            // UC-V425: casas da quantidade (0 a 4) e do unitário (2 a 10) da empresa. Unitário sem
            // ajuste = 2, como a V3 sempre mostrou. Os totais seguem com 2 casas.
            'casas' => [
                'quantidade' => max(0, min(CasasDecimais::QUANTIDADE_MAX, (int) ($business->quantity_precision ?? 2))),
                'unitario' => CasasDecimais::ajusteDoUnitario($business->unit_price_precision ?? null) ?? CasasDecimais::UNITARIO_MIN,
            ],
        ];
    }

    /**
     * Transportadoras do cadastro (`/transportadoras`) desta empresa, no formato da consulta da
     * tela. O código é o id, que vai em `transportadora_id` ao gravar. O cadastro não tem placa,
     * ANTT nem modalidade: a placa se digita na venda e grava em `transactions.placa`.
     *
     * @return list<array{cod:string, nome:string, doc:string, uf:string, cidade:string, placa:string, antt:string, modal:string}>
     */
    private function transportadorasDaEmpresa(int $businessId): array
    {
        return Transportadora::with('cidade:id,nome,uf')
            ->where('business_id', $businessId)
            ->orderBy('razao_social')
            ->get(['id', 'razao_social', 'cnpj_cpf', 'cidade_id'])
            ->map(fn (Transportadora $t) => [
                'cod' => (string) $t->id,
                'nome' => (string) $t->razao_social,
                'doc' => (string) $t->cnpj_cpf,
                'uf' => (string) ($t->cidade->uf ?? ''),
                'cidade' => (string) ($t->cidade->nome ?? ''),
                'placa' => '',
                'antt' => '',
                'modal' => 'Rodoviário',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDeCena(): array
    {
        return [
            'cliente' => [
                'cod' => '0001',
                'nome' => 'Consumidor final',
                'padrao' => true,
                'doc' => '—',
                'ie' => 'ISENTO',
                'contrib' => 'nao',
                'regime' => 'Simples Nacional',
                'fone' => '—',
                'email' => '—',
                'emailNfe' => '—',
                'contato' => '—',
                'endereco' => 'Venda no balcão — sem endereço de entrega',
                'cidade' => 'Termas do Gravatal',
                'uf' => 'SC',
                'grupo' => 'Varejo',
                'prazo' => 'À vista',
                'tabela' => null, // sem tabela no cadastro → vale o padrão do balcão
            ],

            /*
             * Clientes da CENA — a consulta de clientes (modal 880px do handoff).
             *
             * Mora aqui, e não no .tsx, pela mesma regra das transportadoras: "nenhuma
             * lista de domínio nasce em arquivo de UI" (README do bundle `venda-v3`).
             * A primeira linha é o MESMO cadastro de `cliente` acima — é o padrão do
             * balcão, e a consulta precisa poder voltar pra ele depois de trocar.
             *
             * ⚠️ NÃO é consulta ao banco: o preview não lê `contacts`. Por isso não há
             * query a escopar por `business_id` (ADR 0093 satisfeito por ausência).
             * A copy do rodapé diz "cadastros ativos no business atual" porque é o que
             * a tela real fará — aqui a lista é fixa.
             *
             * ⚠️ DOCUMENTOS: todos SINTÉTICOS, com dígito verificador **medido inválido**
             * (validador com controle positivo e negativo, 2026-08-11). O CNPJ que o
             * protótipo usa no cliente Governo foi MEDIDO VÁLIDO — isto é, é documento
             * real — e por isso NÃO entrou aqui, nem em comentário: a allowlist do
             * `pii-scan` é explícita que "CPF/CNPJ real JAMAIS entra". Pelo mesmo motivo
             * o nome do órgão não é o de uma prefeitura existente, e "Rota Livre" do
             * protótipo saiu daqui — é o cliente-piloto de verdade (biz=4), não
             * personagem de cena.
             */
            'clientes' => [
                [
                    'cod' => '0001', 'nome' => 'Consumidor final', 'padrao' => true,
                    'doc' => '—', 'ie' => 'ISENTO', 'contrib' => 'nao', 'regime' => 'Simples Nacional',
                    'fone' => '—', 'email' => '—', 'emailNfe' => '—', 'contato' => '—',
                    'endereco' => 'Venda no balcão — sem endereço de entrega',
                    'cidade' => 'Termas do Gravatal', 'uf' => 'SC',
                    'grupo' => 'Varejo', 'prazo' => 'À vista', 'tabela' => null,
                ],
                [
                    'cod' => '0142', 'nome' => 'Autarquia de Saneamento Serra Verde', 'padrao' => false,
                    'doc' => '29.417.508/0001-62', // pii-allowlist — CNPJ de CENA, DV inválido (medido 2026-08-11)
                    'ie' => '255.618.240', 'contrib' => 'isento', 'regime' => 'Órgão público',
                    'fone' => '(47) 3431-3200', 'email' => 'compras@serraverde.exemplo.br',
                    'emailNfe' => 'nfe@serraverde.exemplo.br', 'contato' => 'Sandra Küster · compras',
                    'endereco' => 'Rua XV de Novembro, 1400 — Centro · 89201-601',
                    'cidade' => 'Joinville', 'uf' => 'SC',
                    'grupo' => 'Governo', 'prazo' => '30 dias', 'tabela' => 'Governo 2026 — pregão 041/2026',
                ],
                [
                    'cod' => '0288', 'nome' => 'Atacado Vale do Itajaí Ltda', 'padrao' => false,
                    'doc' => '41.882.507/0001-44', // pii-allowlist — CNPJ de CENA, DV inválido (medido 2026-08-11)
                    'ie' => '254.099.771', 'contrib' => 'sim', 'regime' => 'Simples Nacional',
                    'fone' => '(47) 99812-4470', 'email' => 'financeiro@valedoitajai.exemplo.br',
                    'emailNfe' => 'fiscal@valedoitajai.exemplo.br', 'contato' => 'Rodrigo Bastos · sócio',
                    'endereco' => 'Rod. BR-470, km 62 — Itoupava · 89066-000',
                    'cidade' => 'Blumenau', 'uf' => 'SC',
                    'grupo' => 'Atacado', 'prazo' => '28 dias', 'tabela' => 'Atacado — a partir de 50m²',
                ],
                [
                    'cod' => '0391', 'nome' => 'Marina Bordignon', 'padrao' => false,
                    'doc' => '045.882.119-30', // pii-allowlist — CPF de CENA, DV inválido (medido 2026-08-11)
                    'ie' => '—', 'contrib' => 'nao', 'regime' => 'Pessoa física',
                    'fone' => '(47) 98844-1207', 'email' => 'marina.bordignon@exemplo.br',
                    'emailNfe' => 'marina.bordignon@exemplo.br', 'contato' => 'Marina Bordignon',
                    'endereco' => 'Rua Blumenau, 890 — América · 89204-250',
                    'cidade' => 'Joinville', 'uf' => 'SC',
                    'grupo' => 'Varejo', 'prazo' => 'À vista', 'tabela' => null,
                ],
            ],

            'itens' => [
                [
                    'k' => 1,
                    'sku' => 'LON-440-BR',
                    'nome' => 'Lona 440g branca fosca',
                    'un' => 'm²',
                    'medidas' => '5 peças de 0,50 × 5,00 m',
                    'qtd' => '12,50',
                    'preco' => '68,90',
                    'desc' => '0',
                    'acr' => '0',
                    'estoque' => 320.0,
                ],
                [
                    'k' => 2,
                    'sku' => 'BAN-ACAB-IL',
                    'nome' => 'Acabamento com ilhós',
                    'un' => 'un',
                    'medidas' => null,
                    'qtd' => '24',
                    'preco' => '3,50',
                    'desc' => '0',
                    'acr' => '0',
                    'estoque' => 1500.0,
                ],
            ],

            /*
             * Catálogo do Passo 2. `tipo` é EXPLÍCITO e não inferido de
             * `estoque: null` — serviço é uma característica do cadastro, e o
             * handoff usa `tipo === 'servico'` pra decidir o que a tela mostra
             * (funcionário vinculado) e o que ela NÃO diz (movimento de estoque).
             * Deixar isso implícito num null faria a UI mentir no dia em que
             * existir produto sem controle de estoque.
             */
            'catalogo' => [
                ['sku' => 'LON-440-BR', 'nome' => 'Lona 440g branca fosca', 'un' => 'm²', 'preco' => 68.90, 'estoque' => 320.0, 'tipo' => 'produto', 'ean' => '7891234000017', 'fabrica' => 'LN440BR', 'categoria' => 'Impressão digital'],
                ['sku' => 'ADE-VIN-BR', 'nome' => 'Adesivo vinílico branco brilho', 'un' => 'm²', 'preco' => 82.00, 'estoque' => 46.5, 'tipo' => 'produto', 'ean' => '7891234000024', 'fabrica' => 'AD-VNL-BB', 'categoria' => 'Impressão digital'],
                ['sku' => 'BAN-ACAB-IL', 'nome' => 'Acabamento com ilhós', 'un' => 'un', 'preco' => 3.50, 'estoque' => 1500.0, 'tipo' => 'produto', 'ean' => null, 'fabrica' => 'ILH-10', 'categoria' => 'Acabamento'],
                ['sku' => 'PLA-PS-2MM', 'nome' => 'Placa PS 2mm branca', 'un' => 'm²', 'preco' => 119.00, 'estoque' => 88.0, 'tipo' => 'produto', 'ean' => '7891234000048', 'fabrica' => 'PS2-BR', 'categoria' => 'Rígidos'],
                ['sku' => 'SRV-INST', 'nome' => 'Instalação em fachada', 'un' => 'h', 'preco' => 145.00, 'estoque' => null, 'tipo' => 'servico', 'ean' => null, 'fabrica' => null, 'categoria' => 'Serviço'],
                ['sku' => 'SRV-PROJ', 'nome' => 'Projeto e arte-final', 'un' => 'h', 'preco' => 180.00, 'estoque' => null, 'tipo' => 'servico', 'ean' => null, 'fabrica' => null, 'categoria' => 'Serviço'],
            ],

            /*
             * Quem pode EXECUTAR o serviço — funcionário ou técnico do cadastro
             * único. O campo só aparece quando `tipo === 'servico'`, porque é
             * ele que entra na apuração de comissão e na ordem de produção.
             */
            'executantes' => [
                ['id' => 'fun-01', 'nome' => 'Marcos Vinícius', 'papel' => 'funcionario'],
                ['id' => 'fun-02', 'nome' => 'Patrícia Lemos', 'papel' => 'funcionario'],
                ['id' => 'tec-01', 'nome' => 'Rogério Alves', 'papel' => 'tecnico'],
            ],

            /*
             * Alçada de PREÇO por perfil. Vem do servidor de propósito: quem
             * decide se este usuário altera valor é o backend, não o front —
             * `readOnly` no input é conforto de UI, nunca a trava.
             */
            'permissoes' => [
                'editarPrecoItem' => true,
            ],

            'tabelas' => [
                'Balcão — preço padrão',
                'Atacado — a partir de 50m²',
                'Governo 2026 — pregão 041/2026',
                'Parceiro / agência — 15% off',
            ],

            /*
             * Pipeline do handoff §6 — Rascunho → Orçamento → Aprovada →
             * Em produção → Faturada → Entregue, com Cancelada terminal.
             *
             * `acao` é o TEXTO DO BOTÃO do finalizador: não existe select de
             * estágio, o estágio só muda por ação nomeada. `efeitos` é o que a
             * transição dispararia — declarado ANTES, nunca depois.
             * `role` é o papel exigido: faltando, a tela NEGA e diz qual é
             * (fail-secure, handoff §6 regra 2).
             */
            'fsm' => [
                ['key' => 'rascunho', 'label' => 'Rascunho', 'acao' => 'Salvar como orçamento', 'role' => 'sell.create', 'efeitos' => []],
                ['key' => 'orcamento', 'label' => 'Orçamento', 'acao' => 'Aprovar orçamento', 'role' => 'sell.approve', 'efeitos' => []],
                ['key' => 'aprovada', 'label' => 'Aprovada', 'acao' => 'Iniciar produção', 'role' => 'sell.produce', 'efeitos' => ['ReservarEstoque']],
                ['key' => 'producao', 'label' => 'Em produção', 'acao' => 'Faturar venda', 'role' => 'sell.invoice', 'efeitos' => ['ConsumirEstoque', 'BaixarFinanceiro']],
                ['key' => 'faturada', 'label' => 'Faturada', 'acao' => 'Registrar entrega', 'role' => 'sell.deliver', 'efeitos' => []],
                ['key' => 'entregue', 'label' => 'Entregue', 'acao' => null, 'role' => null, 'efeitos' => []],
                ['key' => 'cancelada', 'label' => 'Cancelada', 'acao' => null, 'role' => null, 'efeitos' => ['CancelarVendaCascade', 'LiberarReserva']],
            ],

            /*
             * Papéis do usuário na CENA. Vem propositalmente incompleto: sem
             * `sell.approve`, a tela exercita o caminho fail-secure (botão
             * negado + papel faltante dito na tela) já no 2º estágio. Preview
             * que só mostra o caminho feliz esconde metade do desenho.
             */
            'papeisDoUsuario' => ['sell.create', 'sell.produce', 'sell.invoice', 'sell.deliver'],

            /*
             * Transportadoras da CENA (onda 2 · CU-SELL-11).
             *
             * Mora aqui, e não no .tsx, porque a fonte de design é explícita: "nenhuma
             * lista de domínio nasce em arquivo de UI" (README do bundle `venda-v3`).
             * O protótipo contradiz a própria regra e declara a lista dentro do
             * `sells-entrega.jsx` — aqui ela volta pro lugar certo.
             *
             * São dados de cena, NÃO consulta ao banco: o preview não lê `contacts`
             * nem `contact_addresses`. Essa distinção é o que separa esta onda do
             * PR #2104, revertido em 2026-06-02 justamente porque passou a fazer
             * `->with(['addresses'])` num endpoint compartilhado com o Blade.
             */
            'transportadoras' => [
                ['cod' => '014', 'nome' => 'Transportadora Sul Ltda', 'doc' => '84.512.330/0001-07', 'uf' => 'SC', 'cidade' => 'Joinville', 'placa' => 'QHA5F21', 'antt' => '58412330', 'modal' => 'Rodoviário'], // pii-allowlist — CNPJ de CENA, DV inválido (medido): não é documento real
                ['cod' => '027', 'nome' => 'Rodoviário Bordignon Transportes ME', 'doc' => '11.204.877/0001-55', 'uf' => 'SC', 'cidade' => 'Blumenau', 'placa' => 'MKL2B88', 'antt' => '41120487', 'modal' => 'Rodoviário'], // pii-allowlist — CNPJ de CENA, DV inválido (medido): não é documento real
                ['cod' => '031', 'nome' => 'Expresso Norte Catarinense S/A', 'doc' => '02.998.140/0001-92', 'uf' => 'PR', 'cidade' => 'Curitiba', 'placa' => 'BEE7J45', 'antt' => '30299814', 'modal' => 'Rodoviário'], // pii-allowlist — CNPJ de CENA, DV inválido (medido): não é documento real
                ['cod' => '045', 'nome' => 'Frota própria — Office Impresso', 'doc' => '—', 'uf' => 'SC', 'cidade' => 'Joinville', 'placa' => 'RJP1A09', 'antt' => '—', 'modal' => 'Frota própria'], // pii-allowlist — CNPJ de CENA, DV inválido (medido): não é documento real
                ['cod' => '052', 'nome' => 'Log Fácil Entregas Rápidas Eireli', 'doc' => '38.771.905/0001-13', 'uf' => 'SC', 'cidade' => 'Joinville', 'placa' => 'SDA9C77', 'antt' => '73877190', 'modal' => 'Motoboy'], // pii-allowlist — CNPJ de CENA, DV inválido (medido): não é documento real
            ],
        ];
    }
}
