<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Consentimento do paciente para compartilhar com a equipe do plano (lc_consentimentos ·
 * US-LC-006 · ADR 0461 D4 · LGPD Art. 11, I). Revoga-se por `revogado_em`; não se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property string                          $versao
 * @property string                          $canal
 * @property \Illuminate\Support\Carbon      $concedido_em
 * @property \Illuminate\Support\Carbon|null $revogado_em
 * @property int|null                        $registrado_por
 */
class Consentimento extends Model
{
    use HasBusinessScope;

    public const VERSAO = 'lc-equipe-v1';

    protected $table = 'lc_consentimentos';

    protected $fillable = ['business_id', 'plano_id', 'versao', 'canal', 'concedido_em', 'revogado_em', 'registrado_por'];

    protected $casts = ['plano_id' => 'integer', 'concedido_em' => 'datetime', 'revogado_em' => 'datetime', 'registrado_por' => 'integer'];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Consentimento é prova do aceite: revogue, não apague.'));
    }

    /** @param  Builder<self>  $q */
    public function scopeVigentes(Builder $q): void
    {
        $q->whereNull('revogado_em');
    }
}
