<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Registro do compartimento sigiloso do Serviço Social (ss_sigilosos · US-SS-001 · Res. CFESS
 * 556/2009). O texto é cifrado. Nada se apaga e o texto não muda: só o custodiante (e o lacre)
 * mudam, pela transferência formal no desligamento.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property string                          $texto
 * @property int                             $autor_user_id
 * @property int|null                        $custodiante_user_id
 * @property bool                            $lacrado
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Sigiloso extends Model
{
    use HasBusinessScope;

    public const TIPOS = [
        'anotacao' => 'Anotação técnica',
        'entrevista' => 'Entrevista',
        'visita' => 'Visita domiciliar',
        'contato' => 'Contato com a rede',
    ];

    /** Únicas colunas que a transferência pode mudar. */
    private const MUTAVEIS = ['custodiante_user_id', 'lacrado', 'updated_at'];

    protected $table = 'ss_sigilosos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'tipo', 'texto', 'autor_user_id', 'custodiante_user_id', 'lacrado'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_user_id' => 'integer',
        'custodiante_user_id' => 'integer',
        'texto' => 'encrypted',
        'lacrado' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $s) {
            $proibidas = array_diff(array_keys($s->getDirty()), self::MUTAVEIS);
            if ($proibidas !== []) {
                throw new LogicException('Registro sigiloso não se altera: escreva um registro novo.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Registro sigiloso não se apaga (Res. CFESS 556/2009).'));
    }
}
