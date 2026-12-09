<?php

namespace Modules\LinhaCuidado\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Mensagem do mural de discussão de caso (lc_mural · US-LC-007 · ADR 0461 D2). Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $membro_id
 * @property string                          $texto
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read Membro                     $membro
 */
class MensagemDoMural extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_mural';

    protected $fillable = ['business_id', 'plano_id', 'membro_id', 'texto'];

    protected $casts = ['plano_id' => 'integer', 'membro_id' => 'integer', 'texto' => CifradoEmRepouso::class];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Mensagem do mural não se altera: escreva outra.'));
        static::deleting(static fn () => throw new LogicException('Mensagem do mural não se apaga.'));
    }

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'membro_id');
    }
}
