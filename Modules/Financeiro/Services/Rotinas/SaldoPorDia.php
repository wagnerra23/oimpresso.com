<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Movimento de cada dia de uma conta, com o saldo que passa de um dia para o outro (US-FIN-101). Lê o movimento de contas do núcleo. */
final class SaldoPorDia extends Consulta
{
    public function chave(): string
    {
        return 'saldo_diario';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'conta', 'rotulo' => 'Conta', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContas($biz)],
            ['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [, $de, $ate] = self::mesInteiro($d);
        $conta = DB::table('fin_contas_bancarias as c')->join('accounts as a', 'a.id', '=', 'c.account_id')->where('a.business_id', $biz)->where('c.id', $this->contaDaEmpresa($biz, $d['conta'] ?? 0))->value('a.id');
        $mov = fn () => DB::table('account_transactions')->where('account_id', $conta)->whereNull('deleted_at');
        $saldo = $inicial = self::centavos($mov()->where('operation_date', '<', $de.' 00:00:00')->sum(DB::raw("IF(type = 'credit', amount, -amount)")));
        $dias = $mov()->whereBetween('operation_date', [$de.' 00:00:00', $ate.' 23:59:59'])->groupByRaw('DATE(operation_date)')->orderByRaw('DATE(operation_date)')
            ->selectRaw("DATE(operation_date) AS dia, SUM(IF(type = 'credit', amount, 0)) AS entrou, SUM(IF(type = 'credit', 0, amount)) AS saiu")->get();
        $linhas = [];
        [$entrou, $saiu] = [0, 0];
        foreach ($dias as $x) {
            $abriu = $saldo;
            $saldo += self::centavos($x->entrou) - self::centavos($x->saiu);
            $entrou += self::centavos($x->entrou);
            $saiu += self::centavos($x->saiu);
            $linhas[] = [self::dia($x->dia), self::reais($abriu), self::reais(self::centavos($x->entrou)), self::reais(self::centavos($x->saiu)), self::reais($saldo)];
        }

        return $this->quadro(['Dia', 'Começou com', 'Entrou', 'Saiu', 'Terminou com'], $linhas, [['Saldo antes do mês', self::reais($inicial)], ['Entrou', self::reais($entrou)], ['Saiu', self::reais($saiu)], ['Saldo no fim', self::reais($saldo)]]);
    }
}
