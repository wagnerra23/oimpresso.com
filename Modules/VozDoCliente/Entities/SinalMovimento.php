<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma ação sobre o chamado. Append-only: nunca se edita nem se apaga.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $sinal_id
 * @property string      $acao
 * @property string|null $motivo
 * @property string|null $tarefa
 * @property int|null    $user_id
 * @property string|null $autor_nome
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class SinalMovimento extends Model
{
    use HasBusinessScope;

    public const ACEITO = 'aceito';

    public const RECUSADO = 'recusado';

    public const CONCLUIDO = 'concluido';

    public const RETOMADO = 'retomado';

    public const FECHADO = 'fechado';

    public const REABERTO = 'reaberto';

    /** A equipe perguntou; o texto da pergunta vai em `motivo`. */
    public const PERGUNTOU = 'perguntou';

    /** Quem relatou respondeu a pergunta. */
    public const RESPONDEU = 'respondeu';

    /** Quem relatou disse que ainda não resolveu. */
    public const VOLTOU = 'voltou';

    protected $table = 'voz_sinal_movimentos';

    public const UPDATED_AT = null;

    protected $fillable = ['business_id', 'sinal_id', 'acao', 'motivo', 'tarefa', 'user_id', 'autor_nome'];

    protected $casts = ['created_at' => 'datetime'];
}
