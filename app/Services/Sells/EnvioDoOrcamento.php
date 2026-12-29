<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contact;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;

/**
 * O que o vendedor manda ao cliente depois de gravar o orçamento na Venda V3 (US-SELL-087 · UC-V448).
 *
 * Só monta: o link do PDF e o texto. Quem envia é o vendedor, do WhatsApp dele; nada sai daqui.
 *
 * O link usa o `invoice_token` do link público que o orçamento já tem (`/quote/{token}`), com a mesma
 * validade, e conta no termômetro da proposta (US-SELL-070). O valor é o gravado, sem recálculo.
 *
 * Tier 0 (ADR 0093): a venda chega filtrada pela empresa; o contato só entra se for da mesma empresa.
 */
final class EnvioDoOrcamento
{
    /** @return array{pdf: string, texto: string, celular: string|null, autorizado: bool} */
    public static function dados(Transaction $venda, ?Contact $contato): array
    {
        $biz = (int) $venda->business_id;
        if ($contato !== null && ((int) $contato->business_id !== $biz || (bool) $contato->is_default)) {
            $contato = null; // consumidor final não tem nome nem celular para a mensagem
        }
        app(TransactionUtil::class)->getInvoiceUrl($venda->id, $biz); // cria o token do link na primeira vez
        $token = (string) DB::table('transactions')->where('business_id', $biz)->where('id', $venda->id)->value('invoice_token');
        $pdf = route('show_quote_pdf', ['token' => $token]);

        $nome = trim((string) $contato?->name);
        $empresa = (string) DB::table('business')->where('id', $biz)->value('name');
        $total = 'R$ '.number_format(round((float) $venda->getRawOriginal('final_total'), 2), 2, ',', '.');

        return [
            'pdf' => $pdf,
            'texto' => 'Olá'.($nome !== '' ? ", {$nome}" : '')."! Segue o orçamento {$venda->invoice_no} da {$empresa}, no valor de {$total}: {$pdf}",
            'celular' => trim((string) $contato?->mobile) ?: null,
            'autorizado' => $contato === null || $contato->canReceiveWhatsappNotification(),
        ];
    }
}
