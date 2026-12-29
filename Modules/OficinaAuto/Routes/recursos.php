<?php

use Illuminate\Support\Facades\Route;
use Modules\OficinaAuto\Http\Controllers\Automacao\AssistenteController;
use Modules\OficinaAuto\Http\Controllers\Automacao\AutomacaoController;
use Modules\OficinaAuto\Http\Controllers\Public\AcompanhamentoController;
use Modules\OficinaAuto\Http\Controllers\Recursos\FuncoesPorEmpresaController;
use Modules\OficinaAuto\Http\Controllers\Recursos\GestaoOficinaController;
use Modules\OficinaAuto\Http\Controllers\Recursos\ItemRecursosController;
use Modules\OficinaAuto\Http\Controllers\Recursos\OsRecursosController;
use Modules\OficinaAuto\Http\Middleware\OficinaAutoLiberado;
use Modules\OficinaAuto\Http\Middleware\RecursoLigado;

/*
 * Funções da oficina ligadas por empresa (RecursosDaOficina). Cada grupo responde 404 enquanto a empresa
 * não ligar a função. `resumo` e `ficha` conferem as chaves por dentro, porque servem a várias.
 */
$recurso = fn (string $chave, Closure $rotas) => Route::middleware(RecursoLigado::class.':'.$chave)->group($rotas);

Route::middleware(['SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', OficinaAutoLiberado::class, 'throttle:120,1'])
    ->prefix('oficina-auto')->name('oficinaauto.recursos.')
    ->whereNumber(['order', 'item', 'recusado', 'plano', 'servico', 'usuario', 'agendamento', 'contato', 'veiculo', 'relato', 'pedido'])
    ->group(function () use ($recurso) {
        Route::get('gestao', [GestaoOficinaController::class, 'pagina'])->name('gestao');
        Route::get('opcoes', [GestaoOficinaController::class, 'opcoes'])->name('opcoes');
        Route::get('recursos', [GestaoOficinaController::class, 'ajustes'])->name('ajustes');
        Route::put('recursos/ajustes', [GestaoOficinaController::class, 'salvarAjustes'])->name('ajustes.salvar');
        Route::get('avisos-da-abertura', [GestaoOficinaController::class, 'avisos'])->name('avisos');
        Route::get('ordens-servico/{order}/recursos', [OsRecursosController::class, 'resumo'])->name('os.resumo');
        Route::patch('ordens-servico/{order}/ficha', [OsRecursosController::class, 'ficha'])->name('os.ficha');
        Route::patch('ordens-servico/{order}/items/{item}/ficha', [ItemRecursosController::class, 'ficha'])->name('item.ficha');

        $recurso('controle', function () {
            Route::post('ordens-servico/{order}/reabrir', [OsRecursosController::class, 'reabrir'])->name('os.reabrir');
            Route::post('ordens-servico/{order}/encerrar', [OsRecursosController::class, 'encerrar'])->name('os.encerrar');
        });
        $recurso('orcamento', function () {
            Route::get('servicos', [GestaoOficinaController::class, 'servicos'])->name('servicos');
            Route::post('servicos', [GestaoOficinaController::class, 'salvarServico'])->name('servicos.criar');
            Route::put('servicos/{servico}', [GestaoOficinaController::class, 'salvarServico'])->name('servicos.salvar');
            Route::get('indicadores', [GestaoOficinaController::class, 'indicadores'])->name('indicadores');
            Route::post('ordens-servico/{order}/servico', [OsRecursosController::class, 'lancarServico'])->name('os.servico');
            Route::post('ordens-servico/{order}/aprovacao', [OsRecursosController::class, 'aprovar'])->name('os.aprovacao');
            Route::post('ordens-servico/{order}/recusados/{recusado}', [OsRecursosController::class, 'relancar'])->name('os.relancar');
            Route::post('ordens-servico/{order}/desconto', [OsRecursosController::class, 'desconto'])->name('os.desconto');
            Route::post('ordens-servico/{order}/consumo', [OsRecursosController::class, 'consumo'])->name('os.consumo');
        });
        $recurso('pecas', function () {
            Route::get('encomendas', [GestaoOficinaController::class, 'encomendas'])->name('encomendas');
            Route::get('cascos', [GestaoOficinaController::class, 'cascos'])->name('cascos');
            Route::get('preco-sugerido', [GestaoOficinaController::class, 'preco'])->name('preco');
            Route::post('ordens-servico/{order}/separar', [OsRecursosController::class, 'separar'])->name('os.separar');
            Route::post('ordens-servico/{order}/cotacao', [OsRecursosController::class, 'cotar'])->name('os.cotacao');
            Route::post('ordens-servico/{order}/items/{item}/receber', [ItemRecursosController::class, 'receber'])->name('item.receber');
            Route::post('ordens-servico/{order}/items/{item}/compra', [ItemRecursosController::class, 'compra'])->name('item.compra');
            Route::post('ordens-servico/{order}/items/{item}/retirar', [ItemRecursosController::class, 'retirar'])->name('item.retirar');
            Route::post('ordens-servico/{order}/items/{item}/casco', [ItemRecursosController::class, 'casco'])->name('item.casco');
            Route::post('ordens-servico/{order}/items/{item}/defeito', [ItemRecursosController::class, 'defeito'])->name('item.defeito');
        });
        $recurso('casco_fornecedor', function () {
            Route::post('ordens-servico/{order}/items/{item}/casco-recusado', [ItemRecursosController::class, 'cascoRecusado'])->name('item.casco.recusado');
            Route::post('ordens-servico/{order}/items/{item}/casco-credito', [ItemRecursosController::class, 'cascoCredito'])->name('item.casco.credito');
        });
        $recurso('entrega', function () {
            Route::get('carros-parados', [GestaoOficinaController::class, 'parados'])->name('parados');
            Route::get('residuos', [GestaoOficinaController::class, 'residuos'])->name('residuos');
            Route::post('residuos', [GestaoOficinaController::class, 'residuo'])->name('residuos.criar');
            Route::post('ordens-servico/{order}/liberar-entrega', [OsRecursosController::class, 'liberarEntrega'])->name('os.liberar');
            Route::post('ordens-servico/{order}/qualidade', [OsRecursosController::class, 'qualidade'])->name('os.qualidade');
            Route::post('ordens-servico/{order}/teste-de-rua', [OsRecursosController::class, 'testeDeRua'])->name('os.teste');
            Route::post('ordens-servico/{order}/ocorrencia', [OsRecursosController::class, 'ocorrencia'])->name('os.ocorrencia');
            Route::post('ordens-servico/{order}/avisar-pronto', [OsRecursosController::class, 'avisarPronto'])->name('os.avisar');
        });
        $recurso('garantia', function () {
            Route::get('retornos', [GestaoOficinaController::class, 'retornos'])->name('retornos');
            Route::post('ordens-servico/{order}/retorno', [OsRecursosController::class, 'retorno'])->name('os.retorno');
        });
        $recurso('equipe', function () {
            Route::get('lotacao', [GestaoOficinaController::class, 'lotacao'])->name('lotacao');
            Route::get('fila', [GestaoOficinaController::class, 'fila'])->name('fila');
            Route::get('tempos', [GestaoOficinaController::class, 'tempos'])->name('tempos');
            Route::get('produtividade', [GestaoOficinaController::class, 'produtividade'])->name('produtividade');
            Route::get('escalas', [GestaoOficinaController::class, 'escalas'])->name('escalas');
            Route::put('escala/{usuario}', [GestaoOficinaController::class, 'escala'])->name('escala');
            Route::post('agenda/{agendamento}/reservar', [GestaoOficinaController::class, 'reservar'])->name('agenda.reservar');
            Route::post('agenda/{agendamento}/remarcar', [GestaoOficinaController::class, 'remarcar'])->name('agenda.remarcar');
            Route::post('agenda/{agendamento}/falta', [GestaoOficinaController::class, 'falta'])->name('agenda.falta');
            Route::post('ordens-servico/{order}/items/{item}/iniciar', [ItemRecursosController::class, 'iniciar'])->name('item.iniciar');
            Route::post('ordens-servico/{order}/items/{item}/parar', [ItemRecursosController::class, 'parar'])->name('item.parar');
            Route::post('ordens-servico/{order}/items/{item}/estornar-comissao', [ItemRecursosController::class, 'estornarComissao'])->name('item.estorno');
        });
        $recurso('cobranca', function () {
            Route::post('ordens-servico/{order}/etapa', [OsRecursosController::class, 'etapa'])->name('os.etapa');
            Route::post('ordens-servico/{order}/complemento', [OsRecursosController::class, 'complemento'])->name('os.complemento');
            Route::post('ordens-servico/{order}/glosa', [OsRecursosController::class, 'glosa'])->name('os.glosa');
        });
        $recurso('frota', function () {
            Route::get('frotas', [GestaoOficinaController::class, 'frotas'])->name('frotas');
            Route::put('frotas/{contato}', [GestaoOficinaController::class, 'contrato'])->name('frota.contrato');
            Route::get('frotas/{contato}/link', [GestaoOficinaController::class, 'linkDaFrota'])->name('frota.link');
            Route::post('frotas/{contato}/leituras', [GestaoOficinaController::class, 'leituras'])->name('frota.leituras');
            Route::post('frotas/{contato}/link-de-leituras', [GestaoOficinaController::class, 'linkDeLeituras'])->name('frota.link-de-leituras');
            Route::get('frotas/{contato}/custos', [GestaoOficinaController::class, 'custoPorCarro'])->name('frota.custos');
            Route::post('frotas/{contato}/fatura', [GestaoOficinaController::class, 'faturar'])->name('frota.fatura');
            Route::post('veiculos/{veiculo}/planos', [GestaoOficinaController::class, 'salvarPlano'])->name('planos.criar');
            Route::get('planos', [GestaoOficinaController::class, 'planos'])->name('planos.todos');
            Route::post('planos/{plano}/parar', [GestaoOficinaController::class, 'pararPlano'])->name('planos.parar');
            Route::get('planos-vencidos', [GestaoOficinaController::class, 'vencidos'])->name('planos.vencidos');
            Route::get('relatos', [GestaoOficinaController::class, 'relatos'])->name('relatos');
            Route::post('relatos/{relato}/os', [GestaoOficinaController::class, 'abrirDoRelato'])->name('relatos.os');
            Route::post('ordens-servico/{order}/planos/{plano}', [OsRecursosController::class, 'planoFeito'])->name('os.plano');
            Route::post('ordens-servico/{order}/contestacao', [OsRecursosController::class, 'contestar'])->name('os.contestar');
            Route::post('ordens-servico/{order}/contestacao/resolver', [OsRecursosController::class, 'resolverContestacao'])->name('os.contestacao.resolver');
        });
        $recurso('unidades', function () {
            Route::get('unidades', [GestaoOficinaController::class, 'comparar'])->name('unidades');
            Route::get('veiculos/{veiculo}/historico', [GestaoOficinaController::class, 'historico'])->name('historico');
            Route::post('ordens-servico/{order}/unidade', [OsRecursosController::class, 'unidade'])->name('os.unidade');
        });
        $recurso('acompanhamento', function () {
            Route::get('ordens-servico/{order}/link', [OsRecursosController::class, 'link'])->name('os.link');
            Route::post('ordens-servico/{order}/conversa', [OsRecursosController::class, 'conversa'])->name('os.conversa');
        });
        $recurso('automacao', function () {
            Route::get('automacao/dia', [AutomacaoController::class, 'dia'])->name('automacao.dia');
            Route::get('automacao/mensagens', [AutomacaoController::class, 'mensagens'])->name('automacao.mensagens');
            Route::post('automacao/mensagens', [AutomacaoController::class, 'resolverMensagem'])->name('automacao.mensagens.resolver');
            Route::get('automacao/fora-do-normal', [AutomacaoController::class, 'foraDoNormal'])->name('automacao.fora');
            Route::get('automacao/repetidos', [AutomacaoController::class, 'repetidos'])->name('automacao.repetidos');
            Route::get('automacao/previsoes', [AutomacaoController::class, 'previsoes'])->name('automacao.previsoes');
            Route::get('automacao/horarios', [AutomacaoController::class, 'horarios'])->name('automacao.horarios');
            Route::get('automacao/pedidos', [AutomacaoController::class, 'pedidos'])->name('automacao.pedidos');
            Route::post('automacao/pedidos/{pedido}/aceitar', [AutomacaoController::class, 'aceitar'])->name('automacao.pedidos.aceitar');
            Route::post('automacao/pedidos/{pedido}/recusar', [AutomacaoController::class, 'recusar'])->name('automacao.pedidos.recusar');
            Route::get('veiculos/{veiculo}/plano-do-ano', [AutomacaoController::class, 'planoDoAno'])->name('automacao.plano');
        });
        $recurso('ia', fn () => Route::middleware('throttle:20,1,oficina-ia')->group(function () {
            Route::post('assistente/ditar', [AssistenteController::class, 'ditar'])->name('ia.ditar');
            Route::post('assistente/perguntar', [AssistenteController::class, 'perguntar'])->name('ia.perguntar');
            Route::post('frotas/{contato}/relatorio', [AssistenteController::class, 'frota'])->name('ia.frota');
            Route::post('ordens-servico/{order}/assistente/escrever', [AssistenteController::class, 'escrever'])->name('ia.escrever');
            Route::post('ordens-servico/{order}/assistente/servicos', [AssistenteController::class, 'servicos'])->name('ia.servicos');
            Route::post('ordens-servico/{order}/assistente/causas', [AssistenteController::class, 'causas'])->name('ia.causas');
            Route::post('ordens-servico/{order}/assistente/vistoria', [AssistenteController::class, 'vistoria'])->name('ia.vistoria');
            Route::post('ordens-servico/{order}/assistente/foto', [AssistenteController::class, 'foto'])->name('ia.foto');
        }));
    });

// Quem cuida da plataforma liga por empresa: a empresa vem no endereço, não da sessão.
Route::middleware(['SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'superadmin', 'throttle:60,1'])
    ->prefix('oficina-auto/funcoes')->name('oficinaauto.funcoes.')->whereNumber('empresa')->group(function () {
        Route::get('/', [FuncoesPorEmpresaController::class, 'pagina'])->name('pagina');
        Route::put('{empresa}', [FuncoesPorEmpresaController::class, 'mudar'])->name('mudar');
    });

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/acompanhar-os/{token}', [AcompanhamentoController::class, 'os'])->name('oficinaauto.acompanhar');
    Route::get('/frota/{token}', [AcompanhamentoController::class, 'frota'])->name('oficinaauto.frota');
    Route::get('/pedir-horario/{token}', [AcompanhamentoController::class, 'horario'])->name('oficinaauto.horario');
    Route::post('/frota/{token}', [AcompanhamentoController::class, 'agir'])->name('oficinaauto.frota.agir');
});
// Fora do grupo: dois limites na mesma rota contam o mesmo pedido duas vezes.
Route::post('/pedir-horario/{token}', [AcompanhamentoController::class, 'pedirHorario'])->middleware('throttle:15,1')->name('oficinaauto.horario.pedir');
// Quem chama é o sistema da frota: não tem sessão nem CSRF, a prova é a assinatura do endereço.
Route::post('/frota-leituras/{token}', [AcompanhamentoController::class, 'leituras'])->middleware('throttle:20,1')->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class])->name('oficinaauto.frota.leituras');
