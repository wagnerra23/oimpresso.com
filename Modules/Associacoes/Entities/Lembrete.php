<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração de um lembrete da associação (assoc_lembretes · ADR 0470, canvas AssocLembretes):
 * ligado ou não, canal e texto. Uma linha por empresa e chave. O envio ainda não está ligado.
 *
 * @property int $id
 * @property int $business_id
 * @property string $chave
 * @property bool $ativo
 * @property string $canal
 * @property string $modelo
 */
class Lembrete extends Model
{
    use HasBusinessScope;

    public const CANAIS = ['whatsapp', 'email'];

    protected $table = 'assoc_lembretes';

    protected $fillable = ['business_id', 'chave', 'ativo', 'canal', 'modelo', 'updated_by'];

    protected $casts = ['ativo' => 'boolean'];
}