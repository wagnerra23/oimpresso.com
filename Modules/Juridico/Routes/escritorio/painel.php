<?php

/*
 * Gestão do escritório (US-JURIDICO-030): painel, quadro, publicações, prazos, dinheiro, equipe, cadastros e a
 * gestão de cada caso. Mesmo grupo do casos.php. O que é do gestor e o que está desligado é barrado no controller.
 */

use App\Http\Middleware\SoComTodasAsContas;
use Illuminate\Support\Facades\Route;
use Modules\Juridico\Http\Controllers\EscritorioAcoesController as A;
use Modules\Juridico\Http\Controllers\EscritorioPainelController as P;

Route::get('prazos', [P::class, 'prazos'])->name('prazos.index');

Route::prefix('gestao')->name('painel.')->group(function () {
    Route::get('/', [P::class, 'painel'])->name('index');
    Route::get('quadro', [P::class, 'quadro'])->name('quadro');
    Route::get('publicacoes', [P::class, 'publicacoes'])->name('publicacoes');
    Route::get('dinheiro', [P::class, 'dinheiro'])->middleware(SoComTodasAsContas::class)->name('dinheiro');
    Route::get('equipe', [P::class, 'equipe'])->name('equipe');
    Route::get('cadastros', [P::class, 'cadastros'])->name('cadastros');
    Route::get('pre-cadastros', [P::class, 'precadastros'])->name('precadastros');
    Route::get('pre-cadastros/{id}/arquivo/{n}', [P::class, 'arquivoDoCadastro'])->whereNumber(['id', 'n'])->name('precadastros.arquivo');
    Route::get('funcoes', [P::class, 'funcoes'])->name('funcoes');
    Route::get('clientes.json', [P::class, 'clientesJson'])->name('clientes');

    Route::post('relatorio', [A::class, 'relatorio'])->name('relatorio');
    Route::post('casos', [A::class, 'abrirCaso'])->name('casos');
    Route::post('conflito', [A::class, 'conflito'])->name('conflito');
    Route::post('publicacoes/buscar', [A::class, 'buscarDiario'])->middleware('throttle:6,1')->name('publicacoes.buscar');
    Route::post('publicacoes/lote', [A::class, 'tratarLote'])->name('publicacoes.lote');
    Route::post('publicacoes/{id}/{acao}', [A::class, 'tratar'])->whereNumber('id')->whereIn('acao', ['prazo', 'ciencia', 'descartar'])->name('publicacoes.tratar');
    Route::post('prazos/{id}/{acao}', [A::class, 'prazo'])->whereNumber('id')->whereIn('acao', ['conferir', 'cumprir', 'cancelar', 'passar'])->name('prazos.acao');
    Route::post('compromissos', [A::class, 'compromisso'])->name('compromissos');
    Route::post('compromissos/{id}/{acao}', [A::class, 'compromissoAcao'])->whereNumber('id')->whereIn('acao', ['feito', 'desmarcar', 'lembrete'])->name('compromissos.acao');
    Route::post('equipe/ausencias', [A::class, 'ausencia'])->name('ausencias');
    Route::post('equipe/ausencias/{id}/encerrar', [A::class, 'voltou'])->whereNumber('id')->name('ausencias.encerrar');
    Route::post('equipe/barreiras', [A::class, 'barreira'])->name('barreiras');
    Route::post('equipe/barreiras/{id}/encerrar', [A::class, 'encerrarBarreira'])->whereNumber('id')->name('barreiras.encerrar');
    Route::post('equipe/saida', [A::class, 'saida'])->name('saida');
    Route::post('equipe/unidades', [A::class, 'unidade'])->name('unidades');
    Route::post('equipe/unidades/{id}/pessoas', [A::class, 'pessoasDaUnidade'])->whereNumber('id')->name('unidades.pessoas');
    Route::post('cadastros/feriados', [A::class, 'feriado'])->name('feriados');
    Route::post('cadastros/passos', [A::class, 'passo'])->name('passos');
    Route::post('cadastros/{tabela}/{id}/tirar', [A::class, 'tirar'])->whereNumber('id')->whereIn('tabela', ['feriados', 'passos'])->name('tirar');
    Route::post('cadastros/importar', [A::class, 'importar'])->name('importar');
    Route::post('dinheiro/mes', [A::class, 'mes'])->middleware(SoComTodasAsContas::class)->name('dinheiro.mes');
    Route::post('pre-cadastros/link', [A::class, 'linkDoCadastro'])->name('precadastros.link');
    Route::post('pre-cadastros/{id}/{acao}', [A::class, 'decidirCadastro'])->whereNumber('id')->whereIn('acao', ['aceitar', 'recusar'])->name('precadastros.decidir');
    Route::post('funcoes/{funcao}', [A::class, 'funcao'])->name('funcoes.definir');
});

Route::prefix('casos/{id}/gestao')->whereNumber(['id', 'x', 'd', 'prazo'])->name('painel.caso.')->group(function () {
    Route::get('/', [P::class, 'caso'])->name('show');
    Route::get('prazo/{prazo}/comprovante', [P::class, 'comprovante'])->name('comprovante');
    Route::get('peca-texto/{x}', [P::class, 'textoDaPeca'])->name('peca.texto');
    Route::get('diligencia/{d}/arquivo', [P::class, 'arquivoDaDiligencia'])->name('diligencia.arquivo');
    foreach (['mover' => 'mover', 'processo' => 'processo', 'parte' => 'parte', 'andamento' => 'andamento', 'prazo' => 'criarPrazo', 'portal' => 'portal', 'equipe' => 'equipeDoCaso', 'dados' => 'dados', 'sigilo' => 'sigilo', 'diligencia' => 'diligencia'] as $u => $m) {
        Route::post($u, [A::class, $m])->name($u);
    }
    Route::post('explicar/{x}', [A::class, 'explicar'])->name('explicar');
    Route::post('tribunal/{x}', [A::class, 'tribunal'])->middleware('throttle:20,1')->name('tribunal');
    Route::post('diligencia-aceitar/{x}', [A::class, 'aceitarDiligencia'])->name('diligencia.aceitar');
    Route::post('peca', [A::class, 'peca'])->defaults('acao', 'nova')->name('peca');
    Route::post('peca-{acao}/{x}', [A::class, 'peca'])->whereIn('acao', ['ver', 'versao', 'ia', 'pedir', 'aprovar', 'devolver', 'protocolar'])->name('peca.acao');
    Route::post('{acao}/{x}', [A::class, 'financeiro'])->whereNumber('x')->whereIn('acao', ['contrato-encerrar', 'hora-tirar', 'despesa-tirar', 'custodia-estornar', 'cobranca-receber'])->name('contrato.encerrar');
    Route::post('{acao}', [A::class, 'financeiro'])->whereIn('acao', ['contrato', 'exito', 'hora', 'fechar-horas', 'despesa', 'cobrar-despesas', 'custodia', 'prestacao'])->name('financeiro');
});
