<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Services\Loja\CnpjDaLoja;
use Illuminate\Support\Facades\DB;

/**
 * UC-VSHOW-43 — quem é a empresa no alto do resumo da venda, do recibo de 80mm e do orçamento A4.
 *
 * Tudo vem do cadastro: nome da empresa e, da loja da venda, CNPJ (o da empresa quando a loja não tem o dela), inscrição,
 * endereço e contato. O que não está cadastrado volta nulo e a tela não imprime a linha: antes saíam endereço, telefone
 * e inscrição de exemplo, os mesmos para toda empresa.
 *
 * Tier 0 (ADR 0093): a empresa é sempre explícita e a loja só entra se for dela.
 */
final class EmpresaNoPapel
{
    /** @return array{nome: string, cnpj: ?string, ie: ?string, endereco: ?string, telefone: ?string, email: ?string, site: ?string} */
    public static function de(int $businessId, ?int $lojaId): array
    {
        $empresa = DB::table('business')->where('id', $businessId)->first(['name', 'tax_number_1']);
        $loja = $lojaId === null ? null : DB::table('business_locations')->where('business_id', $businessId)->where('id', $lojaId)->first();

        $cnpj = $loja === null ? null : ((new CnpjDaLoja())->todas($businessId)[(int) $loja->id]['cnpj'] ?? null);
        $cidade = self::junto([$loja->city ?? null, $loja->state ?? null], '/');

        return [
            'nome' => trim((string) ($empresa->name ?? '')),
            'cnpj' => $cnpj !== null ? CnpjDaLoja::escrito($cnpj) : self::texto($empresa->tax_number_1 ?? null),
            'ie' => self::texto($loja->inscricao_estadual ?? null),
            'endereco' => self::junto([$loja->landmark ?? null, $cidade, $loja->zip_code ?? null], ' · '),
            'telefone' => self::texto($loja->mobile ?? null) ?? self::texto($loja->alternate_number ?? null),
            'email' => self::texto($loja->email ?? null),
            'site' => self::texto($loja->website ?? null),
        ];
    }

    private static function texto(mixed $valor): ?string
    {
        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** @param array<int, mixed> $partes */
    private static function junto(array $partes, string $entre): ?string
    {
        return self::texto(implode($entre, array_filter(array_map(self::texto(...), $partes))));
    }
}
