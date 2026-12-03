<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Ligação prova × quesito da matriz (jr_prova_quesito · US-JURIDICO-013/017). Só inclusão: mudar a força ou o
 * trecho é gravar outra linha; a matriz lê a mais recente de cada par. O trecho é dado de saúde e fica cifrado.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $prova_id
 * @property int         $quesito_id
 * @property string      $forca
 * @property string|null $trecho
 * @property int         $registrado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class ProvaQuesito extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const FORCAS = ['forte', 'parcial', 'falta'];

    public const UPDATED_AT = null;

    protected $table = 'jr_prova_quesito';

    protected $fillable = ['business_id', 'prova_id', 'quesito_id', 'forca', 'trecho', 'registrado_por'];

    protected $casts = [
        'prova_id' => 'integer',
        'quesito_id' => 'integer',
        'trecho' => 'encrypted',
        'registrado_por' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $l) {
            if (! in_array($l->forca, self::FORCAS, true)) {
                throw new InvalidArgumentException("Força desconhecida: {$l->forca}.");
            }
        });
    }
}
