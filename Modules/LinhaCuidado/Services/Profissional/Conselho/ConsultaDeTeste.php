<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Profissional\Conselho;

use LogicException;
use Modules\LinhaCuidado\Contracts\ConsultaDoConselho;

/**
 * Driver falso para testes e E2E (US-LC-017). Nunca roda em produção. Responde `ativo`, a não ser
 * que o número esteja em `linhacuidado.conselho.teste_situacoes` (ex.: ['0000-SUSP' => 'suspenso']).
 * Não acessa rede.
 */
final class ConsultaDeTeste implements ConsultaDoConselho
{
    public function nome(): string
    {
        return 'teste';
    }

    public function consultar(string $conselho, string $numero, string $uf): ?array
    {
        if (app()->environment('production')) {
            throw new LogicException('A consulta de teste do conselho não roda em produção.');
        }
        $situacao = (string) (((array) config('linhacuidado.conselho.teste_situacoes', []))[$numero] ?? 'ativo');

        return ['situacao' => in_array($situacao, ['ativo', 'suspenso', 'cancelado', 'nao_encontrado'], true) ? $situacao : 'nao_encontrado', 'fonte' => 'teste://consulta-publica/'.strtolower($conselho)];
    }
}