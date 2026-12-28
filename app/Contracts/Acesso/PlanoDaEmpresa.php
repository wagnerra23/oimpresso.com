<?php

declare(strict_types=1);

namespace App\Contracts\Acesso;

/** O plano da empresa, para o núcleo perguntar sem conhecer o módulo que guarda a assinatura. Só lê. */
interface PlanoDaEmpresa
{
    /** @return array<int, array{rotulo: string, usado: int, teto: int, pct: int}> */
    public function limites(int $businessId): array;

    /** @return array{tom: string, titulo: string, detalhe: string}|null */
    public function aviso(int $businessId): ?array;

    /** Tem plano, teste ou período pago valendo hoje. */
    public function temPlano(int $businessId): bool;

    /** Plano vencido, com a regra ligada pela plataforma: a empresa lê tudo e não grava. */
    public function somenteLeitura(int $businessId): bool;
}
