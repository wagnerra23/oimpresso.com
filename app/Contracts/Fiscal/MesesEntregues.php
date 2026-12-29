<?php

declare(strict_types=1);

namespace App\Contracts\Fiscal;

/**
 * Os meses cujo arquivo do SPED a empresa já entregou e guardou (US-FISCAL-028), vistos pelo núcleo.
 *
 * Quem implementa é `Modules\Fiscal\Services\Sped\MesesGuardados`, ligado pelo FiscalServiceProvider. Sem o módulo, a
 * interface não está ligada: quem consome confere `app()->bound(MesesEntregues::class)`.
 */
interface MesesEntregues
{
    /** @return list<string> `2026-10`, do mais antigo para o mais novo */
    public function daEmpresa(int $empresa): array;
}
