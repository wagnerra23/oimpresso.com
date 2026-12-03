<?php

namespace Modules\Psicologia\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Evolução para a equipe (psi_evolucoes · US-PSI-002): texto curto que o psicólogo escreve e
 * publica de propósito. É a ÚNICA coisa do Psicologia que sai para a equipe do LinhaCuidado,
 * que a lê por {@see self::publicadasDoPlano()} (Model do dono · ADR 0461 D4/D5 · US-LC-006).
 * Não há coluna nem código que ligue a evolução ao registro privado: nada é derivado dele.
 * Publicada, não se altera nem se apaga — corrige-se com outra evolução.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $autor_id
 * @property string                          $texto
 * @property \Illuminate\Support\Carbon      $publicada_em
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read Psicologo                  $autor
 */
class Evolucao extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'psi_evolucoes';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'autor_id', 'texto', 'publicada_em'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'texto' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'publicada_em' => 'datetime',
    ];

    /** @return BelongsTo<Psicologo, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Psicologo::class, 'autor_id');
    }

    /**
     * Contrato com o LinhaCuidado: as evoluções publicadas de um plano, mais novas primeiro,
     * com o autor e o CRP. Nada do registro privado entra aqui.
     *
     * @return Collection<int, array{id: int, texto: string, autor: string, inscricao: string, publicada_em: string}>
     */
    public static function publicadasDoPlano(int $planoId): Collection
    {
        return static::query()->with('autor.usuario:id,first_name,last_name')
            ->where('plano_id', $planoId)->latest('publicada_em')->latest('id')->get()
            ->map(static fn (self $e) => [
                'id' => (int) $e->id,
                'texto' => $e->texto,
                'autor' => $e->autor->nome(),
                'inscricao' => $e->autor->inscricao(),
                'publicada_em' => $e->publicada_em->toIso8601String(),
            ])->values();
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Evolução publicada não se altera: publique outra.'));
        static::deleting(static fn () => throw new LogicException('Evolução publicada não se apaga.'));
    }
}