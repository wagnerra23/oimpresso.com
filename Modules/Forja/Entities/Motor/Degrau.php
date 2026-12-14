<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Degrau de confiança do dono para um tipo de tarefa do motor (onda B, UC-MOTOR-185 a 188).
 *
 * - `cada_um` (padrão, e o que vale sem linha): o dono aprova cada cartão.
 * - `lote`: a tela junta os cartões daquele tipo para o dono aprovar todos de uma vez, cada um
 *   conferido pelo texto que ele viu.
 * - `avisa` (faz e me avisa): o motor aprova sozinho e o dono fica sabendo depois. Ação que manda
 *   mensagem ao cliente só sai com a chave de envio da empresa ligada (ADR 0497) e dentro de
 *   `limite_valor` e `min_titulos_pagos` (ADR 0498).
 *
 * Só o dono muda o degrau (DegrausDeConfianca::mudar). O motor pode sugerir subir, nunca sobe.
 *
 * Tier 0 (ADR 0093): HasBusinessScope; em CLI quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property string $acao
 * @property string $degrau
 * @property float|null $limite_valor
 * @property int|null $min_titulos_pagos
 * @property int|null $regra_envio_id
 * @property \Illuminate\Support\Carbon|null $sugestao_dispensada_em
 * @property int|null $mudado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Degrau extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_degraus';

    protected $fillable = ['business_id', 'acao', 'degrau', 'limite_valor', 'min_titulos_pagos', 'regra_envio_id', 'sugestao_dispensada_em', 'mudado_por'];

    protected $casts = ['limite_valor' => 'float', 'min_titulos_pagos' => 'integer', 'regra_envio_id' => 'integer', 'sugestao_dispensada_em' => 'datetime', 'mudado_por' => 'integer'];

    public const CADA_UM = 'cada_um';
    public const LOTE = 'lote';
    public const AVISA = 'avisa';

    /** Do mais cuidadoso para o mais solto: a ordem em que o degrau sobe. */
    public const ORDEM = [self::CADA_UM, self::LOTE, self::AVISA];

    public const ROTULOS = [
        self::CADA_UM => 'Eu aprovo cada um',
        self::LOTE    => 'Aprovo em lote',
        self::AVISA   => 'Faz e me avisa',
    ];
}
