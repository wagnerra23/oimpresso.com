<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Linha do tempo do processo (assoc_processo_eventos · US-ASSOC-008). Só inclusão.
 *
 * @property int $id
 * @property int $business_id
 * @property int $processo_id
 * @property string $tipo
 * @property int|null $etapa
 * @property string|null $texto
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon $em
 */
class ProcessoEvento extends Model
{
    use HasBusinessScope;

    public $timestamps = false;

    protected $table = 'assoc_processo_eventos';

    protected $fillable = ['business_id', 'processo_id', 'tipo', 'etapa', 'texto', 'user_id', 'em'];

    protected $casts = ['em' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('A linha do tempo do processo não se altera.'));
        static::deleting(static fn () => throw new LogicException('A linha do tempo do processo não se apaga.'));
    }
}
