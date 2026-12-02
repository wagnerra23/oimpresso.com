<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perfil OAB do advogado da associação (jr_advogados · US-JURIDICO-001). Só cadastro: número e UF da OAB.
 * Sem nota, avaliação, preço ou ordem de destaque (TED OAB/SP 2025 — banco só com cadastro é permitido).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $oab_numero
 * @property string                          $oab_uf
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null                  $usuario
 */
class Advogado extends Model
{
    use HasBusinessScope;

    protected $table = 'jr_advogados';

    protected $fillable = ['business_id', 'user_id', 'oab_numero', 'oab_uf', 'situacao'];

    protected $casts = ['user_id' => 'integer'];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<Advogado>  $q
     * @return Builder<Advogado>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('situacao'), 'ativo');
    }

    public function nome(): string
    {
        $u = $this->usuario;

        return $u !== null ? trim(($u->first_name ?? '').' '.($u->last_name ?? '')) : 'Advogado #'.$this->id;
    }

    public function oab(): string
    {
        return 'OAB/'.$this->oab_uf.' '.$this->oab_numero;
    }
}
