<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Perfil CRESS do assistente social na empresa (ss_perfis · US-SS-001). Só quem tem perfil ativo
 * abre o compartimento sigiloso. Desligar não apaga: grava `desligado_em` e exige a transferência.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $cress_numero
 * @property string                          $cress_regiao
 * @property string                          $uf
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $desligado_em
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null                  $usuario
 */
class Perfil extends Model
{
    use HasBusinessScope;

    public const SITUACOES = ['ativo', 'desligado'];

    protected $table = 'ss_perfis';

    protected $fillable = ['business_id', 'user_id', 'cress_numero', 'cress_regiao', 'uf', 'situacao', 'desligado_em', 'created_by'];

    protected $casts = ['user_id' => 'integer', 'desligado_em' => 'datetime'];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<Perfil>  $q
     * @return Builder<Perfil>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('situacao'), 'ativo');
    }

    public function ativo(): bool
    {
        return $this->situacao === 'ativo';
    }
}
