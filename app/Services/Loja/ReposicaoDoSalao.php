<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * O tamanho que está no depósito da loja e não no salão (caso G03, chave `reposicao_do_salao`, UC-VLOJ-445 a 447).
 *
 * O saldo da loja continua um só. Aqui se guarda quantas peças foram vistas no salão; as vendas desde então saem dessa
 * conta sozinhas, porque a cliente leva do salão:
 *   no salão agora = o que foi levado ou contado − o que vendeu depois, nunca acima do saldo da loja nem abaixo de zero;
 *   no depósito    = saldo da loja − no salão;
 *   repor          = o que falta para o ideal do tamanho, até o que há no depósito.
 * Nada aqui muda estoque. O ideal é o valor da chave (quantas peças de cada tamanho expor) ou o da própria peça.
 *
 * Tier 0: empresa e loja sempre recebidas.
 */
final class ReposicaoDoSalao
{
    public const CHAVE = 'reposicao_do_salao';

    private const LIMITE = 200;

    public function __construct(private readonly RegrasDaLoja $regras) {}

    public function idealPadrao(int $biz): int
    {
        return max(1, (int) $this->regras->valor($biz, self::CHAVE));
    }

    /**
     * O que levar do depósito para o salão: primeiro o tamanho que não tem nenhum exposto e o que mais vende.
     *
     * @return array{pecas: list<array<string, mixed>>, faltam: int}
     */
    public function lista(int $biz, int $loja, string $busca = '', bool $soRepor = true): array
    {
        $padrao = $this->idealPadrao($biz);
        $vendeu = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('t.location_id', $loja)
            ->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subDays(30))->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity - l.quantity_returned) as q');
        $linhas = $this->base($biz, $loja)->leftJoinSub($vendeu, 'm', 'm.variation_id', '=', 'v.id')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', "%{$busca}%")->orWhere('v.sub_sku', 'like', "{$busca}%")->orWhere('v.ean', $busca)))
            ->addSelect(['p.name', 'p.type', 'v.name as grade', 'v.sub_sku', DB::raw('COALESCE(m.q, 0) as vendeu')])->orderBy('p.name')->orderBy('v.id')->get();
        $pecas = [];
        foreach ($linhas as $l) {
            $x = $this->conta($l, $padrao);
            if (! $soRepor || $x['repor'] > 0) {
                $pecas[] = ['variation_id' => (int) $l->id, 'nome' => trim($l->name.' '.($l->type === 'variable' ? $l->grade : '')), 'sku' => (string) $l->sub_sku, 'vendeu' => (float) $l->vendeu] + $x;
            }
        }
        usort($pecas, fn ($a, $b) => [$a['salao'] > 0, -$a['vendeu'], $a['nome']] <=> [$b['salao'] > 0, -$b['vendeu'], $b['nome']]);

        return ['pecas' => array_slice($pecas, 0, self::LIMITE), 'faltam' => max(0, count($pecas) - self::LIMITE)];
    }

    /** Levou `$quantidade` do depósito para o salão. */
    public function levar(int $biz, int $loja, int $variacao, float $quantidade, int $userId): void
    {
        $this->gravar($biz, $loja, $variacao, $userId, function (array $x) use ($quantidade) {
            if ($quantidade > $x['deposito'] + 0.00001) {
                throw new LojaException('O depósito tem '.MovimentoEntreLojas::qtd($x['deposito']).' desta peça. Se achou mais, conte o salão ou confira o estoque.');
            }

            return ['no_salao' => $x['salao'] + $quantidade];
        });
    }

    /** Contou o salão: vale o que foi visto. */
    public function contar(int $biz, int $loja, int $variacao, float $noSalao, ?int $ideal, int $userId): void
    {
        $this->gravar($biz, $loja, $variacao, $userId, function (array $x) use ($noSalao, $ideal) {
            if ($noSalao > $x['saldo'] + 0.00001) {
                throw new LojaException('O estoque da loja diz '.MovimentoEntreLojas::qtd($x['saldo']).' e você contou mais no salão. Acerte primeiro o estoque, na contagem.');
            }

            return ['no_salao' => $noSalao, 'ideal' => $ideal];
        });
    }

    /** @param  callable(array{saldo: float, salao: float, deposito: float, ideal: int, repor: float}): array<string, mixed>  $novo */
    private function gravar(int $biz, int $loja, int $variacao, int $userId, callable $novo): void
    {
        DB::transaction(function () use ($biz, $loja, $variacao, $userId, $novo) {
            abort_unless(DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('v.id', $variacao)->exists(), 404);
            DB::table('loja_salao')->insertOrIgnore(['business_id' => $biz, 'location_id' => $loja, 'variation_id' => $variacao, 'created_at' => now(), 'updated_at' => now()]);
            // Trava a linha: dois celulares levando a mesma peça somam, não se apagam.
            DB::table('loja_salao')->where('location_id', $loja)->where('variation_id', $variacao)->lockForUpdate()->value('id');
            $l = $this->base($biz, $loja)->where('v.id', $variacao)->first() ?? throw new LojaException('Esta peça não tem estoque nesta loja.');
            DB::table('loja_salao')->where('location_id', $loja)->where('variation_id', $variacao)->update($novo($this->conta($l, $this->idealPadrao($biz)))
                + ['ultima_venda_id' => (int) DB::table('transactions')->where('business_id', $biz)->where('location_id', $loja)->where('type', 'sell')->max('id'), 'updated_by' => $userId, 'updated_at' => now()]);
        });
    }

    /** Peças com saldo na loja, com o que já foi exposto e o que vendeu depois disso. */
    private function base(int $biz, int $loja): \Illuminate\Database\Query\Builder
    {
        $depois = '(SELECT COALESCE(SUM(l.quantity - l.quantity_returned), 0) FROM transaction_sell_lines l JOIN transactions t ON t.id = l.transaction_id'
            ." WHERE t.business_id = p.business_id AND t.location_id = d.location_id AND t.type = 'sell' AND t.status = 'final' AND l.variation_id = v.id AND t.id > s.ultima_venda_id)";

        return DB::table('variation_location_details as d')->join('variations as v', 'v.id', '=', 'd.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('loja_salao as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->on('s.location_id', '=', 'd.location_id'))
            ->where('p.business_id', $biz)->where('d.location_id', $loja)->where('d.qty_available', '>', 0)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->where('p.type', '<>', 'combo')
            ->select(['v.id', 'd.qty_available as saldo', 's.no_salao', 's.ideal', DB::raw("IF(s.id IS NULL, 0, {$depois}) as vendeu_depois")]);
    }

    /** @return array{saldo: float, salao: float, deposito: float, ideal: int, repor: float} */
    private function conta(object $l, int $padrao): array
    {
        $saldo = (float) $l->saldo;
        $salao = round(min($saldo, max(0.0, (float) $l->no_salao - (float) $l->vendeu_depois)), 4);
        $ideal = $l->ideal === null ? $padrao : (int) $l->ideal;

        return ['saldo' => $saldo, 'salao' => $salao, 'deposito' => round($saldo - $salao, 4), 'ideal' => $ideal, 'repor' => round(min(max(0.0, $ideal - $salao), $saldo - $salao), 4)];
    }
}
