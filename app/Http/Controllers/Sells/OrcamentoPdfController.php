<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Services\Sells\OrcamentoDaVendaEmPdf;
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

        return OrcamentoDaVendaEmPdf::pdf($venda)->stream(OrcamentoDaVendaEmPdf::nomeDoArquivo((string) $venda->invoice_no));
    }
}
