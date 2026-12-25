<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Conta a pagar bem acima do que se costuma pagar à mesma pessoa (US-FIN-101). Compara com a mediana, que um valor fora não puxa. */
final class GastoForaDoNormal extends Consulta
{
    public function chave(): string
    {
        return 'gasto_fora';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'acima', 'rotulo' => 'Avisar a partir de quanto acima (%)', 'tipo' => 'numero', 'padrao' => 50, 'obrigatorio' => true],
            ['nome' => 'dias', 'rotulo' => 'Contas lançadas nos últimos dias', 'tipo' => 'numero', 'padrao' => 60, 'obrigatorio' => true]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$acima, $dias] = [(float) ($d['acima'] ?? 0), (int) ($d['dias'] ?? 0)];
        if ($acima < 5 || $dias < 1 || $dias > 366) {
            throw new \DomainException('Use ao menos 5% e de 1 a 366 dias.');
        }
        $contas = DB::table('fin_titulos')->where('business_id', $biz)->where('tipo', 'pagar')->where('status', '!=', 'cancelado')->whereNull('deleted_at')->whereNull('titulo_pai_id')
            ->where('emissao', '>=', now()->subMonthsNoOverflow(18)->toDateString())->whereNotNull('cliente_descricao')->orderBy('emissao')->orderBy('id')
            ->get(['numero', 'cliente_descricao', 'valor_total', 'emissao', 'vencimento']);
        $corte = now()->subDays($dias)->toDateString();
        $linhas = [];
        foreach ($contas->groupBy(fn ($c) => mb_strtolower(trim($c->cliente_descricao))) as $dela) {
            $antes = [];
            foreach ($dela as $c) {
                $valor = self::centavos($c->valor_total);
                if (count($antes) >= 3 && $c->emissao >= $corte) {
                    sort($antes);
                    $n = count($antes);
                    $mediana = (int) round(($antes[intdiv($n - 1, 2)] + $antes[intdiv($n, 2)]) / 2);
                    if ($mediana > 0 && $valor > $mediana * (1 + $acima / 100)) {
                        $linhas[] = [$c->cliente_descricao, (string) $c->numero, self::dia($c->vencimento), self::reais($valor), self::reais($mediana), number_format(($valor / $mediana - 1) * 100, 0, ',', '.').'% acima'];
                    }
                }
                $antes[] = $valor;
            }
        }

        return $this->quadro(['Pessoa', 'Conta', 'Vence em', 'Valor', 'Costuma ser', 'Diferença'], $linhas, [['Contas para olhar', (string) count($linhas)]], ['Só entra quem já tinha ao menos três contas antes.']);
    }
}
