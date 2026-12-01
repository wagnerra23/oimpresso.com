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
 * domiciliar usa 030102 só na nota, por `indOpDaEmissao`, sem trocar o padrão da empresa).
 */
final class PresetsServico
{
    /**
     * cIndOp do grupo 0301 do Anexo VII da NFS-e Nacional (AnexoVII-IndOp_IBSCBS, documentação RTC em
     * https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc): serviço prestado fisicamente
     * sobre a pessoa, local da operação pelo art. 11, III, da LC 214/2025. 030101 = no estabelecimento do
     * prestador; 030102 = fora dele (atendimento domiciliar, decisão de [W] para o Fisio).
     */
    public const INDOP_ESTABELECIMENTO = '030101';

    public const INDOP_DOMICILIO = '030102';

    /**
     * cIndOp desta emissão (US-NFSE-025). Atendimento domiciliar troca só o local do serviço presencial
     * (grupo 0301) para 030102; fora desse grupo, ou sem classificação, o cIndOp segue o que veio.
     */
    public static function indOpDaEmissao(?string $indOp, bool $domiciliar): ?string
    {
        if (! $domiciliar || $indOp === null || ! str_starts_with($indOp, '0301')) {
            return $indOp;
        }

        return self::INDOP_DOMICILIO;
    }

    public const FISIOTERAPIA = [
        'lc116_codigo_default' => '4.08',
        'ctrib_nac_default' => '040802',
        'nbs_default' => '123019200',
        'ibscbs_cst' => '200',
        'ibscbs_cclasstrib' => '200029',
        'ibscbs_cindop' => self::INDOP_ESTABELECIMENTO,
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
