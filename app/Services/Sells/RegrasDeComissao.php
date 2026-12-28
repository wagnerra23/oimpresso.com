<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Business;
use App\Services\Loja\VendaDividida;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Como cada empresa conta a comissão. As escolhas nascem desligadas: publicar não muda o que
 * nenhum vendedor recebe. Quem liga é a empresa, no relatório Comissão por vendedor, vendo antes a
 * diferença no período.
 *
 * - `sem_desconto`: o desconto geral da venda sai da base (o desconto da linha já saía).
 * - `divide`: a venda com comissão dividida (`transactions.commission_split`) paga cada pessoa pela
 *   parte dela. Desligado, a venda inteira conta para o vendedor da venda.
 * - `meta_sem_devolucao`: o que o cliente devolveu não conta para a meta de venda.
 * - `meta_ultimo_dia`: a venda feita durante o último dia do mês conta para a meta. Desligado, só a da
 *   meia-noite dele conta, como sempre foi.
 *
 * Tier 0 (ADR 0093): lê pelo `business_id` recebido, não pela sessão.
 */
final class RegrasDeComissao
{
    public const CHAVES = ['sem_desconto', 'divide', 'meta_sem_devolucao', 'meta_ultimo_dia'];

    /** @return array{sem_desconto:bool, divide:bool, meta_sem_devolucao:bool, meta_ultimo_dia:bool} */
    public function daEmpresa(int $businessId): array
    {
        $gravado = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);
        $comissao = is_array($gravado) && is_array($gravado['comissao'] ?? null) ? $gravado['comissao'] : [];

        return self::normaliza($comissao);
    }

    /** @param array<string, mixed> $regras */
    public function salvar(int $businessId, array $regras): void
    {
        DB::transaction(function () use ($businessId, $regras) {
            $empresa = Business::whereKey($businessId)->lockForUpdate()->firstOrFail();
            $empresa->common_settings = ['comissao' => self::normaliza($regras)] + (array) $empresa->common_settings;
            $empresa->save();
        });
    }

    /** Parte da venda que sobra depois do desconto geral, de 0 a 1. `$t` = alias da venda. */
    public static function fatorDoDesconto(string $t): string
    {
        self::alias($t);

        return "GREATEST(0, 1 - IF({$t}.discount_type = 'percentage', COALESCE({$t}.discount_amount, 0) / 100,"
            . " IF({$t}.total_before_tax > 0, COALESCE({$t}.discount_amount, 0) / {$t}.total_before_tax, 0)))";
    }

    /**
     * Uma linha por pessoa que participa de cada venda da empresa: `venda_id`, `pessoa_id`, `parte`
     * (0 a 1). A soma das partes de uma venda é sempre 1. Para juntar com `joinSub`.
     *
     * Vale, nesta ordem: a venda dividida da loja (`VendaDividida`, com a chave dela ligada), a comissão
     * dividida da oficina (`$divide`) e, sem divisão, a venda inteira do vendedor.
     */
    public static function partes(int $businessId, bool $divide): Builder
    {
        $loja = VendaDividida::ligada($businessId);
        $base = fn () => DB::table('transactions')->where('business_id', $businessId)->where('type', 'sell')
            ->when($loja, fn ($q) => $q->whereNotExists(fn ($x) => $x->selectRaw('1')->from('loja_venda_vendedoras as vv')
                ->whereColumn('vv.transaction_id', 'transactions.id')->whereColumn('vv.business_id', 'transactions.business_id')));
        $partes = $base()->whereNotNull('commission_agent')
            ->selectRaw('id as venda_id, commission_agent as pessoa_id, 1 as parte');
        if ($divide) {
            $campo = fn (string $c) => "JSON_UNQUOTE(JSON_EXTRACT(commission_split, '$.{$c}'))";
            $temDivisao = "JSON_EXTRACT(commission_split, '$.mecanico_id') IS NOT NULL";
            $de = fn (string $papel) => $base()->whereRaw($temDivisao)->whereRaw("{$campo($papel . '_pct')} > 0")
                ->whereRaw("{$campo($papel . '_id')} REGEXP '^[0-9]+$'")
                ->selectRaw("id as venda_id, CAST({$campo($papel . '_id')} AS UNSIGNED) as pessoa_id, {$campo($papel . '_pct')} / 100 as parte");
            $partes->whereRaw("NOT COALESCE({$temDivisao}, 0)")->unionAll($de('mecanico'))->unionAll($de('balcao'));
        }
        if ($loja) {
            $partes->unionAll(DB::table('loja_venda_vendedoras')->where('business_id', $businessId)
                ->selectRaw('transaction_id as venda_id, user_id as pessoa_id, pct / 100 as parte'));
        }

        return $partes;
    }

    /**
     * Deixa na consulta só as vendas em que a pessoa tem parte e devolve o SQL dessa parte, de 0 a 1.
     *
     * @param  mixed  $query  Eloquent ou Query Builder, com a venda no alias `$t`
     */
    public static function soDaPessoa(mixed $query, string $t, int $businessId, int $userId, bool $divide): string
    {
        self::alias($t);
        if (! $divide && ! VendaDividida::ligada($businessId)) {
            $query->where("{$t}.commission_agent", $userId);

            return '1';
        }
        $query->joinSub(self::partes($businessId, $divide), 'pt', 'pt.venda_id', '=', "{$t}.id")->where('pt.pessoa_id', $userId);

        return 'pt.parte';
    }

    /** @return array{sem_desconto:bool, divide:bool, meta_sem_devolucao:bool, meta_ultimo_dia:bool} */
    private static function normaliza(array $r): array
    {
        return [
            'sem_desconto' => (bool) ($r['sem_desconto'] ?? false),
            'divide' => (bool) ($r['divide'] ?? false),
            'meta_sem_devolucao' => (bool) ($r['meta_sem_devolucao'] ?? false),
            'meta_ultimo_dia' => (bool) ($r['meta_ultimo_dia'] ?? false),
        ];
    }

    private static function alias(string $a): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $a) !== 1) {
            throw new \InvalidArgumentException('Alias inválido.');
        }
    }
}
