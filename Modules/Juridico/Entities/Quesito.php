<?php

namespace Modules\Juridico\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Quesito da perícia (jr_quesitos · US-JURIDICO-013/017 · ADR 0468 D4). Catálogo GLOBAL e versionado: o texto do
 * quesito é referência igual para todos os escritórios e não carrega dado de cliente, por isso não tem business_id.
 * Mudar o texto = gravar uma versão nova; a matriz guarda a versão que usou.
 *
 * @property int    $id
 * @property string $modelo
 * @property string $codigo
 * @property string $texto
 * @property string $origem
 * @property int    $versao
 * @property int    $ordem
 */
class Quesito extends Model
{
    protected $table = 'jr_quesitos';

    protected $fillable = ['modelo', 'codigo', 'texto', 'origem', 'versao', 'ordem'];

    protected $casts = ['versao' => 'integer', 'ordem' => 'integer'];

    protected static function booted(): void
    {
        // Mudança de texto é versão nova (US-JURIDICO-017): a ligação da matriz aponta para o id da versão usada.
        static::updating(static fn () => throw new \LogicException('Quesito não se edita: grave uma versão nova.'));
        static::deleting(static fn () => throw new \LogicException('Quesito não se apaga: grave uma versão nova.'));
    }
}
