<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * O que a clínica escreveu no plano do paciente (np_contribuicoes · ADR 0474 D5): o fato — data,
 * profissão e título. Texto clínico nunca sai da clínica. Só inclusão; o banco também recusa.
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $compartilhamento_id
 * @property int                        $contact_id
 * @property string                     $tipo
 * @property string                     $profissao
 * @property string                     $titulo
 * @property \Illuminate\Support\Carbon $ocorrido_em
 */
class Contribuicao extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['atendimento'];

    public const UPDATED_AT = null;

    protected $table = 'np_contribuicoes';

    protected $fillable = ['business_id', 'compartilhamento_id', 'contact_id', 'tipo', 'profissao', 'titulo', 'ocorrido_em'];

    protected $casts = ['ocorrido_em' => 'date'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Contribuição não se altera.'));
        static::deleting(static fn () => throw new LogicException('Contribuição não se apaga.'));
    }
}