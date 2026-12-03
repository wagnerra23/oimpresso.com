<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro do profissional no conselho, conferido na consulta pública (lc_registros_conselho ·
 * US-LC-017 · ADR 0472). Um por usuário e conselho, dentro da empresa.
 *
 * Só `situacao = ativo` com `conferido_em` preenchido deixa escrever no prontuário
 * ({@see \Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho}). Pendente, suspenso,
 * cancelado ou não encontrado: o profissional lê o que a permissão deixa e não escreve.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $conselho
 * @property string                          $numero
 * @property string                          $uf
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $conferido_em
 * @property string|null                     $fonte
 * @property string|null                     $conferido_via
 * @property int|null                        $conferido_por
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null                  $usuario
 */
class RegistroConselho extends Model
{
    use HasBusinessScope;

    public const CONSELHOS = ['CRM', 'CRP', 'CRN', 'CREFITO', 'CREF', 'CRESS'];

    public const SITUACOES = [
        'pendente' => 'Não conferido',
        'ativo' => 'Ativo',
        'suspenso' => 'Suspenso',
        'cancelado' => 'Cancelado',
        'nao_encontrado' => 'Não encontrado',
    ];

    protected $table = 'lc_registros_conselho';

    protected $fillable = ['business_id', 'user_id', 'conselho', 'numero', 'uf', 'situacao', 'conferido_em', 'fonte', 'conferido_via', 'conferido_por', 'created_by'];

    protected $casts = [
        'user_id' => 'integer',
        'conferido_em' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Conferido e ativo no conselho: o único estado que escreve. */
    public function liberaEscrita(): bool
    {
        return $this->situacao === 'ativo' && $this->conferido_em !== null;
    }
}