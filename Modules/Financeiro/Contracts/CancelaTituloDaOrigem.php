<?php

declare(strict_types=1);

namespace Modules\Financeiro\Contracts;

/**
 * Porta pública do Financeiro para outro módulo desfazer a conta a receber que ele mesmo pediu
 * (par de {@see CriaTituloAReceber}). Só cancela título sem nenhuma baixa: dinheiro já recebido
 * se estorna no Financeiro, por quem tem acesso a ele.
 *
 * Tier 0: tudo no `business_id` pedido, nunca o da sessão.
 */
interface CancelaTituloDaOrigem
{
    public const CANCELADO = 'cancelado';

    /** Não há título, ou ele já estava cancelado: nada a fazer. */
    public const SEM_TITULO = 'sem_titulo';

    /** Já teve recebimento: o título fica como está. */
    public const RECEBIDO = 'recebido';

    /** @return self::CANCELADO|self::SEM_TITULO|self::RECEBIDO */
    public function cancelarDaOrigem(int $businessId, string $origemTipo, int $origemId, string $motivo, ?int $autorId = null, ?int $parcelaNumero = null): string;

    /**
     * Reabre a conta que este mesmo pedido tinha cancelado, com o valor de agora. Devolve false quando não
     * há conta cancelada dessa origem (quem chama cria uma nova pela {@see CriaTituloAReceber}).
     */
    public function reabrirDaOrigem(int $businessId, string $origemTipo, int $origemId, float $valor, ?int $autorId = null, ?int $parcelaNumero = null): bool;
}
