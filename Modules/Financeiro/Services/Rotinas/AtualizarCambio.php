<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Collection;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\ContaAClassificar;

/**
 * Leva as contas em moeda para a cotação do dia (US-FIN-101). O valor já lançado não muda: a variação a mais vira uma conta
 * junto, no mesmo vencimento e no plano "Variação cambial"; a variação a menos abate a conta como desconto.
 */
final class AtualizarCambio extends Rotina
{
    public function chave(): string
    {
        return 'moeda';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function nome(): string
    {
        return 'Atualizar pela cotação';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'moeda', 'rotulo' => 'Moeda', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => ContaEmMoeda::moedas()], ['nome' => 'cotacao', 'rotulo' => 'Cotação em reais', 'tipo' => 'numero', 'obrigatorio' => true]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $contas = $this->conta($biz, $d);

        return $this->quadro(['Pessoa', 'Conta', 'Falta na moeda', 'Em reais hoje', 'Pela cotação', 'Variação'], $contas->map(fn (array $c) => [(string) $c['titulo']->cliente_descricao, (string) $c['titulo']->numero,
            $d['moeda'].' '.number_format($c['na_moeda'], 2, ',', '.'), self::reais($c['hoje']), self::reais($c['hoje'] + $c['dif']), self::reais($c['dif'])])->values()->all(), [['Variação total', self::reais($contas->sum('dif'))]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $cotacao = ContaEmMoeda::cotacao($d);
        $contas = $this->conta($biz, $d);
        foreach ($contas as $c) {
            $t = $c['titulo'];
            if ($c['dif'] > 0) {
                $receber = $t->tipo === 'receber';
                $this->lancar($biz, $t->tipo, $c['dif'], (string) $t->cliente_descricao, $t->vencimento->toDateString(), $quem, ['cliente_id' => $t->cliente_id, 'competencia_mes' => now()->format('Y-m'),
                    'observacoes' => "Variação da conta {$t->numero}", 'metadata' => ['variacao_de' => (int) $t->id],
                    'plano_conta_id' => $receber ? ContaAClassificar::garantir($biz, '3.2.99.901', 'Variação cambial ativa', 'receita', 'credito', '3.2') : ContaAClassificar::garantir($biz, '5.3.99.903', 'Variação cambial', 'despesa', 'debito', '5.3')]);
            } elseif ($c['dif'] < 0) {
                $resta = -$c['dif'];
                foreach ([...$c['complementos'], $t] as $x) { // primeiro desfaz a variação que tinha subido
                    $parte = min($resta, self::centavos($x->valor_aberto));
                    if ($parte > 0) {
                        $this->abater($x, $parte, 'desconto', 'Variação cambial: cotação '.number_format($cotacao, 4, ',', '.'), $quem);
                        $resta -= $parte;
                    }
                }
            }
            $t->metadata = ['cotacao' => $cotacao] + (array) $t->metadata;
            $t->save();
        }

        return $contas->count().' conta(s) na cotação '.number_format($cotacao, 4, ',', '.').'. Variação: '.self::reais($contas->sum('dif')).'.';
    }

    /** @return Collection<int, array{titulo: Titulo, complementos: array<int, Titulo>, na_moeda: float, hoje: int, dif: int}> */
    private function conta(int $biz, array $d): Collection
    {
        $nova = ContaEmMoeda::cotacao($d);
        $abertas = Titulo::query()->where('business_id', $biz)->whereIn('status', ['aberto', 'parcial'])->where('valor_aberto', '>=', 0.01)->where('metadata->moeda', (string) ($d['moeda'] ?? ''))->orderBy('id')->lockForUpdate()->get();
        if ($abertas->isEmpty()) {
            throw new \DomainException('Não há conta em aberto nesta moeda.');
        }
        $complementos = Titulo::query()->where('business_id', $biz)->whereIn('status', ['aberto', 'parcial'])->whereIn('metadata->variacao_de', $abertas->pluck('id'))->lockForUpdate()->get()->groupBy(fn (Titulo $t) => (int) $t->metadata['variacao_de']);

        return $abertas->toBase()->map(function (Titulo $t) use ($nova, $complementos): array {
            /** @var array<int, Titulo> $juntos */
            $juntos = $complementos->get((int) $t->id)?->all() ?? [];
            $hoje = self::centavos($t->valor_aberto) + array_sum(array_map(fn (Titulo $c) => self::centavos($c->valor_aberto), $juntos));
            $naMoeda = $hoje / 100 / (float) $t->metadata['cotacao'];

            return ['titulo' => $t, 'complementos' => $juntos, 'na_moeda' => $naMoeda, 'hoje' => $hoje, 'dif' => (int) round($naMoeda * $nova * 100) - $hoje];
        });
    }
}
