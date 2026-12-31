<?php

use App\Http\Middleware\SoComTodasAsContas;
use Illuminate\Support\Facades\Route;
use Modules\Clinica\Http\Controllers\CadastroProfissionalController;
use Modules\Clinica\Http\Controllers\ClinicaController;
use Modules\Clinica\Http\Controllers\ConsultasController;
use Modules\Clinica\Http\Controllers\EquipeController;
use Modules\Clinica\Http\Controllers\EstoqueClinicoAcoesController;
use Modules\Clinica\Http\Controllers\EstoqueClinicoController;
use Modules\Clinica\Http\Controllers\GestaoAcoesController;
use Modules\Clinica\Http\Controllers\GestaoController;
use Modules\Clinica\Http\Controllers\InstallController;
use Modules\Clinica\Http\Controllers\PacientesController;
use Modules\Clinica\Http\Controllers\PlanosController;
use Modules\Clinica\Http\Controllers\PlataformaController;
use Modules\Clinica\Http\Controllers\PortasDoPacienteController;
use Modules\Clinica\Http\Middleware\ClinicaLiberada;

// Install 1-clique (ADR 0024). Fora do gate do pacote: instalar vem antes de qualquer clínica.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('clinica')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Cadastro PÚBLICO do profissional (PR C4 · C4-02/12): "Sou profissional" do vivafibro.com.br e o link
 * do convite do paciente. Sem login; throttle contra robô. A clínica nasce no plano Grátis.
 */
Route::middleware(['web', 'setData', 'guest'])->group(function () {
    Route::get('cadastro/profissional', [CadastroProfissionalController::class, 'create'])->name('clinica.cadastro');
    Route::get('convite/profissional/{token}', [CadastroProfissionalController::class, 'convite'])
        ->where('token', '[A-Za-z0-9]{1,64}')->middleware('throttle:30,1')->name('clinica.convite');
    Route::post('cadastro/profissional', [CadastroProfissionalController::class, 'store'])
        ->middleware('throttle:5,10')->name('clinica.cadastro.store');
});

/*
 * Portas do paciente por link (vaga da lista de espera, pesquisa e vídeo). O link é o segredo: 40 letras
 * sorteadas, guardado só o resumo dele. Link errado, vencido ou usado dão a mesma página.
 */
Route::middleware(['web', 'throttle:30,1'])->prefix('c')->name('clinica.')->group(function () {
    foreach (['vaga', 'pesquisa', 'video'] as $porta) {
        Route::get($porta.'/{token}', [PortasDoPacienteController::class, $porta])->where('token', '[A-Za-z0-9]{40}')->name($porta);
        Route::post($porta.'/{token}', [PortasDoPacienteController::class, 'enviar'.ucfirst($porta)])->where('token', '[A-Za-z0-9]{40}')->name($porta.'.enviar');
    }
});

/*
 * Telas da clínica: pacote `clinica_module` + `clinica.acesso`; cada ação confere a permissão do nível.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', ClinicaLiberada::class])
    ->prefix('clinica')
    ->name('clinica.')
    ->group(function () {
        Route::get('/', [ClinicaController::class, 'hoje'])->name('hoje');
        // PR U2: lista de pacientes com busca, agenda da recepção e rascunho do atendimento.
        Route::get('pacientes', [PacientesController::class, 'index'])->name('pacientes');
        Route::get('consultas', [ConsultasController::class, 'index'])->name('consultas');
        Route::post('consultas', [ConsultasController::class, 'store'])->name('consultas.store');
        Route::post('consultas/{id}/cancelar', [ConsultasController::class, 'cancelar'])->whereNumber('id')->name('consultas.cancelar');
        Route::post('consultas/{id}/desfazer', [ConsultasController::class, 'desfazer'])->whereNumber('id')->name('consultas.desfazer');
        Route::post('consultas/{id}/remarcar', [ConsultasController::class, 'remarcar'])->whereNumber('id')->name('consultas.remarcar');
        Route::get('consultas/{id}/historico', [ConsultasController::class, 'historico'])->whereNumber('id')->name('consultas.historico');
        Route::put('pacientes/{contactId}/rascunho', [ClinicaController::class, 'salvarRascunho'])->whereNumber('contactId')->name('rascunho');
        Route::post('pacientes/{contactId}/rascunho-ia', [ClinicaController::class, 'rascunhoPorIa'])->whereNumber('contactId')->middleware('throttle:20,1')->name('rascunho-ia');
        Route::get('pacientes/{contactId}', [ClinicaController::class, 'paciente'])->whereNumber('contactId')->name('paciente');
        Route::post('pacientes/{contactId}/atendimentos', [ClinicaController::class, 'registrar'])->whereNumber('contactId')->name('atendimentos.store');
        Route::post('atendimentos/{id}/aceitar', [ClinicaController::class, 'aceitar'])->whereNumber('id')->name('atendimentos.aceitar');

        // Gestão: leitura no GestaoController, gravação no GestaoAcoesController. Cada função nasce desligada.
        Route::prefix('gestao')->name('gestao.')->group(function () {
            Route::get('/', [GestaoController::class, 'painel'])->name('painel');
            foreach (['dia', 'dinheiro', 'convenios', 'fila', 'materiais', 'cadastros', 'privacidade', 'funcoes'] as $tela) {
                Route::get($tela, [GestaoController::class, $tela])->middleware($tela === 'dinheiro' ? [SoComTodasAsContas::class] : [])->name($tela);
            }
            Route::get('pacientes.json', [GestaoController::class, 'pacientes'])->name('pacientes');
            Route::get('repasses.csv', [GestaoAcoesController::class, 'repassesCsv'])->middleware(SoComTodasAsContas::class)->name('repasses.csv');
            Route::get('convenios/lotes/{id}/arquivo', [GestaoAcoesController::class, 'arquivoDoLote'])->whereNumber('id')->name('lote.arquivo');
            Route::post('funcoes/{funcao}', [GestaoAcoesController::class, 'funcao'])->where('funcao', '[a-z_]+')->name('funcoes.definir');
            Route::post('consultas', [GestaoAcoesController::class, 'marcar'])->name('consultas.marcar');
            Route::post('consultas/{id}/{acao}', [GestaoAcoesController::class, 'consulta'])->whereNumber('id')
                ->whereIn('acao', ['atender', 'faltar', 'desfazer', 'receber', 'guia', 'autorizar', 'video', 'pesquisa', 'oferecer', 'cancelar-serie', 'remarcar', 'cancelar'])->name('consultas.acao');
            Route::post('repasses/{id}/conferir', [GestaoAcoesController::class, 'conferirRepasse'])->whereNumber('id')->middleware(SoComTodasAsContas::class)->name('repasses.conferir');
            Route::post('repasses/pagar', [GestaoAcoesController::class, 'pagarRepasse'])->middleware(SoComTodasAsContas::class)->name('repasses.pagar');
            Route::post('repasses/regras', [GestaoAcoesController::class, 'regraDeRepasse'])->middleware(SoComTodasAsContas::class)->name('repasses.regras');
            Route::post('convenios', [GestaoAcoesController::class, 'convenio'])->name('convenios.store');
            Route::post('convenios/{id}/precos', [GestaoAcoesController::class, 'preco'])->whereNumber('id')->name('convenios.precos');
            Route::post('convenios/lotes', [GestaoAcoesController::class, 'fecharLote'])->name('lotes.fechar');
            Route::post('convenios/lotes/{id}/retorno', [GestaoAcoesController::class, 'retorno'])->whereNumber('id')->name('lotes.retorno');
            Route::post('convenios/lotes/{id}/receber', [GestaoAcoesController::class, 'receberLote'])->whereNumber('id')->name('lotes.receber');
            Route::post('convenios/guias/{id}/{passo}', [GestaoAcoesController::class, 'glosa'])->whereNumber('id')->whereIn('passo', ['recurso', 'resposta'])->name('guias.glosa');
            Route::post('marcacoes', [GestaoAcoesController::class, 'entrarNaFila'])->name('marcacoes.store');
            Route::post('marcacoes/proximo', [GestaoAcoesController::class, 'proximo'])->name('marcacoes.proximo');
            Route::post('marcacoes/{id}/marcar', [GestaoAcoesController::class, 'marcarDaFila'])->whereNumber('id')->name('marcacoes.marcar');
            Route::post('marcacoes/{id}/encerrar', [GestaoAcoesController::class, 'encerrarDaFila'])->whereNumber('id')->name('marcacoes.encerrar');
            Route::post('espera', [GestaoAcoesController::class, 'entrarNaEspera'])->name('espera.store');
            Route::post('espera/{id}/sair', [GestaoAcoesController::class, 'sairDaEspera'])->whereNumber('id')->name('espera.sair');
            Route::post('materiais', [GestaoAcoesController::class, 'material'])->name('materiais.store');
            Route::post('materiais/entrada', [GestaoAcoesController::class, 'entradaDeMaterial'])->name('materiais.entrada');
            Route::post('materiais/receita', [GestaoAcoesController::class, 'receitaDeMaterial'])->name('materiais.receita');
            Route::post('materiais/lotes/{id}/descartar', [GestaoAcoesController::class, 'descartar'])->whereNumber('id')->name('materiais.descartar');
            // Lote recolhido, medicamento controlado, vacina e temperatura (US-CLIN-011 a 013).
            Route::get('lotes', [EstoqueClinicoController::class, 'lotes'])->name('lotes');
            Route::get('lotes/{id}/pacientes', [EstoqueClinicoController::class, 'pacientesDoLote'])->whereNumber('id')->name('lotes.pacientes');
            Route::get('lotes/{id}/pacientes.csv', [EstoqueClinicoController::class, 'pacientesDoLoteCsv'])->whereNumber('id')->name('lotes.pacientes.csv');
            Route::post('lotes/{id}/recolher', [EstoqueClinicoAcoesController::class, 'recolher'])->whereNumber('id')->name('lotes.recolher');
            Route::post('lotes/{id}/liberar', [EstoqueClinicoAcoesController::class, 'liberar'])->whereNumber('id')->name('lotes.liberar');
            Route::post('lotes/{id}/pacientes/{contactId}/avisado', [EstoqueClinicoAcoesController::class, 'avisado'])->whereNumber(['id', 'contactId'])->name('lotes.avisado');
            Route::get('controlados', [EstoqueClinicoController::class, 'controlados'])->name('controlados');
            Route::get('controlados/{id}/livro', [EstoqueClinicoController::class, 'livro'])->whereNumber('id')->name('controlados.livro');
            Route::get('controlados/{id}/livro.csv', [EstoqueClinicoController::class, 'livroCsv'])->whereNumber('id')->name('controlados.livro.csv');
            Route::post('controlados', [EstoqueClinicoAcoesController::class, 'medicamento'])->name('controlados.store');
            Route::post('controlados/entrada', [EstoqueClinicoAcoesController::class, 'entradaDeControlado'])->name('controlados.entrada');
            Route::post('controlados/uso', [EstoqueClinicoAcoesController::class, 'usar'])->name('controlados.usar');
            Route::post('controlados/lotes/{id}/perda', [EstoqueClinicoAcoesController::class, 'perda'])->whereNumber('id')->name('controlados.perda');
            Route::post('controlados/lotes/{id}/contagem', [EstoqueClinicoAcoesController::class, 'contagem'])->whereNumber('id')->name('controlados.contagem');
            Route::post('controlados/contagens/{id}/explicar', [EstoqueClinicoAcoesController::class, 'explicar'])->whereNumber('id')->name('controlados.explicar');
            Route::post('controlados/lancamentos/{id}/estornar', [EstoqueClinicoAcoesController::class, 'estornarControlado'])->whereNumber('id')->name('controlados.estornar');
            Route::post('controlados/lancamentos/{id}/confirmar', [EstoqueClinicoAcoesController::class, 'confirmar'])->whereNumber('id')->name('controlados.confirmar');
            Route::get('vacinas', [EstoqueClinicoController::class, 'vacinas'])->name('vacinas');
            Route::get('vacinas/pacientes/{contactId}', [EstoqueClinicoController::class, 'dosesDoPaciente'])->whereNumber('contactId')->name('vacinas.paciente');
            Route::post('vacinas', [EstoqueClinicoAcoesController::class, 'vacina'])->name('vacinas.store');
            Route::post('vacinas/entrada', [EstoqueClinicoAcoesController::class, 'entradaDeVacina'])->name('vacinas.entrada');
            Route::post('vacinas/aplicar', [EstoqueClinicoAcoesController::class, 'aplicar'])->name('vacinas.aplicar');
            Route::post('vacinas/lotes/{id}/descartar', [EstoqueClinicoAcoesController::class, 'descartarVacina'])->whereNumber('id')->name('vacinas.descartar');
            Route::post('vacinas/lotes/{id}/liberar', [EstoqueClinicoAcoesController::class, 'liberarVacina'])->whereNumber('id')->name('vacinas.liberar');
            Route::post('vacinas/lancamentos/{id}/estornar', [EstoqueClinicoAcoesController::class, 'estornarVacina'])->whereNumber('id')->name('vacinas.estornar');
            Route::post('vacinas/geladeiras', [EstoqueClinicoAcoesController::class, 'geladeira'])->name('vacinas.geladeiras');
            Route::post('vacinas/geladeiras/{id}/desativar', [EstoqueClinicoAcoesController::class, 'desativarGeladeira'])->whereNumber('id')->name('vacinas.geladeiras.desativar');
            Route::post('vacinas/leituras', [EstoqueClinicoAcoesController::class, 'leitura'])->name('vacinas.leitura');
            Route::post('servicos/{id?}', [GestaoAcoesController::class, 'servico'])->whereNumber('id')->name('servicos');
            Route::post('unidades', [GestaoAcoesController::class, 'unidade'])->name('unidades');
            Route::post('salas', [GestaoAcoesController::class, 'sala'])->name('salas');
            Route::post('horarios', [GestaoAcoesController::class, 'horario'])->name('horarios');
            Route::post('bloqueios', [GestaoAcoesController::class, 'bloquear'])->name('bloqueios');
            Route::post('bloqueios/{id}/tirar', [GestaoAcoesController::class, 'desbloquear'])->whereNumber('id')->name('bloqueios.tirar');
            Route::post('responsaveis', [GestaoAcoesController::class, 'responsavel'])->name('responsaveis');
            Route::post('responsaveis/{id}/encerrar', [GestaoAcoesController::class, 'encerrarResponsavel'])->whereNumber('id')->name('responsaveis.encerrar');
            Route::post('modelos/{id?}', [GestaoAcoesController::class, 'modelo'])->whereNumber('id')->name('modelos');
            Route::post('modelos/{id}/tirar', [GestaoAcoesController::class, 'tirarModelo'])->whereNumber('id')->name('modelos.tirar');
            Route::post('privacidade/pedidos', [GestaoAcoesController::class, 'pedido'])->name('pedidos.store');
            Route::post('privacidade/pedidos/{id}', [GestaoAcoesController::class, 'responderPedido'])->whereNumber('id')->name('pedidos.responder');
            Route::post('pacientes/importar', [GestaoAcoesController::class, 'importar'])->name('importar');
        });

        Route::get('equipe', [EquipeController::class, 'index'])->name('equipe');
        Route::post('equipe', [EquipeController::class, 'store'])->name('equipe.store');
        Route::patch('equipe/{userId}/nivel', [EquipeController::class, 'nivel'])->whereNumber('userId')->name('equipe.nivel');

        // Recursos do plano de gestão: "em breve", com lista de interesse (C4-07). Sem preço.
        Route::get('{recurso}', [PlanosController::class, 'emBreve'])->where('recurso', 'agenda|lembretes|financeiro|nfse')->name('em-breve');
        Route::post('interesse', [PlanosController::class, 'interesse'])->name('interesse');
    });

// Painel da plataforma (C4-13): só números; só o administrador do sistema.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->get('clinica-plataforma/indicacoes', [PlataformaController::class, 'indicacoes'])
    ->name('clinica.plataforma.indicacoes');