<?php

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;

/**
 * Chave POR EMPRESA das regras da ADR 0482 que mudam valor (D-G6: "ligada por empresa").
 *
 * Mora em `business.common_settings['financeiro_regras_dre']`, o mesmo JSON que o núcleo já usa
 * para a chave do ISS retido (RetencaoNfseTituloService). Ausente = desligada: nenhuma empresa
 * muda de número sem simulação aprovada e sem alguém ligar a chave dela.
 *
 *   d2 — venda/compra paga no ato fica QUITADA (com baixa), não cancelada.
 *   d9 — ICMS-ST cobrado na venda sai da receita bruta da DRE; o título a receber não muda.
 */
class RegrasDreDaEmpresa
{
    public const CHAVE = 'financeiro_regras_dre';

    public const REGRAS = ['d2', 'd9'];

    public static function ativa(int $businessId, string $regra): bool
    {
        if ($businessId <= 0 || ! in_array($regra, self::REGRAS, true)) {
            return false;
        }

        $bruto = DB::table('business')->where('id', $businessId)->value('common_settings');
        $settings = is_string($bruto) ? json_decode($bruto, true) : (is_array($bruto) ? $bruto : null);

        return (bool) (($settings[self::CHAVE] ?? [])[$regra] ?? false);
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
