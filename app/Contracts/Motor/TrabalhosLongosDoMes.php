<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

use Carbon\CarbonInterface;

/**
 * Quantos trabalhos longos (levantamentos, relatórios e listas que o gerente da Forja toca num job)
 * a empresa pediu desde uma data. A Jana usa em Ajustes › Plano para mostrar o uso contra a
 * franquia do Pro (UC-JUNICA-49).
 *
 * - SÓ LEITURA: nunca cria, muda nem bloqueia trabalho.
 * - SÓ A PRÓPRIA EMPRESA: `businessId` vem do chamador (a sessão), e entra na consulta (ADR 0093).
 * - Conta os pedidos, em qualquer estado (cancelado e parado também contam: o trabalho começou).
 *
 * A Forja implementa e registra no próprio ServiceProvider. Sem ela, vale
 * {@see Nulo\SemTrabalhosLongosDoMes}: nenhum trabalho longo existe, então zero.
 */
interface TrabalhosLongosDoMes
{
    public function quantos(int $businessId, CarbonInterface $desde): int;
}
