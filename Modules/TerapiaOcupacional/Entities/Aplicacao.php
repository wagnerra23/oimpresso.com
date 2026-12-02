<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;
use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;

/**
 * Aplicação de um instrumento funcional (to_aplicacoes · US-TO-002). Respostas por código de item, sem
 * enunciado; soma e detalhe calculados por PontuacaoFuncional. Só inclusão: é a série histórica que
 * alimenta a seção funcional do laudo (US-TO-003).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $instrumento
 * @property \Illuminate\Support\Carbon      $aplicado_em
 * @property string|null                     $momento
 * @property bool|null                       $trabalha
 * @property array<string, int>              $respostas
 * @property string                          $escore
 * @property string                          $escore_minimo
 * @property string                          $escore_maximo
 * @property string                          $percentual
 * @property array<string, array{soma: int, n: int, percentual: float}> $detalhe
 * @property int                             $autor_id
 * @property string                          $crefito_registro
 * @property string                          $crefito_uf
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 */
class Aplicacao extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'to_aplicacoes';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'instrumento', 'aplicado_em', 'momento', 'trabalha', 'respostas',
        'escore', 'escore_minimo', 'escore_maximo', 'percentual', 'detalhe', 'autor_id', 'crefito_registro', 'crefito_uf',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'aplicado_em' => 'date',
        'trabalha' => 'boolean',
        'respostas' => 'array',
        'detalhe' => 'array',
        'escore' => 'decimal:1',
        'escore_minimo' => 'decimal:1',
        'escore_maximo' => 'decimal:1',
        'percentual' => 'decimal:1',
    ];

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return array{id: int, instrumento: string, aplicado_em: string, momento: string|null, respostas: array<string, int>} */
    public function paraMapa(): array
    {
        return [
            'id' => (int) $this->id,
            'instrumento' => (string) $this->instrumento,
            'aplicado_em' => $this->aplicado_em->toDateString(),
            'momento' => $this->momento,
            'respostas' => array_map('intval', (array) $this->respostas),
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->instrumento, CatalogoFuncional::INSTRUMENTOS, true)) {
                throw new InvalidArgumentException("Instrumento desconhecido: {$a->instrumento}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Aplicação não se altera: aplique de novo.'));
        static::deleting(static fn () => throw new LogicException('Aplicação não se apaga: é a série histórica do laudo.'));
    }
}