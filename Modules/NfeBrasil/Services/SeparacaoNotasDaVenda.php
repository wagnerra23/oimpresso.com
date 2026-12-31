<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use App\Transaction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeNaturezaProduto;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;
use Modules\NfeBrasil\Services\Venda\KitNaNota;
use RuntimeException;

/**
 * US-NFE-069 · UC-FLX-27 / UC-FLX-31 — separa as linhas de uma venda em parte MERCADORIA (vai
 * para NF-e) e parte SERVIÇO (vai para NFS-e), repartindo desconto, frete e acréscimos.
 *
 * Só calcula; quem emite são os consumidores, ambos com `separada = true` vindo da tela:
 * `NfeService::emitirParaTransaction` (parte mercadoria em NF-e) e
 * `NfseController::emitirParaTransaction` do módulo NFSe (parte serviço em NFS-e).
 * Sem a separação, a NF-e segue recusando item de serviço (R-NFE-034).
 *
 * A natureza vem do que o contador decidiu (`nfe_naturezas_produto`, US-NFE-068): sem linha =
 * mercadoria; `pendente` também fica na mercadoria (é o que a emissão faz hoje) e volta listado
 * em `pendentes`, porque este serviço não escolhe imposto (D-NATUREZA).
 *
 * REGRA MESTRE de valor — a regra de rateio vive só em {@see self::dividir()} e tem nome em
 * {@see self::REGRA_RATEIO}. Decidida por [W] em 2026-10-21 (regra A, contra "desconto
 * todo na mercadoria" e "desconto todo no serviço"):
 *   1. bruto da linha = round(quantidade × unit_price_inc_tax, 2), em centavos (o mesmo vProd que
 *      `NfeService::montarItensNfe` usa); linha de valor 0 não entra (NF-e não aceita item zerado).
 *   2. frete (`shipping_charges`) vai INTEIRO para a NF-e, como o `vFrete` que a NF-e já monta.
 *      Venda sem mercadoria leva o frete para a NFS-e e marca `frete_sem_mercadoria`.
 *   3. o resto — final_total − Σ bruto − frete — é desconto (negativo) ou acréscimo (positivo:
 *      imposto da venda, despesas adicionais). A mão de obra e o terceiro da OS não são acréscimo: são
 *      linha de serviço, e a peça sem cadastro é linha de mercadoria ({@see self::ROTULOS_DA_OS}, 2026-12-24). É rateado proporcional ao bruto de cada parte.
 *   4. a parte SERVIÇO é arredondada a 1 centavo (meio para cima, pelo módulo); a parte MERCADORIA
 *      recebe o que sobra. Assim a soma das duas é o final_total, centavo a centavo, por construção.
 */
class SeparacaoNotasDaVenda
{
    public const REGRA_RATEIO = 'proporcional-ao-bruto · servico-arredonda · mercadoria-absorve-o-centavo · frete-na-nfe ([W] 2026-10-21)';

    public const MERCADORIA = 'mercadoria';

    public const SERVICO = 'servico';

    /** Rótulos que a oficina (VendaDaOsOficina) e a assistência (Repair VendaDaOs) gravam na venda da OS. */
    public const ROTULOS_DA_OS = [
        'Mão de obra da OS'         => self::SERVICO,
        'Serviço de terceiro da OS' => self::SERVICO,
        'Serviço da OS'             => self::SERVICO,
        'Peças sem cadastro da OS'  => self::MERCADORIA,
    ];

    private const COLUNAS_ACRESCIMO = ['additional_expense_key_1', 'additional_expense_value_1', 'additional_expense_key_2', 'additional_expense_value_2',
        'additional_expense_key_3', 'additional_expense_value_3', 'additional_expense_key_4', 'additional_expense_value_4'];

    /**
     * @return array{regra:string,final_total:float,mercadoria:array,servico:array,pendentes:list<int>,frete_sem_mercadoria:bool}
     */
    public function separar(int $businessId, int $transactionId): array
    {
        $tx = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('id', $transactionId)
            ->where('type', 'sell')
            ->first(['id', 'final_total', 'shipping_charges', ...self::COLUNAS_ACRESCIMO]);
        if ($tx === null) {
            throw (new ModelNotFoundException())->setModel(Transaction::class, [$transactionId]);
        }

        $rows = DB::table('transaction_sell_lines as tsl')
            ->join('products as p', 'p.id', '=', 'tsl.product_id')
            ->where('tsl.transaction_id', $transactionId)
            ->where('p.business_id', $businessId) // Tier 0: produto de outro tenant não entra
            ->orderBy('tsl.id')
            ->get(['tsl.id as sell_line_id', 'tsl.product_id', 'tsl.quantity', 'tsl.unit_price_inc_tax', 'tsl.children_type', 'p.name']);

        $naturezas = [];
        if (NaturezaFiscalService::disponivel() && $rows->isNotEmpty()) {
            $naturezas = NfeNaturezaProduto::withoutGlobalScopes() // SUPERADMIN: roda em fila; escopo no where
                ->where('business_id', $businessId)
                ->whereIn('product_id', $rows->pluck('product_id')->map(fn ($id) => (int) $id)->all())
                ->get(['product_id', 'natureza', 'codigo_servico'])
                ->keyBy('product_id')
                ->all();
        }

        $linhas = [];
        foreach ($rows as $r) {
            $nat = $naturezas[(int) $r->product_id] ?? null;
            $linhas[] = [
                'sell_line_id'   => (int) $r->sell_line_id,
                'product_id'     => (int) $r->product_id,
                'descricao'      => (string) $r->name,
                'quantidade'     => (float) $r->quantity,
                'valor_unitario' => (float) $r->unit_price_inc_tax,
                'natureza'       => $nat !== null ? (string) $nat->natureza : self::MERCADORIA,
                'codigo_servico' => $nat !== null && $nat->codigo_servico !== null ? (string) $nat->codigo_servico : null,
            ];
        }

        // O kit ou as peças, nunca os dois (R-NFE-051 e 052). A peça de um kit que sai inteiro não entra na conta, mas a
        // natureza dela ainda a decidir continua bloqueando o faturamento separado.
        $todas = $linhas;
        $linhas = KitNaNota::daVenda($businessId, $transactionId, $todas)['linhas'];
        $naConta = array_column($linhas, 'sell_line_id');
        $pecas = $rows->where('children_type', 'combo')->pluck('sell_line_id')->map(fn ($id): int => (int) $id)->all();
        $pendentesNoKit = array_column(array_filter($todas, fn (array $l): bool => $l['natureza'] === NfeNaturezaProduto::PENDENTE
            && in_array($l['sell_line_id'], $pecas, true) && ! in_array($l['sell_line_id'], $naConta, true)), 'product_id');

        $partes = self::dividir([...$linhas, ...self::linhasDaOs($tx)], (float) $tx->final_total, (float) ($tx->shipping_charges ?? 0));
        $partes['pendentes'] = array_values(array_unique([...$partes['pendentes'], ...$pendentesNoKit]));

        return $partes;
    }

    /** Quanto de serviço a venda tem nos valores à parte da OS (0 quando não tem). */
    public static function servicoDaOs(object $tx): float
    {
        return round(array_sum(array_map(fn (array $l) => $l['natureza'] === self::SERVICO ? $l['valor_unitario'] : 0.0, self::linhasDaOs($tx))), 2);
    }

    /**
     * Mão de obra, terceiro e peça sem cadastro da OS não têm produto: a venda os guarda em
     * `additional_expense_*`, com rótulo fixo. Outro acréscimo digitado na venda segue rateado (regra 3).
     *
     * @return list<array{sell_line_id:null,product_id:null,descricao:string,quantidade:float,valor_unitario:float,natureza:string,codigo_servico:null}>
     */
    private static function linhasDaOs(object $tx): array
    {
        $linhas = [];
        for ($n = 1; $n <= 4; $n++) {
            $rotulo = (string) ($tx->{"additional_expense_key_{$n}"} ?? '');
            $valor = round((float) ($tx->{"additional_expense_value_{$n}"} ?? 0), 2);
            if (isset(self::ROTULOS_DA_OS[$rotulo]) && $valor > 0) {
                $linhas[] = ['sell_line_id' => null, 'product_id' => null, 'descricao' => $rotulo, 'quantidade' => 1.0, 'valor_unitario' => $valor,
                    'natureza' => self::ROTULOS_DA_OS[$rotulo], 'codigo_servico' => null];
            }
        }

        return $linhas;
    }

    /**
     * A regra de rateio, sem banco. Ver o docblock da classe.
     *
     * @param list<array{natureza:string,quantidade:float,valor_unitario:float,product_id?:int}> $linhas
     */
    public static function dividir(array $linhas, float $finalTotal, float $frete): array
    {
        $partes = [self::MERCADORIA => [], self::SERVICO => []];
        $pendentes = [];
        foreach ($linhas as $l) {
            $cent = (int) round((float) $l['quantidade'] * round((float) $l['valor_unitario'], 10) * 100);
            if ((float) $l['quantidade'] <= 0 || $cent <= 0) {
                continue;
            }
            if ($l['natureza'] === NfeNaturezaProduto::PENDENTE && isset($l['product_id'])) {
                $pendentes[] = (int) $l['product_id'];
            }
            $lado = $l['natureza'] === self::SERVICO ? self::SERVICO : self::MERCADORIA;
            $partes[$lado][] = $l + ['bruto_cent' => $cent, 'bruto' => $cent / 100.0];
        }

        $brutoM = (int) array_sum(array_column($partes[self::MERCADORIA], 'bruto_cent'));
        $brutoS = (int) array_sum(array_column($partes[self::SERVICO], 'bruto_cent'));
        if ($brutoM + $brutoS === 0) {
            throw new RuntimeException('Venda sem item de valor positivo — não há o que separar.');
        }

        $totalCent = (int) round($finalTotal * 100);
        $freteCent = (int) round(max($frete, 0) * 100);
        $resto     = $totalCent - $brutoM - $brutoS - $freteCent;

        $restoS = self::fatiaArredondada($resto, $brutoS, $brutoM + $brutoS);
        $restoM = $resto - $restoS;
        $freteM = $brutoM > 0 ? $freteCent : 0;
        $freteS = $freteCent - $freteM;

        $totalM = $brutoM + $restoM + $freteM;
        $totalS = $brutoS + $restoS + $freteS;
        if ($totalM < 0 || $totalS < 0) {
            throw new RuntimeException('Desconto maior que a parte da nota — confira o total da venda.');
        }

        $parte = fn (string $lado, int $bruto, int $r, int $f, int $total) => [
            'linhas'    => $partes[$lado],
            'bruto'     => $bruto / 100.0,
            'desconto'  => max(-$r, 0) / 100.0,
            'acrescimo' => max($r, 0) / 100.0,
            'frete'     => $f / 100.0,
            'total'     => $total / 100.0,
        ];

        return [
            'regra'                => self::REGRA_RATEIO,
            'final_total'          => $totalCent / 100.0,
            self::MERCADORIA       => $parte(self::MERCADORIA, $brutoM, $restoM, $freteM, $totalM),
            self::SERVICO          => $parte(self::SERVICO, $brutoS, $restoS, $freteS, $totalS),
            'pendentes'            => array_values(array_unique($pendentes)),
            'frete_sem_mercadoria' => $freteS > 0,
        ];
    }

    /**
     * A parte serviço em uma NFS-e por código da LC 116: cada nota leva um código só. O total da parte é repartido pelo
     * bruto de cada código; o último recebe o que sobra, e a soma fecha no centavo por construção.
     *
     * @param array{linhas:list<array<string,mixed>>,total:float} $parte a parte SERVICO de {@see self::separar()}
     * @param string|null $padrao código da empresa, para o serviço sem código próprio
     * @return list<array{lc116:?string,total:float,linhas:list<array<string,mixed>>}>
     */
    public static function porCodigo(array $parte, ?string $padrao): array
    {
        $grupos = [];
        foreach ($parte['linhas'] as $l) {
            $grupos[self::codigo((string) ($l['codigo_servico'] ?? '') ?: (string) $padrao)][] = $l;
        }
        $falta = (int) round($parte['total'] * 100);
        $soma = (int) array_sum(array_column($parte['linhas'], 'bruto_cent'));
        $notas = [];
        foreach ($grupos as $codigo => $linhas) {
            $total = (int) round($parte['total'] * 100);
            $fatia = count($notas) === count($grupos) - 1 ? $falta : self::fatiaArredondada($total, (int) array_sum(array_column($linhas, 'bruto_cent')), $soma);
            $falta -= $fatia;
            $notas[] = ['lc116' => (string) $codigo === '' ? null : (string) $codigo, 'total' => $fatia / 100.0, 'linhas' => $linhas];
        }

        return $notas;
    }

    /** "01.05" e "1.05" são o mesmo item da lista. */
    public static function codigo(string $lc116): string
    {
        return preg_match('/^0?(\d{1,2}\.\d{2})$/', trim($lc116), $m) === 1 ? $m[1] : trim($lc116);
    }

    /** round(valor × peso / soma) a 1 centavo, meio para cima pelo módulo, em inteiros. */
    private static function fatiaArredondada(int $valor, int $peso, int $soma): int
    {
        if ($valor === 0 || $peso === 0) {
            return 0;
        }
        $abs = intdiv(2 * abs($valor) * $peso + $soma, 2 * $soma);

        return $valor < 0 ? -$abs : $abs;
    }
}
