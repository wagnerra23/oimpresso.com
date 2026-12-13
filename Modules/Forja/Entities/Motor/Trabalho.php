<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarefa do gerente (onda B do gerente de gabinete): trabalho de vários passos que o gerente toca
 * para o dono. Não é cartão: o cartão ({@see Tarefa}) é uma decisão com nota e grupo de controle;
 * o trabalho junta passos (e, quando algo sai da empresa, os cartões que o dono aprova).
 *
 * Estados: `trabalhando` (o gerente toca), `precisa_de_voce` (o próximo passo é do dono),
 * `parado` (com `motivo`) e `feito` (com `resultado`). O estado sai dos passos
 * ({@see \Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente::andamento}).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o escopo não
 * filtra: quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $user_id
 * @property string $chave
 * @property string $origem
 * @property int|null $origem_id
 * @property string $tipo
 * @property string $titulo
 * @property string|null $pedido
 * @property string $estado
 * @property string|null $motivo
 * @property string|null $resultado
 * @property string $proxima_acao
 * @property list<array<string, mixed>> $passos
 * @property array<string, mixed>|null $dados
 * @property \Illuminate\Support\Carbon|null $concluido_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Trabalho extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_trabalhos';

    protected $fillable = ['business_id', 'user_id', 'chave', 'origem', 'origem_id', 'tipo', 'titulo', 'pedido', 'estado', 'motivo', 'resultado', 'proxima_acao', 'passos', 'dados', 'concluido_em'];

    protected $casts = ['user_id' => 'integer', 'origem_id' => 'integer', 'passos' => 'array', 'dados' => 'array', 'concluido_em' => 'datetime'];

    public const TRABALHANDO = 'trabalhando';
    public const PRECISA_DE_VOCE = 'precisa_de_voce';
    public const PARADO = 'parado';
    public const FEITO = 'feito';

    /** Os quatro estados, na ordem da tela. */
    public const ESTADOS = [self::PRECISA_DE_VOCE, self::TRABALHANDO, self::PARADO, self::FEITO];

    /** Estados em que o gerente ainda mexe no trabalho. */
    public const ABERTOS = [self::TRABALHANDO, self::PRECISA_DE_VOCE, self::PARADO];

    public const ORIGEM_CONVERSA = 'conversa';
    public const ORIGEM_CARTAO = 'cartao';
    public const ORIGEM_ROTINA = 'rotina';
}
