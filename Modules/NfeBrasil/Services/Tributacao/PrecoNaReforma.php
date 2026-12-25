<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * O preço de um item de março a dezembro de 2027, a partir do imposto que a nota de hoje destaca: PIS e
 * Cofins saem, CBS e IBS entram por fora, sobre o preço sem o ICMS. Responde duas perguntas: por quanto
 * vender para sobrar o mesmo, e quanto sobra se o cliente continuar pagando o mesmo.
 *
 * Só conta e só mostra: não grava preço. Fontes: LC 214/2025, arts. 12, 343 a 348; `ibs_cbs_por_ano`.
 */
final class PrecoNaReforma
{
    private const ANO = 2027;

    /**
     * @param array<string,mixed> $previa de `PreviaTributariaDoItem::calcular`, com o imposto de hoje
     * @param float $pago o que o cliente paga pelo item hoje
     * @param float $custo custo do item, como está no cadastro (0 = sem custo)
     * @return array<string,mixed>
     */
    public static function calcular(array $previa, float $pago, float $custo, ?string $regime): array
    {
        if (str_starts_with((string) $regime, 'simples') || $regime === 'mei') {
            return ['muda' => false, 'motivo' => 'No Simples o preço não muda em 2027: a CBS e o IBS vão dentro da guia do DAS, a menos que a empresa opte por pagar por fora.'];
        }
        $t = collect($previa['tributos'])->keyBy('tributo');
        $icms = (float) $t['ICMS']['valor'];
        $pisCofins = (float) $t['PIS']['valor'] + (float) $t['COFINS']['valor'];
        $sobra = $pago - $icms - $pisCofins;
        $aliquotaIcms = $pago > 0 ? $icms / $pago : 0.0;
        if ($sobra <= 0 || $aliquotaIcms >= 1) {
            return ['muda' => false, 'motivo' => 'Com este valor não dá para simular.'];
        }

        $recusa = fn (string $m): \Throwable => new RuntimeException($m);
        $hoje = IbsCbsDoItem::doAno(2026, $recusa);
        $ano = IbsCbsDoItem::doAno(self::ANO, $recusa);
        $cbsDoItem = $t['CBS'];
        $fator = match (true) {
            in_array((string) $cbsDoItem['codigo'], IbsCbsDoItem::CST_SEM_VALOR, true) => 0.0,
            (float) $cbsDoItem['aliquota'] > 0 && $hoje['cbs'] > 0 => min(1.0, (float) $cbsDoItem['aliquota'] / $hoje['cbs']),
            default => 1.0, // sem regra de IBS/CBS no produto: alíquota cheia
        };
        $porFora = round(($ano['uf'] + $ano['mun'] + $ano['cbs']) * $fator, 6);

        // Preço sem CBS/IBS que deixa a mesma sobra: só o ICMS continua por dentro.
        $semNovos = $sobra / (1 - $aliquotaIcms);
        $novo = $semNovos + $sobra * $porFora;
        // Mantido o que o cliente paga: pago = sobra2 / (1 - icms) + sobra2 * porFora.
        $sobraNoMesmoPreco = $pago / (1 / (1 - $aliquotaIcms) + $porFora);
        $margem = fn (float $s): ?float => $custo > 0 ? round(($s - $custo) / $s, 4) : null;

        return [
            'muda' => true,
            'desde' => Carbon::parse((string) config('nfebrasil.pis_cofins_ate'))->addDay()->format('d/m/Y'),
            'aliquota_por_fora' => $porFora,
            'aliquota_cheia_presumida' => (float) $cbsDoItem['aliquota'] <= 0 && $fator === 1.0,
            'pago_hoje' => round($pago, 2),
            'sobra_hoje' => round($sobra, 2),
            'preco_para_sobrar_igual' => round($novo, 2),
            'sobra_no_mesmo_preco' => round($sobraNoMesmoPreco, 2),
            'margem_hoje' => $margem($sobra),
            'margem_no_mesmo_preco' => $margem($sobraNoMesmoPreco),
        ];
    }
}
