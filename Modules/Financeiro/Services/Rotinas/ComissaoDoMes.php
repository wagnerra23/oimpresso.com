<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use App\Utils\TransactionUtil;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;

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

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create', 'financeiro.contas_pagar.create'];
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

    /** @return list<array{id: int|string, nome: string, pct: float, base: int, comissao: int, feita: bool}> */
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
        $recursos = app(RecursosDoFinanceiro::class);
        $regra = $recursos->ligado($biz, 'comissao_por_faixa') ? $recursos->opcoes($biz, 'comissao_por_faixa') : [];
        $equipe = 0;
        $saida = [];
        foreach (DB::table('users')->where('business_id', $biz)->where('cmmsn_percent', '>', 0)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'cmmsn_percent']) as $u) {
            $base = self::centavos(app(TransactionUtil::class)->getTotalPaymentWithCommission($biz, $inicio->toDateString(), $inicio->endOfMonth()->toDateString(), null, (int) $u->id)['total_payment_with_commission']);
            $equipe += $base;
            $pct = $regra === [] ? (float) $u->cmmsn_percent : ComissaoPorFaixa::percentual($regra, $base);
            $comissao = (int) round($base * $pct / 100);
            if ($comissao > 0) {
                $saida[] = ['id' => (int) $u->id, 'nome' => trim("{$u->first_name} {$u->last_name}"), 'pct' => $pct, 'base' => $base, 'comissao' => $comissao,
                    'feita' => $feitas->has("comissao:{$u->id}:{$mes}")];
            }
        }

        $gerente = (int) ($regra['gerente'] ?? 0);
        $parte = (int) round($equipe * (float) ($regra['pct_gerente'] ?? 0) / 100);
        if ($gerente > 0 && $parte > 0) {
            $u = DB::table('users')->where('business_id', $biz)->where('id', $gerente)->first(['first_name', 'last_name']);
            // Chave própria: o gerente que também vende recebe as duas.
            $saida[] = ['id' => "g{$gerente}", 'nome' => trim("{$u?->first_name} {$u?->last_name}").' (gerente)', 'pct' => (float) $regra['pct_gerente'], 'base' => $equipe, 'comissao' => $parte,
                'feita' => $feitas->has("comissao:g{$gerente}:{$mes}")];
        }

        $parceiro = (int) ($regra['parceiro'] ?? 0);
        if ($parceiro > 0) {
            // O dinheiro que entrou dos clientes que ele indicou, já sem o que foi estornado.
            $base = self::centavos($this->dinheiro($biz, $inicio->toDateString(), $inicio->endOfMonth()->toDateString())->where('t.tipo', 'receber')->whereIn('t.cliente_id', (array) $regra['clientes'])->selectRaw(self::DINHEIRO.' AS v')->value('v'));
            $parte = (int) round($base * (float) $regra['pct_parceiro'] / 100);
            if ($parte > 0) {
                $p = $this->contatoDaEmpresa($biz, $parceiro);
                $saida[] = ['id' => "p{$parceiro}", 'nome' => trim((string) ($p->name ?: $p->supplier_business_name)).' (parceiro)', 'pct' => (float) $regra['pct_parceiro'], 'base' => $base, 'comissao' => $parte,
                    'feita' => $feitas->has("comissao:p{$parceiro}:{$mes}")];
            }
        }

        return $saida;
    }
}
