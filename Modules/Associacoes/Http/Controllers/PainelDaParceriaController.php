<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AtividadesDaAssociacao;

/**
 * Painel da parceria para o gabinete (US-ASSOC-011): página pública aberta pelo link ASSINADO que a
 * associação gera em Relatórios (`RelatoriosController::linkDaParceria`). A empresa e o projeto vêm da
 * URL assinada (middleware `signed`): adulterar qualquer um invalida a assinatura. Só números
 * agregados; nenhum nome de associado, nenhum valor. Pacote desligado ou projeto que não é da
 * empresa → o mesmo 404.
 */
class PainelDaParceriaController extends Controller
{
    public function __construct(
        private readonly AtividadesDaAssociacao $atividades,
        private readonly AssociacoesAcesso $acesso,
    ) {}

    public function show(int $empresa, int $projeto): Response
    {
        abort_unless($this->acesso->pacoteAtivo($empresa), 404);
        $numeros = $this->atividades->numerosDaParceria($empresa, $projeto);
        abort_if($numeros === null, 404);
        $nome = DB::table('assoc_associacoes')->where('business_id', $empresa)->orderBy('id')->value('nome');

        return response()->view('associacoes::painel-parceria', [
            'numeros' => $numeros,
            'associacao' => is_string($nome) ? $nome : 'Associação',
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
