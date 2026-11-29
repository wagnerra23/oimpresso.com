<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Respostas do paciente que pré-preenchem a confirmação (dfib_avaliacoes). Só inclusão.
 *
 * @property int                                 $id
 * @property int                                 $business_id
 * @property int|null                            $contact_id
 * @property array<int|string, int|null>         $itens_paciente
 * @property int|null                            $user_id
 * @property \Illuminate\Support\Carbon|null     $created_at
 * @property-read Registro|null                  $registro
 * @property-read Encerramento|null              $encerramento
 * @property-read Assinatura|null                $assinatura
 */
class Avaliacao extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'dfib_avaliacoes';

    protected $fillable = ['business_id', 'contact_id', 'itens_paciente', 'user_id'];

    protected $casts = ['itens_paciente' => 'array'];

    public function registro(): HasOne
    {
        return $this->hasOne(Registro::class, 'avaliacao_id');
    }

    public function assinatura(): HasOne
    {
        return $this->hasOne(Assinatura::class, 'avaliacao_id');
    }

    public function encerramento(): HasOne
    {
        return $this->hasOne(Encerramento::class, 'avaliacao_id');
    }
}
