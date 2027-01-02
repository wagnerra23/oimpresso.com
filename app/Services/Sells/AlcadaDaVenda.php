<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\PedidoPorGrade;
use App\Services\Loja\PromocaoNoCaixa;
use App\Services\Loja\RegrasDaLoja;
use App\Transaction;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Confere no servidor o que a tela da venda já promete (UC-VALC-01..04).
 *
 *  - Total: o que a tela manda não pode ser menor que a soma dos itens com os descontos declarados. Só
 *    olha para baixo: frete, despesas e imposto aumentam o total e não entram na conta.
 *  - Teto de desconto: `users.max_sales_discount_percent`, o mesmo que a tela mostra. Mede o desconto do total; com a
 *    regra da loja `desconto_do_item_no_limite`, mede item + total sobre o valor cheio (UC-VLOJ-50 a 54), e o preço
 *    digitado abaixo do preço da peça conta como desconto (UC-VLOJ-634 a 639).
 *  - Com a mesma regra da loja, quem não tem permissão de mudar preço não vende abaixo do preço da peça, e ninguém usa tabela de
 *    preço que não tem (UC-VLOJ-779). A venda pela integração passa pela mesma conferência (UC-VLOJ-780).
 *  - Preço e desconto do item sem a permissão de editar: SÓ com `sells.alcada_preco_no_servidor` ligada
 *    (padrão desligada). A tela da venda direta deixa mudar o preço sem a permissão, então recusar aqui
 *    mudaria o dia a dia de quem vende. Desligada (e sem a regra da loja), registra no log quantas vendas seriam recusadas.
 *
 *  - Número que não existe no balcão (UC-VALC-06 a 08): quantidade zero ou negativa na venda finalizada e desconto maior que o valor.
 *    Preço zero e desconto de 100% seguem valendo (brinde).
 *
 * Só RECUSA: não calcula nem grava valor. Lê os números com o mesmo `num_uf` de quem grava.
 */
final class AlcadaDaVenda
{
    private const LIMITE = 'Desconto acima do seu limite de ';

    private const ABAIXO = 'Seu perfil não pode vender abaixo do preço de tabela.';

    private const TABELA = 'Seu perfil não pode usar esta tabela de preço. Escolha outra ou peça o acesso ao responsável.';

    private const QUANTIDADE = 'A quantidade de cada item precisa ser maior que zero. Corrija a quantidade ou tire o item da venda.';

    private const EDITA_PRECO = ['edit_product_price_from_sale_screen', 'edit_product_price_from_pos_screen'];

    private const EDITA_DESCONTO = ['edit_product_discount_from_sale_screen', 'edit_product_discount_from_pos_screen'];

    public function __construct(
        private readonly TransactionUtil $util,
        private readonly RegrasDaLoja $regras,
        private readonly PromocaoNoCaixa $promocao,
        private readonly PrecoDaPecaNaVenda $precos,
    ) {}

    /** A tela da venda nova deixa digitar o preço? Sem a regra da loja, deixa para todos, como sempre foi. */
    public function podeDigitarPreco(User $usuario, int $businessId): bool
    {
        return ! $this->regras->ligada($businessId, 'desconto_do_item_no_limite') || $usuario->canAny(self::EDITA_PRECO);
    }

    /**
     * O desconto em %, geral e de cada item, como a pessoa digitou. Com anexo, a venda vai como formulário e 5,093% chega como o texto "5.093", que o `num_uf`
     * lê como milhar: gravava 5093%. Percentual acima de 100 não existe, então ali o ponto só pode ser decimal (UC-VALC-09).
     *
     * O pedido que não traz o desconto sai como veio: na edição, campo que não veio fica como está gravado.
     *
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    public static function comPercentualDigitado(array $input): array
    {
        $digitado = fn (mixed $valor, mixed $tipo): mixed => $tipo === 'percentage' && is_string($valor) && preg_match('/^\d{1,2}\.\d{3}$/', trim($valor)) === 1 ? (float) $valor : $valor;
        if (isset($input['discount_amount'])) {
            $input['discount_amount'] = $digitado($input['discount_amount'], $input['discount_type'] ?? '');
        }
        foreach (is_array($input['products'] ?? null) ? $input['products'] : [] as $i => $item) {
            if (is_array($item) && isset($item['line_discount_amount'])) {
                $input['products'][$i]['line_discount_amount'] = $digitado($item['line_discount_amount'], $item['line_discount_type'] ?? '');
            }
        }

        return $input;
    }

    /** A recusa é a do limite de desconto? É a única que a gerente pode liberar (App\Services\Loja\LiberacaoDaGerente). */
    public static function ehLimiteDeDesconto(string $recusa): bool
    {
        return str_starts_with($recusa, self::LIMITE);
    }

    /**
     * Mensagem de recusa, ou null se pode gravar.
     *
     * @param  array<string, mixed>  $input  o pedido da tela, com `products`
     * @param  bool  $libera  é a gerente liberando a venda de outra pessoa: a tabela já foi conferida em quem vende
     */
    public function recusa(User $usuario, int $businessId, array $input, ?Transaction $antes = null, bool $libera = false): ?string
    {
        $itens = array_values(array_filter((array) ($input['products'] ?? []), 'is_array'));
        if (($impossivel = $this->impossivel($businessId, $itens, $input, $antes)) !== null) {
            return $impossivel;
        }
        $subtotal = 0.0;
        $folga = 1.0; // arredondamento do total da empresa (0,05 a 1,00)
        foreach ($itens as $item) {
            $qtd = $this->n($item['quantity'] ?? 0);
            $subtotal += $qtd * $this->precoLiquido($item);
            $folga += abs($qtd) * 0.005; // preço unitário arredondado a 2 casas na tela
        }
        $tipo = (string) ($input['discount_type'] ?? 'fixed');
        $valor = $this->n($input['discount_amount'] ?? 0);
        $desconto = $tipo === 'percentage' ? $subtotal * $valor / 100 : $valor;

        $minimo = max(0.0, $subtotal - $desconto - $this->n($input['rp_redeemed_amount'] ?? 0));
        if (array_key_exists('final_total', $input) && $this->n($input['final_total']) < $minimo - $folga) {
            return 'O total da venda não bate com a soma dos itens ('.$this->brl($minimo).'). Recarregue a tela e confira os valores.';
        }

        $teto = (float) ($usuario->max_sales_discount_percent ?? 0);
        $igualAoGravado = $antes !== null && (string) $antes->discount_type === $tipo
            && abs((float) $antes->discount_amount - $valor) < 0.005
            && ! ($teto > 0 && $valor > 0 && $this->pesaMais($businessId, $antes, $itens, $tipo));
        $promocoes = $this->promocao->naVenda($businessId, $input);
        $regraDaLoja = $this->regras->ligada($businessId, 'desconto_do_item_no_limite');
        if ($regraDaLoja && ! $libera && $this->tabelaQueNaoTem($usuario, $businessId, $input, $antes)) {
            return self::TABELA;
        }
        $precos = $regraDaLoja ? $this->precos->precos($businessId, $itens, $input, $promocoes, $antes, $this->n(...)) : [];
        if ($regraDaLoja && ! $usuario->canAny(self::EDITA_PRECO) && $this->abaixoDoPreco($businessId, $itens, $precos, $antes)) {
            return self::ABAIXO;
        }
        $passou = $teto > 0 && $regraDaLoja
            ? ! ($igualAoGravado && $this->itensComoGravados($businessId, $antes, $itens, $precos))
                && $this->descontoAcimaDoTeto($itens, $input, $promocoes, $teto, $antes === null, $precos)
            : $teto > 0 && ! $igualAoGravado && $desconto > $subtotal * $teto / 100 + 0.01;
        if ($passou) {
            return $this->acimaDoLimite($teto);
        }

        $motivo = $this->semPermissao($usuario, $businessId, $itens, $input, $promocoes);
        if ($motivo === null || config('sells.alcada_preco_no_servidor', false)) {
            return $motivo;
        }
        Log::info('venda.alcada.seria_recusada', ['business_id' => $businessId, 'user_id' => $usuario->id, 'itens' => count($itens)]);

        return null;
    }

    /**
     * A venda feita pela integração, com os campos dela (UC-VLOJ-780). Sem a regra da loja a integração não confere desconto novo,
     * e o total quem calcula é o servidor. O desconto que a venda já tinha, e que passou a pesar mais, segue a regra das telas (UC-VALC-05).
     *
     * @param  array<string, mixed>  $input  de `Connector\SellController::__formatSellData`
     */
    public function recusaNaIntegracao(User $usuario, int $businessId, array $input, ?Transaction $antes = null): ?string
    {
        $regraDaLoja = $this->regras->ligada($businessId, 'desconto_do_item_no_limite');
        if (! $regraDaLoja && $antes === null) {
            return null;
        }
        // Lá o número vem com ponto decimal ("437.500"): como texto, `num_uf` o leria como milhar.
        $numero = fn (mixed $v): mixed => is_string($v) && is_numeric($v) ? (float) $v : $v;
        $input['products'] = array_map(fn (array $i) => array_map($numero, array_diff_key($i, ['combo' => 1])), array_values((array) ($input['products'] ?? [])));
        unset($input['final_total']);
        foreach (['discount_amount', 'rp_redeemed_amount'] as $campo) {
            $input[$campo] = $numero($input[$campo] ?? 0);
        }
        if (! $regraDaLoja) {
            return $this->recusaDoDescontoMantido($usuario, $businessId, $input, $antes);
        }

        return $this->recusa($usuario, $businessId, ['price_group' => $input['selling_price_group_id'] ?? null, 'origem_tela' => 'integracao'] + $input, $antes);
    }

    /**
     * Só o desconto do total que a venda já tinha, quando passou a pesar mais e passa do limite de quem edita.
     *
     * @param  array<string, mixed>  $input
     */
    private function recusaDoDescontoMantido(User $usuario, int $businessId, array $input, Transaction $antes): ?string
    {
        $teto = (float) ($usuario->max_sales_discount_percent ?? 0);
        $tipo = (string) ($input['discount_type'] ?? 'fixed');
        $valor = $this->n($input['discount_amount'] ?? 0);
        /** @var list<array<string, mixed>> $itens */
        $itens = $input['products'];
        if ($teto <= 0 || $valor <= 0 || (string) $antes->discount_type !== $tipo || abs((float) $antes->discount_amount - $valor) >= 0.005
            || ! $this->pesaMais($businessId, $antes, $itens, $tipo)) {
            return null;
        }
        $subtotal = array_sum(array_map(fn (array $i): float => $this->n($i['quantity'] ?? 0) * $this->precoLiquido($i), $itens));

        return ($tipo === 'percentage' ? $subtotal * $valor / 100 : $valor) > $subtotal * $teto / 100 + 0.01 ? $this->acimaDoLimite($teto) : null;
    }

    private function acimaDoLimite(float $teto): string
    {
        return self::LIMITE.rtrim(rtrim(number_format($teto, 2, ',', '.'), '0'), ',').'%.';
    }

    /**
     * O pedido usa uma tabela de preço que a pessoa não tem? A tela não a oferece, mas o pedido aceitava. Vale a que a venda já
     * tinha e a que a loja escolheu para a cliente (a dela ou a do grupo) ou para o tipo de atendimento.
     *
     * @param  array<string, mixed>  $input
     */
    private function tabelaQueNaoTem(User $usuario, int $businessId, array $input, ?Transaction $antes): bool
    {
        $tabela = (int) ($input['price_group'] ?? 0) ?: (int) ($input['default_price_group'] ?? 0);
        if ($tabela <= 0 || $tabela === (int) $antes?->selling_price_group_id || $usuario->can('selling_price_group.'.$tabela)) {
            return false;
        }
        $cliente = DB::table('contacts as c')->leftJoin('customer_groups as g', fn ($j) => $j->on('g.id', '=', 'c.customer_group_id')->on('g.business_id', '=', 'c.business_id'))
            ->where('c.business_id', $businessId)->where('c.id', (int) (($input['contact_id'] ?? 0) ?: ($antes?->contact_id ?? 0)))
            ->first(['c.selling_price_group_id as propria', 'g.selling_price_group_id as do_grupo']);
        $doAtendimento = empty($input['types_of_service_id']) ? null : DB::table('types_of_services')->where('business_id', $businessId)->where('id', (int) $input['types_of_service_id'])->value('location_price_group');

        return ! in_array($tabela, [(int) ($cliente->propria ?? 0), (int) ($cliente->do_grupo ?? 0)], true) && ! in_array($tabela, array_map('intval', (array) json_decode((string) $doAtendimento, true)), true);
    }

    /**
     * Desconto da vendedora (item + total) sobre o valor cheio, contra o teto dela. A promoção da loja não é desconto
     * dela: o valor cheio da peça em promoção já é o preço da promoção.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  array<string, mixed>  $input
     * @param  array<int, array{id: int, nome: string, tipo: string, valor: float, preco: float}>  $promocoes
     * @param  array<int, float>  $precos  de `PrecoDaPecaNaVenda`: digitar abaixo dele é dar desconto
     */
    private function descontoAcimaDoTeto(array $itens, array $input, array $promocoes, float $teto, bool $vendaNova, array $precos): bool
    {
        $cheio = 0.0;
        $nosItens = 0.0;
        $folga = 0.01;
        foreach ($itens as $i => $item) {
            $qtd = abs($this->n($item['quantity'] ?? 0));
            $preco = $this->n($item['unit_price'] ?? $item['unit_price_inc_tax'] ?? 0);
            $declarado = $this->n($item['line_discount_amount'] ?? 0);
            $emReais = ($item['line_discount_type'] ?? '') !== 'percentage';
            $liquido = $this->precoLiquido($item);
            $promocao = $promocoes[(int) ($item['variation_id'] ?? 0)] ?? null;
            if ($promocao !== null && $this->promocao->descontoEhDaPromocao($item, $promocao, $this->n(...))) {
                $preco = $emReais ? $preco - $declarado : $preco * (100 - $declarado) / 100;
            }
            // Na tela da venda (Create.tsx) o desconto em R$ é da linha inteira; na V3, na edição e no gravado é por peça.
            // Só a Create manda `discount` na venda nova sem `origem_tela`, com o preço final ainda cheio.
            $daLinhaInteira = $vendaNova && $emReais && empty($input['origem_tela']) && array_key_exists('discount', $item)
                && $this->n($item['unit_price_inc_tax'] ?? 0) >= $preco - 0.005;
            $baixou = max(0.0, ($precos[$i] ?? 0.0) - $preco); // preço digitado abaixo do preço da peça
            $cheio += $qtd * ($preco + $baixou);
            $nosItens += $qtd * $baixou + ($daLinhaInteira ? min($declarado, $qtd * $preco) : $qtd * max(0.0, $preco - $liquido));
            $folga += $qtd * 0.005; // preço unitário arredondado a 2 casas na tela
        }
        $valor = $this->n($input['discount_amount'] ?? 0);
        $noTotal = ($input['discount_type'] ?? 'fixed') === 'percentage' ? ($cheio - $nosItens) * $valor / 100 : $valor;

        return $nosItens + $noTotal > $cheio * $teto / 100 + $folga;
    }

    /**
     * Algum item sai abaixo do preço da peça, sem ser por desconto declarado? O que já estava na venda por esse preço continua.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  array<int, float>  $precos
     */
    private function abaixoDoPreco(int $businessId, array $itens, array $precos, ?Transaction $antes): bool
    {
        $gravadas = $antes === null ? collect() : $this->gravadas($businessId, $antes);
        foreach ($itens as $i => $item) {
            if (! isset($precos[$i])) {
                continue;
            }
            $mult = self::multiplicador($item);
            $linha = $gravadas->get((int) ($item['transaction_sell_lines_id'] ?? 0));
            $digitado = $this->n($item['unit_price'] ?? $item['unit_price_inc_tax'] ?? 0);
            $piso = min($precos[$i], $linha === null ? $precos[$i] : (float) $linha->unit_price_before_discount * $mult);
            $desconto = $this->n($item['line_discount_amount'] ?? 0);
            $declarado = ($item['line_discount_type'] ?? '') === 'percentage' ? $digitado * (100 - $desconto) / 100 : $digitado - $desconto;
            $final = min($declarado, $linha === null ? $declarado : (float) $linha->unit_price_inc_tax * $mult);
            if ($digitado < $piso - 0.01 || $this->n($item['unit_price_inc_tax'] ?? $digitado) < $final - 0.02) {
                return true;
            }
        }

        return false;
    }

    /**
     * O desconto do total que a venda já tinha pesa mais agora? Em %, quando os itens somam mais: o 30% que a gerente deu em 3
     * peças não vale para 300. Em R$, quando somam menos: os 300,00 dados em 300 peças não valem para 16 (UC-VALC-05).
     * A folga é o preço arredondado a 2 casas na tela.
     *
     * @param  list<array<string, mixed>>  $itens
     */
    private function pesaMais(int $businessId, Transaction $antes, array $itens, string $tipo): bool
    {
        $gravado = (float) DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)->where('t.id', $antes->id)->whereNull('l.parent_sell_line_id')
            ->sum(DB::raw('l.quantity * least(l.unit_price, l.unit_price_inc_tax)'));
        $soma = 0.0;
        $folga = 0.01;
        foreach ($itens as $item) {
            $qtd = $this->n($item['quantity'] ?? 0);
            $soma += $qtd * $this->precoLiquido($item);
            $folga += abs($qtd) * 0.005;
        }

        return $tipo === 'percentage' ? $soma > $gravado + $folga : $soma < $gravado - $folga;
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> linhas da venda como estão gravadas, por id */
    private function gravadas(int $businessId, Transaction $antes): \Illuminate\Support\Collection
    {
        return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)->where('t.id', $antes->id)
            ->get(['l.id', 'l.quantity', 'l.unit_price_before_discount', 'l.unit_price_inc_tax', 'l.line_discount_amount', 'l.line_discount_type'])->keyBy('id');
    }

    /**
     * Todos os itens já estavam nesta venda com o mesmo preço e o mesmo desconto? Então quem edita não deu desconto novo
     * (o do gerente, por exemplo) e pode salvar.
     *
     * Peça a mais numa linha com desconto, ou peça a menos numa venda com desconto em reais no total, aumenta o desconto: mede tudo.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  array<int, float>  $precos
     */
    private function itensComoGravados(int $businessId, ?Transaction $antes, array $itens, array $precos): bool
    {
        if ($antes === null) {
            return false;
        }
        $gravadas = $this->gravadas($businessId, $antes);
        $somaAntes = $gravadas->sum(fn ($l) => (float) $l->quantity * (float) $l->unit_price_inc_tax);
        $soma = array_sum(array_map(fn ($i) => $this->n($i['quantity'] ?? 0) * $this->precoLiquido($i), $itens));
        if ((string) $antes->discount_type === 'fixed' && (float) $antes->discount_amount > 0 && $soma < $somaAntes - 0.01) {
            return false;
        }
        foreach ($itens as $i => $item) {
            $linha = $gravadas->get((int) ($item['transaction_sell_lines_id'] ?? 0));
            $desconto = $this->n($item['line_discount_amount'] ?? 0);
            $mult = self::multiplicador($item);
            if ($linha === null) {
                // Item novo sem desconto e pelo preço da peça não muda nada; senão, mede tudo.
                if ($desconto > 0 || $this->precoLiquido($item) < max($this->n($item['unit_price'] ?? 0), $precos[$i] ?? 0.0) - 0.01) {
                    return false;
                }

                continue;
            }
            $comDesconto = $desconto > 0 || (float) $linha->unit_price_before_discount * $mult < ($precos[$i] ?? 0.0) - 0.01;
            if ($comDesconto && $this->n($item['quantity'] ?? 0) * $mult > (float) $linha->quantity + 0.0001) {
                return false;
            }
            $emReais = ($item['line_discount_type'] ?? '') !== 'percentage';
            if (abs($desconto / ($emReais ? $mult : 1) - (float) $linha->line_discount_amount) > 0.005
                || ($desconto > 0 && $emReais === ((string) $linha->line_discount_type === 'percentage'))
                || abs($this->n($item['unit_price'] ?? 0) / $mult - (float) $linha->unit_price_before_discount) > 0.01) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @param  array<string, mixed>  $input
     * @param  array<int, array{id: int, nome: string, tipo: string, valor: float, preco: float}>  $promocoes
     */
    private function semPermissao(User $usuario, int $businessId, array $itens, array $input, array $promocoes): ?string
    {
        $mudaPreco = $usuario->canAny(self::EDITA_PRECO);
        $mudaDesconto = $usuario->canAny(self::EDITA_DESCONTO);
        if ($mudaPreco && $mudaDesconto) {
            return null;
        }
        $gravadas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)
            ->whereIn('l.id', array_filter(array_map(fn ($i) => (int) ($i['transaction_sell_lines_id'] ?? 0), $itens)))
            ->get(['l.id', 'l.unit_price_before_discount', 'l.unit_price_inc_tax', 'l.line_discount_amount', 'l.line_discount_type'])->keyBy('id');
        // Desconto do grupo do cliente (percentual negativo) baixa o preço de tabela.
        $grupo = (float) (DB::table('contacts as c')->join('customer_groups as g', 'g.id', '=', 'c.customer_group_id')
            ->where('c.business_id', $businessId)->where('c.id', (int) ($input['contact_id'] ?? 0))->value('g.amount') ?? 0);

        // Com a promoção no caixa ligada, `discount_id` só libera o desconto que é mesmo o da promoção.
        $confereId = $this->promocao->ligada($businessId);

        $daFaixa = app(PedidoPorGrade::class)->pctPorPeca($businessId, $itens, $this->n(...));

        foreach ($itens as $i => $item) {
            $linha = $gravadas->get((int) ($item['transaction_sell_lines_id'] ?? 0));
            $mult = self::multiplicador($item);
            $promocao = $promocoes[(int) ($item['variation_id'] ?? 0)] ?? null;
            $daPromocao = $confereId
                ? $promocao !== null && $this->promocao->descontoEhDaPromocao($item, $promocao, $this->n(...))
                : ! empty($item['discount_id']);

            if (! $mudaDesconto && ! $daPromocao) {
                $pedido = $this->n($item['line_discount_amount'] ?? 0) / (($item['line_discount_type'] ?? '') === 'fixed' ? $mult : 1);
                $jaTinha = $linha !== null && (string) $linha->line_discount_type === (string) ($item['line_discount_type'] ?? '')
                    ? (float) $linha->line_discount_amount : 0.0;
                if ($pedido > $jaTinha + 0.01) {
                    return 'Seu perfil não pode dar desconto no item.';
                }
            }
            // Material por medida (V3): o preço é calculado e conferido por PrecoDaLinhaDaVenda.
            if ($mudaPreco || ! empty($input['producao_linhas'][$i])) {
                continue;
            }
            $pedido = max($this->n($item['unit_price'] ?? 0), $this->n($item['unit_price_inc_tax'] ?? 0)) / $mult;
            $pct = $daFaixa[(int) ($item['variation_id'] ?? 0)] ?? 0.0; // preço por quantidade (chave `pedido_por_grade`)
            $pisos = array_map(fn (float $p) => $p * (100 - $pct) / 100, $this->precosDeTabela((int) ($item['variation_id'] ?? 0), $businessId));
            if ($promocao !== null) {
                $pisos[] = $promocao['preco'];
            }
            if ($linha !== null) {
                $pisos[] = min((float) $linha->unit_price_before_discount, (float) $linha->unit_price_inc_tax);
            }
            if ($pisos !== [] && $pedido < min($pisos) * (1 + min(0.0, $grupo) / 100) - 0.01) {
                return self::ABAIXO;
            }
        }

        return null;
    }

    /** @return list<float> preço do cadastro (com e sem imposto) e de cada tabela de preço */
    private function precosDeTabela(int $variacaoId, int $businessId): array
    {
        $v = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $businessId)->where('v.id', $variacaoId)
            ->first(['v.default_sell_price', 'v.sell_price_inc_tax']);
        if ($v === null) {
            return [];
        }
        $precos = [(float) $v->default_sell_price, (float) $v->sell_price_inc_tax];
        foreach (DB::table('variation_group_prices')->where('variation_id', $variacaoId)->get(['price_inc_tax', 'price_type']) as $g) {
            $precos[] = ($g->price_type ?? '') === 'percentage'
                ? (float) $v->sell_price_inc_tax * (float) $g->price_inc_tax / 100
                : (float) $g->price_inc_tax;
        }

        return $precos;
    }

    /**
     * O que nenhuma venda tem, com ou sem limite de desconto na pessoa. Na edição, a linha e o desconto que já estavam
     * gravados assim não travam a venda antiga: só o que mudou agora é conferido. O orçamento que vira venda não tem essa
     * dispensa: é agora que ele passa a valer.
     *
     * O valor da venda é tudo o que ela cobra: itens, adicionais do PDV, frete, embalagem e despesas. O desconto que cabe nisso passa.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  array<string, mixed>  $input
     */
    private function impossivel(int $businessId, array $itens, array $input, ?Transaction $antes): ?string
    {
        $final = ($input['status'] ?? 'final') === 'final';
        $jaValia = $antes !== null && (! $final || $antes->status === 'final');
        $gravadas = $jaValia ? $this->gravadas($businessId, $antes) : collect();
        $soma = 0.0;
        $folga = 0.01;
        foreach ($itens as $item) {
            $linha = $gravadas->get((int) ($item['transaction_sell_lines_id'] ?? 0));
            $qtd = $this->n($item['quantity'] ?? 0);
            $preco = max($this->n($item['unit_price'] ?? 0), $this->n($item['unit_price_inc_tax'] ?? 0));
            $desconto = $this->n($item['line_discount_amount'] ?? 0);
            $percentual = ($item['line_discount_type'] ?? '') === 'percentage';
            if (($qtd < 0 || ($final && $qtd == 0.0)) && ! ($linha !== null && abs((float) $linha->quantity - $qtd) < 0.0001)) {
                return self::QUANTIDADE;
            }
            // Na tela da venda (Create.tsx) o desconto em R$ é da linha inteira; nas outras é por peça (ver `descontoAcimaDoTeto`).
            $daLinhaInteira = $antes === null && ! $percentual && empty($input['origem_tela']) && array_key_exists('discount', $item);
            $adicional = $this->adicionais($item);
            $cabe = $percentual ? 100.0 : ($daLinhaInteira ? $qtd * $preco + $adicional : $preco + ($qtd > 0 ? $adicional / $qtd : 0.0));
            if ($qtd > 0 && $desconto > $cabe + 0.01 && ! ($linha !== null && abs((float) $linha->line_discount_amount - $desconto) < 0.005)) {
                return 'O desconto de um item é maior que o preço dele ('.($percentual ? '100%' : $this->brl($cabe)).'). Confira o desconto.';
            }
            $tirado = $percentual ? $qtd * $preco * $desconto / 100 : ($daLinhaInteira ? $desconto : $qtd * $desconto);
            $soma += max(0.0, $qtd * $preco + $adicional - $tirado);
            $folga += 0.01; // a tela soma linha por linha, cada uma já em centavos
        }
        $extras = ($input['packing_charge_type'] ?? '') === 'percent' ? $soma * $this->n($input['packing_charge'] ?? 0) / 100 : $this->n($input['packing_charge'] ?? 0);
        foreach (['shipping_charges', 'additional_expense_value_1', 'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4'] as $campo) {
            $extras += $this->n($input[$campo] ?? (float) $antes?->getAttribute($campo)); // a tela que não manda o campo não o apaga
        }
        $valor = $this->n($input['discount_amount'] ?? 0);
        $tipo = (string) ($input['discount_type'] ?? 'fixed');
        $soma += $tipo === 'percentage' ? 0.0 : max(0.0, $extras);
        $jaEra = $jaValia && (string) $antes->discount_type === $tipo && abs((float) $antes->discount_amount - $valor) < 0.005
            && ((float) $antes->final_total < 0.005 || ! $this->pesaMais($businessId, $antes, $itens, $tipo));
        if ($itens !== [] && ! $jaEra && $valor > ($tipo === 'percentage' ? 100.01 : $soma + $folga)) {
            return 'O desconto ('.($tipo === 'percentage' ? rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',').'%' : $this->brl($valor))
                .') é maior que o valor da venda ('.$this->brl($soma).'). Confira o desconto.';
        }

        return null;
    }

    /**
     * O orçamento gravado pode virar venda pelo botão "Converter em venda"? Ali não há pedido da tela: confere o que está gravado (UC-VALC-06 e 07).
     */
    public static function recusaAoConverter(Transaction $orcamento): ?string
    {
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $orcamento->id)->whereNull('parent_sell_line_id');
        if ((clone $linhas)->where('quantity', '<=', 0)->exists()) {
            return self::QUANTIDADE;
        }

        // Gravado com o total travado em zero, o desconto que não cabia continua no campo dele.
        $valor = (float) $orcamento->getRawOriginal('discount_amount');
        $itens = (float) $orcamento->getRawOriginal('total_before_tax');
        $embalagem = (float) $orcamento->getRawOriginal('packing_charge');
        $extras = ($orcamento->packing_charge_type === 'percent' ? $itens * $embalagem / 100 : $embalagem) + array_sum(array_map(fn (string $c): float => (float) $orcamento->getRawOriginal($c),
            ['shipping_charges', 'additional_expense_value_1', 'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4']));
        $naoCabe = $orcamento->discount_type === 'percentage' ? $valor > 100.01
            : $valor > $itens + $extras + 0.01 * ((clone $linhas)->count() + 1);

        return $naoCabe || (float) $orcamento->final_total < -0.005 ? 'O desconto deste orçamento é maior que o valor dele. Edite o orçamento e confira o desconto.' : null;
    }

    /**
     * Os adicionais da linha no PDV (a borda da pizza), como `calculateInvoiceTotal` os soma.
     *
     * @param  array<string, mixed>  $item
     */
    private function adicionais(array $item): float
    {
        $soma = 0.0;
        foreach ((array) ($item['modifier_price'] ?? []) as $i => $preco) {
            $soma += $this->n($preco) * $this->n($item['modifier_quantity'][$i] ?? 0);
        }

        return $soma;
    }

    /**
     * Menor valor que a linha declara por unidade digitada. O Create manda o preço cheio nos dois campos
     * e o desconto à parte; outras telas mandam `unit_price_inc_tax` já com o desconto.
     *
     * @param  array<string, mixed>  $item
     */
    private function precoLiquido(array $item): float
    {
        $cheio = $this->n($item['unit_price'] ?? $item['unit_price_inc_tax'] ?? 0);
        $desc = $this->n($item['line_discount_amount'] ?? 0);
        $comDesconto = ($item['line_discount_type'] ?? '') === 'percentage' ? $cheio * (100 - $desc) / 100 : $cheio - $desc;

        return max(0.0, min($comDesconto, $this->n($item['unit_price_inc_tax'] ?? $cheio)));
    }

    /** @param array<string, mixed> $item */
    public static function multiplicador(array $item): float
    {
        return ! empty($item['sub_unit_id']) && $item['sub_unit_id'] != ($item['product_unit_id'] ?? null) && ! empty($item['base_unit_multiplier'])
            ? (float) $item['base_unit_multiplier'] : 1.0;
    }

    private function n(mixed $v): float
    {
        return (float) $this->util->num_uf($v ?? 0); // @phpstan-ignore argument.type
    }

    private function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
