<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\VendaMudou;
use App\Transaction;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Duas gravações disputaram a mesma linha e o banco desfez uma delas (UC-VNUM-03): impasse, espera longa ou, no MariaDB
 * 11.6.2 em diante, "Record has changed since last read" (erro 1020). Nada foi gravado: basta salvar de novo.
 *
 * Quem reconhece o erro é o próprio Laravel, a mesma lista que o `DB::transaction($fn, 3)` usa para repetir.
 */
final class GravacaoSimultanea
{
    public const MENSAGEM = 'Outra gravação aconteceu no mesmo instante e esta não foi gravada. Salve de novo.';

    /**
     * Abre a gravação e pega as travas dela, até três vezes se o banco desfizer nesse ponto. Quem pega as mesmas linhas na
     * ordem inversa (o recebimento do autoatendimento trava o saldo e depois o contador) causa impasse, e o banco derruba
     * quem gravou menos: a venda, que aqui ainda não gravou nada. Por isso repetir é seguro. Só travas aqui dentro, nada
     * que grave. Dentro de outra transação não repete: quem abriu a de fora decide.
     *
     * @param  callable(): mixed  $travas
     */
    public static function abrir(callable $travas): void
    {
        $solta = DB::transactionLevel() === 0;
        for ($vez = 1; ; $vez++) {
            DB::beginTransaction();
            try {
                $travas();

                return;
            } catch (Throwable $e) {
                if ($solta) {
                    DB::rollBack();
                }
                if (! $solta || $vez >= 3 || self::mensagemDe($e) === null) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Trava a venda que já foi lida e recusa se outra pessoa a gravou nesse meio-tempo (UC-VNUM-04). A
     * trava sozinha não basta: quem esperou a vez segue com a situação de antes, e o mesmo orçamento viraria venda duas vezes.
     */
    public static function travarLido(Transaction $lido): void
    {
        $agora = DB::table('transactions')->where('business_id', $lido->getRawOriginal('business_id'))->where('id', $lido->getKey())->lockForUpdate()->first(['status', 'updated_at']);
        if ($agora === null || $agora->status !== $lido->getRawOriginal('status') || (string) $agora->updated_at !== (string) $lido->getRawOriginal('updated_at')) {
            throw new VendaMudou();
        }
    }

    /** A mensagem para quem está na tela quando foi este o motivo; nula para qualquer outro erro. */
    public static function mensagemDe(Throwable $e): ?string
    {
        for ($causa = $e; $causa !== null; $causa = $causa->getPrevious()) {
            if ((new ConcurrencyErrorDetector())->causedByConcurrencyError($causa)) {
                return self::MENSAGEM;
            }
        }

        return null;
    }
}
