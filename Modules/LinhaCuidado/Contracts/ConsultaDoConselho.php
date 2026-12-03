<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Contracts;

/**
 * Consulta pública do registro profissional no conselho (US-LC-017 · ADR 0472). Uma implementação
 * por fonte; a escolhida vem de `linhacuidado.conselho.driver`.
 *
 * O driver só CONSULTA: quem grava a situação, a data e a fonte é
 * {@see \Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho}. Nos testes o driver é
 * trocado por um falso: teste nunca acessa site de conselho.
 */
interface ConsultaDoConselho
{
    /** Nome curto do driver, gravado em `conferido_via`. */
    public function nome(): string;

    /**
     * Situação do registro na consulta pública, ou null quando este driver não confere sozinho
     * (a conferência fica para uma pessoa, com a fonte informada).
     *
     * @return array{situacao: 'ativo'|'suspenso'|'cancelado'|'nao_encontrado', fonte: string}|null
     */
    public function consultar(string $conselho, string $numero, string $uf): ?array;
}