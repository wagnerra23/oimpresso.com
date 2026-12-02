<?php

namespace Modules\EducacaoFisica\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Decisão do profissional sobre a sugestão do motor de dose (ef_ajustes_dose · US-EF-003 · ADR 0461).
 * O software só SUGERE ({@see \Modules\EducacaoFisica\Services\MotorDose}); quem decide é o profissional,
 * e fica gravada a evidência (dor de 24 h, Borg), a regra e a versão dela. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $plano_individual_id
 * @property int                             $dor_base
 * @property int                             $dor_24h
 * @property int                             $borg
 * @property string                          $regra
 * @property string                          $versao
 * @property int                             $volume_de
 * @property int                             $volume_para
 * @property int                             $nivel_de
 * @property int                             $nivel_para
 * @property string                          $decisao
 * @property string|null                     $nota
 * @property int                             $autor_id
 * @property string                          $conselho
 * @property string                          $registro
 * @property string                          $uf
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 */
class AjusteDose extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const DECISOES = ['aprovada', 'recusada'];

    protected $table = 'ef_ajustes_dose';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'plano_individual_id', 'dor_base', 'dor_24h', 'borg', 'regra', 'versao',
        'volume_de', 'volume_para', 'nivel_de', 'nivel_para', 'decisao', 'nota', 'autor_id', 'conselho', 'registro', 'uf',
    ];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0472 · C1-09).
        'nota' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'plano_individual_id' => 'integer',
        'dor_base' => 'integer',
        'dor_24h' => 'integer',
        'borg' => 'integer',
        'volume_de' => 'integer',
        'volume_para' => 'integer',
        'nivel_de' => 'integer',
        'nivel_para' => 'integer',
        'autor_id' => 'integer',
    ];

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Ajuste de dose não se altera.'));
        static::deleting(static fn () => throw new LogicException('Ajuste de dose não se apaga.'));
    }
}
