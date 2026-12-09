<?php

namespace Modules\Medicina\Entities;

use App\Casts\CifradoEmRepousoJson;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Documento médico emitido no prontuário (med_documentos · US-MED-004/006/007). Só inclusão.
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $plano_id
 * @property int                        $paciente_id
 * @property string                     $tipo
 * @property array<string, mixed>       $conteudo
 * @property string                     $codigo_verificacao
 * @property int                        $medico_id
 * @property int                        $user_id
 * @property \Illuminate\Support\Carbon $created_at
 */
class Documento extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const TIPOS = [
        'laudo' => 'Laudo médico (Lei 15.176)',
        'exames' => 'Pedido de exames',
        'encaminhamento' => 'Encaminhamento interno',
        'atestado' => 'Atestado médico',
    ];

    public const UPDATED_AT = null;

    protected $table = 'med_documentos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'tipo', 'conteudo', 'codigo_verificacao', 'medico_id', 'user_id'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'conteudo' => CifradoEmRepousoJson::class, 'medico_id' => 'integer', 'user_id' => 'integer'];

    protected static function booted(): void
    {
        static::creating(static function (self $d) {
            $d->codigo_verificacao ??= Str::lower(Str::random(32));
        });
    }
}
