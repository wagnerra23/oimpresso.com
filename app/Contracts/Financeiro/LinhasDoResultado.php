<?php

declare(strict_types=1);

namespace App\Contracts\Financeiro;

/**
 * Linha que outra área põe no resultado do mês sem o Financeiro conhecer quem é (US-FIN-105): a provisão de férias e
 * décimo terceiro, por exemplo. Quem implementa registra com `$this->app->tag([Classe::class], LinhasDoResultado::TAG)` e
 * devolve vazio quando a função dela está desligada na empresa.
 */
interface LinhasDoResultado
{
    public const TAG = 'financeiro.linhas-do-resultado';

    /**
     * @param  list<string>  $meses  'aaaa-mm'
     * @return list<array{mes: string, nome: string, linha: 'custos'|'despesas', centavos: int}> custo positivo
     */
    public function doPeriodo(int $businessId, array $meses): array;
}
