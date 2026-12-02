<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Uma leitura do extrato do CNIS (jr_cnis · US-JURIDICO-004). Guarda os vínculos lidos e o resumo do tempo,
 * nunca valor de benefício. Ler de novo é gravar outra linha: o histórico fica.
 *
 * @property int                                                   $id
 * @property int                                                   $business_id
 * @property int                                                   $caso_id
 * @property string                                                $texto_hash
 * @property list<array<string, mixed>>                            $vinculos
 * @property array<string, mixed>                                  $resumo
 * @property string|null                                           $arquivo
 * @property int                                                   $importado_por
 * @property \Illuminate\Support\Carbon|null                       $created_at
 */
class Cnis extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'jr_cnis';

    protected $fillable = ['business_id', 'caso_id', 'texto_hash', 'vinculos', 'resumo', 'arquivo', 'importado_por'];

    protected $casts = [
        'caso_id' => 'integer',
        'vinculos' => 'array',
        'resumo' => 'array',
        'importado_por' => 'integer',
    ];
}
