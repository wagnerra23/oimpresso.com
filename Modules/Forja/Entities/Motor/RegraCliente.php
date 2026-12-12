<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Regra do dono para um cliente (ADR 0496, fase 4).
 *
 * - `nao_cobrar`: o motor não propõe nem manda cobrança a este cliente (cobrar, lembrar título
 *   grande, lembrar antes do vencimento). Nasce na tela ou quando o dono diz "não cobrar o João"
 *   na conversa.
 * - `tom` (`valor` = formal | amigavel): muda o jeito de escrever a mensagem a este cliente.
 *   Valores, títulos e destinatário continuam saindo do banco.
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o escopo não
 * filtra: quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contato_id
 * @property string $tipo
 * @property string|null $valor
 * @property int|null $criado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class RegraCliente extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_regras_cliente';

    protected $fillable = ['business_id', 'contato_id', 'tipo', 'valor', 'criado_por'];

    protected $casts = ['contato_id' => 'integer', 'criado_por' => 'integer'];

    public const NAO_COBRAR = 'nao_cobrar';
    public const TOM = 'tom';

    public const TONS = ['formal', 'amigavel'];
}
