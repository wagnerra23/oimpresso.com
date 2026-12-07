<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma tentativa de tarefa medida no navegador (uso real).
 *
 * Só contagens e tempos — nenhum dado pessoal, valor ou texto digitado.
 * Multi-tenant Tier 0: HasBusinessScope; `business_id` vem SEMPRE da sessão no
 * servidor (UsabilidadeEventoController), nunca do cliente.
 *
 * @property int $business_id
 * @property string $tarefa
 * @property string $tela
 * @property string $resultado
 * @property int $duracao_ms
 * @property int $cliques
 * @property int $campos
 * @property int $erros_validacao
 * @property int $erros_console
 * @property string|null $papel
 * @property string $sessao_hash
 */
class UsabilidadeEvento extends Model
{
    use HasBusinessScope;

    public const CONCLUIU = 'concluiu';

    public const ABANDONOU = 'abandonou';

    public const UPDATED_AT = null;

    protected $table = 'usabilidade_eventos';

    protected $guarded = ['id'];

    protected $casts = [
        'business_id'     => 'integer',
        'duracao_ms'      => 'integer',
        'cliques'         => 'integer',
        'campos'          => 'integer',
        'erros_validacao' => 'integer',
        'erros_console'   => 'integer',
        'versao_coletor'  => 'integer',
        'created_at'      => 'datetime',
    ];
}
