<?php

declare(strict_types=1);

namespace App\Contracts\Ponto;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * O que o painel do dono e o plano de férias (app/Services/Gestao) leem do Ponto. O módulo implementa e
 * registra; sem ele vale Nulo\NinguemNoPonto. A seta fica módulo → núcleo (DependencyDirectionTest).
 *
 * Tier 0 (ADR 0093): toda consulta recebe o business_id explícito.
 */
interface PessoasNoPonto
{
    /** Situação do período de férias que ainda não fechou doze meses. */
    public const EM_AQUISICAO = 'em_aquisicao';

    /** @return list<array<string, mixed>> períodos de férias da pessoa; vazio se ela não bate ponto aqui */
    public function periodosDeFerias(int $businessId, int $userId, Carbon $hoje): array;

    /** @return list<array{user_id: int, vence: string, dias: ?int}> */
    public function feriasVencendo(int $businessId, Carbon $hoje): array;

    /**
     * Marcações por pessoa e dia da jornada.
     *
     * @param  array<int, ?int>  $escalas  id no ponto => escala
     * @return array<int, array<string, Collection<int, object{id: string, tipo: string, momento: \Carbon\CarbonImmutable}>>>
     */
    public function marcacoesPorDia(int $businessId, array $escalas, CarbonInterface $inicio, CarbonInterface $fim): array;
}
