<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Uma troca de modo da empresa (dfib_modo_trocas). Só inclusão — o banco também recusa.
 *
 * @property int         $id
 * @property int         $business_id
 * @property string      $modo
 * @property string      $versao_algoritmo
 * @property string|null $cep_parecer
 * @property string|null $protocolo
 * @property string|null $notificacao_anvisa
 * @property int|null    $user_id
 */
class ModoTroca extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'dfib_modo_trocas';

    protected $fillable = ['business_id', 'modo', 'versao_algoritmo', 'cep_parecer', 'protocolo', 'notificacao_anvisa', 'user_id'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Troca de modo não se altera: grave uma nova.'));
        static::deleting(static fn () => throw new LogicException('Troca de modo não se apaga.'));
    }
}
