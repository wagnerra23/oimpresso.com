<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Dossiê gerado do caso (jr_dossies · US-JURIDICO-013/019). Só inclusão: cada geração é uma versão nova, com o hash
 * do PDF, para provar o que foi entregue.
 *
 * @property int    $id
 * @property int    $business_id
 * @property int    $caso_id
 * @property int    $versao
 * @property int    $paginas
 * @property string $hash
 * @property int    $gerado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Dossie extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'jr_dossies';

    protected $fillable = ['business_id', 'caso_id', 'versao', 'paginas', 'hash', 'gerado_por'];

    protected $casts = ['caso_id' => 'integer', 'versao' => 'integer', 'paginas' => 'integer', 'gerado_por' => 'integer'];
}
