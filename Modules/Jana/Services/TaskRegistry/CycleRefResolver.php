<?php

namespace Modules\Jana\Services\TaskRegistry;

use Modules\Jana\Entities\Mcp\McpCycle;

/**
 * Resolve a referência de cycle que as tools MCP recebem (ADR 0502):
 * id numérico, key (ex.: CYCLE-2026-W52) ou `current` (o cycle ativo).
 * A key é única só dentro do projeto, então key repetida em dois projetos
 * é recusada em vez de escolher um deles em silêncio.
 *
 * Fica fora do Model McpCycle de propósito: o Model é dívida grandfathered da
 * ADR 0093 (tabela de plataforma sem business_id) e alterá-lo acorda a dívida.
 */
class CycleRefResolver
{
    /**
     * @throws \RuntimeException quando não acha ou quando é ambíguo
     */
    public static function resolver(string $ref): McpCycle
    {
        $ref = trim($ref);
        if ($ref === '') {
            throw new \RuntimeException('Referência de cycle vazia.');
        }

        $query = McpCycle::query();
        if (strtolower($ref) === 'current') {
            $query->where('status', 'active');
        } elseif (ctype_digit($ref)) {
            $query->whereKey((int) $ref);
        } else {
            $query->where('key', strtoupper($ref));
        }

        $achados = $query->limit(2)->get();
        if ($achados->isEmpty()) {
            throw new \RuntimeException("Cycle '{$ref}' não encontrado.");
        }
        if ($achados->count() > 1) {
            throw new \RuntimeException("Cycle '{$ref}' é ambíguo (existe em mais de um projeto). Use o id numérico.");
        }

        return $achados->first();
    }
}
