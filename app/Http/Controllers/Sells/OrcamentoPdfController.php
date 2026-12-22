<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Services\Sells\OrcamentoDaVendaEmPdf;
use App\Services\Sells\QuoteAccessRecorder;
use App\Transaction;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /sells/{id}/orcamento.pdf → o orçamento da venda em PDF (US-SELL-087 · UC-V446). Só leitura.
 *
 * Alcance: o mesmo da impressão da venda (`Transaction::queImprimePara`), na empresa da sessão. De outra
 * empresa, fora do alcance da pessoa ou venda já fechada → 404.
 */
class OrcamentoPdfController extends Controller
{
    public function __invoke(Request $request, int $id): Response
    {
        $venda = Transaction::where('business_id', (int) $request->session()->get('user.business_id'))
            ->where('type', 'sell')->where('status', 'draft')
            ->queImprimePara($request->user())
            ->findOrFail($id);

        return self::papel($venda);
    }

    /**
     * GET /quote/{token}/orcamento.pdf → o mesmo papel, para o cliente (UC-V448). O token é a credencial,
     * como em `/quote/{token}`; ele resolve a venda e a empresa. Orçamento que já virou venda leva o cliente
     * à página da venda daquele link, sem PDF de orçamento velho.
     */
    public function paraCliente(Request $request, string $token, QuoteAccessRecorder $acessos): Response
    {
        $venda = Transaction::where('invoice_token', $token)->where('type', 'sell')->firstOrFail();
        if ((string) $venda->getRawOriginal('status') !== 'draft' || (int) $venda->is_quotation !== 1) {
            return redirect()->route('show_invoice', ['token' => $token]);
        }
        $acessos->record($venda, $request); // nunca lança: falha vira aviso no log

        $papel = self::papel($venda);
        $papel->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $papel->headers->set('Cache-Control', 'private, no-store');

        return $papel;
    }

    private static function papel(Transaction $venda): Response
    {
        return OrcamentoDaVendaEmPdf::pdf($venda)->stream(OrcamentoDaVendaEmPdf::nomeDoArquivo((string) $venda->invoice_no));
    }
}
