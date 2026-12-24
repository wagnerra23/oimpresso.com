<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use App\Utils\TransactionUtil;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Fecha a comissão do mês: para cada vendedor, o percentual dele sobre o que foi RECEBIDO no mês, a mesma conta do relatório
 * de comissão, vira conta a pagar. Um mês por vendedor, uma vez só (US-FIN-100).
 */
final class ComissaoDoMes extends Rotina
{
    public function chave(): string
    {
        return 'comissao_do_mes';
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->subMonthNoOverflow()->format('Y-m')],
            ['nome' => 'vencimento', 'rotulo' => 'Pagar em', 'tipo' => 'data', 'obrigatorio' => true],
            ['nome' => 'plano', 'rotulo' => 'Plano de contas', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['despesa', 'custo'])],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $linhas = $this->conta($biz, $d);

        return $this->quadro(['Vendedor', 'Recebido no mês', 'Percentual', 'Comissão', 'Situação'], array_map(fn (array $l) => [$l['nome'], self::reais($l['base']), number_format($l['pct'], 2, ',', '.').'%',
            self::reais($l['comissao']), $l['feita'] ? 'Já lançada' : 'A lançar'], $linhas),
            [['Total a lançar', self::reais(array_sum(array_map(fn (array $l) => $l['feita'] ? 0 : $l['comissao'], $linhas)))]]);
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $novas = array_filter($this->conta($biz, $d), fn (array $l) => ! $l['feita']);
        if ($novas === []) {
            throw new \DomainException('Não há comissão a lançar neste mês.');
        }
        $venc = self::data($d, 'vencimento')->toDateString();
        foreach ($novas as $l) {
            $this->lancar($biz, 'pagar', $l['comissao'], $l['nome'], $venc, $quem, ['competencia_mes' => $d['mes'], 'plano_conta_id' => $this->planoDaEmpresa($biz, $d['plano'] ?? null),
                'origem_chave' => "comissao:{$l['id']}:{$d['mes']}", 'observacoes' => "Comissão de {$d['mes']}"]);
        }

        return count($novas)." comissão(ões) de {$d['mes']} lançada(s) a pagar.";
    }

    /** @return list<array{id: int, nome: string, pct: float, base: int, comissao: int, feita: bool}> */
    private function conta(int $biz, array $d): array
    {
        $mes = (string) ($d['mes'] ?? '');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            throw new \DomainException('Escolha o mês.');
        }
        $inicio = CarbonImmutable::parse($mes.'-01');
        if ($inicio->endOfMonth()->isFuture()) {
            throw new \DomainException('Só dá para fechar um mês que já terminou.');
        }
        self::data($d, 'vencimento');
        $feitas = DB::table('fin_titulos')->where('business_id', $biz)->where('origem_chave', 'like', "comissao:%:{$mes}")->where('status', '!=', 'cancelado')->pluck('origem_chave')->flip();
        $saida = [];
        foreach (DB::table('users')->where('business_id', $biz)->where('cmmsn_percent', '>', 0)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'cmmsn_percent']) as $u) {
            $base = self::centavos(app(TransactionUtil::class)->getTotalPaymentWithCommission($biz, $inicio->toDateString(), $inicio->endOfMonth()->toDateString(), null, (int) $u->id)['total_payment_with_commission']);
            $comissao = (int) round($base * (float) $u->cmmsn_percent / 100);
            if ($comissao > 0) {
                $saida[] = ['id' => (int) $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}"), 'pct' => (float) $u->cmmsn_percent, 'base' => $base, 'comissao' => $comissao,
                    'feita' => $feitas->has("comissao:{$u->id}:{$mes}")];
            }
        }

        return $saida;
    }
}
