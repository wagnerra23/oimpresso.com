<?php

namespace Modules\Medicina\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Registro do prontuário médico em SOAP com CID-10 (med_registros · US-MED-001). Só inclusão:
 * corrigir é escrever um ADENDO (tipo `adendo`, `registro_pai_id` na consulta). Nota marcada como
 * psiquiatria só aparece para médico com perfil ativo (US-MED-005 · ADR 0461 D4).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $medico_id
 * @property int                             $user_id
 * @property string                          $tipo
 * @property int|null                        $registro_pai_id
 * @property string|null                     $subjetivo
 * @property string|null                     $objetivo
 * @property string|null                     $avaliacao
 * @property string|null                     $conduta
 * @property string|null                     $adendo
 * @property string|null                     $cid_principal
 * @property list<string>|null               $cids_secundarios
 * @property bool                            $psiquiatria
 * @property \Illuminate\Support\Carbon      $guardar_ate
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read Medico                     $medico
 * @property-read User                       $usuario
 * @property-read Registro|null              $pai
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Registro> $adendos
 */
class Registro extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const TIPOS = ['consulta', 'adendo'];

    /** CID-10: letra, dois dígitos e, opcional, ponto + um dígito ou X (ex.: M79.7, F32, R52.2). */
    public const CID_REGEX = '/^[A-Z][0-9]{2}(\.[0-9X])?$/';

    public const UPDATED_AT = null;

    protected $table = 'med_registros';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'medico_id', 'user_id', 'tipo', 'registro_pai_id',
        'subjetivo', 'objetivo', 'avaliacao', 'conduta', 'adendo', 'cid_principal', 'cids_secundarios',
        'psiquiatria', 'guardar_ate',
    ];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'subjetivo' => CifradoEmRepouso::class,
        'objetivo' => CifradoEmRepouso::class,
        'avaliacao' => CifradoEmRepouso::class,
        'conduta' => CifradoEmRepouso::class,
        'adendo' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'medico_id' => 'integer',
        'user_id' => 'integer',
        'registro_pai_id' => 'integer',
        'cids_secundarios' => 'array',
        'psiquiatria' => 'boolean',
        'guardar_ate' => 'date',
        'created_at' => 'datetime',
    ];

    /** @return BelongsTo<Medico, $this> */
    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_id');
    }

    /** @return BelongsTo<User, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Registro, $this> */
    public function pai(): BelongsTo
    {
        return $this->belongsTo(self::class, 'registro_pai_id');
    }

    /** @return HasMany<Registro, $this> */
    public function adendos(): HasMany
    {
        return $this->hasMany(self::class, 'registro_pai_id');
    }

    /**
     * Esconde as notas de psiquiatria (e os adendos delas) de quem não é médico.
     *
     * @param  Builder<Registro>  $q
     * @return Builder<Registro>
     */
    public function scopeSemPsiquiatria(Builder $q): Builder
    {
        return $q->where($q->qualifyColumn('psiquiatria'), false);
    }

    public static function cidValido(string $cid): bool
    {
        return preg_match(self::CID_REGEX, $cid) === 1;
    }
}
