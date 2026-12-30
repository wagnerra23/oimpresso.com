<?php

declare(strict_types=1);

namespace Modules\KB\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Regras de validação escopadas pela empresa da sessão (Tier 0 — ADR 0093).
 *
 * `exists:tabela,id` cru é GLOBAL: o validador consulta a tabela sem o global scope do
 * Eloquent, então aceita id de OUTRA empresa (grava FK pendurada cross-tenant e vira
 * oráculo de "esse id existe"). O `StoreKbEdgeRequest` já fechava isso para arestas;
 * esta classe estende o mesmo padrão aos outros pedidos do KB (categoria, subcategoria,
 * nó de passo de trilha, nó de correção da árvore de decisão, versão).
 *
 * Slug: as tabelas têm unique `(business_id, slug)` no banco; sem a regra aqui, slug
 * repetido estoura a unique e vira 500. E slug fora do formato das rotas
 * (`[A-Za-z0-9\-_]+`, ver Modules/KB/Http/routes.php) fica gravado e inalcançável.
 */
final class KbTenantRules
{
    /** Formato do slug criado na tela. Só ler e re-verificar aceitam também `:`, `/` e `.` (documento do git). */
    public const SLUG_REGEX = '/^[A-Za-z0-9\-_]+$/';

    public static function businessId(): int
    {
        return (int) (session('user.business_id') ?? session('business.id') ?? 0);
    }

    /** `exists` restrito às linhas da empresa da sessão. */
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)->where('business_id', self::businessId());
    }

    /**
     * Regras do slug opcional na criação. A unique conta linhas na lixeira de propósito:
     * a unique do banco também conta, e um slug de nó apagado ainda colide.
     *
     * @return array<int, mixed>
     */
    public static function slug(string $table, int $max): array
    {
        return [
            'nullable',
            'string',
            "max:{$max}",
            'regex:'.self::SLUG_REGEX,
            Rule::unique($table, 'slug')->where('business_id', self::businessId()),
        ];
    }

    /** @return array<string, string> */
    public static function slugMessages(): array
    {
        return [
            'slug.regex'  => 'O identificador (slug) só pode ter letras, números, hífen e sublinhado.',
            'slug.unique' => 'Já existe um item com este identificador (slug) nesta empresa.',
        ];
    }
}
