<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use App\Utils\Util;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\DiagnosticoFibro\Services\DfibFichaTecnica;
use Symfony\Component\HttpFoundation\Response;

/**
 * Download da ficha técnica em PDF (US-DFIB-016 · ADR 0458 D12). Fica atrás do DfibLiberado (módulo
 * desligado = 404, sem `dfib.access` = 403) e só o administrador da empresa da sessão baixa (403).
 */
class FichaTecnicaController extends Controller
{
    public function download(Request $request, DfibFichaTecnica $ficha, Util $util): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($util->is_admin($request->user(), $biz), 403, __('diagnosticofibro::diagnosticofibro.so_administrador'));

        $empresa = (string) DB::table('business')->where('id', $biz)->value('name');
        $html = $ficha->html($ficha->dados($biz, $empresa));

        return Pdf::loadHTML($html)->setPaper('a4', 'portrait')
            ->download('ficha-tecnica-apoio-acr2016.pdf');
    }
}
