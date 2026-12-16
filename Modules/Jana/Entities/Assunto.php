<?php

declare(strict_types=1);

namespace Modules\Jana\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Um assunto da tela única da Jana (UC-JUNICA-55): a conversa de uma pessoa sobre um tema
 * (Cobrança, Produção…). A conversa dele fica em `jana_conversas` com status {@see Conversa}
 * `assunto`; por isso não aparece nas conversas anteriores nem vira a conversa de hoje.
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão; quem lê passa `business_id`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property int $conversa_id
 * @property string $nome
 * @property string|null $modulo
 * @property bool $criado_pela_pessoa
 * @property list<string>|null $combinados  o que a pessoa pediu para lembrar só aqui (UC-JUNICA-56)
 */
class Assunto extends Model
{
    use HasBusinessScope;

    /** Status da conversa de um assunto em `jana_conversas`. */
    public const STATUS_DA_CONVERSA = 'assunto';

    public const MAX_NOME = 24;

    protected $table = 'jana_assuntos';

    protected $fillable = ['business_id', 'user_id', 'conversa_id', 'nome', 'modulo', 'criado_pela_pessoa', 'combinados'];

    protected $casts = ['user_id' => 'integer', 'conversa_id' => 'integer', 'criado_pela_pessoa' => 'boolean', 'combinados' => 'array'];
}
