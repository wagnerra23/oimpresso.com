<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use Modules\NFSe\Models\NfseProviderConfig;

/**
 * Serviço padrão da NFS-e já classificado para um segmento, para a empresa não ter de
 * descobrir sozinha os códigos do leiaute RTC.
 *
 * Fontes: LC 116/2003 (item 4.08); Anexo B da NFS-e Nacional (cTribNac); LC 214/2025, art. 130
 * e Anexo III item 11 (fisioterapia, NBS 1.2301.92.00, redução de 60% do IBS e da CBS);
 * tabela de classificação tributária (CST 200 · cClassTrib 200029); Anexo VII/VIII da NFS-e
 * Nacional (cIndOp 030101 — serviço prestado no estabelecimento do prestador; atendimento
 * domiciliar usa 030102, alterável em Fiscal › NFS-e).
 */
final class PresetsServico
{
    public const FISIOTERAPIA = [
        'lc116_codigo_default' => '4.08',
        'ctrib_nac_default' => '040802',
        'nbs_default' => '123019200',
        'ibscbs_cst' => '200',
        'ibscbs_cclasstrib' => '200029',
        'ibscbs_cindop' => '030101',
    ];

    /** Grava o preset na configuração de NFS-e da empresa. false = empresa sem NFS-e configurada. */
    public function aplicar(int $businessId, array $preset): bool
    {
        $config = $this->config($businessId);
        if ($config === null) {
            return false;
        }
        $config->forceFill($preset)->save();

        return true;
    }

    /** null = sem NFS-e configurada; true = todos os campos do preset já gravados. */
    public function aplicado(int $businessId, array $preset): ?bool
    {
        $config = $this->config($businessId);
        if ($config === null) {
            return null;
        }
        foreach ($preset as $campo => $valor) {
            if ((string) $config->getAttribute($campo) !== $valor) {
                return false;
            }
        }

        return true;
    }

    private function config(int $businessId): ?NfseProviderConfig
    {
        // SUPERADMIN: business_id explícito do chamador (sessão do tenant), sem escopo global.
        return NfseProviderConfig::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->first();
    }
}
