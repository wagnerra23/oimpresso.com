<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Um pacote que saiu da origem (np_envios, ADR 0459 D2/D3). Só inclusão — o banco também recusa.
 * Gravado só pelo job TransferenciaPorConsentimento.
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property string                     $envio_uuid
 * @property int                        $consentimento_id
 * @property int                        $paciente_id
 * @property int                        $business_destino_id
 * @property string                     $situacao
 * @property list<string>               $tipos
 * @property list<array<string, string>> $recursos
 * @property string                     $sha256
 * @property \Illuminate\Support\Carbon $created_at
 */
class Envio extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'np_envios';

    protected $fillable = [
        'business_id', 'envio_uuid', 'consentimento_id', 'paciente_id', 'business_destino_id', 'situacao', 'tipos', 'recursos', 'sha256',
    ];

    protected $casts = ['tipos' => 'array', 'recursos' => 'array'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Envio não se altera: grave um evento novo.'));
        static::deleting(static fn () => throw new LogicException('Envio não se apaga.'));
    }
}
