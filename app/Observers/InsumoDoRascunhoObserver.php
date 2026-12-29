<?php

declare(strict_types=1);

namespace App\Observers;

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * Rascunho ou orçamento que vira venda: quanto do insumo do adicional baixar (UC-MODIF-17). Decisão do dono em
 * 2026-12-28: cada empresa escolhe, em Configuração da empresa › Vendas.
 *
 *  - chave ausente (padrão): a quantidade do dia em que o rascunho foi salvo, a que está na linha;
 *  - chave ligada: a do cadastro de agora, inclusive insumo trocado, ligado ou desligado depois.
 *
 * Fica no Model porque é onde todos os caminhos de conversão se encontram, como TransactionMargemMinimaObserver. É
 * registrado antes dele, para a margem ser medida com o insumo que vai sair.
 */
final class InsumoDoRascunhoObserver
{
    /** Chave em `business.pos_settings`. */
    public const CHAVE = 'insumo_adicional_pelo_cadastro';

    public function updating(Transaction $tx): void
    {
        if ($tx->type !== 'sell' || $tx->getOriginal('status') !== 'draft' || $tx->status !== 'final') {
            return;
        }

        $ajustes = json_decode((string) DB::table('business')->where('id', $tx->business_id)->value('pos_settings'), true);
        if (! empty($ajustes[self::CHAVE])) {
            app(TransactionUtil::class)->insumosPeloCadastroAtual($tx);
        }
    }
}
