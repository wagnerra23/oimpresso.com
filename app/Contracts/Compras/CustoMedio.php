<?php

declare(strict_types=1);

namespace App\Contracts\Compras;

/**
 * Custo médio móvel por variação (US-PROD-024), visto pelo núcleo.
 *
 * O núcleo (`app/`) não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest).
 * Quem implementa é `Modules\Compras\Services\CustoMedioMovel`, ligado pelo ComprasServiceProvider.
 * Sem o módulo, a interface não está ligada: quem consome confere `app()->bound(CustoMedio::class)`.
 */
interface CustoMedio
{
    /** Ligado na instalação (`compras.custo_medio_movel`) ou na empresa (regra `custo_medio_movel`). Desligado: ninguém mostra custo médio. */
    public function ligado(?int $empresa = null): bool;

    /** O custo médio vigente num momento (imposto incluso, por unidade base), ou nulo se não havia. */
    public function noMomento(int $biz, int $variationId, string $momento): ?float;

    /** Refaz a conta pelo documento como ele está agora (compra recebida ou devolução ao fornecedor). @return list<array<string, mixed>> */
    public function sincronizar(int $transactionId, bool $soSeJaConta = false): array;

    /** Ao ligar de novo: o custo guardado parou no dia em que desligou, então recomeça do que há hoje nos lotes. @return int quantos mudaram */
    public function recomecar(int $biz): int;
}
