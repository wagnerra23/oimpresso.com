<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Campanha "leve N, pague M" (caso P60, chave `leve_pague`, UC-VLOJ-200 a 208).
 *
 * A cada N peças do grupo, N − M saem de graça, sempre as mais baratas entre as que estão na venda. O valor pago é
 * repartido entre TODAS as peças do grupo na proporção do preço, em centavos: 100 + 80 + 60, leve 3 pague 2, a de 60 sai
 * de graça, paga-se 180, e cada peça fica com 75% do preço (75, 60 e 45). É esse valor que a linha guarda, e é ele que a
 * troca credita. Assim a cliente não leva dinheiro por uma peça que não pagou, nem perde a que veio "de graça".
 *
 * Não acumula com a promoção do caixa (`promocao_no_caixa`) na mesma peça: vale a melhor para a cliente. A peça em
 * promoção fica no preço dela e fora do grupo, ou volta ao preço cheio e entra no grupo, o que der a conta menor.
 *
 * Duas campanhas na mesma venda: entra primeiro a que dá mais desconto, e cada peça só conta em uma.
 * Só calcula: quem confere com a tela e grava é DescontosDaLoja. Valores em centavos inteiros.
 *
 * @phpstan-type Peca array{variacao: int, qtd: int, pago: int, cheio: int}
 * @phpstan-type Campanha array{id: int, nome: string, leva: int, paga: int, alvos: array<string, array<int, true>>}
 * @phpstan-type Uso array{id: int, nome: string, leva: int, paga: int, pecas: int, gratis: int, desconto: int}
 */
final class LevePague
{
    /** Até quantas linhas em promoção testa todas as combinações; acima disso, testa da menor promoção para a maior. */
    private const COMBINA_ATE = 8;

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'leve_pague');
    }

    /**
     * Quanto cada linha paga com as campanhas de agora.
     *
     * @param  array<int, array{variacao: int, qtd: int, pago: int, cheio: int}>  $linhas  total da linha em centavos: `pago`
     *                                                                                    como está na tela, `cheio` sem a promoção do caixa
     * @return array{linhas: array<int, int>, usos: list<array{id: int, nome: string, leva: int, paga: int, pecas: int, gratis: int, desconto: int}>}
     *                                                                                                                                         `linhas`: só as que mudaram, com o total novo em centavos
     */
    public function calcular(int $businessId, int $locationId, array $linhas): array
    {
        $saida = ['linhas' => [], 'usos' => []];
        $campanhas = $this->campanhas($businessId, $locationId);
        if ($campanhas === [] || $linhas === []) {
            return $saida;
        }
        $cadastro = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereIn('v.id', array_values(array_unique(array_column($linhas, 'variacao'))))
            ->get(['v.id', 'p.id as peca', 'p.brand_id as marca', 'p.category_id as categoria', 'p.sub_category_id as subcategoria'])->keyBy('id');

        while ($campanhas !== []) {
            $melhor = null;
            foreach ($campanhas as $n => $campanha) {
                $grupo = array_filter($linhas, fn (array $l) => $l['qtd'] > 0 && $this->entra($campanha, $cadastro->get($l['variacao'])));
                $r = $this->aplicar($campanha, $grupo);
                if ($r !== null && ($melhor === null || $r['desconto'] > $melhor['r']['desconto'])) {
                    $melhor = ['n' => $n, 'r' => $r];
                }
            }
            if ($melhor === null) {
                break;
            }
            $c = $campanhas[$melhor['n']];
            $saida['linhas'] += $melhor['r']['linhas'];
            $saida['usos'][] = ['id' => $c['id'], 'nome' => $c['nome'], 'leva' => $c['leva'], 'paga' => $c['paga'],
                'pecas' => $melhor['r']['pecas'], 'gratis' => $melhor['r']['gratis'], 'desconto' => $melhor['r']['desconto']];
            $linhas = array_diff_key($linhas, $melhor['r']['linhas']);
            unset($campanhas[$melhor['n']]);
        }

        return $saida;
    }

    /**
     * A melhor aplicação da campanha neste grupo, ou nulo quando não há desconto.
     *
     * @param  array{leva: int, paga: int, ...}  $campanha
     * @param  array<int, array{variacao: int, qtd: int, pago: int, cheio: int}>  $grupo
     * @return array{linhas: array<int, int>, pecas: int, gratis: int, desconto: int}|null
     */
    private function aplicar(array $campanha, array $grupo): ?array
    {
        $emPromocao = array_filter($grupo, fn (array $l) => $l['cheio'] > $l['pago']);
        $fora = array_diff_key($grupo, $emPromocao);
        $melhor = null;
        foreach ($this->escolhas($emPromocao) as $voltam) {
            // As que voltam ao preço cheio perdem a promoção: é o custo de entrar no grupo.
            $custo = 0;
            $valores = array_map(fn (array $l) => $l['pago'], $fora);
            foreach ($voltam as $i) {
                $valores[$i] = $grupo[$i]['cheio'];
                $custo += $grupo[$i]['cheio'] - $grupo[$i]['pago'];
            }
            $pecas = 0;
            foreach (array_keys($valores) as $i) {
                $pecas += $grupo[$i]['qtd'];
            }
            $gratis = intdiv($pecas, $campanha['leva']) * ($campanha['leva'] - $campanha['paga']);
            $deGraca = $gratis > 0 ? $this->maisBaratas($grupo, $valores, $gratis) : 0;
            if ($deGraca - $custo > ($melhor['desconto'] ?? 0)) {
                $melhor = ['valores' => $valores, 'deGraca' => $deGraca, 'pecas' => $pecas, 'gratis' => $gratis, 'desconto' => $deGraca - $custo];
            }
        }
        if ($melhor === null) {
            return null;
        }

        return ['linhas' => $this->ratear($melhor['valores'], $melhor['deGraca']), 'pecas' => $melhor['pecas'],
            'gratis' => $melhor['gratis'], 'desconto' => $melhor['desconto']];
    }

    /**
     * Quais linhas em promoção voltam ao preço cheio: todas as combinações, da que não mexe em nenhuma em diante.
     *
     * @param  array<int, array{variacao: int, qtd: int, pago: int, cheio: int}>  $emPromocao
     * @return iterable<list<int>>
     */
    private function escolhas(array $emPromocao): iterable
    {
        uasort($emPromocao, fn (array $a, array $b) => ($a['cheio'] - $a['pago']) / $a['qtd'] <=> ($b['cheio'] - $b['pago']) / $b['qtd']);
        $ids = array_keys($emPromocao);
        if (count($ids) > self::COMBINA_ATE) {
            for ($n = 0; $n <= count($ids); $n++) {
                yield array_slice($ids, 0, $n);
            }

            return;
        }
        for ($mascara = 0; $mascara < 2 ** count($ids); $mascara++) {
            yield array_values(array_filter($ids, fn (int $bit) => ($mascara >> $bit & 1) === 1, ARRAY_FILTER_USE_KEY));
        }
    }

    /**
     * Soma, em centavos, das `$quantas` peças mais baratas.
     *
     * @param  array<int, array{variacao: int, qtd: int, pago: int, cheio: int}>  $grupo
     * @param  array<int, int>  $valores  total de cada linha
     */
    private function maisBaratas(array $grupo, array $valores, int $quantas): int
    {
        $faixas = [];
        foreach ($valores as $i => $total) {
            array_push($faixas, ...self::porPeca($total, $grupo[$i]['qtd']));
        }
        usort($faixas, fn (array $a, array $b) => $a['centavos'] <=> $b['centavos']);
        $soma = 0;
        foreach ($faixas as $f) {
            $leva = min($quantas, $f['qtd']);
            $soma += $leva * $f['centavos'];
            $quantas -= $leva;
            if ($quantas <= 0) {
                break;
            }
        }

        return $soma;
    }

    /**
     * Reparte o desconto na proporção do valor de cada linha; o centavo que sobra vai para as maiores sobras da divisão.
     *
     * @param  array<int, int>  $valores
     * @return array<int, int> total pago de cada linha, em centavos
     */
    private function ratear(array $valores, int $desconto): array
    {
        $soma = array_sum($valores);
        $pago = [];
        $sobras = [];
        $falta = $desconto;
        foreach ($valores as $i => $v) {
            $parte = $soma > 0 ? intdiv($desconto * $v, $soma) : 0;
            $sobras[$i] = $soma > 0 ? ($desconto * $v) % $soma : 0;
            $pago[$i] = $v - $parte;
            $falta -= $parte;
        }
        arsort($sobras);
        foreach (array_keys($sobras) as $i) {
            if ($falta <= 0) {
                break;
            }
            if ($pago[$i] > 0) {
                $pago[$i]--;
                $falta--;
            }
        }

        return $pago;
    }

    /**
     * Um total em centavos dividido entre as peças, sem perder nem criar centavo: 200,00 em 3 = duas de 66,67 e uma de 66,66.
     *
     * @return list<array{qtd: int, centavos: int}>
     */
    public static function porPeca(int $total, int $qtd): array
    {
        $base = intdiv($total, $qtd);
        $comUmAMais = $total % $qtd;
        $faixas = $comUmAMais > 0 ? [['qtd' => $comUmAMais, 'centavos' => $base + 1]] : [];
        $faixas[] = ['qtd' => $qtd - $comUmAMais, 'centavos' => $base];

        return $faixas;
    }

    /** @param array{alvos: array<string, array<int, true>>, ...} $campanha */
    private function entra(array $campanha, ?object $peca): bool
    {
        if ($peca === null) {
            return false;
        }

        return isset($campanha['alvos']['peca'][(int) $peca->peca])
            || isset($campanha['alvos']['marca'][(int) $peca->marca])
            || isset($campanha['alvos']['categoria'][(int) $peca->categoria])
            || isset($campanha['alvos']['categoria'][(int) $peca->subcategoria]);
    }

    /** @return array<int, array{id: int, nome: string, leva: int, paga: int, alvos: array<string, array<int, true>>}> campanhas valendo agora nesta loja */
    private function campanhas(int $businessId, int $locationId): array
    {
        if ($locationId <= 0 || ! $this->ligada($businessId)) {
            return [];
        }
        $agora = now()->toDateTimeString();
        $linhas = DB::table('leve_pague_campanhas')->where('business_id', $businessId)->where('ativa', 1)
            ->where('inicio', '<=', $agora)->where('fim', '>=', $agora)
            ->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $locationId))
            ->whereColumn('paga', '<', 'leva')->where('paga', '>', 0)
            ->orderBy('id')->get(['id', 'nome', 'leva', 'paga']);
        $alvos = DB::table('leve_pague_alvos')->whereIn('campanha_id', $linhas->pluck('id'))->get(['campanha_id', 'tipo', 'alvo_id'])->groupBy('campanha_id');
        $saida = [];
        foreach ($linhas as $l) {
            $da = [];
            foreach ($alvos->get($l->id, collect()) as $a) {
                $da[(string) $a->tipo][(int) $a->alvo_id] = true;
            }
            $saida[(int) $l->id] = ['id' => (int) $l->id, 'nome' => (string) $l->nome, 'leva' => (int) $l->leva, 'paga' => (int) $l->paga, 'alvos' => $da];
        }

        return $saida;
    }
}
