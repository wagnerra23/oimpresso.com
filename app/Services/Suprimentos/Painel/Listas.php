<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Painel;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Pedaços de consulta e opções de escolha que os controles repetem. */
final class Listas
{
    /** Nome do produto com a variação. */
    public static function produto(string $p = 'p', string $v = 'v'): string
    {
        return "IF({$p}.type = 'variable', CONCAT({$p}.name, ' ', {$v}.name), {$p}.name)";
    }

    /** Nome de quem fez. */
    public static function pessoa(string $u = 'u'): string
    {
        return "TRIM(CONCAT(COALESCE({$u}.first_name, ''), ' ', COALESCE({$u}.last_name, '')))";
    }

    /** Junta variação, produto e unidade, já presos à empresa. */
    public static function comProduto(Builder $q, int $empresa, string $coluna): Builder
    {
        return $q->join('variations as v', 'v.id', '=', $coluna)->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('units as un', 'un.id', '=', 'p.unit_id')->where('p.business_id', $empresa);
    }

    /** Nome de cada variação da empresa. @param list<int> $ids @return array<int, string> */
    public static function nomes(int $empresa, array $ids): array
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->whereIn('v.id', array_unique($ids))
            ->selectRaw('v.id, '.self::produto().' as nome')->pluck('nome', 'id')->all();
    }

    /** @return array<int, string> */
    public static function centros(int $empresa): array
    {
        return DB::table('fin_centros_custo')->where('business_id', $empresa)->where('ativo', 1)->whereNull('deleted_at')->orderBy('nome')->pluck('nome', 'id')->all();
    }

    /** @return array<int, string> */
    public static function categorias(int $empresa): array
    {
        return DB::table('categories')->where('business_id', $empresa)->where('category_type', 'product')->where('parent_id', 0)->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public static function pessoas(int $empresa): array
    {
        return DB::table('users as u')->where('business_id', $empresa)->where('allow_login', 1)->whereNull('deleted_at')->orderBy('first_name')
            ->selectRaw('u.id, '.self::pessoa().' as nome')->pluck('nome', 'id')->all();
    }

    /** Documentos recentes para escolher numa lista. @param list<string> $situacoes @return array<int, string> */
    public static function documentos(Contexto $c, string $tipo, array $situacoes): array
    {
        return DB::table('transactions as t')->leftJoin('contacts as f', 'f.id', '=', 't.contact_id')->where('t.business_id', $c->empresa)->where('t.type', $tipo)
            ->whereIn('t.status', $situacoes)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByDesc('t.transaction_date')->limit(200)
            ->selectRaw("t.id, CONCAT(COALESCE(t.ref_no, t.invoice_no, t.id), IF(COALESCE(f.supplier_business_name, f.name, '') = '', '', CONCAT(' · ', COALESCE(NULLIF(f.supplier_business_name, ''), f.name)))) as nome")
            ->pluck('nome', 'id')->all();
    }

    public static function br(float|string|null $n, int $casas = 4): string
    {
        $t = number_format((float) $n, $casas, ',', '.');

        return $casas > 2 ? rtrim(rtrim($t, '0'), ',') : $t;
    }
}
