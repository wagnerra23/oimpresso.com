<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use Illuminate\Support\Facades\DB;

/**
 * A vez de mexer numa coisa, guardada no banco (`GET_LOCK`): vale entre servidores e some sozinha se a conexão cair.
 * Pedir ANTES de abrir a transação: o que se lê depois já traz o que o anterior gravou. Fora do MySQL não há fila.
 */
final class Vez
{
    /**
     * @param  list<string>  $nomes  sempre na mesma ordem, para dois pedidos não se travarem
     * @return bool falso quando alguém segurou uma delas por mais tempo que a espera; nada fica preso
     */
    public function pegar(array $nomes, int $espera = 15): bool
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }
        foreach ($nomes as $i => $nome) {
            if ((int) DB::scalar('SELECT GET_LOCK(?, ?)', [$nome, $espera]) !== 1) {
                $this->soltar(array_slice($nomes, 0, $i));

                return false;
            }
        }

        return true;
    }

    /** @param list<string> $nomes */
    public function soltar(array $nomes): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (array_reverse($nomes) as $nome) {
            DB::scalar('SELECT RELEASE_LOCK(?)', [$nome]);
        }
    }

    /** Uma fila só para o que confere saldo de contrato, orçamento ou divisão antes de gravar. */
    public static function suprimentos(int $empresa): string
    {
        return "suprimentos:{$empresa}";
    }
}
