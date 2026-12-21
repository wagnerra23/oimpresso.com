<?php

declare(strict_types=1);

namespace Modules\Financeiro\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * O título passou a quitado, ou deixou de ser quitado sem ser cancelado (estorno da baixa).
 *
 * Porta pública do Financeiro para quem tem documento ligado ao título pela origem (US-RB-066:
 * a fatura recorrente quitada à mão, em dinheiro ou Pix direto, passa a paga). Sai de um único
 * ponto, o `updated` do model `Titulo`, então vale para todo caminho de baixa e estorno que salva
 * o model; quem grava `fin_titulos` por `DB::table()` não passa aqui.
 *
 * Só escalares (Tier 0: o business_id vem do título). Valor em centavos inteiros: o líquido das
 * baixas do título, estornos descontados, retenção incluída. Sai DENTRO da transação da
 * baixa: se ela for desfeita, o que os ouvintes gravaram na mesma conexão é desfeito junto.
 */
final class TituloQuitacaoMudou
{
    use Dispatchable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $tituloId,
        public readonly ?string $origem,
        public readonly ?int $origemId,
        public readonly ?string $origemChave,
        public readonly bool $quitado,
        public readonly int $baixadoCentavos,
        public readonly string $data,
    ) {}
}
