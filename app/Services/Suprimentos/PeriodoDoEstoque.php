<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Transaction;
use Carbon\Carbon;
use DomainException;

/**
 * US-ESTOQUE-009/014: o mês que a empresa fechou não muda mais. A data é a da plataforma
 * (`periodo_fechado_ate`) ou a que a própria empresa fechou na tela (US-ESTOQUE-080), a que for maior; sem nenhuma, não faz nada.
 *
 * A rede é o próprio documento (`doDocumento`, chamado por observer): seja qual for a tela, a importação ou a API, o que
 * mexe no estoque com data no período fechado não grava. As rotas usam o middleware `periodo.fechado`, que diz o motivo.
 */
final class PeriodoDoEstoque
{
    private const MOVEM = ['purchase', 'purchase_return', 'opening_stock', 'stock_adjustment', 'sell_transfer', 'purchase_transfer', 'production_purchase', 'production_sell', 'sell', 'sell_return'];

    /** Situações em que o documento ainda não mexeu no estoque. */
    private const SO_PAPEL = ['draft', 'pending', 'ordered', 'quotation'];

    private ?string $motivo = null;

    public function __construct(private readonly FechamentoMensal $fechamento) {}

    /** Mensagem da recusa se alguma data está no período fechado. */
    public function recusa(int $empresa, mixed ...$datas): ?string
    {
        $ate = $empresa > 0 ? $this->fechamento->vigente($empresa) : null;
        if ($ate === null) {
            return null;
        }
        foreach (array_filter($datas) as $data) {
            if ((int) Carbon::parse($data)->format('Ymd') <= $ate) {
                return $this->motivo = 'O período até '.Carbon::createFromFormat('Ymd', (string) $ate)?->format('d/m/Y').' está fechado. Use uma data depois dele.';
            }
        }

        return null;
    }

    public function exigirAberto(int $empresa, mixed ...$datas): void
    {
        $recusa = $this->recusa($empresa, ...$datas);
        if ($recusa !== null) {
            throw new DomainException($recusa);
        }
    }

    /** O documento nasceu, mudou ou vai sair. Pagamento, observação e o que não mexe em estoque nem valor passam. */
    public function doDocumento(Transaction $t, bool $saindo = false): void
    {
        if (! in_array($t->getAttribute('type'), self::MOVEM, true) || ($t->exists && ! $saindo && ! $t->isDirty(['transaction_date', 'status', 'location_id', 'final_total']))) {
            return;
        }
        $mexe = fn (mixed $situacao): bool => ! in_array($situacao, self::SO_PAPEL, true);
        $antes = $t->exists && $mexe($t->getOriginal('status')) ? $t->getOriginal('transaction_date') : null;
        $depois = ! $saindo && $mexe($t->getAttribute('status')) ? $t->getAttribute('transaction_date') : null;
        $this->exigirAberto((int) $t->getAttribute('business_id'), $antes, $depois);
    }

    /** Mensagem da recusa se este documento já mexeu no estoque dentro do período fechado. */
    public function recusaDeMudar(Transaction $t): ?string
    {
        return in_array($t->getAttribute('type'), self::MOVEM, true) && ! in_array($t->getAttribute('status'), self::SO_PAPEL, true)
            ? $this->recusa((int) $t->getAttribute('business_id'), $t->getAttribute('transaction_date')) : null;
    }

    /** O motivo da última recusa deste pedido, para a tela dizer o que o controller engoliu. */
    public function motivo(): ?string
    {
        $motivo = $this->motivo;
        $this->motivo = null;

        return $motivo;
    }
}
