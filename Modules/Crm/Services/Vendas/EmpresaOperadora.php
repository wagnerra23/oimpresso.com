<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

/**
 * Só a empresa que opera o sistema (`constants.operator_business_id`, a mesma fonte do suporte) pode ligar uma implantação à empresa
 * do cliente e ver se ela está usando. Para qualquer outra, a empresa do cliente não existe (ADR 0093).
 */
final class EmpresaOperadora
{
    public static function id(): int
    {
        return app(\App\Services\Support\SupportAccessService::class)->operatorBusinessId();
    }

    public static function e(int $businessId): bool
    {
        return $businessId > 0 && $businessId === self::id();
    }

    public static function exigir(int $businessId): void
    {
        abort_unless(self::e($businessId), 404);
    }
}
