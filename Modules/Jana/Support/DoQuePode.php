<?php

declare(strict_types=1);

namespace Modules\Jana\Support;

use App\Services\Acesso\QuemMudaria;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Modules\Jana\Contracts\DeclaraPermissao;

/**
 * O que a Jana leva para a conversa respeita quem pergunta: os números da empresa e as consultas seguem
 * a mesma permissão das telas, na empresa que ligar a regra `conferir_jana`. Conversa sem pessoa (resumo gerado pelo sistema) não passa por aqui.
 */
final class DoQuePode
{
    public const AVISO = 'Esta pessoa não tem permissão para ver faturamento, recebimentos nem metas da empresa: se perguntar, diga que ela precisa pedir a permissão a quem administra e não dê número nem estimativa.';

    public static function contexto(ContextoNegocio $ctx, ?int $userId): ContextoNegocio
    {
        if (! self::vale($ctx->businessId, $userId) || self::pessoa((int) $userId, $ctx->businessId)?->canAny(QuemMudaria::NUMEROS_DA_EMPRESA)) {
            return $ctx;
        }

        return new ContextoNegocio(
            businessId: $ctx->businessId, businessName: $ctx->businessName, faturamento90d: [], clientesAtivos: 0,
            modulosAtivos: $ctx->modulosAtivos, metasAtivas: [], observacoes: self::AVISO,
        );
    }

    /**
     * Tira da conversa a consulta cujo dado a pessoa não abre nas telas.
     *
     * @template T
     *
     * @param  array<int, T>  $tools
     * @return array<int, T>
     */
    public static function consultas(array $tools, ?int $userId, int $businessId): array
    {
        if (! self::vale($businessId, $userId)) {
            return $tools;
        }
        $pessoa = self::pessoa((int) $userId, $businessId);

        return array_values(array_filter($tools, fn ($t): bool => ! $t instanceof DeclaraPermissao || (bool) $pessoa?->can($t->permission())));
    }

    /** Regra da empresa `conferir_jana`, desligada até ela ligar. */
    private static function vale(?int $businessId, ?int $userId): bool
    {
        return $businessId !== null && $userId !== null && $userId > 0 && app(RegrasDaEmpresa::class)->vale('conferir_jana', $businessId);
    }

    private static function pessoa(int $userId, ?int $businessId): ?User
    {
        return User::query()->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))->find($userId);
    }
}
