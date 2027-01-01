<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sells;

use App\Http\Controllers\Controller;
use App\Services\Sells\OrdemDeEntregaDaVendaEmPdf;
use App\Transaction;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /sells/{id}/ordem-de-entrega.pdf → as peças, o que entrou no caixa e as parcelas num papel só (UC-V462). Só leitura.
 *
 * Alcance: o da impressão da venda (`Transaction::queImprimePara`), na empresa da sessão. Função desligada, venda de
 * outra empresa, fora do alcance da pessoa, orçamento ou venda cancelada → 404.
 */
class OrdemDeEntregaPdfController extends Controller
{
    public function __invoke(Request $request, int $id, OrdemDeEntregaDaVendaEmPdf $papel): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(OrdemDeEntregaDaVendaEmPdf::ligada($biz), 404);
        $venda = Transaction::where('business_id', $biz)->where('type', 'sell')->where('status', 'final')
            ->queImprimePara($request->user())
            ->findOrFail($id);

        return $papel->pdf($venda)->stream(OrdemDeEntregaDaVendaEmPdf::nomeDoArquivo((string) $venda->invoice_no));
    }
}
