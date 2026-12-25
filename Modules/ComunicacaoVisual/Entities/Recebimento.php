<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Sinal ou parcela que o cliente já pagou de uma OS (US-COMVIS-081). Valor negativo é o que foi devolvido a ele.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; o serviço também filtra o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property string $valor
 * @property string $na_venda quanto já entrou como pagamento em venda (a entrega em partes usa o sinal aos poucos)
 * @property string $forma
 * @property \Illuminate\Support\Carbon $recebido_em
 * @property int|null $transaction_id
 * @property \Illuminate\Support\Carbon|null $desfeito_em
 * @property int|null $user_id
 * @property string|null $chave o envio da tela que criou esta linha: repetido, não conta duas vezes
 */
class Recebimento extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_recebimentos';

    protected $fillable = ['business_id', 'os_id', 'valor', 'forma', 'recebido_em', 'user_id', 'chave'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'valor' => 'decimal:2', 'na_venda' => 'decimal:2', 'recebido_em' => 'date', 'transaction_id' => 'integer', 'desfeito_em' => 'datetime', 'user_id' => 'integer'];
}
