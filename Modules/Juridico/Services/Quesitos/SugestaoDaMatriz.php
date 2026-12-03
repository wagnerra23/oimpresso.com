<?php

namespace Modules\Juridico\Services\Quesitos;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Sugestão de ligação prova × quesito feita pela IA (jr_sugestoes_matriz · US-JURIDICO-017 · ADR 0468 D5).
 * É RASCUNHO: nasce `pendente` e não entra na matriz nem no dossiê. Só o advogado decide; aceitar grava a ligação em
 * jr_prova_quesito (só inclusão) e esta linha passa a `aceita`, apontando a ligação. Decidida, não muda mais.
 *
 * O model fica junto do serviço da onda (área da onda 4 do LOTE-J2); a casa natural é Entities/ — mover é só namespace.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $caso_id
 * @property int         $prova_id
 * @property int         $quesito_id
 * @property string      $forca
 * @property string|null $motivo
 * @property string      $status
 * @property int|null    $ligacao_id
 * @property int         $gerada_por
 * @property int|null    $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_em
 */
class SugestaoDaMatriz extends Model
{
    use HasBusinessScope;

    public const STATUS = ['pendente', 'aceita', 'descartada'];

    /** A IA só sugere ligação que prova algo; "falta" é decisão do advogado, não da máquina. */
    public const FORCAS = ['forte', 'parcial'];

    protected $table = 'jr_sugestoes_matriz';

    protected $attributes = ['status' => 'pendente'];

    protected $fillable = ['business_id', 'caso_id', 'prova_id', 'quesito_id', 'forca', 'motivo', 'status', 'ligacao_id', 'gerada_por', 'decidido_por', 'decidido_em'];

    protected $casts = [
        'caso_id' => 'integer',
        'prova_id' => 'integer',
        'quesito_id' => 'integer',
        'motivo' => 'encrypted',
        'ligacao_id' => 'integer',
        'gerada_por' => 'integer',
        'decidido_por' => 'integer',
        'decidido_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $s) {
            if (! in_array($s->status, self::STATUS, true) || ! in_array($s->forca, self::FORCAS, true)) {
                throw new InvalidArgumentException('Situação ou força da sugestão desconhecida.');
            }
        });
        // Decidida, a sugestão vira histórico: nem a decisão nem o conteúdo mudam depois.
        static::updating(static function (self $s) {
            if ($s->getOriginal('status') !== 'pendente') {
                throw new LogicException('Sugestão já decidida não muda.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Sugestão da matriz não se apaga.'));
    }
}
