<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participante da equipe de cuidado (lc_membros, FHIR CareTeam.participant · ADR 0461 D3 · US-LC-002).
 * Profissional tem papel ligado a um conselho e número de registro; paciente e cuidador também
 * fazem parte da equipe, sem conselho. Sair da equipe grava `saiu_em`: a linha fica (log e metas).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property string                          $tipo
 * @property string                          $papel
 * @property int|null                        $user_id
 * @property string|null                     $nome
 * @property string|null                     $conselho
 * @property string|null                     $registro
 * @property string|null                     $uf
 * @property bool                            $coordenador
 * @property \Illuminate\Support\Carbon      $entrou_em
 * @property \Illuminate\Support\Carbon|null $saiu_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Plano                      $plano
 * @property-read User|null                  $usuario
 */
class Membro extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['profissional', 'paciente', 'cuidador'];

    protected $table = 'lc_membros';

    protected $fillable = [
        'business_id', 'plano_id', 'tipo', 'papel', 'user_id', 'nome', 'conselho', 'registro', 'uf', 'coordenador', 'entrou_em', 'saiu_em',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'user_id' => 'integer',
        'coordenador' => 'boolean',
        'entrou_em' => 'date',
        'saiu_em' => 'date',
    ];

    /** @return BelongsTo<Plano, $this> */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class, 'plano_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<Membro>  $q
     * @return Builder<Membro>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->whereNull($q->qualifyColumn('saiu_em'));
    }

    public function ativo(): bool
    {
        return $this->saiu_em === null;
    }

    /** Papéis de profissional (os que têm conselho), na ordem da config. @return list<string> */
    public static function papeisProfissionais(): array
    {
        return array_keys(array_filter((array) config('linhacuidado.papeis', []), static fn ($p) => ! empty($p['conselho'])));
    }

    public static function conselhoDoPapel(string $papel): ?string
    {
        $c = config("linhacuidado.papeis.{$papel}.conselho");

        return is_string($c) ? $c : null;
    }

    public static function rotuloDoPapel(string $papel): string
    {
        return (string) config("linhacuidado.papeis.{$papel}.rotulo", $papel);
    }
}
