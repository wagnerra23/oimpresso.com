<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A ordem do paciente para enviar o histórico (np_consentimentos, ADR 0459 D2/D5). É um fato: só
 * aceita preencher `revoked_at` uma vez; o banco também recusa (trigger). Mora na empresa de origem.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $fhir_id
 * @property int                             $paciente_id
 * @property int                             $convite_id
 * @property int                             $business_destino_id
 * @property string                          $finalidade
 * @property list<string>                    $tipos
 * @property \Illuminate\Support\Carbon|null $periodo_inicio
 * @property \Illuminate\Support\Carbon|null $periodo_fim
 * @property string                          $validade
 * @property \Illuminate\Support\Carbon|null $valido_ate
 * @property string                          $texto_versao
 * @property string                          $texto_sha256
 * @property \Illuminate\Support\Carbon      $created_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class Consentimento extends Model
{
    use HasBusinessScope;

    public const FINALIDADES = ['cuidado', 'associacao'];

    public const VALIDADES = ['uma_vez', 'continuo'];

    public const UPDATED_AT = null;

    protected $table = 'np_consentimentos';

    protected $fillable = [
        'business_id', 'fhir_id', 'paciente_id', 'convite_id', 'business_destino_id', 'finalidade', 'tipos',
        'periodo_inicio', 'periodo_fim', 'validade', 'valido_ate', 'texto_versao', 'texto_sha256',
    ];

    protected $casts = [
        'tipos' => 'array', 'periodo_inicio' => 'date', 'periodo_fim' => 'date', 'valido_ate' => 'date', 'revoked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $c) {
            if (array_keys($c->getDirty()) !== ['revoked_at'] || $c->getOriginal('revoked_at') !== null) {
                throw new LogicException('Consentimento só registra a revogação, uma vez.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Consentimento não se apaga: revogue.'));
    }
}
