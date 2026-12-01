<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Linha de cuidado (lc_linhas, ADR 0461 D2). Fibromialgia é a 1ª; cada empresa tem a sua linha,
 * criada por {@see \Modules\LinhaCuidado\Services\LinhasDeCuidado::garantir()}.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $codigo
 * @property string                          $nome
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Linha extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_linhas';

    protected $fillable = ['business_id', 'codigo', 'nome'];

    /** @return HasMany<Plano, $this> */
    public function planos(): HasMany
    {
        return $this->hasMany(Plano::class, 'linha_id');
    }
}
