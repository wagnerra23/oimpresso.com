<?php

namespace Modules\EducacaoFisica\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Passagem do paciente da fisio para o educador físico (ef_passagens · US-EF-002 · ADR 0461).
 * Resumo de alta, restrições e o encaminhamento anexado. Só inclusão: uma passagem nova
 * passa a valer no lugar da anterior, que fica guardada. Sem passagem não há prescrição.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $resumo_alta
 * @property list<string>|null               $restricoes
 * @property string                          $encaminhamento_path
 * @property string                          $encaminhamento_nome
 * @property string                          $encaminhamento_mime
 * @property string                          $encaminhamento_sha256
 * @property \Illuminate\Support\Carbon|null $fisio_assinado_em
 * @property int                             $recebido_por
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $recebedor
 */
class Passagem extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'ef_passagens';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'resumo_alta', 'restricoes', 'encaminhamento_path',
        'encaminhamento_nome', 'encaminhamento_mime', 'encaminhamento_sha256', 'fisio_assinado_em', 'recebido_por',
    ];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'resumo_alta' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'recebido_por' => 'integer',
        'restricoes' => 'array',
        'fisio_assinado_em' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function recebedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recebido_por');
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Passagem não se altera: registre uma passagem nova.'));
        static::deleting(static fn () => throw new LogicException('Passagem não se apaga.'));
    }
}
