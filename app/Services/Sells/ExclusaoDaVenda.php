<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Fiscal\NotaDaVenda;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que impede EXCLUIR uma venda (UC-VEXC-01..04 e 06).
 *
 * Excluir apaga a venda e devolve o estoque. Só serve para a venda que não deixou rastro fora dela:
 * com nota autorizada, dinheiro recebido pelo Financeiro ou cobrança aberta no banco, o caminho é
 * cancelar, que já cuida de cada um. Venda cancelada fica no histórico: o estoque dela já voltou.
 *
 * Vale para todas as portas (/sells, /pos, API do Connector, reverter importação), porque quem
 * pergunta é o `TransactionUtil::deleteSale`. O acerto da consignação tem conferência própria
 * (`VendaDoAcerto::bloqueio`) e não passa por aqui.
 *
 * Só lê. Tier 0 (ADR 0093): tudo pelo `business_id` da venda.
 */
final class ExclusaoDaVenda
{
    public const MSG_CANCELADA = 'Venda cancelada não pode ser excluída: o estoque já voltou e ela fica no histórico.';

    public const MSG_NOTA = 'Venda com nota autorizada não pode ser excluída. Cancele a venda: a nota é cancelada junto, se estiver no prazo.';

    public const MSG_BAIXA = 'O Financeiro já recebeu por esta venda. Estorne o recebimento antes de excluir.';

    public const MSG_PAGAMENTO = 'A venda tem recebimento lançado. Exclua o recebimento na lista de pagamentos da venda, ou cancele a venda.';

    public const MSG_COBRANCA = 'A venda tem boleto ou Pix em aberto. Cancele a cobrança, ou cancele a venda, em vez de excluir.';

    private const COBRANCA_ABERTA = ['pending', 'emitida', 'vencida'];

    public function __construct(private readonly RecebidoPeloFinanceiro $recebido) {}

    /** Mensagem para a pessoa, ou null se a venda pode ser excluída. */
    public function recusa(Transaction $venda): ?string
    {
        $biz = (int) $venda->business_id;
        $id = (int) $venda->id;

        if ((string) $venda->getRawOriginal('status') === 'cancelled') {
            return self::MSG_CANCELADA;
        }
        foreach (app()->tagged(NotaDaVenda::TAG) as $fonte) {
            if ($fonte instanceof NotaDaVenda && $fonte->temNotaValida($biz, $id)) {
                return self::MSG_NOTA;
            }
        }
        if ($this->recebido->temBaixa($biz, $id)) {
            return self::MSG_BAIXA;
        }
        // UC-VEXC-06 (regra do Wagner, 2026-12-24): dinheiro lançado na venda não some junto com ela.
        if (abs((float) DB::table('transaction_payments')->where('transaction_id', $id)
            ->sum(DB::raw('IF(is_return = 1, -1 * amount, amount)'))) > 0.005) {
            return self::MSG_PAGAMENTO;
        }

        return $this->temCobrancaAberta($biz, $id) ? self::MSG_COBRANCA : null;
    }

    private function temCobrancaAberta(int $biz, int $id): bool
    {
        if (! Schema::hasTable('cobrancas')) {
            return false;
        }

        return DB::table('cobrancas')
            ->where('business_id', $biz)
            ->whereIn('status', self::COBRANCA_ABERTA)
            ->where(fn ($q) => $q
                ->where(fn ($v) => $v->where('origem_type', 'sale')->where('origem_id', $id))
                ->orWhere(fn ($t) => $t->where('origem_type', 'fin_titulo')->whereIn('origem_id', $this->recebido->titulos($biz, $id))))
            ->exists();
    }
}
