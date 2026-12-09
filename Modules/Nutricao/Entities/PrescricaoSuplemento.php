<?php

namespace Modules\Nutricao\Entities;

use App\Casts\CifradoEmRepouso;
use App\Casts\CifradoEmRepousoJson;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Prescrição de suplementos (nut_prescricoes_suplementos · US-NUT-006 · Res. CFN 656/2020):
 * cada item com composição, forma, dose, frequência e duração; CRN carimbado. Assinada com
 * ICP-Brasil pelo serviço único da Linha de cuidado ({@see \Modules\Nutricao\Services\PrescricaoAssinavel}).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $prescrito_em
 * @property list<array<string, string>>     $itens
 * @property string|null                     $orientacao
 * @property int                             $autor_id
 * @property string                          $crn_registro
 * @property string                          $crn_uf
 * @property \Illuminate\Support\Carbon      $created_at
 */
class PrescricaoSuplemento extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'nut_prescricoes_suplementos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'prescrito_em', 'itens', 'orientacao', 'autor_id', 'crn_registro', 'crn_uf'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'autor_id' => 'integer', 'prescrito_em' => 'date', 'itens' => CifradoEmRepousoJson::class, 'orientacao' => CifradoEmRepouso::class];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Prescrição não se altera: prescreva outra.'));
        static::deleting(static fn () => throw new LogicException('Prescrição não se apaga.'));
    }
}
