<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Um evento do núcleo do paciente (np_auditoria, ADR 0459 D2). Só inclusão — o banco também recusa.
 *
 * @property int                       $id
 * @property int                       $business_id
 * @property string                    $evento
 * @property string                    $ator
 * @property int|null                  $user_id
 * @property int|null                  $paciente_id
 * @property string|null               $referencia_tipo
 * @property int|null                  $referencia_id
 * @property array<string, mixed>|null $detalhes
 * @property \Illuminate\Support\Carbon $created_at
 */
class Auditoria extends Model
{
    use HasBusinessScope;

    /** Os eventos da D2. Evento fora da lista é recusado antes de chegar ao banco. */
    public const EVENTOS = [
        'convite_criado', 'consentimento_dado', 'consentimento_revogado', 'envio',
        'aceite', 'recusa', 'download', 'leitura_paciente',
    ];

    public const ATORES = ['paciente', 'usuario', 'sistema'];

    public const UPDATED_AT = null;

    protected $table = 'np_auditoria';

    protected $fillable = ['business_id', 'evento', 'ator', 'user_id', 'paciente_id', 'referencia_tipo', 'referencia_id', 'detalhes'];

    protected $casts = ['detalhes' => 'array'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->evento, self::EVENTOS, true) || ! in_array($a->ator, self::ATORES, true)) {
                throw new InvalidArgumentException("Evento ou ator de auditoria desconhecido: {$a->evento}/{$a->ator}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Auditoria não se altera: grave um evento novo.'));
        static::deleting(static fn () => throw new LogicException('Auditoria não se apaga.'));
    }
}
