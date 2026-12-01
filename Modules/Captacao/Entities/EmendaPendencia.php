<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Pendência apontada pelo órgão no SIGEF/SC Transferências para uma emenda
 * (captacao_emenda_pendencias · US-CAPT-006). Não se apaga: é marcada como resolvida.
 *
 * @property int $id
 * @property int $business_id
 * @property int $emenda_id
 * @property string $descricao
 * @property \Illuminate\Support\Carbon|null $prazo
 * @property \Illuminate\Support\Carbon|null $resolvida_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class EmendaPendencia extends Model
{
    use HasBusinessScope;

    protected $table = 'captacao_emenda_pendencias';

    protected $fillable = ['business_id', 'emenda_id', 'descricao', 'prazo', 'resolvida_em', 'created_by'];

    protected $casts = ['prazo' => 'date', 'resolvida_em' => 'date'];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Pendência não se apaga: marque como resolvida.'));
    }

    public function emenda(): BelongsTo
    {
        return $this->belongsTo(Emenda::class, 'emenda_id');
    }
}