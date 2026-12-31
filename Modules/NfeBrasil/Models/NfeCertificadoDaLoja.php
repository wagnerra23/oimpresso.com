<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

/**
 * Certificado A1 da loja que emite com CNPJ próprio (R-NFE-053). Mesmo cofre e mesma cifra do certificado da empresa.
 *
 * @property int $location_id
 */
class NfeCertificadoDaLoja extends NfeCertificado
{
    protected $table = 'nfe_certificados_lojas';

    protected $fillable = ['business_id', 'location_id', 'uuid', 'cnpj_titular', 'valido_ate', 'encrypted_password', 'ativo'];

    /** O certificado em uso pela loja. Roda também em fila: empresa e loja vão explícitas. */
    public static function daLoja(int $businessId, int $locationId): ?self
    {
        return self::withoutGlobalScope(\App\Scopes\ScopeByBusiness::class) // SUPERADMIN: fila sem sessão; empresa no where
            ->where('business_id', $businessId)->where('location_id', $locationId)->where('ativo', true)->latest('id')->first();
    }
}
