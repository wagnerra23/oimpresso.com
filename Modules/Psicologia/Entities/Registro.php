<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;
use Modules\Psicologia\Casts\CifradoPorEmpresa;

/**
 * Registro privado do psicólogo (psi_registros · Res. CFP 001/2009 · US-PSI-001/003).
 *
 * Nunca consulte esta tabela direto numa tela: use {@see \Modules\Psicologia\Services\PsicologiaAcesso::registrosVisiveis()},
 * que devolve só o que o autor escreveu e o que outro autor liberou para ele. Nem o dono da
 * empresa nem o superadmin passam por outro caminho. O conteúdo é cifrado com a chave da empresa.
 * Sem alteração e sem exclusão: corrigir é gravar um registro novo com `retifica_id`.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $autor_id
 * @property string                          $tipo
 * @property \Illuminate\Support\Carbon      $atendido_em
 * @property string                          $conteudo
 * @property int|null                        $retifica_id
 * @property \Illuminate\Support\Carbon      $guardar_ate
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read Psicologo                  $autor
 */
class Registro extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'psi_registros';

    // business_id primeiro: o cast do conteúdo precisa da empresa para escolher a chave.
    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'autor_id', 'tipo', 'atendido_em', 'conteudo', 'retifica_id', 'guardar_ate'];

    protected $hidden = ['conteudo'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'retifica_id' => 'integer',
        'atendido_em' => 'date',
        'guardar_ate' => 'date',
        'conteudo' => CifradoPorEmpresa::class,
    ];

    /** @return BelongsTo<Psicologo, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Psicologo::class, 'autor_id');
    }

    protected static function booted(): void
    {
        static::creating(static function (self $r) {
            if (! array_key_exists($r->tipo, (array) config('psicologia.tipos_registro'))) {
                throw new InvalidArgumentException("Tipo de registro desconhecido: {$r->tipo}.");
            }
            $r->guardar_ate ??= $r->atendido_em->copy()->addYears((int) config('psicologia.guarda_anos', 5));
        });
        static::updating(static fn () => throw new LogicException('Registro psicológico não se altera: grave um registro novo que retifica.'));
        static::deleting(static fn () => throw new LogicException('Registro psicológico não se apaga (Res. CFP 001/2009).'));
    }
}