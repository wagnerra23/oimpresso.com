<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Juridico\Services\Encerramento\EncerramentoDoCaso;
use Modules\Juridico\Services\JuridicoAcesso;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Encerrar e exportar o caso do escritório (US-JURIDICO-021). Caso de outra empresa ou da associação → 404
 * ({@see JuridicoAcesso::casoDoEscritorioOuFalha}). Nada é apagado: ver {@see EncerramentoDoCaso}.
 */
class EscritorioEncerramentoController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly EncerramentoDoCaso $encerramento,
    ) {}

    public function encerrar(Request $request, int $id): RedirectResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $this->encerramento->encerrar($caso, $request->user(), (string) $request->input('resultado', ''));

        return back()->with('status', ['success' => true, 'msg' => 'Caso encerrado. Nada foi apagado; você pode exportar o caso quando quiser.']);
    }

    public function exportar(Request $request, int $id): BinaryFileResponse
    {
        $caso = $this->acesso->casoDoEscritorioOuFalha($id);
        $arquivo = $this->encerramento->exportar($caso, $request->user());

        return response()->download($arquivo, "caso-{$caso->id}.zip", ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'])
            ->deleteFileAfterSend();
    }
}
