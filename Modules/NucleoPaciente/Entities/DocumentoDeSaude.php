<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Modules\Arquivos\Concerns\HasArquivos;

/**
 * `np_saude_documentos` — documento de saúde que a própria pessoa guarda pelo app (US-ASSOC-041 e 042).
 *
 * Escopo por empresa (ADR 0093). Sem DELETE pelo model: foto nova é linha nova que aponta a anterior
 * (`anterior_id`), e a anterior continua. O arquivo mora no Modules/Arquivos, ligado a esta linha.
 *
 * @property int $id
 * @property int $business_id
 * @property int $paciente_id
 * @property string $tipo
 * @property ?int $anterior_id
 * @property ?string $exame_nome
 * @property ?string $exame_valor
 * @property ?string $exame_unidade
 * @property ?\Illuminate\Support\Carbon $exame_digitado_em
 * @property \Illuminate\Support\Carbon $created_at
 */
class DocumentoDeSaude extends Model
{
    use HasArquivos;
    use HasBusinessScope;

    /** Tipos que a pessoa escolhe com um toque, na ordem da tela (UC-AADOC-01). */
    public const TIPOS = [
        'exame' => 'Exame',
        'receita' => 'Receita',
        'laudo' => 'Laudo',
        'atestado' => 'Atestado',
        'cipf' => 'Carteira (CIPF)',
        'outro' => 'Outro',
    ];

    protected $table = 'np_saude_documentos';

    protected $fillable = ['business_id', 'paciente_id', 'tipo', 'anterior_id', 'exame_nome', 'exame_valor', 'exame_unidade', 'exame_digitado_em'];

    protected $casts = [
        'anterior_id' => 'integer',
        'exame_digitado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Nada se apaga (US-ASSOC-041): a foto nova não substitui a anterior, ela se soma.
        static::deleting(function (): void {
            throw new DomainException('Documento de saúde da pessoa não se apaga.');
        });
    }
}
