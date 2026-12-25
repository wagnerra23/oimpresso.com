<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\StockTransferCreatedOrModified;
use App\Services\Loja\NotaDaTransferencia;
use Illuminate\Support\Facades\DB;

/**
 * Transferência criada, editada ou excluída, por qualquer tela: a nota em rascunho acompanha (chave `transferencia_com_nota`).
 *
 * Só depois de gravar: na edição o evento sai antes das linhas novas, e uma transferência desfeita não pode deixar rascunho.
 */
final class AcompanharNotaDaTransferencia
{
    public function __construct(private readonly NotaDaTransferencia $nota) {}

    public function handle(StockTransferCreatedOrModified $evento): void
    {
        $biz = (int) $evento->stock->business_id;
        $id = (int) $evento->stock->id;
        $userId = auth()->id() === null ? null : (int) auth()->id();
        if ($this->nota->ligada($biz)) {
            DB::afterCommit(fn () => $this->nota->acompanhar($biz, $id, $userId));
        }
    }
}
