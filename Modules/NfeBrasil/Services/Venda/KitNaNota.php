<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;

/**
 * O kit (`products.type = combo`) na nota: só o kit (R-NFE-051) ou as peças dele (R-NFE-052).
 *
 * A venda guarda a linha do kit e, para o estoque, uma linha por peça (`children_type = combo`), que repete o mesmo
 * dinheiro. A nota leva um lado ou o outro, nunca os dois. Quem escolhe: o cadastro do kit (`products.kit_na_nota`);
 * sem escolha nele, a empresa (função `kit_em_pecas`, desligada = só o kit).
 *
 * REGRA MESTRE de valor — em peças, o valor da linha do kit (quantidade × preço, em centavos) é repartido pelo peso de
 * cada peça na venda (maior resto): a soma das peças é o valor do kit, centavo a centavo. O preço unitário é o valor
 * repartido ÷ quantidade, com 10 casas. O kit continua inteiro na nota quando alguma peça ficaria sem valor (a NF-e não
 * aceita item zerado, e peça que some da nota é mercadoria sem documento) ou quando o contador decidiu o próprio kit
 * como serviço.
 *
 * A nota emitida em peças guarda os kits em `metadata.kits`: a devolução e a consulta leem dali, não da configuração
 * de hoje.
 */
final class KitNaNota
{
    public const FUNCAO = 'kit_em_pecas';

    public const KIT = 'kit';

    public const PECAS = 'pecas';

    /**
     * As linhas da venda que são item da nota, na ordem da venda.
     *
     * @param  list<array<string,mixed>> $linhas todas as linhas da venda, com `sell_line_id`, `product_id`, `quantidade` e `valor_unitario`
     * @param  array<int|string,string>|null $emPecas linha do kit => 'pecas', como a nota já emitida guardou; null = a escolha de hoje
     * @return array{linhas:list<array<string,mixed>>, kits:array<int,string>} `kits`: só os que saíram em peças
     */
    public static function daVenda(int $businessId, int $transactionId, array $linhas, ?array $emPecas = null): array
    {
        $paiDaPeca = $linhas === [] ? [] : self::paiDeCadaPeca($transactionId);
        if ($paiDaPeca === []) {
            return ['linhas' => $linhas, 'kits' => []];
        }

        $porId = array_column($linhas, null, 'sell_line_id');
        $kits = array_values(array_intersect(array_unique(array_values($paiDaPeca)), array_keys($porId)));
        $modos = $emPecas ?? self::modoDeCadaKit($businessId, array_map(fn (int $k): int => (int) $porId[$k]['product_id'], array_combine($kits, $kits)));

        $abertos = [];
        $repartidas = [];
        foreach ($kits as $kit) {
            if (($modos[$kit] ?? self::KIT) !== self::PECAS) {
                continue;
            }
            $pecas = array_values(array_intersect_key($porId, array_filter($paiDaPeca, fn (int $pai): bool => $pai === $kit)));
            $repartida = self::repartir($porId[$kit], $pecas);
            if ($repartida !== null) {
                $abertos[$kit] = self::PECAS;
                $repartidas += array_column($repartida, null, 'sell_line_id');
            }
        }

        $saida = [];
        foreach ($linhas as $l) {
            $id = $l['sell_line_id'];
            if (isset($repartidas[$id])) {
                $saida[] = $repartidas[$id];
            } elseif (! isset($abertos[$id]) && ! isset($paiDaPeca[$id])) {
                $saida[] = $l;
            }
        }

        return ['linhas' => $saida, 'kits' => $abertos];
    }

    /**
     * As peças com o valor do kit repartido, ou null quando alguma ficaria sem valor.
     *
     * @param  array<string,mixed> $kit
     * @param  list<array<string,mixed>> $pecas
     * @return list<array<string,mixed>>|null
     */
    public static function repartir(array $kit, array $pecas): ?array
    {
        $pesos = array_map(self::centavos(...), $pecas);
        if ($pesos === [] || min($pesos) <= 0) {
            return null;
        }
        $partes = self::ratear(self::centavos($kit), $pesos);
        if (min($partes) <= 0) {
            return null;
        }

        return array_map(
            fn (array $p, int $cent): array => ['valor_unitario' => round($cent / 100 / (float) $p['quantidade'], 10)] + $p,
            $pecas, $partes,
        );
    }

    /**
     * Reparte centavos pelo peso de cada parte (maior resto; no empate, a primeira). Soma exata.
     *
     * @param  non-empty-list<int> $pesos soma maior que zero
     * @return list<int>
     */
    public static function ratear(int $centavos, array $pesos): array
    {
        $soma = array_sum($pesos);
        $partes = array_map(fn (int $p): int => intdiv($centavos * $p, $soma), $pesos);
        $restos = array_map(fn (int $p): int => ($centavos * $p) % $soma, $pesos);
        arsort($restos);
        foreach (array_slice(array_keys($restos), 0, $centavos - array_sum($partes)) as $i) {
            $partes[$i]++;
        }

        return $partes;
    }

    /**
     * O modo de cada kit, pela escolha de hoje: a do cadastro do kit; sem ela, a da empresa.
     *
     * @param  array<int,int> $produtoDoKit chave qualquer => product_id do kit
     * @return array<int,string> a mesma chave => 'kit' ou 'pecas'
     */
    public static function modoDeCadaKit(int $businessId, array $produtoDoKit): array
    {
        if ($produtoDoKit === []) {
            return [];
        }
        $ids = array_values(array_unique($produtoDoKit));
        $doCadastro = DB::table('products')->where('business_id', $businessId)->whereIn('id', $ids)->pluck('kit_na_nota', 'id');
        $daEmpresa = FuncoesDoFiscal::ligada($businessId, self::FUNCAO) ? self::PECAS : self::KIT;
        $modos = array_map(fn (int $p): string => (string) ($doCadastro[$p] ?? '') ?: $daEmpresa, $produtoDoKit);
        if (! in_array(self::PECAS, $modos, true)) {
            return $modos;
        }
        $naturezas = app(NaturezaFiscalService::class)->naturezas($businessId, $ids);
        foreach ($produtoDoKit as $chave => $p) {
            if (($naturezas[$p] ?? '') === 'servico') {
                $modos[$chave] = self::KIT;
            }
        }

        return $modos;
    }

    /**
     * As peças de uma linha de kit: quanto de cada uma vai em 1 kit, e o peso dela no valor.
     *
     * @return array<int,array{por_kit:float, peso:int}> linha da peça => dados
     */
    public static function pecasDaLinha(int $transactionId, int $kit): array
    {
        $qtdKit = (float) DB::table('transaction_sell_lines')->where('transaction_id', $transactionId)->where('id', $kit)->value('quantity');
        if ($qtdKit <= 0) {
            return [];
        }

        return DB::table('transaction_sell_lines')->where('transaction_id', $transactionId)
            ->where('parent_sell_line_id', $kit)->where('children_type', 'combo')->orderBy('id')
            ->get(['id', 'quantity', 'unit_price_inc_tax'])
            ->mapWithKeys(fn (object $p): array => [(int) $p->id => [
                'por_kit' => (float) $p->quantity / $qtdKit,
                'peso' => max(1, self::centavos(['quantidade' => $p->quantity, 'valor_unitario' => $p->unit_price_inc_tax])),
            ]])->all();
    }

    /** @return array<int,int> linha da peça => linha do kit */
    private static function paiDeCadaPeca(int $transactionId): array
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $transactionId)
            ->whereNotNull('parent_sell_line_id')->where('children_type', 'combo')
            ->pluck('parent_sell_line_id', 'id')->map(fn ($pai): int => (int) $pai)->all();
    }

    /** O vProd da linha em centavos, como `NfeService::montarItensNfe` calcula. */
    private static function centavos(array $linha): int
    {
        return (int) round((float) $linha['quantidade'] * round((float) $linha['valor_unitario'], 10) * 100);
    }
}
