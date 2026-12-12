<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Regra de conflito: cliente com OS atrasada não recebe cobrança (ADR 0496,
 * desenho "Como agrupa"). Lê o Quadro da Produção quando o módulo existe.
 *
 * O Quadro só traz o NOME do cliente, então o casamento é por nome normalizado.
 * Erro de casamento só pode PULAR uma cobrança, nunca criar uma — o lado seguro.
 * Sem o módulo, ou se ele falhar, ninguém é bloqueado e o ciclo segue.
 */
class OsAtrasadaBloqueio
{
    /** @return array<string, true> nomes normalizados de clientes com OS atrasada */
    public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
    {
        $classe = \Modules\Producao\Services\QuadroDaProducao::class;
        if ($businessId <= 0 || ! class_exists($classe)) {
            return [];
        }

        try {
            $cartoes = app($classe)->cartoes($businessId, $hoje);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $nomes = [];
        foreach ($cartoes as $c) {
            if (($c['atraso'] ?? null) === 'atrasada' && ! empty($c['cliente'])) {
                $nomes[self::normalizar((string) $c['cliente'])] = true;
            }
        }

        return $nomes;
    }

    public static function normalizar(string $nome): string
    {
        $n = mb_strtolower(trim($nome));

        return (string) preg_replace('/\s+/', ' ', $n);
    }
}
