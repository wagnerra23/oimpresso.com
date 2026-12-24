<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\AccountTransaction;
use Illuminate\Support\Facades\DB;

/** Dinheiro que muda de lugar sem ser receita nem despesa, gravado no movimento de contas do núcleo, que faz o saldo (US-FIN-100). */
final class MovimentoDeConta
{
    /** @param int $centavos positivo entra, negativo sai */
    public static function gravar(int $biz, int $contaBancariaId, int $centavos, string $data, string $nota, int $userId): int
    {
        $conta = DB::table('fin_contas_bancarias as c')->join('accounts as a', 'a.id', '=', 'c.account_id')->where('c.business_id', $biz)->where('a.business_id', $biz)
            ->where('c.id', $contaBancariaId)->value('a.id') ?? throw new \DomainException('Escolha a conta bancária.');

        /** @var AccountTransaction $mov */
        $mov = AccountTransaction::createAccountTransaction(['amount' => abs($centavos) / 100, 'account_id' => $conta, 'type' => $centavos >= 0 ? 'credit' : 'debit',
            'sub_type' => 'deposit', 'operation_date' => $data.' 12:00:00', 'created_by' => $userId, 'note' => $nota]);

        return (int) $mov->id;
    }
}
