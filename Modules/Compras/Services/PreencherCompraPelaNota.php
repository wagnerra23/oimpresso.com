<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Contracts\Compras\CustoDoRecebimento;
use App\Product;
use App\PurchaseLine;
use App\Services\Purchase\PedidosAbertosDoFornecedor;
use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Services\Suprimentos\PapelEmKg;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\Unit;
use App\Utils\ContactUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Modules\NfeBrasil\Models\NfeDfeEvento;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Services\Entrada\LeitorNfeEntrada;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * A nota do fornecedor (XML) preenche a tela Nova compra (US-COM-003, US-COM-012; ADR
 * `proposals/2026-10-06-entrada-xml-compra.md`). Quem grava é o `PurchaseController@store` de sempre: estoque, conta a
 * pagar e custo seguem o caminho único. Aqui só se lê a nota, se liga cada item a um produto e se calcula o custo.
 *
 * Custo do item, com o que a nota cobra dele:
 *   pago        = produtos − desconto + (frete + seguro + outras despesas do item) + (IPI + ICMS retido)
 *   custo unit. = pago ÷ (quantidade da nota × fator de conversão)
 * Bonificação e brinde (CFOP x910 e x911) entram com custo zero e saem do valor a pagar.
 *
 * Item sem ligação nunca vira linha sozinho: o código de barras e o nome só sugerem, a pessoa confirma, e a ligação
 * fica lembrada para a próxima nota do mesmo fornecedor. Tier 0 (ADR 0093): a empresa é sempre explícita.
 */
final class PreencherCompraPelaNota
{
    private const TABELA = 'compras_produto_fornecedor';

    /** 1 ICMS + 2 PIS e Cofins + 4 IPI: o que fica fora do custo nesta empresa. */
    private int $foraDoCusto = 0;

    public function __construct(
        private readonly ProductUtil $productUtil,
        private readonly ContactUtil $contactUtil,
        private readonly PedidosAbertosDoFornecedor $pedidos,
        private readonly TransactionUtil $transactionUtil,
    ) {}

    public function nota(int $businessId, int $notaId): NfeDfeRecebido
    {
        return NfeDfeRecebido::where('business_id', $businessId)->findOrFail($notaId);
    }

    /** A nota deste XML que já foi enviada e ainda não virou compra: quem saiu sem salvar volta de onde parou. */
    public function semCompra(int $businessId, string $xml): ?NfeDfeRecebido
    {
        if (! preg_match('/\bId="NFe(\d{44})"/', $xml, $m)) {
            return null;
        }

        return NfeDfeRecebido::where('business_id', $businessId)->where('chave_44', $m[1])->whereNull('transaction_id')->whereNotNull('xml_path')
            ->whereExists(NfeDfeItem::query()->whereColumn('dfe_recebido_id', 'nfe_dfe_recebidos.id')->where('business_id', $businessId))
            ->first();
    }

    /**
     * Notas que ainda pedem algo, as mais novas primeiro: sem compra, ou com item que ficou sem produto (D-20).
     *
     * @return list<array<string, mixed>>
     */
    public function pendentes(int $businessId): array
    {
        $itens = fn () => NfeDfeItem::query()->whereColumn('dfe_recebido_id', 'nfe_dfe_recebidos.id')->where('business_id', $businessId);

        return NfeDfeRecebido::where('business_id', $businessId)->whereNotNull('xml_path')->whereExists($itens())
            ->where(fn ($q) => $q->whereNull('transaction_id')->orWhere(fn ($w) => $w->whereExists($itens()->whereNull('variation_id'))->whereExists($itens()->whereNotNull('variation_id'))))
            ->whereNotExists(NfeDfeEvento::query()->whereColumn('dfe_recebido_id', 'nfe_dfe_recebidos.id')->where('business_id', $businessId)->where('tipo', NfeDfeEvento::TIPO_CANCELADA_PELO_FORNECEDOR))
            ->orderByDesc('data_emissao')->limit(20)->get()
            ->map(fn (NfeDfeRecebido $n) => [
                'id' => (int) $n->getKey(), 'fornecedor' => (string) $n->getAttribute('nome_emitente'),
                'numero' => ltrim(substr((string) $n->getAttribute('chave_44'), 25, 9), '0'),
                'compra_id' => $n->getAttribute('transaction_id'),
                'data' => substr((string) $n->getAttribute('data_emissao'), 0, 10), 'valor' => (float) $n->getAttribute('valor_total'),
            ])->values()->all();
    }

    /** Tudo o que a tela precisa: fornecedor, itens a ligar e as linhas prontas da compra. @return array<string, mixed> */
    public function preparar(int $businessId, NfeDfeRecebido $nota): array
    {
        $this->lerRegraDeImposto($businessId);
        $lida = $this->ler($nota);
        $cnpj = $this->digitos($lida['cnpj_emitente']);
        $fornecedor = $this->fornecedorDoCnpj($businessId, $cnpj);
        $ligacoes = DB::table(self::TABELA)->where('business_id', $businessId)->where('cnpj_fornecedor', $cnpj)->where('abre_grade', false)->get()->keyBy('codigo_fornecedor');

        $compraId = $nota->getAttribute('transaction_id');
        if ($compraId === null && $nota->canceladaPeloFornecedor()) {
            throw new InvalidArgumentException(NfeDfeRecebido::AVISO_CANCELADA);
        }
        $jaEntrou = $compraId === null ? [] : $this->itensGravados($businessId, $nota)->pluck('variation_id')->all();
        $digitada = $compraId !== null && $this->digitadaAMao($jaEntrou);
        $aLigar = [];
        $linhas = [];
        $bonificado = 0.0;
        $soma = 0.0;
        foreach ($lida['itens'] as $n => $item) {
            $pago = $this->pagoPeloItem($item);
            $brinde = $this->ehBonificacao((string) $item['cfop']);
            if ($brinde) {
                $bonificado += $pago;
            }
            if ($digitada || ($jaEntrou[$n] ?? null) !== null) {
                continue;
            }
            $ligacao = $compraId === null ? ($ligacoes[(string) $item['codigo_fornecedor']] ?? null) : null;
            $produto = $ligacao === null ? null : ($this->produtos($businessId, [(int) $ligacao->variation_id])[0] ?? null);
            if ($produto === null) {
                $aLigar[] = [
                    'item' => $n, 'codigo' => $item['codigo_fornecedor'], 'descricao' => $item['descricao'], 'unidade' => $item['unidade'],
                    'quantidade' => (float) $item['quantidade'], 'valor' => $pago, 'sugestoes' => $this->sugestoes($businessId, $item),
                ];

                continue;
            }
            foreach ($this->linhasDoItem($businessId, $item, $produto, (float) $ligacao->fator, $brinde ? 0.0 : $pago) as $linha) {
                $linhas[] = $linha + ['item_da_nota' => $n];
                $soma += $linha['quantity'] * $linha['purchase_price_inc_tax'];
            }
        }
        $aPagar = round((float) $lida['valor_total'] - $bonificado, 2);
        $linhas = $fornecedor === null ? $linhas : $this->ligarAosPedidos($businessId, (int) $fornecedor['id'], $linhas);

        return [
            'id' => (int) $nota->getKey(), 'numero' => $lida['numero'], 'serie' => $lida['serie'],
            'data' => $lida['data_emissao']?->format('Y-m-d H:i'),
            'fornecedor' => $fornecedor, 'fornecedor_na_nota' => $lida['nome_emitente'],
            'valor_da_nota' => (float) $lida['valor_total'], 'bonificado' => round($bonificado, 2), 'valor_a_pagar' => $aPagar,
            'compra_id' => $compraId,
            // Do valor a pagar, o que não está nas linhas: item ainda sem produto e arredondamento do custo unitário.
            'fora_dos_itens' => round($aPagar - $soma, 4),
            'vencimentos' => $lida['vencimentos'],
            'itens_a_ligar' => $aLigar, 'linhas' => $linhas,
            'pedidos' => array_values(array_unique(array_filter(array_column($linhas, 'purchase_order_id')))),
        ];
    }

    /**
     * Liga o item da nota a uma variação da empresa e lembra a ligação e a conversão. Se a nota já virou compra, o item
     * que ficou para a conferência entra agora nela, com o custo da nota (D-20).
     */
    public function ligar(int $businessId, NfeDfeRecebido $nota, int $item, int $variationId, float $fator, int $userId): void
    {
        DB::transaction(function () use ($businessId, $nota, $item, $variationId, $fator, $userId): void {
            $gravados = $this->itensGravados($businessId, $nota, true);
            if ($nota->getAttribute('transaction_id') !== null) {
                if ($gravados->get($item)?->variation_id !== null) {
                    throw new InvalidArgumentException('Este item já entrou na compra.');
                }
                if ($this->digitadaAMao($gravados->pluck('variation_id')->all())) {
                    throw new InvalidArgumentException('A compra desta nota foi lançada à mão, com os itens dela. Corrija o item na própria compra.');
                }
            }
            $this->lembrar($businessId, $nota, $item, $variationId, $fator, $userId);
            if ($nota->getAttribute('transaction_id') !== null) {
                $this->entrarNaCompra($businessId, $nota, $item, $variationId, $fator);
            }
        });
    }

    private function lembrar(int $businessId, NfeDfeRecebido $nota, int $item, int $variationId, float $fator, int $userId): void
    {
        $lida = $this->ler($nota);
        $codigo = $lida['itens'][$item]['codigo_fornecedor'] ?? null;
        if ($codigo === null) {
            throw new InvalidArgumentException('Item não encontrado nesta nota.');
        }
        if ($fator <= 0 || $fator > 1000000) {
            throw new InvalidArgumentException('Informe quantas unidades do estoque cabem em uma unidade da nota.');
        }
        if ($this->produtos($businessId, [$variationId]) === []) {
            throw new InvalidArgumentException('Produto não encontrado nesta empresa.');
        }
        $chave = ['business_id' => $businessId, 'cnpj_fornecedor' => $this->digitos($lida['cnpj_emitente']), 'codigo_fornecedor' => $codigo];
        $dados = ['variation_id' => $variationId, 'fator' => $fator, 'abre_grade' => false, 'updated_at' => now()];
        DB::table(self::TABELA)->where($chave)->exists()
            ? DB::table(self::TABELA)->where($chave)->update($dados)
            : DB::table(self::TABELA)->insert($chave + $dados + ['created_by' => $userId, 'created_at' => now()]);
    }

    /** Desfaz a ligação lembrada, para o item voltar à lista de itens a ligar. */
    public function desligar(int $businessId, NfeDfeRecebido $nota, int $item): void
    {
        if ($nota->getAttribute('transaction_id') !== null) {
            throw new InvalidArgumentException('Esta nota já deu entrada: corrija o item na própria compra.');
        }
        $lida = $this->ler($nota);
        DB::table(self::TABELA)->where('business_id', $businessId)->where('cnpj_fornecedor', $this->digitos($lida['cnpj_emitente']))
            ->where('codigo_fornecedor', $lida['itens'][$item]['codigo_fornecedor'] ?? '')->delete();
    }

    /** Cadastra o fornecedor com os dados da nota; se o CNPJ já existe na empresa, devolve o cadastro existente. */
    public function cadastrarFornecedor(int $businessId, NfeDfeRecebido $nota, int $userId): int
    {
        $lida = $this->ler($nota);
        $cnpj = $this->digitos($lida['cnpj_emitente']);
        $existente = $this->fornecedorDoCnpj($businessId, $cnpj);
        if ($existente !== null) {
            return (int) $existente['id'];
        }
        $e = $lida['emitente'];
        $criado = $this->contactUtil->createNewContact([
            'business_id' => $businessId, 'type' => 'supplier', 'created_by' => $userId, 'contact_status' => 'active',
            'name' => $e['fantasia'] !== '' ? $e['fantasia'] : $lida['nome_emitente'], 'supplier_business_name' => $lida['nome_emitente'],
            'tax_number' => $cnpj, 'mobile' => $e['telefone'], 'address_line_1' => trim($e['rua'].' '.$e['numero']), 'neighborhood' => mb_substr($e['bairro'], 0, 120),
            'city' => $e['cidade'], 'state' => $e['uf'], 'zip_code' => $e['cep'],
        ]);

        return (int) $criado['data']->id;
    }

    /** Cadastra o produto simples com o que a nota traz, já ligado ao item. O preço de venda fica igual ao custo, para revisar. */
    public function cadastrarProduto(int $businessId, NfeDfeRecebido $nota, int $item, int $userId): int
    {
        $dados = $this->ler($nota)['itens'][$item] ?? throw new InvalidArgumentException('Item não encontrado nesta nota.');
        $unidade = Unit::where('business_id', $businessId)->whereRaw('LOWER(short_name) = ?', [mb_strtolower((string) $dados['unidade'])])->value('id')
            ?? Unit::where('business_id', $businessId)->whereNull('base_unit_id')->orderBy('id')->value('id')
            ?? throw new InvalidArgumentException('Cadastre uma unidade de medida antes de criar o produto.');
        $qtd = (float) $dados['quantidade'];
        $custo = $qtd > 0 ? round($this->pagoPeloItem($dados) / $qtd, 4) : 0.0;

        return DB::transaction(function () use ($businessId, $nota, $item, $userId, $dados, $unidade, $custo): int {
            $produto = Product::create([
                'business_id' => $businessId, 'name' => mb_substr((string) $dados['descricao'], 0, 191), 'type' => 'single', 'unit_id' => $unidade,
                'sku' => ' ', 'enable_stock' => 1, 'barcode_type' => 'C128', 'tax_type' => 'exclusive', 'ncm' => $dados['ncm'], 'created_by' => $userId,
            ]);
            $ean = (string) ($dados['ean'] ?? '');
            $livre = $ean !== '' && ! Variation::whereIn('product_id', Product::where('business_id', $businessId)->select('id'))->where(fn ($q) => $q->where('sub_sku', $ean)->orWhere('ean', $ean))->exists();
            $produto->sku = $livre ? $ean : $this->productUtil->generateProductSku((string) $produto->id);
            $produto->save();
            $this->productUtil->createSingleProductVariation($produto->id, $produto->sku, $this->texto($custo), $this->texto($custo), '0', $this->texto($custo), $this->texto($custo), [], $livre ? $ean : null);
            $variacao = (int) Variation::where('product_id', $produto->id)->value('id');
            $this->ligar($businessId, $nota, $item, $variacao, 1.0, $userId);

            return $variacao;
        });
    }

    /**
     * Prende a nota à compra gravada, dentro da transação de banco da compra. A linha da nota fica travada: duas
     * pessoas dando entrada na mesma nota, só a primeira consegue.
     */
    public function vincular(int $businessId, int $notaId, Transaction $compra): void
    {
        $nota = NfeDfeRecebido::where('business_id', $businessId)->lockForUpdate()->findOrFail($notaId);
        if ($nota->getAttribute('transaction_id') !== null) {
            throw new InvalidArgumentException('Esta nota já deu entrada em outra compra.');
        }
        if ($nota->canceladaPeloFornecedor()) {
            throw new InvalidArgumentException(NfeDfeRecebido::AVISO_CANCELADA);
        }
        $lida = $this->ler($nota);
        $cnpj = $this->digitos($lida['cnpj_emitente']);
        $doFornecedor = $this->digitos((string) DB::table('contacts')->where('business_id', $businessId)->where('id', $compra->contact_id)->value('tax_number'));
        if (in_array(strlen($doFornecedor), [11, 14], true) && $doFornecedor !== $cnpj) {
            throw new InvalidArgumentException('O fornecedor escolhido não é o que emitiu a nota.');
        }
        $ligacoes = DB::table(self::TABELA)->where('business_id', $businessId)->where('cnpj_fornecedor', $cnpj)->where('abre_grade', false)->pluck('variation_id', 'codigo_fornecedor');
        foreach ($this->itensGravados($businessId, $nota) as $n => $gravado) {
            // Sem ligação, o item fica nulo: é o que aparece depois para conferir.
            NfeDfeItem::query()->where('id', $gravado->id)->update(['variation_id' => $ligacoes[(string) ($lida['itens'][$n]['codigo_fornecedor'] ?? '')] ?? null]);
        }
        $nota->update(['transaction_id' => $compra->id]);
        Transaction::whereKey($compra->id)->update(['chave_entrada' => $nota->getAttribute('chave_44')]);
    }

    /**
     * Uma conta a pagar por parcela da nota, com o vencimento dela (UC-SUPRI-43). Fica uma conta só, como antes, quando a nota
     * não tem mais de uma parcela, quando elas não somam o que a compra ficou devendo, ou quando a pessoa mudou o prazo.
     */
    public function parcelar(int $businessId, int $notaId, Transaction $compra): bool
    {
        $parcelas = $this->ler(NfeDfeRecebido::where('business_id', $businessId)->findOrFail($notaId))['vencimentos'];
        usort($parcelas, fn ($a, $b) => (string) $a['data'] <=> (string) $b['data']);
        $centavos = fn ($v) => (int) round((float) $v * 100);
        if (count($parcelas) < 2 || in_array('', array_map(fn ($p) => (string) $p['data'], $parcelas), true)
            || array_sum(array_map(fn ($p) => $centavos($p['valor']), $parcelas)) !== $centavos($compra->final_total)
            || PlanoDeParcelasDaVenda::daVenda($businessId, (int) $compra->id) !== []
            || DB::table('transaction_payments')->where('transaction_id', $compra->id)->exists()) {
            return false;
        }
        $prazo = max(0, (int) Carbon::parse($compra->transaction_date)->startOfDay()->diffInDays(Carbon::parse($parcelas[0]['data'])->startOfDay(), false));
        if ((int) $compra->pay_term_number !== $prazo || $compra->pay_term_type === 'months') {
            return false;
        }
        app(PlanoDeParcelasDaVenda::class)->gravarDaCompra($compra, array_map(fn ($p) => ['valor' => number_format((float) $p['valor'], 2, '.', ''), 'vencimento' => (string) $p['data'], 'forma_pagamento' => 'boleto'], $parcelas));

        return true;
    }

    /** Quantos itens da nota desta compra ainda estão sem produto. */
    public function itensPendentesDaCompra(int $businessId, int $compraId): int
    {
        $itens = NfeDfeItem::query()->join('nfe_dfe_recebidos as r', 'r.id', '=', 'nfe_dfe_itens.dfe_recebido_id')
            ->where('r.business_id', $businessId)->where('r.transaction_id', $compraId)->pluck('nfe_dfe_itens.variation_id')->all();

        return $this->digitadaAMao($itens) ? 0 : count(array_filter($itens, fn ($v) => $v === null));
    }

    /**
     * Os itens da edição com o que só a criação pela nota mandava (UC-PUREDT-22): o custo do cadastro leva o IPI e o ST
     * do item, e item sem custo, a bonificação, não mexe nele. É a mesma conta de receber pela Situação.
     *
     * Compra digitada à mão, mesmo com a nota ligada depois, passa sem mudança. O sinal de que nasceu da nota é um item
     * ligado a produto na nota (tela Nova compra) ou o número da nota gravado na compra (entrada da loja).
     *
     * @param  array<mixed>  $itens
     * @return array<mixed>
     */
    public function itensDaEdicao(int $businessId, Transaction $compra, array $itens): array
    {
        $nota = NfeDfeRecebido::where('business_id', $businessId)->where('transaction_id', $compra->id)->first();
        if ($nota === null || ((int) $compra->getAttribute('numero_nfe_entrada') === 0 && $this->digitadaAMao($this->itensGravados($businessId, $nota)->pluck('variation_id')->all()))) {
            return $itens;
        }

        return array_map(function (mixed $item): mixed {
            if (! is_array($item)) {
                return $item;
            }
            $custo = $item['purchase_price_inc_tax'] ?? 0;

            return ['custo_do_cadastro' => $custo, 'bonificacao' => (float) $this->productUtil->num_uf($custo) <= 0] + $item;
        }, $itens);
    }

    // ─── por dentro ─────────────────────────────────────────────────────────

    /**
     * Nota ligada depois a uma compra já lançada (pela tela de devolução ou pela entrada da loja): nenhum item dela foi
     * ligado aqui, e a mercadoria toda já está na compra. Ligar um item somaria de novo (UC-EST-80).
     *
     * @param  array<int, mixed>  $itens  a variação de cada item gravado
     */
    private function digitadaAMao(array $itens): bool
    {
        return array_filter($itens, fn ($v) => $v !== null) === [];
    }

    /** Os itens gravados, na ordem da nota. @return \Illuminate\Support\Collection<int, \stdClass> */
    private function itensGravados(int $businessId, NfeDfeRecebido $nota, bool $travar = false): \Illuminate\Support\Collection
    {
        return NfeDfeItem::query()->toBase()->where('business_id', $businessId)->where('dfe_recebido_id', $nota->getKey())->orderBy('id')
            ->when($travar, fn ($q) => $q->lockForUpdate())->get(['id', 'variation_id']);
    }

    /** O item que ficou para a conferência entra na compra já gravada. O total da compra não muda: ele já era o da nota. */
    private function entrarNaCompra(int $businessId, NfeDfeRecebido $nota, int $item, int $variationId, float $fator): void
    {
        $compra = Transaction::where('business_id', $businessId)->where('type', 'purchase')->lockForUpdate()->findOrFail($nota->getAttribute('transaction_id'));
        $this->lerRegraDeImposto($businessId);
        $dados = $this->ler($nota)['itens'][$item];
        $pago = $this->ehBonificacao((string) $dados['cfop']) ? 0.0 : $this->pagoPeloItem($dados);
        $linhas = $this->ligarAosPedidos($businessId, (int) $compra->contact_id, $this->linhasDoItem($businessId, $dados, $this->produtos($businessId, [$variationId])[0], $fator, $pago));
        $pedidos = [];
        foreach ($linhas as $linha) {
            $gravada = new PurchaseLine();
            $gravada->forceFill([
                'transaction_id' => $compra->id, 'product_id' => $linha['product_id'], 'variation_id' => $linha['variation_id'], 'quantity' => $linha['quantity'],
                'pp_without_discount' => $linha['pp_without_discount'], 'discount_percent' => 0, 'purchase_price' => $linha['purchase_price'],
                'item_tax' => $linha['item_tax'], 'purchase_price_inc_tax' => $linha['purchase_price_inc_tax'], 'lot_number' => $linha['lot_number'],
                'exp_date' => $linha['exp_date'] ? $this->productUtil->uf_date($linha['exp_date']) : null,
                'mfg_date' => $linha['mfg_date'] ? $this->productUtil->uf_date($linha['mfg_date']) : null,
                'purchase_order_line_id' => $linha['purchase_order_line_id'] ?? null,
            ])->save();
            if ($compra->status === 'received') {
                $this->productUtil->updateProductQuantity($compra->location_id, $linha['product_id'], $linha['variation_id'], $linha['quantity'], 0, null, false);
            }
            if (isset($linha['purchase_order_line_id'])) {
                $this->productUtil->updatePurchaseOrderLine($linha['purchase_order_line_id'], $linha['quantity'], 0);
                $pedidos[] = $linha['purchase_order_id'];
            }
        }
        if ($pedidos !== []) {
            $compra->purchase_order_ids = array_values(array_unique([...(array) $compra->purchase_order_ids, ...$pedidos]));
            $compra->save();
            $this->transactionUtil->updatePurchaseOrderStatus($pedidos);
        }
        NfeDfeItem::query()->where('id', $this->itensGravados($businessId, $nota)[$item]->id)->update(['variation_id' => $variationId]);
        $this->productUtil->adjustStockOverSelling($compra);
        $this->atualizarCadastro($businessId, $compra, $linhas);
    }

    /** O custo do cadastro segue a mesma escolha da compra: a regra de custo da empresa ou o último preço, se ela o usa. */
    private function atualizarCadastro(int $businessId, Transaction $compra, array $linhas): void
    {
        $regra = app()->bound(CustoDoRecebimento::class) ? app(CustoDoRecebimento::class) : null;
        if ($regra?->assume($businessId)) {
            $regra->aoReceber($compra);
        } elseif ($compra->status === 'received' && ! ($linhas[0]['bonificacao'] ?? false) && DB::table('business')->where('id', $businessId)->value('enable_editing_product_from_purchase')) {
            foreach ($linhas as $linha) {
                $this->productUtil->updateProductFromPurchase([
                    'variation_id' => $linha['variation_id'], 'pp_without_discount' => $linha['purchase_price_inc_tax'], 'purchase_price' => $linha['purchase_price'],
                ]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function ler(NfeDfeRecebido $nota): array
    {
        $xml = Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO))->get((string) $nota->getAttribute('xml_path'));

        return $xml === null ? throw new InvalidArgumentException('O XML desta nota não está mais guardado. Envie o arquivo de novo.') : LeitorNfeEntrada::ler($xml);
    }

    /** @param  array<string, mixed>  $item */
    private function pagoPeloItem(array $item): float
    {
        return ($item['compoe_total'] ? (float) $item['valor_total'] - (float) $item['desconto'] : 0.0)
            + (float) $item['despesas'] + (float) $item['imposto_por_fora'];
    }

    private function lerRegraDeImposto(int $businessId): void
    {
        $this->foraDoCusto = (int) app(RegrasDeSuprimentos::class)->valor($businessId, 'impostos_fora_do_custo');
    }

    private function ehBonificacao(string $cfop): bool
    {
        return in_array(substr($cfop, 1), ['910', '911'], true);
    }

    /**
     * Uma linha por lote da nota (ou uma só, sem lote), na unidade do estoque.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $produto
     * @return list<array<string, mixed>>
     */
    private function linhasDoItem(int $businessId, array $item, array $produto, float $fator, float $pago): array
    {
        $somaLotes = array_sum(array_column($item['lotes'], 'quantidade'));
        // O lote só divide a linha quando fecha com a quantidade do item.
        $lotes = $item['lotes'] !== [] && abs($somaLotes - (float) $item['quantidade']) < 0.0001 ? $item['lotes'] : [null];
        // US-ESTOQUE-040: papel em kg e sem fator dito pela pessoa entra em folhas, pelo formato e pela gramatura dele.
        $variacao = (int) $produto['variation_id'];
        $kgPorFolha = abs($fator - 1) < 0.00001 && PapelEmKg::ehQuilo($item['unidade']) ? (app(PapelEmKg::class)->pesos($businessId, [$variacao])[$variacao] ?? null) : null;
        $quantidades = array_map(function (?array $lote) use ($item, $fator, $kgPorFolha): float {
            $daNota = (float) ($lote === null ? $item['quantidade'] : $lote['quantidade']);

            return $kgPorFolha === null ? $daNota * $fator : max(1.0, PapelEmKg::folhas($daNota, $kgPorFolha));
        }, $lotes);
        $total = $kgPorFolha === null ? (float) $item['quantidade'] * $fator : array_sum($quantidades);
        $casas = $kgPorFolha === null ? 4 : 10; // com 4, 10.000 folhas a 0,76032 não voltariam ao valor da nota
        // Imposto que a empresa recupera não é custo: sai dele, e continua no valor a pagar (`fora_dos_itens`).
        $imposto = ImpostoNoCusto::doItem($item, $this->foraDoCusto);
        $custo = $total > 0 && $pago > 0 ? max(0.0, $pago - $imposto['recuperado']) / $total : 0.0;
        $porFora = $pago > 0 && $total > 0 ? $imposto['no_item'] / $total : 0.0;

        return array_map(fn (?array $lote, float $quantidade) => [
            'product_name' => $produto['nome'], 'product_id' => $produto['product_id'], 'variation_id' => $produto['variation_id'], 'unit_id' => null,
            'unit_name' => $produto['unidade'], 'quantity' => round($quantidade, 4),
            'pp_without_discount' => round($custo - $porFora, $casas), 'discount_percent' => 0, 'purchase_price' => round($custo - $porFora, $casas),
            'item_tax' => round($porFora, $casas), 'purchase_price_inc_tax' => round($custo, $casas), 'tax_id' => null,
            'lot_number' => $lote['numero'] ?? null,
            'exp_date' => isset($lote['validade']) ? $this->productUtil->format_date($lote['validade']) : null,
            'mfg_date' => isset($lote['fabricacao']) ? $this->productUtil->format_date($lote['fabricacao']) : null,
            'nota_descricao' => $item['descricao'], 'nota_quantidade' => (float) $item['quantidade'], 'nota_unidade' => $item['unidade'], 'nota_fator' => $kgPorFolha === null ? $fator : round($total / (float) $item['quantidade'], 4), 'papel_em_kg' => $kgPorFolha !== null,
            'bonificacao' => $pago <= 0.0,
            // Aviso de preço: quanto o custo desta nota passa do último pago, em %.
            'acima_do_ultimo' => $pago > 0 && $produto['ultimo_custo'] > 0 && $custo > $produto['ultimo_custo'] ? (int) round(($custo / $produto['ultimo_custo'] - 1) * 100) : 0,
        ], $lotes, $quantidades);
    }

    /**
     * Reparte as linhas entre os pedidos abertos do fornecedor, do mais antigo para o mais novo. Uma nota pode atender
     * vários pedidos, e o que passa deles fica numa linha sem pedido.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return list<array<string, mixed>>
     */
    private function ligarAosPedidos(int $businessId, int $fornecedorId, array $linhas): array
    {
        $abertas = [];
        foreach ($this->pedidos->listar($businessId, $fornecedorId) as $pedido) {
            foreach ($pedido['linhas'] as $l) {
                $abertas[(int) $l['variation_id']][] = $l + ['pedido_id' => $pedido['id'], 'pedido_ref' => $pedido['ref_no']];
            }
        }
        $saida = [];
        foreach ($linhas as $linha) {
            $resta = (float) $linha['quantity'];
            foreach ($abertas[(int) $linha['variation_id']] ?? [] as $i => $aberta) {
                $usa = min($resta, (float) $aberta['a_receber']);
                if ($usa <= 0 || $linha['bonificacao']) {
                    continue;
                }
                $saida[] = ['quantity' => round($usa, 4), 'purchase_order_line_id' => $aberta['purchase_order_line_id'], 'purchase_order_id' => $aberta['pedido_id'],
                    'pedido_ref' => $aberta['pedido_ref'], 'po_pedido' => $aberta['pedido'], 'po_recebido' => $aberta['recebido'],
                    'pedido_custo' => (float) $aberta['purchase_price_inc_tax']] + $linha;
                $abertas[(int) $linha['variation_id']][$i]['a_receber'] -= $usa;
                $resta -= $usa;
            }
            if ($resta > 0.00005) {
                $saida[] = ['quantity' => round($resta, 4)] + $linha;
            }
        }

        return $saida;
    }

    /**
     * Produtos parecidos com o item: primeiro o do mesmo código de barras, depois os de nome com mais palavras em comum.
     *
     * @param  array<string, mixed>  $item
     * @return list<array<string, mixed>>
     */
    private function sugestoes(int $businessId, array $item): array
    {
        $ean = (string) ($item['ean'] ?? '');
        if ($ean !== '') {
            $iguais = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
                ->whereNull('v.deleted_at')->where(fn ($q) => $q->where('v.ean', $ean)->orWhere('v.sub_sku', $ean)->orWhere('p.sku', $ean))->limit(3)->pluck('v.id')->all();
            if ($iguais !== []) {
                return array_map(fn (array $p) => $p + ['motivo' => 'mesmo código de barras'], $this->produtos($businessId, $iguais));
            }
        }
        $palavras = $this->palavras((string) $item['descricao']);
        if ($palavras === []) {
            return [];
        }
        $candidatos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereNull('v.deleted_at')->where('p.is_inactive', 0)
            ->where(function ($q) use ($palavras) {
                foreach (array_slice($palavras, 0, 4) as $palavra) {
                    $q->orWhere('p.name', 'like', '%'.addcslashes($palavra, '%_\\').'%');
                }
            })->limit(200)->get(['v.id', 'p.name']);
        $notas = [];
        foreach ($candidatos as $c) {
            $dele = $this->palavras((string) $c->name);
            $comum = count(array_intersect($palavras, $dele));
            $nota = $comum / max(1, count(array_unique([...$palavras, ...$dele])));
            if ($nota >= 0.3) {
                $notas[(int) $c->id] = $nota;
            }
        }
        arsort($notas);

        return array_map(fn (array $p) => $p + ['motivo' => 'nome parecido'], $this->produtos($businessId, array_slice(array_keys($notas), 0, 3)));
    }

    /** @return list<string> palavras e números do nome, sem acento, as mais longas primeiro */
    private function palavras(string $texto): array
    {
        $limpo = preg_split('/[^a-z0-9]+/', strtolower(\Illuminate\Support\Str::ascii($texto)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $limpo = array_values(array_unique(array_filter($limpo, fn (string $p) => strlen($p) >= 2)));
        usort($limpo, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return $limpo;
    }

    /**
     * @param  list<int>  $variacoes
     * @return list<array{variation_id: int, product_id: int, nome: string, unidade: string, ultimo_custo: float}> na ordem pedida
     */
    private function produtos(int $businessId, array $variacoes): array
    {
        $achados = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $businessId)->whereNull('v.deleted_at')->whereIn('v.id', $variacoes)
            ->get(['v.id', 'v.product_id', 'p.name', 'p.type', 'v.name as variacao', 'u.short_name', 'v.dpp_inc_tax'])->keyBy('id');

        return array_values(array_map(fn (int $id) => [
            'variation_id' => $id, 'product_id' => (int) $achados[$id]->product_id,
            'nome' => $achados[$id]->type === 'variable' ? "{$achados[$id]->name} {$achados[$id]->variacao}" : (string) $achados[$id]->name,
            'unidade' => (string) ($achados[$id]->short_name ?: 'un'), 'ultimo_custo' => (float) $achados[$id]->dpp_inc_tax,
        ], array_filter(array_map('intval', $variacoes), fn (int $id) => isset($achados[$id]))));
    }

    /** @return array{id: int, nome: string}|null */
    private function fornecedorDoCnpj(int $businessId, string $cnpj): ?array
    {
        $c = ! in_array(strlen($cnpj), [11, 14], true) ? null : DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(tax_number, '.', ''), '/', ''), '-', ''), ' ', '') = ?", [$cnpj])->orderBy('id')->first(['id', 'name', 'supplier_business_name']);

        return $c === null ? null : ['id' => (int) $c->id, 'nome' => (string) ($c->supplier_business_name ?: $c->name)];
    }

    private function digitos(string $texto): string
    {
        return (string) preg_replace('/\D/', '', $texto);
    }

    /** Número com vírgula decimal, que o `num_uf` do núcleo lê sem confundir com milhar. */
    private function texto(float $valor): string
    {
        return number_format($valor, 4, ',', '');
    }
}
