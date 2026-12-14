<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Services\RelatorioDaAssociacao;

/**
 * Relatório do Jurídico para a associação (US-JURIDICO-008 · PT-01). Para a equipe com `juridico.autorizar`:
 * contagens por tipo de caso, sem nome, sem dado de saúde e sem nada do que o advogado escreve.
 */
class RelatorioController extends Controller
{
    public function __construct(private readonly RelatorioDaAssociacao $relatorio) {}

    public function index(Request $request): Response
    {
        // Tier 0 (ADR 0093): business_id explícito além do HasBusinessScope do Model.
        $biz = (int) $request->session()->get('user.business_id');

        return Inertia::render('Juridico/Relatorio', [
            ...$this->relatorio->gerar($biz),
            'aviso' => 'Só contagens. Nenhum nome, nenhum dado de saúde e nada do que o advogado escreve no caso.',
        ]);
    }
}
