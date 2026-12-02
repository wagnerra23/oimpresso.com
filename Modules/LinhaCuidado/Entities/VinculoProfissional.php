<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo do profissional com uma associação (lc_vinculos_profissionais · US-LC-016 · ADR 0472).
 *
 * Cada associação é uma empresa (ADR 0464 D1). O profissional que atende em mais de uma tem um
 * usuário em cada empresa; o vínculo diz que o usuário `user_id` DESTA empresa pode ser assumido
 * por quem entrou com o login `origem_user_id`. Quem cria e remove é a própria empresa. Removido,
 * o acesso cai no próximo request ({@see \Modules\LinhaCuidado\Http\Middleware\VinculoDoProfissionalVigente}).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property int                             $origem_user_id
 * @property bool                            $ativo
 * @property \Illuminate\Support\Carbon|null $aceito_em
 * @property \Illuminate\Support\Carbon|null $removido_em
 * @property int|null                        $removido_por
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null                  $usuario
 * @property-read User|null                  $origem
 */
class VinculoProfissional extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_vinculos_profissionais';

    protected $fillable = ['business_id', 'user_id', 'origem_user_id', 'ativo', 'aceito_em', 'removido_em', 'removido_por', 'created_by'];

    protected $casts = [
        'user_id' => 'integer',
        'origem_user_id' => 'integer',
        'ativo' => 'boolean',
        'aceito_em' => 'datetime',
        'removido_em' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function origem(): BelongsTo
    {
        return $this->belongsTo(User::class, 'origem_user_id');
    }

    /**
     * @param  Builder<VinculoProfissional>  $q
     * @return Builder<VinculoProfissional>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('ativo'), true)->whereNull($q->qualifyColumn('removido_em'));
    }
}