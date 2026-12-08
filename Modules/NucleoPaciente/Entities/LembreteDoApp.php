<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Lembrete que a pessoa liga no app (np_lembretes · US-ASSOC-047): `diario` ou `remedio`. Sem linha ligada,
 * nada é enviado. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $paciente_id
 * @property string $tipo
 * @property bool $ligado
 * @property ?string $horario HH:MM escolhido pela pessoa; nulo = horário da config
 * @property ?\Illuminate\Support\Carbon $enviado_em
 */
class LembreteDoApp extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['diario', 'remedio'];

    protected $table = 'np_lembretes';

    protected $fillable = ['business_id', 'paciente_id', 'tipo', 'ligado', 'horario', 'enviado_em'];

    protected $casts = [
        'ligado' => 'boolean',
        'enviado_em' => 'date:Y-m-d',
    ];
}
