<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\CupomDaVenda;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Os descontos que são da LOJA, e não da vendedora: campanha "leve N, pague M" e cupom (UC-VLOJ-200 a 214).
 *
 * A tela pede a conta (`POST /sells/descontos-da-loja`), mostra e manda junto da venda o que mostrou. Ao gravar, o
 * servidor refaz a mesma conta e RECUSA se der outro valor: campanha que venceu com a venda aberta não vira diferença.
 * Só entra no pedido que declara o desconto (Sells/Create.tsx); outras telas, API e venda sem internet seguem como antes.
 *
 * Como fica gravado:
 *  - leve N pague M: em cada linha, preço cheio, desconto por peça e `unit_price_inc_tax` já com o valor PAGO por peça. É
 *    o que a devolução credita. Quando a divisão não fecha em centavos, a linha é partida (2 × 66,67 e 1 × 66,66).
 *  - cupom: soma no desconto geral da venda, em reais, que a devolução já reparte. O uso fica em `sell_coupon_usos`.
 *  - o desconto digitado no item também vai para o preço pago por peça, para linhas e total falarem a mesma língua.
 *
 * O limite de desconto da vendedora não vê nada disto: `paraAlcada` é a venda como ela digitou.
 */
final class DescontosDaLoja
{
    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly LevePague $levePague,
        private readonly PromocaoNoCaixa $promocao,
        private readonly CupomDaVenda $cupom,
    ) {}

    /** Prop `descontosDaLoja` da tela da venda. Nula com as duas chaves desligadas. @return array{levePague: bool, cupom: bool}|null */
    public function props(int $businessId): ?array
    {
        $p = ['levePague' => $this->levePague->ligada($businessId), 'cupom' => $this->regras->ligada($businessId, 'cupom')];

        return $p['levePague'] || $p['cupom'] ? $p : null;
    }

    /**
     * A conta do carrinho. Valores em reais.
     *
     * @param  array<array-key, mixed>  $input  o pedido da venda (`products`, `location_id`, `price_group`, `discount_type`…)
     * @param  callable(mixed): float  $numero  o `num_uf` de quem grava
     * @return array{leve_pague: array{desconto: float, campanhas: list<array<string, mixed>>}, cupom: array{ok: bool, id: ?int, codigo: string, motivo: ?string, mensagem: ?string, desconto: float, valor_cheio: float}|null, subtotal: float, pagos: array<int, int>, manual: float, promocao: float}
     */
    public function calcular(int $businessId, array $input, callable $numero): array
    {
        $linhas = $this->linhas($businessId, $input, $numero);
        $naTela = array_sum(array_column($linhas, 'pago'));
        $semPromocao = array_sum(array_column($linhas, 'cheio'));

        $inteiras = array_filter($linhas, fn (array $l) => $l['qtd'] > 0);
        $r = $this->levePague->calcular($businessId, (int) ($input['location_id'] ?? 0), $inteiras);
        $desconto = array_sum(array_column($r['usos'], 'desconto'));
        $depois = $naTela - $desconto;

        $valor = $numero($input['discount_amount'] ?? 0);
        $manual = ($input['discount_type'] ?? 'fixed') === 'percentage' ? round($depois * $valor / 100) / 100 : $valor;

        return [
            'leve_pague' => ['desconto' => $desconto / 100, 'campanhas' => array_map(fn (array $u) => ['desconto' => $u['desconto'] / 100] + $u, $r['usos'])],
            'cupom' => $this->doCupom($businessId, $input, $semPromocao / 100, ($semPromocao - $depois) / 100, max(0.0, $depois / 100 - $manual)),
            'subtotal' => $depois / 100,
            'pagos' => $r['linhas'],
            // O que a promoção cadastrada já tinha baixado nas peças da campanha: vai no registro, para não parecer desconto da vendedora.
            'promocao' => array_sum(array_map(fn (array $l) => $l['cheio'] - $l['pago'], array_intersect_key($linhas, $r['linhas']))) / 100,
            'manual' => $manual,
        ];
    }

    /**
     * Confere o que a tela declarou e devolve o pedido pronto para gravar.
     *
     * @param  array<array-key, mixed>  $input
     * @param  callable(mixed): float  $numero
     * @return array{recusa: ?string, input: array<array-key, mixed>, paraAlcada: array<array-key, mixed>, usos: list<array<string, mixed>>, promocao?: float, cupom: array{id: int, desconto: float}|null}
     */
    public function naVenda(int $businessId, array $input, callable $numero): array
    {
        $codigo = CupomDaVenda::normalizar((string) ($input['cupom_codigo'] ?? ''));
        $igual = ['recusa' => null, 'input' => $input, 'paraAlcada' => $input, 'usos' => [], 'cupom' => null];
        $temCampanha = array_key_exists('leve_pague_desconto', $input) && $this->levePague->ligada($businessId);
        if (! $temCampanha && $codigo === '') {
            return $igual;
        }
        if ($codigo !== '' && ! $this->regras->ligada($businessId, 'cupom')) {
            return ['recusa' => 'O cupom de desconto não está ligado nesta empresa.'] + $igual;
        }
        if ($codigo !== '' && ($input['status'] ?? '') !== 'final') {
            return ['recusa' => 'O cupom só vale na venda finalizada. Tire o cupom para salvar o orçamento.'] + $igual;
        }

        $r = $this->calcular($businessId, $input, $numero);
        $mudou = fn (string $qual, float $agora) => "{$qual} mudou: agora é R$ ".number_format($agora, 2, ',', '.').'. Confira o total com a cliente e salve de novo.';
        if ($temCampanha && abs($numero($input['leve_pague_desconto']) - $r['leve_pague']['desconto']) > 0.005) {
            return ['recusa' => $mudou('O desconto do leve e pague', $r['leve_pague']['desconto'])] + $igual;
        }
        $cupom = $r['cupom'];
        if ($codigo !== '' && ($cupom === null || ! $cupom['ok'])) {
            return ['recusa' => $cupom['mensagem'] ?? 'Cupom não encontrado.'] + $igual;
        }
        if ($cupom !== null && abs($numero($input['cupom_desconto'] ?? 0) - $cupom['desconto']) > 0.005) {
            return ['recusa' => $mudou('O desconto do cupom', $cupom['desconto'])] + $igual;
        }
        if ($r['leve_pague']['desconto'] <= 0 && $cupom === null) {
            return $igual;
        }

        $novo = $input;
        $novo['products'] = $this->linhasPagas($businessId, $input, $numero, $r['pagos']);
        if ($cupom !== null) {
            $novo['discount_type'] = 'fixed';
            $novo['discount_amount'] = round($r['manual'] + $cupom['desconto'], 2);
        }

        // O total que a vendedora teria sem os descontos da loja: é ele que o limite dela confere.
        $subtotalDela = $r['subtotal'] + $r['leve_pague']['desconto'];
        $valor = $numero($input['discount_amount'] ?? 0);
        $manualDela = ($input['discount_type'] ?? 'fixed') === 'percentage' ? $subtotalDela * $valor / 100 : $valor;
        $paraAlcada = $input;
        if (array_key_exists('final_total', $input)) {
            $paraAlcada['final_total'] = round($numero($input['final_total']) + $subtotalDela - $manualDela
                - ($r['subtotal'] - $r['manual'] - ($cupom['desconto'] ?? 0.0)), 2);
        }

        return ['recusa' => null, 'input' => $novo, 'paraAlcada' => $paraAlcada, 'usos' => $r['leve_pague']['campanhas'], 'promocao' => $r['promocao'],
            'cupom' => $cupom === null ? null : ['id' => (int) $cupom['id'], 'desconto' => $cupom['desconto']]];
    }

    /**
     * Grava o que a venda usou. Roda dentro da transação da venda: cupom que esgotou no meio do caminho desfaz tudo.
     *
     * @param  array{usos: list<array<string, mixed>>, promocao?: float, cupom: array{id: int, desconto: float}|null, ...}  $aplicado
     */
    public function registrar(Transaction $venda, array $aplicado): void
    {
        $agora = ['created_at' => now(), 'updated_at' => now()];
        foreach ($aplicado['usos'] as $n => $u) { // a promoção é da venda: vai na primeira linha
            DB::table('leve_pague_vendas')->insert($agora + ['business_id' => $venda->business_id, 'campanha_id' => $u['id'],
                'transaction_id' => $venda->id, 'pecas' => $u['pecas'], 'gratis' => $u['gratis'], 'desconto' => $u['desconto']]
                + ($n === 0 && ($aplicado['promocao'] ?? 0) > 0 ? ['promocao' => $aplicado['promocao']] : []));
        }
        if ($aplicado['cupom'] !== null) {
            $this->cupom->gastarNaVenda((int) $venda->business_id, $aplicado['cupom']['id'], (int) $venda->id, $aplicado['cupom']['desconto']);
        }
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array{ok: bool, id: ?int, codigo: string, motivo: ?string, mensagem: ?string, desconto: float, valor_cheio: float}|null
     */
    private function doCupom(int $businessId, array $input, float $semPromocao, float $promocao, float $teto): ?array
    {
        $codigo = CupomDaVenda::normalizar((string) ($input['cupom_codigo'] ?? ''));
        if ($codigo === '' || ! $this->regras->ligada($businessId, 'cupom')) {
            return null;
        }
        $r = $this->cupom->avaliar($businessId, $codigo, round($semPromocao, 2), round($promocao, 2), now());
        // Cupom que não acumula e dá mais que a promoção: a cliente fica com o valor dele. As peças seguem com o preço da
        // promoção e o cupom completa a diferença; o que ela paga é o mesmo.
        $desconto = $r['substitui_promocao'] ? $r['desconto'] - $promocao : $r['desconto'];

        return ['ok' => $r['ok'], 'id' => $r['cupom_id'], 'codigo' => $codigo, 'motivo' => $r['motivo'],
            'mensagem' => $r['motivo'] === null ? null : CupomDaVenda::MENSAGEM[$r['motivo']],
            'desconto' => round(min(max(0.0, $desconto), $teto), 2), 'valor_cheio' => $r['desconto']];
    }

    /**
     * Cada linha em centavos: o que a tela cobra e quanto seria sem a promoção do caixa. Peça vendida por medida (quantidade
     * quebrada) entra na soma, mas não conta como peça da campanha (`qtd` = 0).
     *
     * @param  array<array-key, mixed>  $input
     * @param  callable(mixed): float  $numero
     * @return array<int, array{variacao: int, qtd: int, pago: int, cheio: int}>
     */
    private function linhas(int $businessId, array $input, callable $numero): array
    {
        $promocoes = $this->promocao->naVenda($businessId, $input);
        $saida = [];
        foreach ((array) ($input['products'] ?? []) as $i => $item) {
            if (! is_array($item)) {
                continue;
            }
            $qtd = $numero($item['quantity'] ?? 0);
            $preco = $numero($item['unit_price'] ?? 0);
            $pago = $this->totalDaLinha($item, $numero);
            $promocao = $promocoes[(int) ($item['variation_id'] ?? 0)] ?? null;
            $perde = $promocao !== null && abs($preco - $promocao['preco']) < 0.005 ? max(0, (int) round($qtd * ($promocao['cheio'] - $preco) * 100)) : 0;
            $saida[(int) $i] = ['variacao' => (int) ($item['variation_id'] ?? 0),
                'qtd' => $qtd > 0 && abs($qtd - round($qtd)) < 0.00001 && empty($item['sub_unit_id']) ? (int) round($qtd) : 0,
                'pago' => $pago, 'cheio' => $pago + $perde];
        }

        return $saida;
    }

    /**
     * Total da linha em centavos, com o desconto digitado (em R$ é da linha inteira, como na tela da venda).
     *
     * @param  array<array-key, mixed>  $item
     * @param  callable(mixed): float  $numero
     */
    private function totalDaLinha(array $item, callable $numero): int
    {
        $bruto = $numero($item['quantity'] ?? 0) * $numero($item['unit_price'] ?? 0);
        $d = $numero($item['line_discount_amount'] ?? 0);

        return max(0, (int) round(($bruto - (($item['line_discount_type'] ?? '') === 'percentage' ? $bruto * $d / 100 : $d)) * 100));
    }

    /**
     * As linhas com o preço pago por peça. Só mexe nas que têm desconto; a que não fecha em centavos vira duas.
     *
     * @param  array<array-key, mixed>  $input
     * @param  callable(mixed): float  $numero
     * @param  array<int, int>  $pagos  total novo, em centavos, das linhas da campanha
     * @return list<array<array-key, mixed>>
     */
    private function linhasPagas(int $businessId, array $input, callable $numero, array $pagos): array
    {
        $antes = $this->linhas($businessId, $input, $numero);
        $promocoes = $this->promocao->naVenda($businessId, $input);
        $saida = [];
        foreach ((array) ($input['products'] ?? []) as $i => $item) {
            $daCampanha = is_array($item) && array_key_exists((int) $i, $pagos);
            if (! is_array($item) || $antes[(int) $i]['qtd'] === 0 || (! $daCampanha && $numero($item['line_discount_amount'] ?? 0) <= 0)) {
                $saida[] = $item;

                continue;
            }
            $linha = $antes[(int) $i];
            $preco = $numero($item['unit_price'] ?? 0);
            if ($daCampanha && $linha['cheio'] > $linha['pago']) {
                $preco = $promocoes[$linha['variacao']]['cheio'];
            }
            foreach (LevePague::porPeca($daCampanha ? $pagos[(int) $i] : $linha['pago'], $linha['qtd']) as $faixa) {
                $pago = $faixa['centavos'] / 100;
                unset($item['discount'], $item['discount_type']);
                $saida[] = ['quantity' => $faixa['qtd'], 'unit_price' => $preco, 'unit_price_inc_tax' => $pago, 'line_discount_type' => 'fixed',
                    'line_discount_amount' => round($preco - $pago, 2)] + ($daCampanha ? ['discount_id' => null] : []) + $item;
            }
        }

        return $saida;
    }
}
