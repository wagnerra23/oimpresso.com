<?php

use Illuminate\Support\Facades\Route;
use Modules\OficinaAuto\Http\Controllers\Public\AcompanhamentoController;
use Modules\OficinaAuto\Http\Controllers\Recursos\GestaoOficinaController as Gestao;
use Modules\OficinaAuto\Http\Controllers\Recursos\ItemRecursosController as Item;
use Modules\OficinaAuto\Http\Controllers\Recursos\OsRecursosController as Os;
use Modules\OficinaAuto\Http\Middleware\OficinaAutoLiberado;
use Modules\OficinaAuto\Http\Middleware\RecursoLigado;

/*
 * Funções da oficina ligadas por empresa (RecursosDaOficina). Cada grupo responde 404 enquanto a empresa
 * não ligar a função. `resumo` e `ficha` conferem as chaves por dentro, porque servem a várias.
 */
$recurso = fn (string $chave, Closure $rotas) => Route::middleware(RecursoLigado::class.':'.$chave)->group($rotas);

Route::middleware(['SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', OficinaAutoLiberado::class, 'throttle:120,1'])
    ->prefix('oficina-auto')->name('oficinaauto.recursos.')
    ->whereNumber(['order', 'item', 'recusado', 'plano', 'servico', 'usuario', 'agendamento', 'contato', 'veiculo', 'relato'])
    ->group(function () use ($recurso) {
        Route::get('gestao', [Gestao::class, 'pagina'])->name('gestao');
        Route::get('opcoes', [Gestao::class, 'opcoes'])->name('opcoes');
        Route::get('recursos', [Gestao::class, 'ajustes'])->name('ajustes');
        Route::put('recursos/ajustes', [Gestao::class, 'salvarAjustes'])->name('ajustes.salvar');
        Route::get('avisos-da-abertura', [Gestao::class, 'avisos'])->name('avisos');
        Route::get('ordens-servico/{order}/recursos', [Os::class, 'resumo'])->name('os.resumo');
        Route::patch('ordens-servico/{order}/ficha', [Os::class, 'ficha'])->name('os.ficha');
        Route::patch('ordens-servico/{order}/items/{item}/ficha', [Item::class, 'ficha'])->name('item.ficha');

        $recurso('controle', function () {
            Route::post('ordens-servico/{order}/reabrir', [Os::class, 'reabrir'])->name('os.reabrir');
            Route::post('ordens-servico/{order}/encerrar', [Os::class, 'encerrar'])->name('os.encerrar');
        });
        $recurso('orcamento', function () {
            Route::get('servicos', [Gestao::class, 'servicos'])->name('servicos');
            Route::post('servicos', [Gestao::class, 'salvarServico'])->name('servicos.criar');
            Route::put('servicos/{servico}', [Gestao::class, 'salvarServico'])->name('servicos.salvar');
            Route::get('indicadores', [Gestao::class, 'indicadores'])->name('indicadores');
            Route::post('ordens-servico/{order}/servico', [Os::class, 'lancarServico'])->name('os.servico');
            Route::post('ordens-servico/{order}/aprovacao', [Os::class, 'aprovar'])->name('os.aprovacao');
            Route::post('ordens-servico/{order}/recusados/{recusado}', [Os::class, 'relancar'])->name('os.relancar');
            Route::post('ordens-servico/{order}/desconto', [Os::class, 'desconto'])->name('os.desconto');
            Route::post('ordens-servico/{order}/consumo', [Os::class, 'consumo'])->name('os.consumo');
        });
        $recurso('pecas', function () {
            Route::get('encomendas', [Gestao::class, 'encomendas'])->name('encomendas');
            Route::get('cascos', [Gestao::class, 'cascos'])->name('cascos');
            Route::get('preco-sugerido', [Gestao::class, 'preco'])->name('preco');
            Route::post('ordens-servico/{order}/separar', [Os::class, 'separar'])->name('os.separar');
            Route::post('ordens-servico/{order}/cotacao', [Os::class, 'cotar'])->name('os.cotacao');
            Route::post('ordens-servico/{order}/items/{item}/receber', [Item::class, 'receber'])->name('item.receber');
            Route::post('ordens-servico/{order}/items/{item}/compra', [Item::class, 'compra'])->name('item.compra');
            Route::post('ordens-servico/{order}/items/{item}/retirar', [Item::class, 'retirar'])->name('item.retirar');
            Route::post('ordens-servico/{order}/items/{item}/casco', [Item::class, 'casco'])->name('item.casco');
            Route::post('ordens-servico/{order}/items/{item}/defeito', [Item::class, 'defeito'])->name('item.defeito');
        });
        $recurso('entrega', function () {
            Route::get('carros-parados', [Gestao::class, 'parados'])->name('parados');
            Route::get('residuos', [Gestao::class, 'residuos'])->name('residuos');
            Route::post('residuos', [Gestao::class, 'residuo'])->name('residuos.criar');
            Route::post('ordens-servico/{order}/liberar-entrega', [Os::class, 'liberarEntrega'])->name('os.liberar');
            Route::post('ordens-servico/{order}/qualidade', [Os::class, 'qualidade'])->name('os.qualidade');
            Route::post('ordens-servico/{order}/teste-de-rua', [Os::class, 'testeDeRua'])->name('os.teste');
            Route::post('ordens-servico/{order}/ocorrencia', [Os::class, 'ocorrencia'])->name('os.ocorrencia');
            Route::post('ordens-servico/{order}/avisar-pronto', [Os::class, 'avisarPronto'])->name('os.avisar');
        });
        $recurso('garantia', function () {
            Route::get('retornos', [Gestao::class, 'retornos'])->name('retornos');
            Route::post('ordens-servico/{order}/retorno', [Os::class, 'retorno'])->name('os.retorno');
        });
        $recurso('equipe', function () {
            Route::get('lotacao', [Gestao::class, 'lotacao'])->name('lotacao');
            Route::get('fila', [Gestao::class, 'fila'])->name('fila');
            Route::get('tempos', [Gestao::class, 'tempos'])->name('tempos');
            Route::get('produtividade', [Gestao::class, 'produtividade'])->name('produtividade');
            Route::get('escalas', [Gestao::class, 'escalas'])->name('escalas');
            Route::put('escala/{usuario}', [Gestao::class, 'escala'])->name('escala');
            Route::post('agenda/{agendamento}/reservar', [Gestao::class, 'reservar'])->name('agenda.reservar');
            Route::post('agenda/{agendamento}/remarcar', [Gestao::class, 'remarcar'])->name('agenda.remarcar');
            Route::post('agenda/{agendamento}/falta', [Gestao::class, 'falta'])->name('agenda.falta');
            Route::post('ordens-servico/{order}/items/{item}/iniciar', [Item::class, 'iniciar'])->name('item.iniciar');
            Route::post('ordens-servico/{order}/items/{item}/parar', [Item::class, 'parar'])->name('item.parar');
            Route::post('ordens-servico/{order}/items/{item}/estornar-comissao', [Item::class, 'estornarComissao'])->name('item.estorno');
        });
        $recurso('cobranca', function () {
            Route::post('ordens-servico/{order}/etapa', [Os::class, 'etapa'])->name('os.etapa');
            Route::post('ordens-servico/{order}/complemento', [Os::class, 'complemento'])->name('os.complemento');
            Route::post('ordens-servico/{order}/glosa', [Os::class, 'glosa'])->name('os.glosa');
        });
        $recurso('frota', function () {
            Route::get('frotas', [Gestao::class, 'frotas'])->name('frotas');
            Route::put('frotas/{contato}', [Gestao::class, 'contrato'])->name('frota.contrato');
            Route::get('frotas/{contato}/link', [Gestao::class, 'linkDaFrota'])->name('frota.link');
            Route::get('frotas/{contato}/custos', [Gestao::class, 'custoPorCarro'])->name('frota.custos');
            Route::post('frotas/{contato}/fatura', [Gestao::class, 'faturar'])->name('frota.fatura');
            Route::post('veiculos/{veiculo}/planos', [Gestao::class, 'salvarPlano'])->name('planos.criar');
            Route::get('planos-vencidos', [Gestao::class, 'vencidos'])->name('planos.vencidos');
            Route::get('relatos', [Gestao::class, 'relatos'])->name('relatos');
            Route::post('relatos/{relato}/os', [Gestao::class, 'abrirDoRelato'])->name('relatos.os');
            Route::post('ordens-servico/{order}/planos/{plano}', [Os::class, 'planoFeito'])->name('os.plano');
            Route::post('ordens-servico/{order}/contestacao', [Os::class, 'contestar'])->name('os.contestar');
            Route::post('ordens-servico/{order}/contestacao/resolver', [Os::class, 'resolverContestacao'])->name('os.contestacao.resolver');
        });
        $recurso('unidades', function () {
            Route::get('unidades', [Gestao::class, 'comparar'])->name('unidades');
            Route::get('veiculos/{veiculo}/historico', [Gestao::class, 'historico'])->name('historico');
            Route::post('ordens-servico/{order}/unidade', [Os::class, 'unidade'])->name('os.unidade');
        });
        $recurso('acompanhamento', function () {
            Route::get('ordens-servico/{order}/link', [Os::class, 'link'])->name('os.link');
            Route::post('ordens-servico/{order}/conversa', [Os::class, 'conversa'])->name('os.conversa');
        });
    });

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/acompanhar-os/{token}', [AcompanhamentoController::class, 'os'])->name('oficinaauto.acompanhar');
    Route::get('/frota/{token}', [AcompanhamentoController::class, 'frota'])->name('oficinaauto.frota');
    Route::post('/frota/{token}', [AcompanhamentoController::class, 'agir'])->name('oficinaauto.frota.agir');
});
