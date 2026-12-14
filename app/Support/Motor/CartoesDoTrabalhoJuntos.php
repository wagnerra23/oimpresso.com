<?php

declare(strict_types=1);

namespace App\Support\Motor;

use App\Contracts\Motor\CartoesDoTrabalho;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Junta os cartões do gerente de vários trabalhos ligados numa lista só, para a tela do trabalho: a
 * gaveta da venda (a venda e as OS dela), a ficha da OS (a OS e a venda que a originou) e o orçamento
 * da gráfica (o orçamento e as OS dele). Propostas (esperando o dono) antes das aprovadas; dentro de
 * cada grupo, a ordem do motor e a ordem dos trabalhos pedidos. Um cartão que aparece por dois
 * trabalhos sai uma vez só. No máximo `$limite`.
 *
 * Só chama o contrato {@see CartoesDoTrabalho}: a empresa vem de quem chama (a sessão) e o contrato
 * já devolve vazio para quem não vê o motor.
 */
final class CartoesDoTrabalhoJuntos
{
    /** Cartões que uma tela do trabalho mostra no máximo, somando todos os trabalhos. */
    public const LIMITE = 5;

    /**
     * @param  list<array{0: string, 1: int}>  $trabalhos  pares [origem, id], o principal primeiro
     * @return list<array<string, mixed>>
     */
    public static function juntar(CartoesDoTrabalho $motor, int $businessId, Authenticatable $user, array $trabalhos, int $limite = self::LIMITE): array
    {
        $cartoes = [];
        foreach ($trabalhos as [$origem, $id]) {
            if (count($cartoes) >= $limite) {
                break;
            }
            foreach ($motor->cartoes($businessId, $user, $origem, $id) as $c) {
                $cartoes[(int) $c['id']] ??= $c;
            }
        }
        $lista = array_values($cartoes);

        // Propostas antes das aprovadas; usort é estável (PHP 8), então cada grupo guarda a ordem do motor.
        usort($lista, static fn (array $a, array $b): int => ($a['estado'] === 'proposta' ? 0 : 1) <=> ($b['estado'] === 'proposta' ? 0 : 1));

        return array_slice($lista, 0, $limite);
    }
}
