<?php

namespace Modules\NFSe\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\NFSe\Models\Concerns\NfseBusinessScope;

/**
 * Config NFS-e por business (1:1) — provider municipal, fiscais e ambiente.
 *
 * @property int         $id
 * @property int         $business_id
 * @property string|null $provider
 * @property string|null $municipio_codigo_ibge
 * @property string|null $serie_default
 * @property string|null $cnae
 * @property string|null $lc116_codigo_default
 * @property string|null $aliquota_iss
 * @property string      $ambiente               1=producao | homologacao (default)
 * @property int|null    $cert_id
 * @property string|null $prestador_cnpj
 * @property string|null $prestador_im
 * @property string|null $ctrib_nac_default       cTribNac padrão (6 dígitos) · leiaute RTC
 * @property string|null $nbs_default             NBS padrão (9 dígitos)
 * @property string|null $ibscbs_cst              CST do IBS/CBS (3 dígitos)
 * @property string|null $ibscbs_cclasstrib       cClassTrib (6 dígitos)
 * @property string|null $ibscbs_cindop           cIndOp (6 dígitos)
 * @property string|null $aliquota_simples_nacional  alíquota efetiva do Simples (%), vira pTotTribSN do ME/EPP
 * @property \Illuminate\Support\Carbon|null $aliquota_simples_confirmada_em  confirmada com o contador; nulo = provisória, não vai para produção
 */
class NfseProviderConfig extends Model
{
    use SoftDeletes, NfseBusinessScope;

    protected $table = 'nfse_provider_configs';

    protected $fillable = [
        'business_id', 'provider', 'municipio_codigo_ibge',
        'serie_default', 'cnae', 'lc116_codigo_default',
        'aliquota_iss', 'ambiente', 'cert_id',
        // Leiaute RTC (reforma): classificação do serviço padrão — PresetsServico.
        'ctrib_nac_default', 'nbs_default', 'ibscbs_cst', 'ibscbs_cclasstrib', 'ibscbs_cindop',
        'aliquota_simples_nacional', 'aliquota_simples_confirmada_em',
    ];

    protected $casts = [
        'aliquota_iss' => 'decimal:4',
        'aliquota_simples_nacional' => 'decimal:2',
        'aliquota_simples_confirmada_em' => 'datetime',
    ];

    public function certificado(): BelongsTo
    {
        return $this->belongsTo(NfseCertificado::class, 'cert_id');
    }

    public function isProducao(): bool
    {
        return $this->ambiente === 'producao';
    }
}
