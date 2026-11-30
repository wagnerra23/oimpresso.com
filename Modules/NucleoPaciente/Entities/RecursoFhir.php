<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Recurso FHIR materializado no destino (np_recursos_fhir, ADR 0459 D2 · US-NP-008). Só inclusão —
 * o banco também recusa. Gravado só pelo aceite da caixa de entrada (Support\CaixaEntrada).
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $paciente_id
 * @property int                        $recebimento_id
 * @property string                     $origem_envio_uuid
 * @property int                        $business_origem_id
 * @property string                     $resource_type
 * @property string                     $fhir_id
 * @property int                        $versao
 * @property string                     $recurso
 * @property string                     $pacote_sha256
 * @property \Illuminate\Support\Carbon $created_at
 */
class RecursoFhir extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'np_recursos_fhir';

    protected $fillable = [
        'business_id', 'paciente_id', 'recebimento_id', 'origem_envio_uuid', 'business_origem_id', 'resource_type',
        'fhir_id', 'versao', 'recurso', 'pacote_sha256',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Recurso FHIR não se altera: correção é versão nova.'));
        static::deleting(static fn () => throw new LogicException('Recurso FHIR não se apaga.'));
    }
}
