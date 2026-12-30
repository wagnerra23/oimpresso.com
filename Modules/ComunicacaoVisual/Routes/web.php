<?php

use Inertia\Inertia;
use Modules\ComunicacaoVisual\Http\Controllers\AgendaController;
use Modules\ComunicacaoVisual\Http\Controllers\ApontamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\AtencaoController;
use Modules\ComunicacaoVisual\Http\Controllers\CartoesDoOrcamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\IaDaRuaController;
use Modules\ComunicacaoVisual\Http\Controllers\CatalogoController;
use Modules\ComunicacaoVisual\Http\Controllers\InstalacaoCampoController;
use Modules\ComunicacaoVisual\Http\Controllers\InstalacaoComprovanteController;
use Modules\ComunicacaoVisual\Http\Controllers\InstalacaoController;
use Modules\ComunicacaoVisual\Http\Controllers\EnvelopamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\EquipeDeRuaController;
use Modules\ComunicacaoVisual\Http\Controllers\InstallController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoAceiteController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoArquivoController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\ComunicacaoVisual\Http\Controllers\OsMudancaController;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoVersaoController;
use Modules\ComunicacaoVisual\Http\Controllers\InstalacaoMudancaController;
use Modules\ComunicacaoVisual\Http\Controllers\RecursosController;
use Modules\ComunicacaoVisual\Http\Controllers\RegraDePrecoController;
use Modules\ComunicacaoVisual\Http\Controllers\MaterialDaOsController;
use Modules\ComunicacaoVisual\Http\Controllers\OsDiaADiaController;
use Modules\ComunicacaoVisual\Http\Controllers\OsArquivoController;
use Modules\ComunicacaoVisual\Http\Controllers\OsCombinadoController;
use Modules\ComunicacaoVisual\Http\Controllers\PainelController;
use Modules\ComunicacaoVisual\Http\Controllers\AutomacaoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\AndamentoPublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\PedidoPublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\PrecoDaLinhaDaVendaController;
use Modules\ComunicacaoVisual\Http\Controllers\OsPosCalculoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\ExtraPublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\LinkPublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\ManutencaoController;
use Modules\ComunicacaoVisual\Http\Controllers\PontoController;
use Modules\ComunicacaoVisual\Http\Controllers\RedeController;
use Modules\ComunicacaoVisual\Http\Controllers\RoboController;
use Modules\ComunicacaoVisual\Http\Controllers\SaldoController;
use Modules\ComunicacaoVisual\Http\Controllers\TerceirizadoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\OrcamentoAceitePublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\Public\ProtocoloInstalacaoPublicoController;
use Modules\ComunicacaoVisual\Http\Controllers\RoteiroPadraoController;
use Modules\ComunicacaoVisual\Http\Controllers\TipoInstalacaoController;
use Modules\ComunicacaoVisual\Http\Controllers\VisitaController;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Http\Middleware\DataEhTexto;

// Rota raiz do módulo: renderiza Index.tsx — calculadora de orçamento por m²
// (US-COMVIS-001) + cartões "em breve" das outras áreas. Nasceu em 2026-05-26
// como hub stub no lugar do dropdown legacy do DataController, que apontava
// pra URLs /comunicacao-visual/admin/* inexistentes (404).
// ComunicacaoVisualLiberado: pacote da empresa em TODA rota do grupo (Camada 1, UC-CVPAC-01).
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', ComunicacaoVisualLiberado::class, DataEhTexto::class])
    ->prefix('comunicacao-visual')
    ->group(function () {
        Route::get('/', function (\Illuminate\Http\Request $request) {
            // Permission gate canon — qualquer perm de visualização CV libera o hub.
            if (! auth()->user()->can('superadmin')
                && ! auth()->user()->can('comvis.orcamento.view')
                && ! auth()->user()->can('comvis.os.view')) {
                abort(403, 'Sem permissão Comunicação Visual (comvis.orcamento.view ou comvis.os.view).');
            }

            // Catálogo do business pra calculadora (UC-CV-07 / CU-CV-09): escolher o material
            // preenche o preço/m². Até 2026-09-23 esta rota passava só `bizName` e o seletor
            // ficava sempre em "Sem catálogo", mesmo com o MaterialSeeder rodado.
            //
            // EAGER, não Inertia::defer, de propósito: (1) é um catálogo curto, 1 query por
            // business; (2) deferido, o 1º paint receberia `materiais` vazio e mostraria o aviso
            // "você ainda não tem materiais" — falso — até o 2º request; (3) o contrato
            // ContratoTelaOrcamentoTest lê o payload inicial da página.
            //
            // business_id EXPLÍCITO além do global scope do Material: aquele scope não filtra
            // nada quando a sessão não tem business (`if ($businessId !== null)`), e aqui a
            // falha segura é catálogo vazio, nunca o de todos (ADR 0093).
            $businessId = session('user.business_id') ?? session('business.id');
            // UC-CVCAT-01: a empresa que abre o módulo pela 1ª vez recebe os materiais padrão
            // (antes iam para a empresa do superadmin que instalava). Nunca para o superadmin navegando.
            if ($businessId !== null) {
                app(\Modules\ComunicacaoVisual\Services\CatalogoInicial::class)->garantirAoAbrir((int) $businessId);
                // UC-CVMUD-22: a empresa que recebeu o pacote depois também abre com as funções só de tela ligadas.
                app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligarAsDeTelaAoAbrir((int) $businessId);
            }
            $materiais = $businessId === null
                ? collect()
                : \Modules\ComunicacaoVisual\Entities\Material::ativos()
                    ->where('comvis_materiais.business_id', $businessId)
                    ->orderBy('categoria')
                    ->orderBy('nome')
                    ->get(['id', 'nome', 'categoria', 'unidade', 'preco_venda_m2', 'minimo_m2', 'perda_pct', 'largura_bobina_m', 'preco_solda_m'])
                    ->map(fn ($m) => [
                        'id'             => $m->id,
                        'nome'           => $m->nome,
                        'categoria'      => $m->categoria,
                        'unidade'        => $m->unidade,
                        // A tela faz BRL.format(preco_venda_m2): número, não string decimal.
                        'preco_venda_m2' => (float) $m->preco_venda_m2,
                        // UC-CVFAC-14: a prévia da tela cobra o mínimo, a perda e a emenda que o servidor cobra.
                        ...array_map(fn ($v) => $v === null ? null : (float) $v, $m->only(['minimo_m2', 'perda_pct', 'largura_bobina_m', 'preco_solda_m'])),
                    ])
                    ->values();

            // UC-CVACB-01: acabamentos ativos da empresa (ilhós, bainha, solda) para escolher em cada peça.
            // Mesmas regras do catálogo de materiais: EAGER e business_id EXPLÍCITO (falha segura = vazio).
            $acabamentos = $businessId === null
                ? collect()
                : \Modules\ComunicacaoVisual\Entities\Acabamento::ativos()
                    ->where('cv_acabamentos.business_id', $businessId)
                    ->orderBy('nome')
                    ->get(['id', 'nome', 'tipo', 'preco'])
                    ->map(fn ($a) => [
                        'id'    => $a->id,
                        'nome'  => $a->nome,
                        'tipo'  => $a->tipo,
                        'preco' => (float) $a->preco,
                        'a_cada_50cm' => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ilhosAutomatico((int) $businessId, (string) $a->nome),
                    ])
                    ->values();

            // Reabrir (`?orcamento={id}`): EAGER, a calculadora monta as peças no 1º paint.
            // A lista dos salvos é DEFERIDA (Inertia::defer) — query de lista, não do 1º paint.
            // Só quem vê orçamento (comvis.os.view sozinho abre o hub, mas não os orçamentos).
            $podeVerOrc = auth()->user()->can('superadmin')
                || auth()->user()->can('comvis.orcamento.view')
                || auth()->user()->can('comvis.orcamento.create');
            $reabrirId = $podeVerOrc ? (int) $request->query('orcamento', 0) : 0;
            $orcamento = ($businessId !== null && $reabrirId > 0)
                ? OrcamentoController::paraTela((int) $businessId, $reabrirId)
                : null;

            return Inertia::render('ComunicacaoVisual/Index', [
                'bizName'   => session('business.name', 'oimpresso'),
                'materiais' => $materiais,
                'acabamentos' => $acabamentos,
                'podeCriar' => auth()->user()->can('superadmin')
                    || auth()->user()->can('comvis.orcamento.create'),
                // UC-FLX-03: a tela avisa que a margem aparece ao conferir, só para quem vê custo.
                'podeVerCusto'      => OrcamentoController::podeVerCusto(),
                'orcamento'         => $orcamento,
                'orcamentoAusente'  => $reabrirId > 0 && $orcamento === null,
                // UC-JUNICA-39: o orçamento novo que a Jana preencheu (`?rascunho={id}`), só de quem cria
                // orçamento e só o rascunho aberto desta pessoa nesta empresa. Nada é gravado até o Salvar.
                'rascunhoJana'      => ($businessId !== null && $orcamento === null && (int) $request->query('rascunho', 0) > 0
                    && (auth()->user()->can('superadmin') || auth()->user()->can('comvis.orcamento.create')))
                    ? app(\Modules\ComunicacaoVisual\Services\Jana\OrcamentoNovoDaJana::class)
                        ->paraTela((int) $businessId, (int) auth()->id(), (int) $request->query('rascunho'))
                    : null,
                // UC-JUNICA-34: o prazo, o desconto e as peças que a Jana preencheu neste orçamento, à espera do Salvar. Só
                // o rascunho aberto desta pessoa, deste orçamento, e só de quem salva orçamento. `vencido` quando o
                // prazo ou o desconto gravado mudou depois que a Jana preencheu.
                'rascunhoPrazo'     => ($businessId !== null && $orcamento !== null
                    && (auth()->user()->can('superadmin') || auth()->user()->can('comvis.orcamento.create')))
                    ? \Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado::paraTela(
                        (int) $businessId, (int) auth()->id(), (int) $orcamento['id'], $orcamento['data_prazo'], (float) $orcamento['desconto'], $orcamento['itens'],
                    )
                    : null,
                // US-COMVIS-032: regras de preço e modelos ativos, para escolher na peça. Null = função desligada.
                'regrasDePreco' => $businessId === null ? null : \Modules\ComunicacaoVisual\Http\Controllers\RegraDePrecoController::paraTela((int) $businessId, true),
                // US-COMVIS-078: medida estimada pela foto e simulação da arte, se a empresa ligou.
                'fotos' => ['medir' => $businessId !== null && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado((int) $businessId, 'ia_da_rua'), 'simular' => $businessId !== null && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado((int) $businessId, 'simular_arte')],
                // US-COMVIS-030: repetir e marcar como perdido, se a empresa ligou.
                'funcoes'   => $businessId === null || ! (auth()->user()->can('superadmin') || auth()->user()->can('comvis.orcamento.create'))
                    ? null : \Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::funcoesDaLista((int) $businessId),
                'recentes'  => Inertia::defer(fn () => ($businessId === null || ! $podeVerOrc)
                    ? []
                    : OrcamentoController::recentes((int) $businessId)),
            ]);
        })->name('comunicacao-visual.index');

        // US-COMVIS-002 · UC-CVMAT: catálogo de materiais e acabamentos da empresa.
        Route::get('materiais', [CatalogoController::class, 'index'])->name('comunicacao-visual.materiais');

        // UC-CVOSL: lista das OS da gráfica por etapa; avançar a etapa é o POST da API.
        Route::get('ordens', [OrdemController::class, 'index'])->name('comunicacao-visual.ordens');
        // UC-CVOSF: ficha da OS para a produção (peças, medidas, arquivos, instalações, apontamentos). Só lê.
        Route::get('ordens/{id}', [OrdemController::class, 'show'])
            ->whereNumber('id')->name('comunicacao-visual.ordem');

        // US-COMVIS-007 · UC-FLX-21: agenda de instalação em semana × equipe. Só lê; agendar é o POST da API.
        // US-COMVIS-039..047: painel da gráfica média e grande; 404 enquanto a empresa não ligar nenhum bloco.
        Route::get('painel', [PainelController::class, 'index'])->name('comunicacao-visual.painel');
        Route::get('agenda', [AgendaController::class, 'index'])->name('comunicacao-visual.agenda');

        // US-COMVIS-062 a 064: visita técnica e o dia da equipe de rua. 404 com a função da empresa desligada.
        Route::get('visitas', [VisitaController::class, 'index'])->name('comunicacao-visual.visitas');
        Route::get('visitas/{id}', [VisitaController::class, 'show'])->whereNumber('id')->name('comunicacao-visual.visita');
        Route::get('dia', [EquipeDeRuaController::class, 'dia'])->name('comunicacao-visual.dia');

        // US-COMVIS-069 a 076: manutenção, rede de lojas, pontos instalados e terceirizados. 404 com a função desligada.
        Route::get('manutencao', [ManutencaoController::class, 'index'])->name('comunicacao-visual.manutencao');
        Route::get('atencao', [AtencaoController::class, 'index'])->name('comunicacao-visual.atencao'); // US-COMVIS-077
        Route::get('frota', [AtencaoController::class, 'frota'])->name('comunicacao-visual.frota');
        Route::get('rede', [RedeController::class, 'index'])->name('comunicacao-visual.rede');
        Route::get('rede/{id}', [RedeController::class, 'show'])->whereNumber('id')->name('comunicacao-visual.campanha');
        Route::get('rede/planilha-modelo', [RedeController::class, 'planilhaModelo'])->name('comunicacao-visual.rede.planilha-modelo');
        Route::get('rede/{id}/etiquetas', [RedeController::class, 'etiquetas'])->whereNumber('id')->name('comunicacao-visual.campanha.etiquetas');
        Route::get('rede/{id}/relatorio', [RedeController::class, 'relatorio'])->whereNumber('id')->name('comunicacao-visual.campanha.relatorio');
        Route::get('pontos', [PontoController::class, 'index'])->name('comunicacao-visual.pontos');
        Route::get('pontos/{local}/etiquetas', [PontoController::class, 'etiquetas'])->whereNumber('local')->name('comunicacao-visual.pontos.etiquetas');
        Route::get('robo', [RoboController::class, 'index'])->name('comunicacao-visual.robo'); // US-COMVIS-080
        Route::get('terceirizados', [TerceirizadoController::class, 'index'])->name('comunicacao-visual.terceirizados');

        // US-COMVIS-007 · UC-PCV-25: tela do instalador no celular. Só lê; fotos, assinatura e concluir são a API do comprovante.
        Route::get('instalacoes/{id}', [InstalacaoCampoController::class, 'show'])
            ->whereNumber('id')->name('comunicacao-visual.instalacao');
        // UC-CVPDF-01: o orçamento salvo em PDF, para mandar ao cliente (I3 do BRIEFING).
        Route::get('orcamentos/{id}/pdf', [OrcamentoController::class, 'pdf'])
            ->whereNumber('id')->name('comunicacao-visual.orcamento.pdf');
        // Onda D do gerente · UC-CVGER-01: cartões do gerente do orçamento e das OS dele, para decidir na tela (JSON).
        Route::get('orcamentos/{id}/cartoes-do-gerente', [CartoesDoOrcamentoController::class, 'index'])
            ->whereNumber('id')->name('comunicacao-visual.orcamento.cartoes-do-gerente');

        // UC-PCV-25 (1c): protocolo da instalação concluída em PDF — fotos, assinatura e horários.
        Route::get('instalacoes/{id}/protocolo', [InstalacaoCampoController::class, 'protocolo'])
            ->whereNumber('id')->name('comunicacao-visual.instalacao.protocolo');
    });

// Rotas Install 1-click (ADR 0024 / BaseModuleInstallController).
// Sem essas rotas o action() helper em Install/ModulesController vira '#'
// e o botão "Install" da tela /manage-modules fica sem ação.
// Incidente documentado: ConsultaOs 2026-05-04 (RUNBOOK §troubleshooting).
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('comunicacao-visual')
    ->group(function () {
        Route::post('install',           [InstallController::class, 'install']);
        Route::get('install',           [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update',    [InstallController::class, 'update']);
    });

// Sprint 1 — US-COMVIS-001: API de cálculo m² + persistência de orçamentos.
// Middleware padrão UltimatePOS pra rotas admin com autenticação completa.
// Wave 10 D8 Security: throttle:60,1 — proteção contra abuso de cálculo m² authoritative
// (endpoint stateless mas faz DB-write em /orcamentos e /apontamentos).
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:60,1', ComunicacaoVisualLiberado::class, DataEhTexto::class])
    ->prefix('comunicacao-visual/api')
    ->group(function () {
        // Preview authoritative server-side (sem persistência)
        Route::post('calcular', [OrcamentoController::class, 'calcular'])
            ->name('comvis.api.calcular');

        // Persistência de orçamentos — salvar, listar e reabrir (UC-CV-13/14)
        Route::get('orcamentos', [OrcamentoController::class, 'index'])
            ->name('comvis.api.orcamentos.index');

        Route::post('orcamentos', [OrcamentoController::class, 'store'])
            ->name('comvis.api.orcamentos.store');

        // Consulta de orçamento por ID (multi-tenant: global scope filtra automaticamente)
        Route::get('orcamentos/{id}', [OrcamentoController::class, 'show'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.show');

        Route::put('orcamentos/{id}', [OrcamentoController::class, 'update'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.update');

        // UC-JUNICA-38: desfazer, até 5 min, o prazo que a Jana preencheu e a pessoa salvou
        Route::post('orcamentos/{id}/desfazer-jana', [OrcamentoController::class, 'desfazerDaJana'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.desfazer-jana');

        // UC-FLX-01 · US-COMVIS-020: aprovar o orçamento cria a OS sem redigitar (idempotente)
        Route::post('orcamentos/{id}/aprovar', [OrcamentoController::class, 'aprovar'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.aprovar');

        // US-COMVIS-023: link para o cliente aceitar o orçamento (token só nesta resposta)
        Route::post('orcamentos/{id}/link', [OrcamentoAceiteController::class, 'gerar'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.link');
        // US-COMVIS-003 (decisão [W] 2026-10-26): roteiro padrão com que a OS nasce no quadro do PCP
        Route::get('roteiro-padrao', [RoteiroPadraoController::class, 'show'])->name('comvis.api.roteiro-padrao.show');
        Route::post('roteiro-padrao/envelopamento', [RoteiroPadraoController::class, 'criarDoVeiculo'])->name('comvis.api.roteiro-padrao.envelopamento');
        Route::put('roteiro-padrao', [RoteiroPadraoController::class, 'update'])->name('comvis.api.roteiro-padrao.update');
        // US-COMVIS-002 · UC-CVMAT / UC-CVCAT: catálogo da empresa (nada se apaga, desativa-se).
        Route::post('materiais/catalogo-pronto', [CatalogoController::class, 'catalogoPronto'])->name('comvis.api.materiais.pronto');
        Route::post('materiais', [CatalogoController::class, 'materialStore'])->name('comvis.api.materiais.store');
        Route::post('materiais/{id}/controlar-estoque', [CatalogoController::class, 'controlarEstoque'])->whereNumber('id')->name('comvis.api.materiais.estoque');
        Route::put('materiais/{id}', [CatalogoController::class, 'materialUpdate'])
            ->whereNumber('id')->name('comvis.api.materiais.update');
        Route::post('acabamentos', [CatalogoController::class, 'acabamentoStore'])->name('comvis.api.acabamentos.store');
        Route::put('acabamentos/{id}', [CatalogoController::class, 'acabamentoUpdate'])
            ->whereNumber('id')->name('comvis.api.acabamentos.update');
        // UC-CVOSL: avança a etapa da OS até "entregue" (concluida).
        Route::post('os/{os}/etapa', [OrdemController::class, 'avancar'])
            ->whereNumber('os')->name('comvis.api.os.etapa');
        // US-COMVIS-007 · UC-PCV-25: tipos de instalação e os itens que o instalador marca no celular
        // Funções ligadas por empresa (US-COMVIS-024): com a chave da empresa desligada, 404.
        Route::put('recursos/{recurso}', [RecursosController::class, 'update'])->where('recurso', '[a-z_]+')->name('comvis.api.recursos.update');
        Route::post('instalacoes/{id}/remarcar', [InstalacaoMudancaController::class, 'remarcar'])->whereNumber('id')->name('comvis.api.instalacoes.remarcar');
        Route::post('instalacoes/{id}/cancelar', [InstalacaoMudancaController::class, 'cancelar'])->whereNumber('id')->name('comvis.api.instalacoes.cancelar');
        Route::post('instalacoes/{id}/nao-deu', [InstalacaoMudancaController::class, 'naoDeu'])->whereNumber('id')->name('comvis.api.instalacoes.nao-deu');
        Route::post('orcamentos/{id}/repetir', [OrcamentoVersaoController::class, 'repetir'])->whereNumber('id')->name('comvis.api.orcamentos.repetir');
        Route::post('orcamentos/{id}/opcoes', [OrcamentoVersaoController::class, 'opcao'])->whereNumber('id')->name('comvis.api.orcamentos.opcoes');
        Route::post('orcamentos/{id}/perder', [OrcamentoVersaoController::class, 'perder'])->whereNumber('id')->name('comvis.api.orcamentos.perder');
        Route::get('orcamentos/{id}/comparar/{outro}', [OrcamentoVersaoController::class, 'comparar'])->whereNumber(['id', 'outro'])->name('comvis.api.orcamentos.comparar');
        Route::post('os/{os}/mudar-pedido', [OrcamentoVersaoController::class, 'mudar'])->whereNumber('os')->name('comvis.api.os.mudar-pedido');
        Route::get('os/{os}/cancelamento', [OsMudancaController::class, 'previaDoCancelamento'])->whereNumber('os')->name('comvis.api.os.cancelamento');
        Route::post('os/{os}/cancelar', [OsMudancaController::class, 'cancelar'])->whereNumber('os')->name('comvis.api.os.cancelar');
        Route::post('os/{os}/terceiros', [OsMudancaController::class, 'terceiro'])->whereNumber('os')->name('comvis.api.os.terceiros');
        Route::post('terceiros/{id}/volta', [OsMudancaController::class, 'voltaDoTerceiro'])->whereNumber('id')->name('comvis.api.terceiros.volta');
        Route::post('os/{os}/entregas', [OsMudancaController::class, 'entrega'])->whereNumber('os')->name('comvis.api.os.entregas');
        Route::get('entregas/{id}/etiquetas', [OsMudancaController::class, 'etiquetas'])->whereNumber('id')->name('comvis.api.entregas.etiquetas');
        Route::put('os/{os}/prateleira', [OsMudancaController::class, 'prateleira'])->whereNumber('os')->name('comvis.api.os.prateleira');
        Route::post('os/{os}/pendencias', [OsMudancaController::class, 'pendencia'])->whereNumber('os')->name('comvis.api.os.pendencias');
        Route::put('pendencias/{id}', [OsMudancaController::class, 'resolverPendencia'])->whereNumber('id')->name('comvis.api.pendencias.resolver');
        Route::delete('pendencias/{id}', [OsMudancaController::class, 'apagarPendencia'])->whereNumber('id')->name('comvis.api.pendencias.apagar');
        Route::post('pendencias/{id}/arquivo', [OsMudancaController::class, 'arquivoDoDocumento'])->whereNumber('id')->name('comvis.api.pendencias.arquivo');
        Route::get('pendencias/{id}/arquivo', [OsMudancaController::class, 'verDocumento'])->whereNumber('id')->name('comvis.api.pendencias.ver');
        Route::post('os/{os}/parar', [OsDiaADiaController::class, 'parar'])->whereNumber('os')->name('comvis.api.os.parar');
        Route::post('os/{os}/retomar', [OsDiaADiaController::class, 'retomar'])->whereNumber('os')->name('comvis.api.os.retomar');
        Route::post('os/{os}/alteracao-de-arte', [OsDiaADiaController::class, 'alteracaoDeArte'])->whereNumber('os')->name('comvis.api.os.alteracao-de-arte');
        Route::post('os/{os}/arte-aprovada', [OsDiaADiaController::class, 'aprovarArte'])->whereNumber('os')->name('comvis.api.os.arte-aprovada');
        Route::delete('os/{os}/arte-aprovada', [OsDiaADiaController::class, 'reabrirArte'])->whereNumber('os')->name('comvis.api.os.arte-reaberta');
        Route::post('os/{os}/reservar-material', [MaterialDaOsController::class, 'reservar'])->whereNumber('os')->name('comvis.api.os.reservar-material');
        Route::post('os/{os}/passar-a-vez', [MaterialDaOsController::class, 'passarAVez'])->whereNumber('os')->name('comvis.api.os.passar-a-vez');
        Route::post('os/{os}/metro-da-bobina', [MaterialDaOsController::class, 'metro'])->whereNumber('os')->name('comvis.api.os.metro-da-bobina');
        Route::post('metro-da-bobina/{id}/desfazer', [MaterialDaOsController::class, 'desfazerMetro'])->whereNumber('id')->name('comvis.api.metro-da-bobina.desfazer');
        Route::post('retalhos', [OsDiaADiaController::class, 'guardarRetalho'])->name('comvis.api.retalhos.store');
        Route::post('retalhos/{id}/baixar', [OsDiaADiaController::class, 'baixarRetalho'])->whereNumber('id')->name('comvis.api.retalhos.baixar');
        Route::post('retalhos/{id}/desfazer', [OsDiaADiaController::class, 'desfazerRetalho'])->whereNumber('id')->name('comvis.api.retalhos.desfazer');
        // UC-CVFIC-01: a arte chega depois que o orçamento virou OS, ou é trocada.
        Route::post('os/{os}/arquivos', [OsArquivoController::class, 'store'])->whereNumber('os')->name('comvis.api.os.arquivos.store');
        Route::delete('os/{os}/arquivos/{media}', [OsArquivoController::class, 'destroy'])->whereNumber(['os', 'media'])->name('comvis.api.os.arquivos.destroy');
        Route::post('os/{os}/pecas-do-cliente', [OsDiaADiaController::class, 'receberPeca'])->whereNumber('os')->name('comvis.api.os.pecas-do-cliente');
        Route::post('pecas-do-cliente/{id}/dano', [OsDiaADiaController::class, 'danoNaPeca'])->whereNumber('id')->name('comvis.api.pecas-do-cliente.dano');
        Route::post('pecas-do-cliente/{id}/devolver', [OsDiaADiaController::class, 'devolverPeca'])->whereNumber('id')->name('comvis.api.pecas-do-cliente.devolver');
        // Gráfica média e grande (US-COMVIS-039..049)
        Route::put('recursos/{recurso}/ajustes', [PainelController::class, 'ajustar'])->where('recurso', '[a-z_]+')->name('comvis.api.recursos.ajustar');
        Route::get('os/{os}/se-for-urgente', [PainelController::class, 'seForUrgente'])->whereNumber('os')->name('comvis.api.os.se-for-urgente');
        Route::put('os/{os}/urgente', [PainelController::class, 'urgente'])->whereNumber('os')->name('comvis.api.os.urgente');
        Route::put('pecas/{id}/prazo', [PainelController::class, 'prazoDaPeca'])->whereNumber('id')->name('comvis.api.pecas.prazo');
        Route::post('paradas', [PainelController::class, 'marcarParada'])->name('comvis.api.paradas.store');
        Route::delete('paradas/{id}', [PainelController::class, 'desmarcarParada'])->whereNumber('id')->name('comvis.api.paradas.destroy');
        Route::post('combinado/{qual}', [PainelController::class, 'guardarCombinado'])->whereIn('qual', ['autorizados', 'padroes'])->name('comvis.api.combinado.store');
        Route::put('combinado/{qual}/{id}', [PainelController::class, 'guardarCombinado'])->whereIn('qual', ['autorizados', 'padroes'])->whereNumber('id')->name('comvis.api.combinado.update');
        Route::get('preco-parecido', [AutomacaoController::class, 'precoParecido'])->name('comvis.api.preco-parecido');
        Route::post('os/{os}/arquivos/{arquivo}/revisar', [AutomacaoController::class, 'revisarArte'])->whereNumber(['os', 'arquivo'])->middleware('throttle:20,1')->name('comvis.api.os.arquivos.revisar');
        Route::post('orcamentos/ler-pedido', [AutomacaoController::class, 'lerPedido'])->middleware('throttle:20,1')->name('comvis.api.orcamentos.ler-pedido');
        Route::post('equipes', [PainelController::class, 'guardarEquipe'])->name('comvis.api.equipes.store');
        Route::put('equipes/{id}', [PainelController::class, 'guardarEquipe'])->whereNumber('id')->name('comvis.api.equipes.update');
        Route::post('empenhos', [PainelController::class, 'guardarEmpenho'])->name('comvis.api.empenhos.store');
        Route::put('empenhos/{id}', [PainelController::class, 'guardarEmpenho'])->whereNumber('id')->name('comvis.api.empenhos.update');
        Route::post('empenhos/{id}/movimentos', [PainelController::class, 'movimentarEmpenho'])->whereNumber('id')->name('comvis.api.empenhos.movimentos');
        Route::put('pedido-internet', [PainelController::class, 'ajustarInternet'])->name('comvis.api.pedido-internet');
        Route::put('orcamentos/{id}/empenho', [OsCombinadoController::class, 'empenho'])->whereNumber('id')->name('comvis.api.orcamentos.empenho');
        Route::put('os/{os}/unidade', [OsCombinadoController::class, 'unidade'])->whereNumber('os')->name('comvis.api.os.unidade');
        Route::put('orcamentos/{id}/combinado', [OsCombinadoController::class, 'combinado'])->whereNumber('id')->name('comvis.api.orcamentos.combinado');
        Route::post('orcamentos/{id}/aprovacoes', [OsCombinadoController::class, 'aprovar'])->whereNumber('id')->name('comvis.api.orcamentos.aprovacoes');
        Route::post('os/{os}/laudos', [OsCombinadoController::class, 'laudo'])->whereNumber('os')->name('comvis.api.os.laudos');
        Route::get('laudos/{id}/pdf', [OsCombinadoController::class, 'laudoPdf'])->whereNumber('id')->name('comvis.api.laudos.pdf');
        Route::post('pecas/{id}/dados-variaveis', [OsCombinadoController::class, 'dadosVariaveis'])->whereNumber('id')->name('comvis.api.pecas.dados-variaveis');
        Route::post('pecas/{id}/dados-variaveis/marcar', [OsCombinadoController::class, 'marcarDados'])->whereNumber('id')->name('comvis.api.pecas.dados-variaveis.marcar');
        Route::post('entregas/{id}/faturar', [OsCombinadoController::class, 'faturar'])->whereNumber('id')->name('comvis.api.entregas.faturar');
        Route::post('os/{os}/venda', [OsCombinadoController::class, 'vender'])->whereNumber('os')->name('comvis.api.os.venda');
        Route::post('os/{os}/andamento', [OsCombinadoController::class, 'andamento'])->whereNumber('os')->name('comvis.api.os.andamento');
        Route::post('regras-de-preco', [RegraDePrecoController::class, 'store'])->name('comvis.api.regras-de-preco.store');
        Route::put('regras-de-preco/{id}', [RegraDePrecoController::class, 'update'])->whereNumber('id')->name('comvis.api.regras-de-preco.update');
        Route::post('modelos', [RegraDePrecoController::class, 'modeloStore'])->name('comvis.api.modelos.store');
        Route::put('modelos/{id}', [RegraDePrecoController::class, 'modeloUpdate'])->whereNumber('id')->name('comvis.api.modelos.update');
        Route::post('modelos/{id}/montar', [RegraDePrecoController::class, 'montar'])->whereNumber('id')->name('comvis.api.modelos.montar');
        // US-COMVIS-062 a 065: visita técnica, equipe de rua e serviço a mais. 404 com a função desligada.
        Route::post('visitas', [VisitaController::class, 'store'])->name('comvis.api.visitas.store');
        Route::post('visitas/{id}/remarcar', [VisitaController::class, 'remarcar'])->whereNumber('id')->name('comvis.api.visitas.remarcar');
        Route::post('visitas/{id}/ausente', [VisitaController::class, 'ausente'])->whereNumber('id')->name('comvis.api.visitas.ausente');
        Route::post('visitas/{id}/cancelar', [VisitaController::class, 'cancelar'])->whereNumber('id')->name('comvis.api.visitas.cancelar');
        Route::put('visitas/{id}/respostas', [VisitaController::class, 'responder'])->whereNumber('id')->name('comvis.api.visitas.responder');
        Route::post('visitas/{id}/medidas', [VisitaController::class, 'medir'])->whereNumber('id')->name('comvis.api.visitas.medir');
        Route::post('visitas/{id}/medidas/{medida}/retirar', [VisitaController::class, 'retirarMedida'])->whereNumber(['id', 'medida'])->name('comvis.api.visitas.retirar');
        Route::post('visitas/{id}/concluir', [VisitaController::class, 'concluir'])->whereNumber('id')->name('comvis.api.visitas.concluir');
        Route::post('visitas/{id}/taxa-paga', [VisitaController::class, 'taxaPaga'])->whereNumber('id')->name('comvis.api.visitas.taxaPaga');
        Route::post('visitas/{id}/taxa-desfazer', [VisitaController::class, 'taxaNaoPaga'])->whereNumber('id')->name('comvis.api.visitas.taxaDesfazer');
        Route::get('visitas/{id}/orcamento', [VisitaController::class, 'previa'])->whereNumber('id')->name('comvis.api.visitas.previa');
        Route::post('visitas/{id}/orcamento', [VisitaController::class, 'orcar'])->whereNumber('id')->name('comvis.api.visitas.orcar');
        Route::post('instalacoes/{id}/chegar', [EquipeDeRuaController::class, 'chegar'])->whereNumber('id')->name('comvis.api.campo.chegar');
        Route::post('instalacoes/{id}/sair', [EquipeDeRuaController::class, 'sair'])->whereNumber('id')->name('comvis.api.campo.sair');
        Route::put('instalacoes/{id}/pendencias/{pendencia}', [EquipeDeRuaController::class, 'conferir'])->whereNumber(['id', 'pendencia'])->name('comvis.api.campo.conferir');
        Route::post('instalacoes/{id}/ocorrencias', [EquipeDeRuaController::class, 'ocorrencia'])->whereNumber('id')->name('comvis.api.campo.ocorrencia');
        Route::post('instalacoes/{id}/material', [EquipeDeRuaController::class, 'material'])->whereNumber('id')->name('comvis.api.campo.material');
        Route::post('instalacoes/{id}/material/{ocorrencia}/desfazer', [EquipeDeRuaController::class, 'desfazerMaterial'])->whereNumber(['id', 'ocorrencia'])->name('comvis.api.campo.material.desfazer');
        Route::post('instalacoes/{id}/extras', [EquipeDeRuaController::class, 'extra'])->whereNumber('id')->name('comvis.api.campo.extra');
        Route::post('extras/{id}/link', [EquipeDeRuaController::class, 'novoLinkDoExtra'])->whereNumber('id')->name('comvis.api.campo.extra.link');
        Route::post('extras/{id}/cancelar', [EquipeDeRuaController::class, 'cancelarExtra'])->whereNumber('id')->name('comvis.api.campo.extra.cancelar');
        Route::get('veiculos', [EnvelopamentoController::class, 'index'])->name('comvis.api.veiculos.index');
        Route::get('paineis', [EnvelopamentoController::class, 'paineis'])->name('comvis.api.veiculos.paineis');
        Route::put('veiculos/{id}', [EnvelopamentoController::class, 'anotar'])->whereNumber('id')->name('comvis.api.veiculos.anotar');
        Route::post('veiculos/{id}/vistoria', [EnvelopamentoController::class, 'vistoria'])->whereNumber('id')->name('comvis.api.veiculos.vistoria');
        Route::post('veiculos/{id}/vaga', [EnvelopamentoController::class, 'vaga'])->whereNumber('id')->name('comvis.api.veiculos.vaga');
        Route::post('veiculos/{id}/devolver', [EnvelopamentoController::class, 'devolver'])->whereNumber('id')->name('comvis.api.veiculos.devolver');
        Route::get('equipe-de-rua/materiais', [EquipeDeRuaController::class, 'materiais'])->name('comvis.api.campo.materiais');
        Route::get('equipe-de-rua/desempenho', [EquipeDeRuaController::class, 'desempenho'])->name('comvis.api.campo.desempenho');
        Route::post('ocorrencias/{id}/acerto', [EquipeDeRuaController::class, 'acertar'])->whereNumber('id')->name('comvis.api.campo.acertar');
        Route::put('treinamentos', [EquipeDeRuaController::class, 'treinamento'])->name('comvis.api.campo.treinamento');
        Route::post('fotos', [EquipeDeRuaController::class, 'foto'])->name('comvis.api.campo.foto');
        Route::get('fotos/{id}', [EquipeDeRuaController::class, 'verFoto'])->whereNumber('id')->name('comvis.api.campo.ver-foto');
        Route::put('fotos/{id}', [EquipeDeRuaController::class, 'marcar'])->whereNumber('id')->name('comvis.api.campo.marcar');
        // US-COMVIS-069 a 076: manutenção, contratos, portfólio, rede de lojas, pontos e terceirizados. 404 com a função desligada.
        Route::post('chamados', [ManutencaoController::class, 'abrir'])->name('comvis.api.chamados.abrir');
        Route::post('chamados/{id}/agendar', [ManutencaoController::class, 'agendar'])->whereNumber('id')->name('comvis.api.chamados.agendar.agendar');
        Route::post('chamados/{id}/orcamento', [ManutencaoController::class, 'orcar'])->whereNumber('id')->name('comvis.api.chamados.orcamento.orcar');
        Route::post('chamados/{id}/fechar', [ManutencaoController::class, 'fechar'])->whereNumber('id')->name('comvis.api.chamados.fechar.fechar');
        Route::get('os/{os}/garantias', [ManutencaoController::class, 'garantias'])->whereNumber('os')->name('comvis.api.os.garantias.garantias');
        Route::post('contratos', [ManutencaoController::class, 'contratoStore'])->name('comvis.api.contratos.contratoStore');
        Route::put('contratos/{id}', [ManutencaoController::class, 'contratoUpdate'])->whereNumber('id')->name('comvis.api.contratos.contratoUpdate');
        Route::post('contratos/{id}/medicoes', [ManutencaoController::class, 'medir'])->whereNumber('id')->name('comvis.api.contratos.medicoes.medir');
        Route::post('medicoes/{id}/link', [ManutencaoController::class, 'linkDaMedicao'])->whereNumber('id')->name('comvis.api.medicoes.link.linkDaMedicao');
        Route::post('medicoes/{id}/faturar', [ManutencaoController::class, 'faturar'])->whereNumber('id')->name('comvis.api.medicoes.faturar.faturar');
        Route::get('portfolio', [ManutencaoController::class, 'portfolio'])->name('comvis.api.portfolio.portfolio');
        Route::post('os/{os}/portfolio', [ManutencaoController::class, 'pedirPortfolio'])->whereNumber('os')->name('comvis.api.os.portfolio.pedirPortfolio');
        Route::get('os/{os}/historico', [TerceirizadoController::class, 'historico'])->whereNumber('os')->name('comvis.api.os.historico.historico');
        Route::post('campanhas', [RedeController::class, 'store'])->name('comvis.api.campanhas.store');
        Route::put('campanhas/{id}', [RedeController::class, 'update'])->whereNumber('id')->name('comvis.api.campanhas.update');
        Route::post('campanhas/{id}/lojas', [RedeController::class, 'novaLoja'])->whereNumber('id')->name('comvis.api.campanhas.lojas');
        Route::post('campanhas/{id}/planilha', [RedeController::class, 'ler'])->whereNumber('id')->name('comvis.api.campanhas.planilha.ler');
        Route::post('campanhas/{id}/importar', [RedeController::class, 'importar'])->whereNumber('id')->name('comvis.api.campanhas.importar.importar');
        // Sugestão de agenda, obra com várias equipes e leituras com IA (US-COMVIS-076 a 078)
        Route::post('os/{os}/sugerir-agenda', [AtencaoController::class, 'sugerir'])->whereNumber('os')->name('comvis.api.os.sugerir-agenda');
        Route::get('os/{os}/obra', [AtencaoController::class, 'obra'])->whereNumber('os')->name('comvis.api.os.obra');
        Route::put('os/{os}/obra', [AtencaoController::class, 'responsavel'])->whereNumber('os')->name('comvis.api.os.obra.responsavel');
        Route::put('instalacoes/{id}/filial', [AtencaoController::class, 'filial'])->whereNumber('id')->name('comvis.api.instalacoes.filial');
        Route::post('ia/medida', [IaDaRuaController::class, 'medida'])->name('comvis.api.ia.medida');
        Route::post('ia/arte/{os}', [IaDaRuaController::class, 'arte'])->whereNumber('os')->name('comvis.api.ia.arte');
        Route::post('ia/relatorio', [IaDaRuaController::class, 'relatorio'])->name('comvis.api.ia.relatorio');
        Route::post('ia/ouvir', [IaDaRuaController::class, 'ouvir'])->name('comvis.api.ia.ouvir');
        Route::post('ia/instalacao/{id}', [IaDaRuaController::class, 'instalacao'])->whereNumber('id')->name('comvis.api.ia.instalacao');
        Route::post('ia/conferir-loja/{id}', [IaDaRuaController::class, 'loja'])->whereNumber('id')->name('comvis.api.ia.loja');
        Route::post('ia/colunas', [IaDaRuaController::class, 'colunas'])->name('comvis.api.ia.colunas');
        Route::post('ia/edital', [IaDaRuaController::class, 'edital'])->name('comvis.api.ia.edital');
        Route::post('campanhas/{id}/modelo', [RedeController::class, 'modelo'])->whereNumber('id')->name('comvis.api.campanhas.modelo');
        Route::post('campanhas/{id}/piloto', [RedeController::class, 'piloto'])->whereNumber('id')->name('comvis.api.campanhas.piloto.piloto');
        Route::post('campanhas/{id}/link', [RedeController::class, 'link'])->whereNumber('id')->name('comvis.api.campanhas.link.link');
        Route::get('campanhas/{id}/ondas', [RedeController::class, 'sugerirOndas'])->whereNumber('id')->name('comvis.api.campanhas.ondas.sugerirOndas');
        Route::put('campanha-lojas/{id}', [RedeController::class, 'loja'])->whereNumber('id')->name('comvis.api.campanha-lojas.loja');
        Route::post('campanha-lojas/{id}/medidas', [RedeController::class, 'medidas'])->whereNumber('id')->name('comvis.api.campanha-lojas.medidas.medidas');
        Route::post('locais', [PontoController::class, 'local'])->name('comvis.api.locais.local');
        Route::put('locais/{id}', [PontoController::class, 'local'])->whereNumber('id')->name('comvis.api.locais.local');
        Route::post('locais/{local}/pontos', [PontoController::class, 'store'])->whereNumber('local')->name('comvis.api.locais.pontos.store');
        Route::post('locais/{local}/aprovar', [PontoController::class, 'aprovar'])->whereNumber('local')->name('comvis.api.locais.aprovar.aprovar');
        Route::put('pontos/{id}', [PontoController::class, 'update'])->whereNumber('id')->name('comvis.api.pontos.update');
        // Assistente virtual do WhatsApp: ajuste e conversa de teste, que não manda nada (US-COMVIS-080)
        Route::put('robo', [RoboController::class, 'ajustar'])->name('comvis.api.robo.ajustar');
        Route::post('robo/testar', [RoboController::class, 'testar'])->middleware('throttle:30,1')->name('comvis.api.robo.testar');
        Route::post('terceirizados', [TerceirizadoController::class, 'gravar'])->name('comvis.api.terceirizados.gravar');
        Route::put('terceirizados/{id}', [TerceirizadoController::class, 'gravar'])->whereNumber('id')->name('comvis.api.terceirizados.gravar');
        Route::post('terceirizados/{id}/escalar', [TerceirizadoController::class, 'escalar'])->whereNumber('id')->name('comvis.api.terceirizados.escalar.escalar');
        Route::post('terceirizados/servicos/{id}/link', [TerceirizadoController::class, 'link'])->whereNumber('id')->name('comvis.api.terceirizados.servicos.link.link');
        // US-COMVIS-081: sinal e saldo da OS.
        Route::get('os/{os}/saldo', [SaldoController::class, 'show'])->whereNumber('os')->name('comvis.api.os.saldo');
        Route::post('os/{os}/recebimentos', [SaldoController::class, 'receber'])->whereNumber('os')->name('comvis.api.os.recebimentos');
        Route::post('os/{os}/devolucoes', [SaldoController::class, 'devolver'])->whereNumber('os')->name('comvis.api.os.devolucoes');
        Route::post('recebimentos/{id}/desfazer', [SaldoController::class, 'desfazer'])->whereNumber('id')->name('comvis.api.recebimentos.desfazer');
        Route::post('terceirizados/servicos/{id}/financeiro', [TerceirizadoController::class, 'financeiro'])->whereNumber('id')->name('comvis.api.terceirizados.servico.financeiro');
        Route::post('terceirizados/servicos/{id}/remarcar', [TerceirizadoController::class, 'mudarDia'])->whereNumber('id')->name('comvis.api.terceirizados.servicos.remarcar');
        Route::post('terceirizados/servicos/{id}/desmarcar', [TerceirizadoController::class, 'desmarcar'])->whereNumber('id')->name('comvis.api.terceirizados.servicos.desmarcar');
        Route::post('terceirizados/servicos/{id}/pago', [TerceirizadoController::class, 'pago'])->whereNumber('id')->name('comvis.api.terceirizados.servicos.pago.pago');
        Route::post('campanhas/{id}/{acao}', [RedeController::class, 'acao'])->whereNumber('id')->whereIn('acao', ['liberar', 'cancelar', 'arte', 'medir', 'onda', 'agendar', 'faturar'])->name('comvis.api.campanhas.acao');
        Route::get('tipos-instalacao', [TipoInstalacaoController::class, 'index'])->name('comvis.api.tipos-instalacao.index');
        Route::post('tipos-instalacao', [TipoInstalacaoController::class, 'store'])->name('comvis.api.tipos-instalacao.store');
        Route::put('tipos-instalacao/{id}', [TipoInstalacaoController::class, 'update'])
            ->whereNumber('id')->name('comvis.api.tipos-instalacao.update');

        // Arquivos do orçamento (arte, foto do local) — copiados para a OS ao aprovar (UC-FLX-01)
        Route::post('orcamentos/{id}/arquivos', [OrcamentoArquivoController::class, 'store'])
            ->whereNumber('id')
            ->name('comvis.api.orcamentos.arquivos.store');

        Route::delete('orcamentos/{id}/arquivos/{media}', [OrcamentoArquivoController::class, 'destroy'])
            ->whereNumber('id')
            ->whereNumber('media')
            ->name('comvis.api.orcamentos.arquivos.destroy');

        // Sprint 1 — US-COMVIS-004: Spool Plotter / Apontamento de Produção
        // ATENÇÃO: em-andamento registrado antes de {apontamento} pra evitar conflito de rota
        Route::get('apontamentos/em-andamento', [ApontamentoController::class, 'emAndamento'])
            ->name('comvis.api.apontamentos.em_andamento');

        Route::get('apontamentos', [ApontamentoController::class, 'index'])
            ->name('comvis.api.apontamentos.index');

        Route::post('apontamentos/iniciar', [ApontamentoController::class, 'iniciar'])
            ->name('comvis.api.apontamentos.iniciar');

        Route::post('apontamentos/{apontamento}/finalizar', [ApontamentoController::class, 'finalizar'])
            ->name('comvis.api.apontamentos.finalizar');

        Route::post('apontamentos/{apontamento}/cancelar', [ApontamentoController::class, 'cancelar'])
            ->name('comvis.api.apontamentos.cancelar');

        // US-COMVIS-007 · UC-FLX-21: agenda da equipe de instalação (equipe + veículo; recusa sem janela).
        Route::get('instalacoes', [InstalacaoController::class, 'index'])
            ->name('comvis.api.instalacoes.index');

        Route::post('os/{os}/instalacao', [InstalacaoController::class, 'agendar'])
            ->whereNumber('os')
            ->name('comvis.api.instalacoes.agendar');

        // US-COMVIS-007 · UC-PCV-25: comprovante da instalação (foto antes/depois + assinatura) e concluir.
        Route::get('instalacoes/{id}/comprovante', [InstalacaoComprovanteController::class, 'show'])
            ->whereNumber('id')->name('comvis.api.instalacoes.comprovante');
        Route::post('instalacoes/{id}/fotos', [InstalacaoComprovanteController::class, 'foto'])
            ->whereNumber('id')->name('comvis.api.instalacoes.fotos');
        Route::post('instalacoes/{id}/assinatura', [InstalacaoComprovanteController::class, 'assinatura'])
            ->whereNumber('id')->name('comvis.api.instalacoes.assinatura');
        Route::post('instalacoes/{id}/concluir', [InstalacaoComprovanteController::class, 'concluir'])
            ->whereNumber('id')->name('comvis.api.instalacoes.concluir');

        // US-COMVIS-005: custo orçado × real e margem da OS (flag COMVIS_POS_CALCULO_ENABLED, desligada).
        Route::get('os/{os}/pos-calculo', [OsPosCalculoController::class, 'show'])
            ->whereNumber('os')
            ->name('comvis.api.os.pos-calculo');
    });

// ----------------------------------------------------------------------
// US-SELL-087 — a conta da linha enquanto o vendedor digita na Venda V3. Só calcula, não grava.
// Limite próprio (prefixo no throttle): digitar medidas não pode gastar o limite das outras chamadas.
// ----------------------------------------------------------------------
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', 'throttle:240,1,comvis-preco-da-linha', ComunicacaoVisualLiberado::class, DataEhTexto::class])
    ->post('comunicacao-visual/api/venda/preco-da-linha', PrecoDaLinhaDaVendaController::class)
    ->name('comvis.api.venda.preco-da-linha');

// ── US-COMVIS-023 · página pública do aceite do orçamento (sem login) ──
// A empresa vem do token (só o sha256 fica no banco), nunca da URL. Throttle 30/min/IP contra
// varredura de token; `web` dá sessão + CSRF ao formulário.
Route::middleware(['web', 'throttle:30,1'])
    ->prefix('orcamento-cv')
    ->name('comvis.aceite.')
    ->group(function () {
        Route::get('{token}', [OrcamentoAceitePublicoController::class, 'mostrar'])->where('token', '[A-Za-z0-9]{48}')->name('mostrar');
        Route::post('{token}/aceitar', [OrcamentoAceitePublicoController::class, 'aceitar'])->where('token', '[A-Za-z0-9]{48}')->name('aceitar');
        Route::post('{token}/opcao', [OrcamentoAceitePublicoController::class, 'opcao'])->where('token', '[A-Za-z0-9]{48}')->name('opcao');
        Route::post('{token}/ajuste', [OrcamentoAceitePublicoController::class, 'ajuste'])->where('token', '[A-Za-z0-9]{48}')->name('ajuste');
        // UC-CVPDF-02: o mesmo orçamento em PDF, pelo mesmo token.
        Route::get('{token}/pdf', [OrcamentoAceitePublicoController::class, 'pdf'])->where('token', '[A-Za-z0-9]{48}')->name('pdf');
    });

// ── US-COMVIS-049 · andamento do pedido para o cliente (sem login, só leitura, sem valor nem dado pessoal) ──
Route::middleware(['web', 'throttle:30,1'])
    ->get('andamento-cv/{token}', AndamentoPublicoController::class)->where('token', '[A-Za-z0-9]{48}')->name('comvis.andamento.publico');

// ── US-COMVIS-053 · pedido pela internet (sem login): preço do servidor, entra como rascunho para a gráfica conferir ──
Route::middleware(['web'])->prefix('pedido-cv')->name('comvis.pedido.')->group(function () {
    Route::get('{codigo}', [PedidoPublicoController::class, 'mostrar'])->middleware('throttle:30,1')->where('codigo', '[A-Za-z0-9]{48}')->name('mostrar');
    Route::post('{codigo}/preco', [PedidoPublicoController::class, 'preco'])->middleware('throttle:60,1,cv-pedido-preco')->where('codigo', '[A-Za-z0-9]{48}')->name('preco');
    Route::post('{codigo}', [PedidoPublicoController::class, 'pedir'])->middleware('throttle:5,1,cv-pedido')->where('codigo', '[A-Za-z0-9]{48}')->name('pedir');
});

// ── US-COMVIS-007 · UC-PCV-25 (1d) · protocolo da instalação para o cliente (sem login) ──
// O link é assinado e expira (ProtocoloInstalacao::linkPublico): a empresa vem da URL assinada,
// nunca de sessão. Throttle 30/min/IP, como o aceite do orçamento.
Route::middleware(['signed', 'throttle:30,1'])
    ->get('instalacao-cv/{biz}/{id}/protocolo', [ProtocoloInstalacaoPublicoController::class, 'baixar'])
    ->whereNumber(['biz', 'id'])
    ->name('comvis.instalacao.protocolo.publico');

// ── US-COMVIS-065 · serviço a mais no local, aceito pelo cliente (sem login) ──
Route::middleware(['web', 'throttle:30,1'])
    ->prefix('extra-cv')
    ->name('comvis.extra.')
    ->group(function () {
        Route::get('{token}', [ExtraPublicoController::class, 'mostrar'])->where('token', '[A-Za-z0-9]{48}')->name('mostrar');
        Route::post('{token}', [ExtraPublicoController::class, 'decidir'])->where('token', '[A-Za-z0-9]{48}')->name('decidir');
    });

// ── US-COMVIS-072 · páginas sem login: campanha, loja, terceirizado, serviços do mês e portfólio ──
// A empresa vem do token (só o sha256 fica no banco). Throttle por IP contra varredura de token.
Route::middleware(['web', 'throttle:60,1,comvis-link'])
    ->prefix('cv/{token}')
    ->where(['token' => '[A-Za-z0-9]{48}'])
    ->name('comvis.link.')
    ->group(function () {
        Route::get('/', [LinkPublicoController::class, 'mostrar'])->name('mostrar');
        Route::post('/', [LinkPublicoController::class, 'responder'])->name('responder');
        Route::post('foto', [LinkPublicoController::class, 'foto'])->name('foto');
        Route::get('foto/{origem}/{id}', [LinkPublicoController::class, 'verFoto'])->whereIn('origem', ['loja', 'equipe'])->whereNumber('id')->name('ver-foto');
    });

// ── US-COMVIS-075 · a etiqueta com QR colada na placa abre a ficha e o pedido de manutenção ──
Route::middleware(['web', 'throttle:20,1,comvis-ponto'])
    ->prefix('ponto-cv/{codigo}')
    ->where(['codigo' => '[a-z0-9]{16}'])
    ->name('comvis.ponto.')
    ->group(function () {
        Route::get('/', [LinkPublicoController::class, 'ponto'])->name('mostrar');
        Route::post('/', [LinkPublicoController::class, 'chamado'])->name('chamado');
    });
