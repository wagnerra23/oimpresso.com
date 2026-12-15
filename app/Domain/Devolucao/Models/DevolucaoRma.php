<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * RMA — envio ao fabricante (Devolução V3.2, onda 5, 2026-12-09, decisão do Luiz "rma OK").
 *
 * Um RMA por fornecedor, com itens que o cliente devolveu (itens "Devolver" de ocorrências
 * efetivadas). Só o serviço RmaDaDevolucao grava aqui.
 *
 *   aberto → enviado → substituido (o fabricante trocou: o estoque volta)
 *                    → creditado   (título a receber do fornecedor no Financeiro)
 *                    → recusado    (estoque fica fora, nada no Financeiro)
 *   aberto | enviado → cancelado   (o envio é desfeito)
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $sequencial
 * @property string $numero
 * @property int $contact_id
 * @property string $estado
 * @property \Illuminate\Support\Carbon|null $enviado_em
 * @property \Illuminate\Support\Carbon|null $resolvido_em
 * @property string|null $valor_credito
 * @property int|null $titulo_id
 * @property int|null $ajuste_transaction_id
 * @property string|null $observacao
 * @property string|null $motivo_cancelamento
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class DevolucaoRma extends Model
{
    use HasBusinessScope;

    public const ESTADO_ABERTO = 'aberto';

    public const ESTADO_ENVIADO = 'enviado';

    public const ESTADO_SUBSTITUIDO = 'substituido';

    public const ESTADO_CREDITADO = 'creditado';

    public const ESTADO_RECUSADO = 'recusado';

    public const ESTADO_CANCELADO = 'cancelado';

    /** Rótulos da tela, na ordem do fluxo. */
    public const ESTADOS = [
        self::ESTADO_ABERTO => 'Aberto',
        self::ESTADO_ENVIADO => 'Enviado',
        self::ESTADO_SUBSTITUIDO => 'Substituído',
        self::ESTADO_CREDITADO => 'Creditado',
        self::ESTADO_RECUSADO => 'Recusado',
        self::ESTADO_CANCELADO => 'Cancelado',
    ];

    /** Resultados que o fabricante pode dar a um RMA enviado. */
    public const RESULTADOS = [self::ESTADO_SUBSTITUIDO, self::ESTADO_CREDITADO, self::ESTADO_RECUSADO];

    protected $table = 'devolucao_rmas';

    protected $guarded = ['id'];

    protected $casts = [
        'sequencial' => 'integer',
        'enviado_em' => 'datetime',
        'resolvido_em' => 'datetime',
        'valor_credito' => 'decimal:4',
    ];

    /**
     * @return HasMany<DevolucaoRmaItem, $this>
     */
    public function itens(): HasMany
    {
        return $this->hasMany(DevolucaoRmaItem::class, 'rma_id');
    }

    /** Número de exibição: RMA-0001 para o sequencial 1 da empresa. */
    public static function formatarNumero(int $sequencial): string
    {
        return sprintf('RMA-%04d', $sequencial);
    }
}
