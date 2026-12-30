<?php

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;

/**
 * Chave POR EMPRESA das regras da ADR 0482 que mudam valor (D-G6: "ligada por empresa").
 *
 * Mora em `business.common_settings['financeiro_regras_dre']`, o mesmo JSON que o núcleo já usa
 * para a chave do ISS retido (RetencaoNfseTituloService). Sem escolha gravada na empresa vale o padrão
 * da regra: d2 desligada (só muda com simulação aprovada e a chave ligada); d9 ligada para todas,
 * novas e antigas (decisão de [W], ADR 0513). A escolha gravada na empresa sempre vence o padrão.
 *
 *   d2 — venda/compra paga no ato fica QUITADA (com baixa), não cancelada.
 *   d9 — ICMS-ST cobrado na venda sai da receita bruta da DRE; o título a receber não muda.
 */
class RegrasDreDaEmpresa
{
    public const CHAVE = 'financeiro_regras_dre';

    public const REGRAS = ['d2', 'd9'];

    /** Regras que valem para a empresa que nunca escolheu (ADR 0513). */
    private const LIGADAS_POR_PADRAO = ['d9'];

    public static function ativa(int $businessId, string $regra): bool
    {
        if ($businessId <= 0 || ! in_array($regra, self::REGRAS, true)) {
            return false;
        }

        $bruto = DB::table('business')->where('id', $businessId)->value('common_settings');
        $settings = is_string($bruto) ? json_decode($bruto, true) : (is_array($bruto) ? $bruto : null);

        return (bool) (($settings[self::CHAVE] ?? [])[$regra] ?? in_array($regra, self::LIGADAS_POR_PADRAO, true));
    }

    /** Liga/desliga a regra só na empresa indicada. Preserva o resto do common_settings. */
    public static function definir(int $businessId, string $regra, bool $ligada): void
    {
        if ($businessId <= 0 || ! in_array($regra, self::REGRAS, true)) {
            throw new \InvalidArgumentException("Regra inválida ou empresa inválida: {$regra} / {$businessId}");
        }

        DB::transaction(function () use ($businessId, $regra, $ligada): void {
            $bruto = DB::table('business')->where('id', $businessId)->lockForUpdate()->value('common_settings');
            $settings = is_string($bruto) ? (json_decode($bruto, true) ?: []) : (is_array($bruto) ? $bruto : []);
            $settings[self::CHAVE] = array_merge($settings[self::CHAVE] ?? [], [$regra => $ligada]);

            DB::table('business')->where('id', $businessId)
                ->update(['common_settings' => json_encode($settings, JSON_UNESCAPED_UNICODE)]);
        });
    }
}
