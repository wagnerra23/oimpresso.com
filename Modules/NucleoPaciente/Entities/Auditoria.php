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

    /** Os eventos da D2 (+ uso e revogação do convite, US-NP-004; recebimento e envio bloqueado, US-NP-007). Fora da lista é recusado. */
    public const EVENTOS = [
        'convite_criado', 'convite_usado', 'convite_revogado', 'consentimento_dado', 'consentimento_revogado', 'envio',
        'envio_bloqueado', 'recebimento', 'aceite', 'recusa', 'download', 'leitura_paciente',
        // ADR 0474 (C4): convite ao profissional, compartilhamento por profissional, leitura e escrita no plano.
        'convite_profissional_enviado', 'convite_profissional_aceito', 'convite_profissional_revogado',
        'compartilhamento_alterado', 'compartilhamento_revogado', 'leitura_compartilhada', 'contribuicao',
        // E1-09 (ADR 0478): prontuário FHIR ou PDF trazido de outro sistema pelo profissional.
        'importacao',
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
