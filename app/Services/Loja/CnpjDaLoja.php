<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Support\BR\Cnpj;
use Illuminate\Support\Facades\DB;

/**
 * De que CNPJ é cada loja: o dela (`business_locations.cnpj`, no cadastro da loja) ou, sem CNPJ próprio, o da empresa, que é como a nota
 * sai (`NfeService::resolverEmitente`). A mesma raiz (8 primeiros) é o mesmo titular.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class CnpjDaLoja
{
    /** @return array<int, array{nome: string, cnpj: ?string}> loja => nome e CNPJ sem máscara; nulo = nem a loja nem a empresa têm */
    public function todas(int $biz): array
    {
        $empresa = self::limpo(DB::table('business')->where('id', $biz)->value('cnpj'));

        return DB::table('business_locations')->where('business_id', $biz)->orderBy('name')->get(['id', 'name', 'cnpj'])
            ->mapWithKeys(fn (object $l) => [(int) $l->id => ['nome' => (string) $l->name, 'cnpj' => self::limpo($l->cnpj) ?? $empresa]])->all();
    }

    public static function mesmoTitular(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && substr($a, 0, 8) === substr($b, 0, 8);
    }

    public static function escrito(?string $cnpj): string
    {
        return $cnpj === null ? 'sem CNPJ' : (string) preg_replace('/^(.{2})(.{3})(.{3})(.{4})(.{2})$/', '$1.$2.$3/$4-$5', $cnpj);
    }

    private static function limpo(mixed $cnpj): ?string
    {
        return Cnpj::valido((string) $cnpj) ? Cnpj::normalizar((string) $cnpj) : null;
    }
}
