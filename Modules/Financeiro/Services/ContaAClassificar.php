<?php

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;

/**
 * Conta "a classificar" do plano de contas — ADR 0482 D4.
 *
 * "Nenhum título nasce sem plano de contas." Título que chega sem plano vai para a conta
 * "a classificar" do tipo dele, e essa conta APARECE na DRE (DreService casa pelo prefixo
 * 3.1.01 / 5.1), nunca fica fora.
 *
 * Fonte única das duas contas: o `Titulo::creating` usa esta classe na criação, e o
 * `financeiro:backfill-plano-conta` usa a mesma para quem grava por `DB::table()` (importadores
 * e comandos de backfill, que não passam pelo model). Antes desta classe a regra morava só no
 * comando, que roda uma vez por semana: o título ficava fora da DRE até domingo.
 */
class ContaAClassificar
{
    public const CODIGO_RECEITA = '3.1.01.999';
    public const NOME_RECEITA = 'Vendas (a classificar)';
    public const CODIGO_DESPESA = '5.1.99.999';
    public const NOME_DESPESA = 'Despesas (a classificar)';

    /** @var array<string,int> cache por processo: "{biz}:{codigo}" => id */
    private static array $cache = [];

    /** Id da conta "a classificar" para o tipo do título ('receber' | 'pagar'), criando se faltar. */
    public static function idParaTitulo(int $businessId, string $tipoTitulo): ?int
    {
        if ($businessId <= 0) {
            return null;
        }

        return match ($tipoTitulo) {
            'receber' => self::garantir($businessId, self::CODIGO_RECEITA, self::NOME_RECEITA, 'receita', 'credito', '3.1.01'),
            'pagar' => self::garantir($businessId, self::CODIGO_DESPESA, self::NOME_DESPESA, 'despesa', 'debito', '5.1'),
            default => null,
        };
    }

    /** Id da conta se já existe, sem criar (dry-run do backfill). */
    public static function existente(int $businessId, string $codigo): ?int
    {
        $id = DB::table('fin_planos_conta')
            ->where('business_id', $businessId)
            ->where('codigo', $codigo)
            ->value('id');

        return $id ? (int) $id : null;
    }

    /** Cria a conta no plano da empresa se não existir. Idempotente. */
    public static function garantir(
        int $businessId,
        string $codigo,
        string $nome,
        string $tipo,
        string $natureza,
        string $parentCodigo,
    ): int {
        $chave = $businessId.':'.$codigo;
        if (isset(self::$cache[$chave])) {
            return self::$cache[$chave];
        }

        $id = self::existente($businessId, $codigo);

        if ($id === null) {
            $parentId = DB::table('fin_planos_conta')
                ->where('business_id', $businessId)
                ->where('codigo', $parentCodigo)
                ->value('id');

            $id = (int) DB::table('fin_planos_conta')->insertGetId([
                'business_id' => $businessId,
                'codigo' => $codigo,
                'nome' => $nome,
                'tipo' => $tipo,
                'nivel' => 4,
                'parent_id' => $parentId,
                'natureza' => $natureza,
                'aceita_lancamento' => true,
                'protegido' => false,
                'ativo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return self::$cache[$chave] = $id;
    }

    /** Testes que apagam o plano entre casos precisam esquecer o cache do processo. */
    public static function esquecer(): void
    {
        self::$cache = [];
    }
}
