<?php

declare(strict_types=1);

namespace Modules\Ponto\Services;

use Illuminate\Support\Facades\Schema;

/**
 * O Ponto lê feriado e licença do HRM (`essentials_*`) direto nas Entities do Essentials.
 * A classe sempre autoloada (PSR-4), mas a TABELA pode não existir (instalação sem o
 * Essentials, ou migrations dele não rodadas). Sem esta guarda a apuração do dia lançava
 * QueryException e o dia inteiro ficava sem apurar (auditoria Ponto 2026-12-22, eixo 4).
 *
 * Sem a tabela, o Ponto apura sem feriado e sem licença: é o mesmo resultado de uma
 * empresa que não cadastrou nenhum, e a apuração segue.
 *
 * Resposta memorizada por instância (singleton no container): a apuração consulta por
 * colaborador × dia, e o schema não muda no meio de um request.
 */
class EssentialsDisponivel
{
    /** @var array<string, bool> */
    private array $cache = [];

    public function tem(string ...$tabelas): bool
    {
        foreach ($tabelas as $t) {
            if (! ($this->cache[$t] ??= Schema::hasTable($t))) {
                return false;
            }
        }

        return true;
    }
}
