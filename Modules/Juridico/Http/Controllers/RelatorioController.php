<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Services\RegistroDeAcesso;
use Modules\Juridico\Services\RelatorioParaAssociacao;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Relatório dos casos para a associação (US-JURIDICO-008 · PT-01). Só contagens por tipo de caso × situação, com
 * supressão de célula pequena; nenhum nome, id, data exata ou texto do advogado. O CSV sai do MESMO array da tela e
 * cada exportação fica no registro de acesso (LGPD art. 37).
 */
class RelatorioController extends Controller
{
    public function __construct(
        private readonly RelatorioParaAssociacao $relatorio,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $ano = $this->ano($request);

        return Inertia::render('Juridico/Relatorio', [
            'filtros' => ['ano' => $ano],
            'minimo' => (int) config('juridico.relatorio.minimo_publicavel', 5),
            // Contagem agregada: deferida (Inertia::defer), a tela abre com o esqueleto.
            'relatorio' => Inertia::defer(fn () => $this->relatorio->gerar($biz, $ano)),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        $ano = $this->ano($request);
        $dados = $this->relatorio->gerar($biz, $ano);
        $this->registro->daEmpresa($biz, $request->user(), 'relatorio_exportado', ['ano' => $ano]);
        $linhas = $this->relatorio->linhasCsv($dados);

        return response()->streamDownload(function () use ($linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF"); // BOM: o Excel abre os acentos certos.
            foreach ($linhas as $linha) {
                fputcsv($saida, $linha, ';', '"', '');
            }
            fclose($saida);
        }, "relatorio-casos-{$ano}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function ano(Request $request): int
    {
        $dados = $request->validate(['ano' => ['nullable', 'integer', 'between:2000,2100']]);

        return (int) ($dados['ano'] ?? now()->year);
    }
}
