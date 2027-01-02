<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\PreencheAoLado;
use App\Http\Controllers\Api\App\PedidosController;
use App\Services\Sells\DescontoDoItemNoTotal;
use App\Services\Sells\DescontoQueNaoCabia;
use App\Services\Sells\TravaDaVenda;
use App\Transaction;
use App\User;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;

/**
 * A Jana propõe a quantidade e o preço de um item de uma venda (ou do orçamento dela) e o desconto da venda, e a pessoa
 * salva na edição da venda ao lado da conversa (`/sells/{id}/edit`) · UC-JUNICA-34/35/36.
 *
 * Mesma regra da edição ({@see \App\Services\Sells\AcessoEdicaoVenda}): quem edita venda (pedido de venda
 * pede `so.update`), venda que a pessoa vê na lista de Pedidos, dentro do prazo de edição da empresa e sem
 * devolução. Venda com nota, pagamento ou acerto tem os valores travados ({@see TravaDaVenda}): a Jana
 * responde o motivo da trava.
 *
 * O total novo é do núcleo: o mesmo `calculateInvoiceTotal` e a mesma conta por diferença do Salvar da
 * edição (`SellPosController::totalDaEdicaoReact`). Ele vai no rascunho como o campo `total` (calculado, a
 * tela não preenche) para a tela mostrar o antes → depois; o Salvar confere de novo no servidor.
 * Item vendido em caixa (unidade secundária) fala na unidade da linha, como a tela (UC-SEDIT-19); kit muda pela linha
 * do kit; item com adicional muda só o preço, porque a tela trava a quantidade dele (UC-SEDIT-20).
 * O desconto da venda segue a permissão do campo na edição (`edit_product_discount_from_sale_screen`): a Jana
 * propõe só o número (10% ou um valor em reais); o total é da mesma conta. O preço do item segue a permissão do
 * preço na edição (`edit_product_price_from_sale_screen`) e é o de antes do desconto do item, como na tela: o
 * valor que soma no total sai dele com o desconto e a proporção de imposto gravados na linha (`edicaoVenda.ts`).
 * Não grava nada: devolve a proposta. Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class ItemDaVendaAoLado implements PreencheAoLado
{
    public const TIPO = 'venda';


    private const SO_ISTO = 'Nesta venda a Jana preenche a quantidade ou o preço de um item, ou o desconto da venda.';

    private const ITEM = '/^item_(\d{1,3})_quantidade$/';

    private const PRECO = '/^item_(\d{1,3})_preco$/';

    public function __construct(
        private readonly PedidosController $pedidos,
        private readonly ProductUtil $productUtil,
        private readonly TransactionUtil $transactionUtil,
    ) {}

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function campos(): string
    {
        return 'item_N_quantidade: quantidade nova do item N da venda (1 é o primeiro, na ordem da venda), como 3 ou 2,5, '
            .'na unidade em que o item foi vendido (em caixas, se vendido em caixa); '
            .'item_N_preco: preço novo de uma unidade do item N (da caixa, se vendido em caixa), antes do desconto do item, em reais (25,90); '
            .'desconto: desconto da venda inteira, em percentual (10%) ou em reais (15,00); 0 tira o desconto';
    }

    /** O número da venda como está ("AS0045") ou só os dígitos ("45" casa com "0045"), se houver uma venda só. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $ref = preg_replace('/^(?:venda|pedido|or[çc]amento)?\s*(?:n[ºo°.]*\s*)?#?\s*/iu', '', trim($referencia)) ?? '';
        if ($businessId <= 0 || $ref === '' || preg_match('/^[A-Za-z0-9\/-]{1,30}$/', $ref) !== 1) {
            return null;
        }
        $base = fn () => DB::table('transactions')->where('business_id', $businessId)->whereIn('type', ['sell', 'sales_order']);
        $exato = $base()->where('invoice_no', $ref)->limit(2)->pluck('id');
        if ($exato->count() === 1) {
            return (int) $exato->first();
        }
        if (preg_match('/^\d+$/', $ref) !== 1) {
            return null;
        }
        $semZeros = ltrim($ref, '0');
        $achados = $base()->where('invoice_no', 'like', '%'.$semZeros)->limit(50)->get(['id', 'invoice_no'])
            ->filter(fn ($v) => ltrim((string) $v->invoice_no, '0') === $semZeros)->values();

        return $achados->count() === 1 ? (int) $achados->first()->id : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei essa venda para você mudar.'];
        if (! $usuario instanceof User || (int) $usuario->business_id !== $businessId || $businessId <= 0 || $id <= 0
            || ! $this->pedidos->podeVerVendas($usuario)
            || ! $this->pedidos->baseVisivel($usuario, null)->where('t.business_id', $businessId)->where('t.id', $id)->exists()) {
            return $naoAchei;
        }
        $venda = Transaction::where('business_id', $businessId)->whereIn('type', ['sell', 'sales_order'])->find($id);
        $tipo = $venda ? (string) $venda->getRawOriginal('type') : '';
        if ($venda === null || ! ($tipo === 'sales_order' ? $usuario->can('so.update') : ($usuario->can('direct_sell.update') || $usuario->can('so.update')))) {
            return $naoAchei;
        }
        $numero = trim((string) $venda->invoice_no) ?: (string) $id;
        $dias = DB::table('business')->where('id', $businessId)->value('transaction_edit_days');
        if (! $this->transactionUtil->canBeEdited($venda, $dias)) {
            return ['ok' => false, 'erro' => "A venda {$numero} passou do prazo de edição da empresa."];
        }
        if (Transaction::where('business_id', $businessId)->where('return_parent_id', $id)->exists()) {
            return ['ok' => false, 'erro' => "A venda {$numero} tem devolução e não pode mais ser alterada."];
        }
        $trava = app(TravaDaVenda::class)->estado($venda);
        if ($trava['itens_valores']) {
            return ['ok' => false, 'erro' => (string) ($trava['motivo'] ?? TravaDaVenda::MSG_PAGAMENTO)];
        }

        $pedidas = array_values(array_filter(array_keys($pedido), fn ($k) => preg_match(self::ITEM, (string) $k) === 1));
        $precosPedidos = array_values(array_filter(array_keys($pedido), fn ($k) => preg_match(self::PRECO, (string) $k) === 1));
        $pediuDesconto = array_key_exists('desconto', $pedido);
        if ($pedidas === [] && $precosPedidos === [] && ! $pediuDesconto) {
            return ['ok' => false, 'erro' => self::SO_ISTO];
        }
        if ($precosPedidos !== [] && ! $usuario->can('edit_product_price_from_sale_screen')) {
            return ['ok' => false, 'erro' => "Você não pode mudar o preço dos itens da venda {$numero}."];
        }
        if ($pediuDesconto && ! $usuario->can('edit_product_discount_from_sale_screen')) {
            return ['ok' => false, 'erro' => "Você não pode mudar o desconto da venda {$numero}."];
        }
        $linhas = DB::table('transaction_sell_lines as l')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'l.product_id')->where('p.business_id', $businessId))
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('l.transaction_id', $id)
            ->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.id', 'l.product_id', 'l.quantity', 'l.unit_price_inc_tax', 'l.unit_price_before_discount', 'l.line_discount_type', 'l.line_discount_amount', 'l.item_tax', 'l.sub_unit_id', 'p.unit_id', 'p.name', 'u.allow_decimal'])
            ->values();
        // UC-SEDIT-20: o item com adicional tem a quantidade travada na tela (o adicional acompanha o item).
        $comAdicional = DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('children_type', 'modifier')
            ->pluck('parent_sell_line_id')->map(fn ($v) => (int) $v)->all();

        $novas = $linhas->mapWithKeys(fn ($l) => [(int) $l->id => (float) $l->quantity])->all();
        $precos = [];
        $campos = [];
        foreach ([...$pedidas, ...$precosPedidos] as $chave) {
            $ehPreco = preg_match(self::PRECO, $chave, $m) === 1;
            if (! $ehPreco) {
                preg_match(self::ITEM, $chave, $m);
            }
            $n = (int) $m[1];
            $linha = $linhas[$n - 1] ?? null;
            if ($n < 1 || $linha === null) {
                return ['ok' => false, 'erro' => "A venda {$numero} não tem o item {$n}: ela tem {$linhas->count()}."];
            }
            if (! $ehPreco && in_array((int) $linha->id, $comAdicional, true)) {
                return ['ok' => false, 'erro' => "O item {$n} ({$linha->name}) tem adicional: a quantidade dele não muda aqui nem na tela."];
            }
            // UC-SEDIT-19: item vendido em caixa (ou outra unidade) fala na unidade da linha, como a tela mostra.
            $unidade = $this->unidadeDaLinha($businessId, $linha);
            $mult = $unidade['multiplicador'] ?? 1.0;
            $em = $unidade === null ? '' : " ({$unidade['nome']})";
            if ($ehPreco) {
                $preco = $this->precoDoItem($linha, $pedido[$chave], $n, $mult);
                if (isset($preco['erro'])) {
                    return ['ok' => false, 'erro' => $preco['erro']];
                }
                $precos[(int) $linha->id] = $preco['inc'];
                $campos[] = [
                    'campo' => $chave,
                    'linha' => (int) $linha->id,
                    'rotulo' => "Item {$n} ({$linha->name}), preço{$em}",
                    'de' => number_format($preco['de'], 2, '.', ''),
                    'para' => number_format($preco['para'], 2, '.', ''),
                    'de_rotulo' => self::reais($preco['de']),
                    'para_rotulo' => self::reais($preco['para']),
                ];

                continue;
            }
            $fracao = $unidade === null ? (bool) $linha->allow_decimal : $unidade['fracao'];
            $para = self::quantidade($pedido[$chave], $fracao);
            if ($para === null) {
                return ['ok' => false, 'erro' => $fracao
                    ? "Diga a quantidade do item {$n} com um número maior que zero, como 3 ou 2,5."
                    : "Diga a quantidade do item {$n} com um número inteiro, como 3."];
            }
            $de = round((float) $linha->quantity / $mult, 4);
            $novas[(int) $linha->id] = $para * $mult;
            $campos[] = [
                'campo' => $chave,
                'linha' => (int) $linha->id,
                'rotulo' => "Item {$n} ({$linha->name}), quantidade{$em}",
                'de' => self::numero($de),
                'para' => self::numero($para),
                'de_rotulo' => self::rotulo($de),
                'para_rotulo' => self::rotulo($para),
            ];
        }

        // Como o Salvar lê o desconto gravado (`totalDaEdicaoReact`): sem tipo é valor fixo.
        $descAntes = ['discount_type' => (string) ($venda->discount_type ?: 'fixed'), 'discount_amount' => (float) $venda->discount_amount];
        $descNovo = $descAntes;
        if ($pediuDesconto) {
            $descNovo = self::desconto($pedido['desconto']);
            $itens = round($linhas->sum(fn ($l) => ($precos[(int) $l->id] ?? (float) $l->unit_price_inc_tax) * ($novas[(int) $l->id] ?? (float) $l->quantity)), 2);
            if ($descNovo === null || ($descNovo['discount_type'] === 'percentage' && $descNovo['discount_amount'] > 100)) {
                return ['ok' => false, 'erro' => 'Diga o desconto em percentual, de 0 a 100, como 10%, ou em reais, como 15,00.'];
            }
            if ($descNovo['discount_type'] === 'fixed' && $descNovo['discount_amount'] > $itens) {
                return ['ok' => false, 'erro' => 'O desconto de '.self::reais($descNovo['discount_amount'])." passa do valor dos itens da venda {$numero}, que é ".self::reais($itens).'.'];
            }
            $campos[] = [
                'campo' => 'desconto',
                'rotulo' => 'Desconto da venda',
                'de' => number_format($descAntes['discount_amount'], 2, '.', ''),
                'para' => number_format($descNovo['discount_amount'], 2, '.', ''),
                'de_tipo' => $descAntes['discount_type'],
                'para_tipo' => $descNovo['discount_type'],
                'de_rotulo' => self::rotuloDesconto($descAntes),
                'para_rotulo' => self::rotuloDesconto($descNovo),
            ];
        }

        $antes = round((float) $venda->final_total, 2);
        // UC-SEDIT-55, como o Salvar: gravada com desconto maior que o valor, a diferença é sobre o desconto que o total gravado conta.
        $contado = DescontoQueNaoCabia::daVenda($venda);
        // UC-SEDIT-57, também como o Salvar: o desconto de item que o preço final não traz acompanha a quantidade nova; com preço novo, o final já vem com ele.
        $leitura = $contado === null ? DescontoDoItemNoTotal::leitura($venda) : DescontoDoItemNoTotal::LINHA;
        $doItem = $contado['do_item'] ?? DescontoDoItemNoTotal::gravado($venda, $leitura);
        $doItemNovo = $linhas->sum(fn ($l) => isset($precos[(int) $l->id]) ? 0.0 : (! isset($novas[(int) $l->id]) ? ($doItem[(int) $l->id] ?? 0.0)
            : DescontoDoItemNoTotal::foraDoPreco($novas[(int) $l->id], (float) $l->unit_price_inc_tax, (float) $l->unit_price_before_discount, (float) $l->item_tax, (string) $l->line_discount_type, (float) $l->line_discount_amount, $leitura)));
        $somaNova = $this->totalDasLinhas($venda, $linhas, $novas, $contado !== null && $contado['mil'] && ! $pediuDesconto ? $contado : $descNovo, $precos, $doItemNovo);
        $depois = round($antes + $somaNova - $this->totalDasLinhas($venda, $linhas, null, $contado ?? $descAntes, [], array_sum($doItem)), 2);
        $depois = $contado === null ? $depois : max(0.0, $depois);
        $mudou = array_keys(array_filter(['a quantidade' => $pedidas !== [], 'o preço' => $precosPedidos !== [], 'o desconto' => $pediuDesconto]));
        $ultimo = array_pop($mudou);
        $campos[0]['sem_volta'] = 'Depois de salvo, '.($mudou === [] ? "{$ultimo} não volta" : implode(', ', $mudou)." e {$ultimo} não voltam")
            .' pelo Desfazer: para voltar, mude a venda de novo.';
        $campos[] = [
            'campo' => 'total',
            'calculado' => true,
            'rotulo' => 'Total da venda',
            'de' => number_format($antes, 2, '.', ''),
            'para' => number_format($depois, 2, '.', ''),
            'de_rotulo' => self::reais($antes),
            'para_rotulo' => self::reais($depois),
        ];

        return ['ok' => true, 'campos' => $campos];
    }

    /**
     * UC-JUNICA-36: o rascunho aberto desta pessoa para a venda, recalculado agora, para a edição ao lado mostrar
     * o antes → depois. `null` sem rascunho. Vencido quando a quantidade, o preço ou o desconto gravado já não é
     * o que a Jana viu (ou a venda travou): a tela não troca nada. O total é o de agora: se mudou desde a
     * conversa, a tela já mostra o novo.
     *
     * @phpstan-impure
     *
     * @return array{id: int, itens: list<array{linha: int, rotulo: string, de: string, para: string}>, precos: list<array{linha: int, rotulo: string, de: string, para: string, de_rotulo: string, para_rotulo: string}>, desconto: array{de: string, para: string, de_tipo: string, para_tipo: string, de_rotulo: string, para_rotulo: string}|null, total: array{de: string, para: string}|null, vencido: bool, erro: string|null}|null
     */
    public function paraTela(Authorizable $usuario, int $businessId, int $id): ?array
    {
        if (! $usuario instanceof User) {
            return null;
        }
        $rascunho = $this->rascunhoAberto($businessId, (int) $usuario->id, $id);
        if ($rascunho === null) {
            return null;
        }
        $itens = array_values(array_filter($rascunho['campos'], fn ($c) => preg_match(self::ITEM, (string) ($c['campo'] ?? '')) === 1));
        $precos = array_values(array_filter($rascunho['campos'], fn ($c) => preg_match(self::PRECO, (string) ($c['campo'] ?? '')) === 1));
        $desconto = array_values(array_filter($rascunho['campos'], fn ($c) => ($c['campo'] ?? '') === 'desconto'))[0] ?? null;
        $pedido = array_column([...$itens, ...$precos], 'para', 'campo');
        if ($desconto !== null) {
            $pedido['desconto'] = ($desconto['para'] ?? '').(($desconto['para_tipo'] ?? '') === 'percentage' ? '%' : '');
        }
        $agora = $pedido === []
            ? ['ok' => false, 'erro' => self::SO_ISTO]
            : $this->propor($usuario, $businessId, $id, $pedido);
        $porCampo = $agora['ok'] ? array_column($agora['campos'], null, 'campo') : [];
        $vencido = ! $agora['ok'];
        if ($desconto !== null && $agora['ok']) {
            /** @var array<string, mixed> $descAgora */
            $descAgora = $porCampo['desconto'];
            if ((string) $descAgora['de'] !== (string) ($desconto['de'] ?? '') || (string) $descAgora['de_tipo'] !== (string) ($desconto['de_tipo'] ?? '')) {
                $vencido = true;
            }
        }
        foreach ([...$itens, ...$precos] as $c) {
            // O contrato não declara `linha`; este módulo a põe em cada item (propor acima).
            /** @var array<string, mixed>|null $atual */
            $atual = $porCampo[$c['campo']] ?? null;
            if ($atual === null || (int) $atual['linha'] !== (int) ($c['linha'] ?? 0) || (string) $atual['de'] !== (string) ($c['de'] ?? '')) {
                $vencido = true;
            }
        }

        return [
            'id' => $rascunho['id'],
            'itens' => array_map(fn (array $c) => [
                'linha' => (int) ($c['linha'] ?? 0), 'rotulo' => (string) ($c['rotulo'] ?? ''),
                'de' => (string) ($c['de'] ?? ''), 'para' => (string) ($c['para'] ?? ''),
            ], $itens),
            'precos' => array_map(fn (array $c) => [
                'linha' => (int) ($c['linha'] ?? 0), 'rotulo' => (string) ($c['rotulo'] ?? ''),
                'de' => (string) ($c['de'] ?? ''), 'para' => (string) ($c['para'] ?? ''),
                'de_rotulo' => (string) ($c['de_rotulo'] ?? ''), 'para_rotulo' => (string) ($c['para_rotulo'] ?? ''),
            ], $precos),
            'desconto' => $desconto === null ? null : [
                'de' => (string) ($desconto['de'] ?? ''), 'para' => (string) ($desconto['para'] ?? ''),
                'de_tipo' => (string) ($desconto['de_tipo'] ?? ''), 'para_tipo' => (string) ($desconto['para_tipo'] ?? ''),
                'de_rotulo' => (string) ($desconto['de_rotulo'] ?? ''), 'para_rotulo' => (string) ($desconto['para_rotulo'] ?? ''),
            ],
            'total' => $vencido ? null : ['de' => (string) $porCampo['total']['de'], 'para' => (string) $porCampo['total']['para']],
            'vencido' => $vencido,
            'erro' => $agora['ok'] ? null : (string) $agora['erro'],
        ];
    }

    /**
     * O rascunho aberto desta pessoa nesta venda, na empresa da sessão.
     *
     * @phpstan-impure
     *
     * @return array{id: int, campos: list<array<string, mixed>>, motivo: string|null}|null
     */
    public function rascunhoAberto(int $businessId, int $userId, int $id): ?array
    {
        if ($businessId <= 0) {
            return null;
        }

        return app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, $id);
    }

    /**
     * O total das linhas pelo `calculateInvoiceTotal` do núcleo, com o imposto da venda e o desconto dado. Com
     * `$novas` null, as quantidades gravadas. A diferença entre os dois é o que o Salvar soma ao total.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @param  array<int, float>|null  $novas  id da linha => quantidade
     * @param  array{discount_type: string, discount_amount: float}  $desconto
     * @param  array<int, float>  $precos  id da linha => preço final de uma unidade (com desconto e imposto do item)
     */
    private function totalDasLinhas(Transaction $venda, $linhas, ?array $novas, array $desconto, array $precos = [], float $doItem = 0.0): float
    {
        $produtos = $linhas->map(fn ($l) => [
            'unit_price_inc_tax' => $precos[(int) $l->id] ?? (float) $l->unit_price_inc_tax,
            'quantity' => $novas === null ? (float) $l->quantity : ($novas[(int) $l->id] ?? (float) $l->quantity),
        ])->all();
        $calc = $this->productUtil->calculateInvoiceTotal(
            $doItem > 0 ? [...$produtos, ['unit_price_inc_tax' => -$doItem, 'quantity' => 1.0]] : $produtos,
            $venda->tax_id,
            $desconto,
            false,
        );

        return $calc ? (float) $calc['final_total'] : 0.0;
    }

    /**
     * O preço novo do item, antes do desconto do item, e o valor de uma unidade que entra no total: a mesma conta
     * da tela (`linhaParaEnvio` em `edicaoVenda.ts`). Desconto fixo do item é por unidade, percentual é sobre o
     * preço; o imposto mantém a proporção gravada (imposto ÷ preço com desconto). Com 4 casas, como a tela manda.
     *
     * Item em caixa: preço, desconto fixo e imposto vão para a caixa (× multiplicador), como a tela, e o `inc`
     * volta à unidade base (÷), como o servidor grava — o total soma quantidade base × `inc`.
     *
     * @return array{de: float, para: float, inc: float}|array{erro: string}
     */
    private function precoDoItem(\stdClass $linha, mixed $valor, int $n, float $mult = 1.0): array
    {
        if ($linha->unit_price_before_discount === null) {
            return ['erro' => "O item {$n} ({$linha->name}) não tem o preço de antes do desconto gravado: mude o preço dele na tela."];
        }
        $lido = self::desconto($valor);
        if ($lido === null || $lido['discount_type'] !== 'fixed' || $lido['discount_amount'] <= 0) {
            return ['erro' => "Diga o preço do item {$n} em reais, maior que zero, como 25,90."];
        }
        $percentual = $linha->line_discount_type === 'percentage';
        $desconto = (float) $linha->line_discount_amount * ($percentual ? 1 : $mult);
        $comDesconto = fn (float $p) => max($percentual ? $p * (100 - $desconto) / 100 : $p - $desconto, 0.0);
        $gravado = $comDesconto((float) $linha->unit_price_before_discount * $mult);
        $taxa = $gravado > 0 ? (float) $linha->item_tax * $mult / $gravado : 0.0;
        $novo = $comDesconto($lido['discount_amount']);
        if ($novo <= 0) {
            return ['erro' => "O preço novo do item {$n} ({$linha->name}) fica abaixo do desconto dele: mude o desconto do item na tela."];
        }

        return ['de' => round((float) $linha->unit_price_before_discount * $mult, 4), 'para' => $lido['discount_amount'], 'inc' => round($novo + $novo * $taxa, 4) / $mult];
    }

    /**
     * A unidade da linha como a tela a recebe: o `changeSellLineUnit` do edit só converte quando a unidade gravada está
     * entre as do produto (`getSubUnits`), e a tela ignora multiplicador 1. `null` = unidade do produto.
     *
     * @return array{multiplicador: float, nome: string, fracao: bool}|null
     */
    private function unidadeDaLinha(int $businessId, \stdClass $linha): ?array
    {
        if ($linha->sub_unit_id === null || $linha->unit_id === null) {
            return null;
        }
        $unidade = $this->productUtil->getSubUnits($businessId, (int) $linha->unit_id, false, (int) $linha->product_id)[(int) $linha->sub_unit_id] ?? null;
        $mult = (float) ($unidade['multiplier'] ?? 0);
        if ($unidade === null || $mult <= 0 || (int) $linha->sub_unit_id === (int) $linha->unit_id) {
            return null;
        }

        return ['multiplicador' => $mult, 'nome' => (string) $unidade['name'], 'fracao' => (bool) $unidade['allow_decimal']];
    }

    /** "3", "2,5", "0.75": maior que zero, até 4 casas; inteiro quando a unidade não aceita fração. */
    private static function quantidade(mixed $valor, bool $fracao): ?float
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';
        $padrao = $fracao ? '/^\d{1,6}(?:[.,]\d{1,4})?$/' : '/^\d{1,6}$/';
        if (preg_match($padrao, $t) !== 1) {
            return null;
        }
        $v = round((float) str_replace(',', '.', $t), 4);

        return $v > 0 ? $v : null;
    }

    /**
     * "10%" é percentual; "15", "15,50" ou "1.500,00", com ou sem o símbolo do real, é em reais. Até 2 casas; o ponto só como milhar
     * de 3 dígitos ("1.500") ou decimal de 1 a 2 ("2.5").
     *
     * @return array{discount_type: string, discount_amount: float}|null
     */
    private static function desconto(mixed $valor): ?array
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';
        if (preg_match('/^(R\$\s*)?(\d{1,3}(?:\.\d{3})+|\d{1,7})(?:([.,])(\d{1,2}))?\s*(%?)$/u', $t, $m) !== 1
            || ($m[1] !== '' && $m[5] === '%') || (str_contains($m[2], '.') && $m[3] === '.')) {
            return null;
        }
        $v = round((float) (str_replace('.', '', $m[2]).'.'.($m[4] !== '' ? $m[4] : '0')), 2);

        return ['discount_type' => $m[5] === '%' ? 'percentage' : 'fixed', 'discount_amount' => $v];
    }

    /** @param  array{discount_type: string, discount_amount: float}  $d */
    private static function rotuloDesconto(array $d): string
    {
        if ($d['discount_amount'] <= 0) {
            return 'sem desconto';
        }

        return $d['discount_type'] === 'percentage'
            ? str_replace('.', ',', rtrim(rtrim(number_format($d['discount_amount'], 2, '.', ''), '0'), '.')).'%'
            : self::reais($d['discount_amount']);
    }

    private static function numero(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
    }

    private static function rotulo(float $v): string
    {
        return str_replace('.', ',', self::numero($v));
    }

    private static function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
