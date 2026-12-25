<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Suprimentos\TrilhaDeCompras;
use App\Transaction;

/** Leva à trilha (US-ESTOQUE-012) o que acontece com os documentos de compra, venha de qual tela vier. */
final class TrilhaDeComprasObserver
{
    public function __construct(private readonly TrilhaDeCompras $trilha) {}

    public function created(Transaction $t): void
    {
        $this->trilha->doDocumento($t, 'criou');
    }

    public function updated(Transaction $t): void
    {
        $this->trilha->doDocumento($t, 'mudou');
    }

    public function deleted(Transaction $t): void
    {
        $this->trilha->doDocumento($t, 'excluiu');
    }
}
