<?php

use Illuminate\Support\Facades\Route;
use Modules\Financeiro\Http\Controllers\Advisor\AdvisorAuthController;
use Modules\Financeiro\Http\Controllers\Advisor\AdvisorPortalController;
use Modules\Financeiro\Http\Controllers\AdvisorAccessController;
use Modules\Financeiro\Http\Controllers\AssinaturaController;
use Modules\Financeiro\Http\Controllers\PagamentoSemDestinoController;
use Modules\Financeiro\Http\Controllers\CaixaController;
use Modules\Financeiro\Http\Controllers\MovimentoDoCaixaController;
use Modules\Financeiro\Http\Controllers\CategoriaController;
use Modules\Financeiro\Http\Controllers\CobrancaController;
use Modules\Financeiro\Http\Controllers\CobrancaNoBancoController;
use Modules\Financeiro\Http\Controllers\ConciliacaoController;
use Modules\Financeiro\Http\Controllers\ContaBancariaController;
use Modules\Financeiro\Http\Controllers\DreController;
use Modules\Financeiro\Http\Controllers\ExportacaoContabilController;
use Modules\Financeiro\Http\Controllers\ExtratoController;
use Modules\Financeiro\Http\Controllers\FluxoController;
use Modules\Financeiro\Http\Controllers\ImpostosController;
use Modules\Financeiro\Http\Controllers\InstallController;
use Modules\Financeiro\Http\Controllers\PlanoContaController;
use Modules\Financeiro\Http\Controllers\Public\PagamentoPublicoController;
use Modules\Financeiro\Http\Controllers\RelatoriosController;
use Modules\Financeiro\Http\Controllers\UnificadoController;

/*
|--------------------------------------------------------------------------
| Web Routes — Financeiro
|--------------------------------------------------------------------------
| Padrão UltimatePOS (alinhado com Modules/Connector/Routes/web.php).
*/

// Install routes (acessadas via /manage-modules link "Install").
// Pattern reutilizado de Modules/Connector/Routes/web.php.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('financeiro')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// FIN-004 — Atualizar cobranca de assinatura recorrente (HITL pending Wagner aprovou)
// Cuidado biz=4 prod ROTA LIVRE — Controller log NUNCA imprime valor real / CPF.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('financeiro')
    ->name('financeiro.')
    ->group(function () {
        Route::get('assinaturas/atualizar', [AssinaturaController::class, 'showAtualizar'])
            ->name('assinaturas.atualizar.show');
        Route::patch('assinaturas/{assinatura}', [AssinaturaController::class, 'atualizar'])
            ->name('assinaturas.atualizar')
            ->where('assinatura', '[0-9]+');
    });

// Rotas operacionais do módulo
//
// `SetSessionData` no grupo (2026-09-23). Até aqui só as 5 rotas de conciliação o tinham.
// Medido: abrindo /financeiro/dre direto numa sessão ainda não populada, a página recebeu
// meta.business_id = 0 e o DRE veio vazio; depois de visitar /home veio business_id = 1.
// Os controllers leem `session('user.business_id')` / `session('business.id')`, e quem
// preenche essas chaves é este middleware — sem ele a tela depende de o usuário ter
// passado antes por uma rota do núcleo. Ele é IDEMPOTENTE (`if (! has('user') || $stale)`):
// com a sessão já populada — o fluxo normal pós-login — é no-op.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', \Modules\Financeiro\Http\Middleware\SomaTodasAsLojas::class])
    ->prefix('financeiro')
    ->name('financeiro.')
    ->group(function () {
        // DEPRECADO 2026-06-06 (Wagner "não vou usar o dashboard"): a landing do
        // Financeiro é a Visão Unificada (mesmos KPIs A receber/A pagar + lançamentos).
        // /financeiro redireciona 301 pra /financeiro/unificado. DashboardController +
        // Pages/Financeiro/Dashboard/Index ficam DORMENTES (não deletados = reversível).
        // Nome 'dashboard' preservado pra não quebrar route('financeiro.dashboard').
        Route::redirect('/', '/financeiro/unificado', 301)->name('dashboard');

        // Visão Unificada — Cockpit V2 (US-FIN-013/020) — protótipo Cowork 2026-05-09
        Route::get('/unificado', [UnificadoController::class, 'index'])->name('unificado.index');
        Route::get('/unificado/novo', [UnificadoController::class, 'novo'])->name('unificado.novo');
        Route::post('/unificado/{id}/baixar', [UnificadoController::class, 'baixar'])
            ->whereNumber('id')
            ->name('unificado.baixar');
        // Desfazer a baixa pelo computador, com motivo: a mesma regra do app (EstornoDeBaixa).
        Route::post('/unificado/{id}/estornar', [UnificadoController::class, 'estornar'])
            ->whereNumber('id')
            ->name('unificado.estornar');
        // Gerar Boleto no drawer (2026-06-08) — emite boleto Inter pra um título
        // existente, sem sair da Visão Unificada. origem_type='fin_titulo' garante
        // baixa (não duplica) no pagamento via OnCobrancaPagaCreateFinanceiroTitulo.
        // US-FIN-099: dívida perdida (função desligada por empresa: 404).
        Route::post('/unificado/{id}/perda', [UnificadoController::class, 'perda'])->whereNumber('id')->name('unificado.perda');
        Route::post('/unificado/{tituloId}/boleto', [UnificadoController::class, 'emitirBoletoTitulo'])
            ->whereNumber('tituloId')
            ->name('unificado.emitir-boleto');
        // US-FIN-081 — link público para o cliente pagar o título (flag FINANCEIRO_LINK_PAGAMENTO_ENABLED).
        Route::post('/unificado/{tituloId}/link-pagamento', [UnificadoController::class, 'gerarLinkPagamento'])
            ->whereNumber('tituloId')
            ->name('unificado.link-pagamento');
        // Onda 15 (2026-05-20): bulk update categoria em lote
        Route::post('/unificado/bulk-update-categoria', [UnificadoController::class, 'bulkUpdateCategoria'])
            ->name('unificado.bulk-update-categoria');
        // US-FIN-031 — ações em lote genéricas (baixar/categoria/plano_conta/
        // cancelar/exportar_csv). Ownership Tier 0 de TODOS os ids + limite 500.
        Route::post('/unificado/bulk', [UnificadoController::class, 'bulk'])
            ->name('unificado.bulk');
        // 2026-12-09 (PR #12132): desfazer o agrupamento de parcelas (o agrupar é a ação 'agrupar' do bulk).
        Route::post('/unificado/agrupamentos/{id}/desfazer', [UnificadoController::class, 'desfazerAgrupamento'])
            ->whereNumber('id')
            ->name('unificado.agrupamentos.desfazer');
        // Onda Edit 2026-05-18 — edit Sheet inline + conferido per-user DB.
        // Renegociar parcelas da cliente (chave `crediario`); desfazer é a rota de agrupamentos acima.
        Route::post('/unificado/renegociar', [UnificadoController::class, 'renegociar'])
            ->name('unificado.renegociar');
        Route::get('/unificado/acordos/{id}/{papel}', [UnificadoController::class, 'papelDoAcordo'])
            ->whereNumber('id')->whereIn('papel', ['carne', 'promissoria'])
            ->name('unificado.acordos.papel');
        Route::put('/unificado/{id}', [UnificadoController::class, 'update'])
            ->whereNumber('id')
            ->name('unificado.update');
        // Onda 25 (2026-05-25) US-FIN-021 — Insert manual via TituloCreateSheet
        // (substitui stub /unificado/novo). Multi-tenant Tier 0 + idempotência
        // via lockForUpdate no numero sequencial business-isolado.
        Route::post('/unificado', [UnificadoController::class, 'store'])
            ->name('unificado.store');
        Route::post('/unificado/{id}/conferir', [UnificadoController::class, 'conferir'])
            ->whereNumber('id')
            ->name('unificado.conferir');
        Route::delete('/unificado/{id}/conferir', [UnificadoController::class, 'unconferir'])
            ->whereNumber('id')
            ->name('unificado.unconferir');

        // Onda 8c 2026-05-18 — sparkline endpoint (saldo dia-a-dia últimos 30d)
        // Pure-read, JSON, Tier 0 multi-tenant via business_id global scope.
        Route::get('/unificado/saldo-sparkline', [UnificadoController::class, 'saldoSparkline'])
            ->name('unificado.saldo-sparkline');

        // PR I (2026-05-25) G5 auditoria — sugere valor pra novo Titulo manual
        // baseado em histórico contraparte (último valor + média + count).
        Route::get('/unificado/sugerir-valor', [UnificadoController::class, 'sugerirValor'])
            ->name('unificado.sugerir-valor');

        // PR J (2026-05-25) US-FIN-024 — Combobox cliente autocomplete server-side.
        Route::get('/unificado/buscar-cliente', [UnificadoController::class, 'buscarCliente'])
            ->name('unificado.buscar-cliente');

        // Onda #4b 2026-05-18 — sidebar REAL pro Mock Cowork (3 camadas universal).
        // Bridge JS fetcha com header `X-Inertia: true` (senão middleware
        // AdminSidebarMenu pula criação do Menu).
        Route::get('/cowork-sidebar-data',
            [\Modules\Financeiro\Http\Controllers\CoworkSidebarController::class, 'data']
        )->name('cowork-sidebar-data');

        // Onda Comments + Audit DB 2026-05-18 — persiste comments do FinCommentsThread
        // em DB + serve audit trail real do Spatie ActivityLog. Tier 0 via session.
        Route::get('/unificado/{tituloId}/comments', [UnificadoController::class, 'comments'])
            ->whereNumber('tituloId')
            ->name('unificado.comments');
        Route::post('/unificado/{tituloId}/comments', [UnificadoController::class, 'addComment'])
            ->whereNumber('tituloId')
            ->name('unificado.comments.add');
        Route::get('/unificado/{tituloId}/audit', [UnificadoController::class, 'auditTrail'])
            ->whereNumber('tituloId')
            ->name('unificado.audit');

        // Fluxo de caixa projetado — Cockpit V2 (US-FIN-014) — protótipo Cowork 2026-05-09
        // Q1-Q4 aprovadas [W] 2026-05-14. Read-only. Ver Index.charter.md + fluxo-visual-comparison.md.
        Route::get('/fluxo', [FluxoController::class, 'index'])->name('fluxo.index');

        // Impostos & obrigações — F2 PR-2 ([W] 2026-06-10). Estimativa visual
        // Simples Nacional regime caixa; apuração oficial = módulo Fiscal.
        // 'Lançar a pagar' cria título payable no Unificado (idempotente por
        // metadata.guia). Valor recalculado server-side (anti tampering).
        Route::get('/impostos', [ImpostosController::class, 'index'])->name('impostos.index');
        Route::post('/impostos/lancar', [ImpostosController::class, 'lancar'])->name('impostos.lancar');

        // DRE gerencial hierárquica — Cockpit V2 (US-FIN-014a, reaplicação canon).
        // Wagner aprovou 2026-05-20 (Q1-Q8b em memory/requisitos/Financeiro/
        // dre-visual-comparison.md). Read-only. Ver Pages/Financeiro/Dre/Index.charter.md.
        Route::get('/dre', [DreController::class, 'index'])->name('dre.index');
        Route::get('/dre/export-pdf', [DreController::class, 'exportPdf'])->name('dre.export-pdf');
        Route::get('/dre/export-xlsx', [DreController::class, 'exportXlsx'])->name('dre.export-xlsx');
        Route::get('/dre/export-csv', [DreController::class, 'exportCsv'])->name('dre.export-csv');

        // Lançamentos contábeis da competência no leiaute do contador (US-FIN-077).
        Route::get('/exportacao-contabil', [ExportacaoContabilController::class, 'index'])->name('exportacao-contabil.index');
        Route::put('/exportacao-contabil/de-para', [ExportacaoContabilController::class, 'salvarDePara'])->name('exportacao-contabil.de-para');
        Route::get('/exportacao-contabil/{layout}', [ExportacaoContabilController::class, 'download'])
            ->whereIn('layout', ['dominio', 'alterdata'])
            ->name('exportacao-contabil.download');

        // Custeio RKW + ponto de equilíbrio (US-FIN-070). GET só lê; aplicar é ação explícita.
        Route::get('/custeio-rkw', [\Modules\Financeiro\Http\Controllers\CusteioRkwController::class, 'show'])->name('custeio-rkw.show');
        Route::post('/custeio-rkw/aplicar/{posto}', [\Modules\Financeiro\Http\Controllers\CusteioRkwController::class, 'aplicar'])
            ->whereNumber('posto')
            ->name('custeio-rkw.aplicar');

        // Contas a Receber virou a aba "A receber" da Visão unificada ([W] 2026-12-10). Lembretes e
        // bruto/retido/líquido foram antes (UC-FUNI-09/10). O "Emitir boleto" por CNAB desta tela saiu:
        // medido 0 linhas em fin_boleto_remessas em produção; a Unificada emite pelo gateway.
        Route::redirect('/contas-receber', '/financeiro/unificado?lente=receber')->name('contas-receber.index');

        // Boletos legacy — sidebar agora aponta pra /cobranca (F3 PaymentGateway UI).
        // GET /boletos → 301 redirect pra /financeiro/cobranca (substitui Inertia
        // render Pages/Financeiro/Boletos/Index, deletado em hotfix 2026-05-19).
        // POST cancelar aposentado 2026-10 (thread 12): preservado 60d a partir de
        // 2026-05-19 pra cancelar BoletoRemessa legacy; medido 0 remessas em prod.
        Route::redirect('/boletos', '/financeiro/cobranca', 301)->name('boletos.index');

        // Cobrança (F3 PaymentGateway UI Tela 1) — substitui /financeiro/boletos
        // Cowork F1.5 score 96/100 aprovado [W] 2026-05-19. ADR 0144 + 0170.
        // Charter: resources/js/Pages/Financeiro/Cobranca/Index.charter.md.
        Route::get('/cobranca', [CobrancaController::class, 'index'])->name('cobranca.index');

        // Onda 4d.5 — Wire-up emissão real via PaymentGatewayContract::emitirX().
        // Idempotência via idempotency_key UUID. Multi-tenant Tier 0 (ADR 0093).
        Route::post('/cobranca/emitir', [CobrancaController::class, 'store'])
            ->name('cobranca.emitir');

        // UC-COB-12 — baixar / reimprimir o PDF do boleto (2ª via) pelo painel da cobrança.
        Route::get('/cobranca/{id}/boleto', [CobrancaController::class, 'boleto'])
            ->whereNumber('id')->name('cobranca.boleto');
        // US-RB-062 — "Enviar ao cliente": 2ª via por WhatsApp ou e-mail, pelo drawer.
        Route::post('/cobranca/{id}/enviar', [CobrancaController::class, 'enviar'])
            ->whereNumber('id')->name('cobranca.enviar');
        // UC-COB-26, 33 e 34 — consultar o boleto do C6 e cancelar qualquer cobrança direto no banco, pelo detalhe.
        Route::post('/cobranca/{id}/consultar-no-banco', [CobrancaNoBancoController::class, 'consultar'])
            ->whereNumber('id')->name('cobranca.consultar-no-banco');
        Route::post('/cobranca/{id}/cancelar-no-banco', [CobrancaNoBancoController::class, 'cancelar'])
            ->whereNumber('id')->name('cobranca.cancelar-no-banco');

        // US-FIN-089 PR 3 — destino do boleto pago que não baixou nenhum título (aviso da Cobrança).
        Route::get('/cobranca/sem-destino/{id}/titulos', [PagamentoSemDestinoController::class, 'titulos'])
            ->whereNumber('id')->name('cobranca.sem-destino.titulos');
        Route::post('/cobranca/sem-destino/{id}/baixar-em-titulo', [PagamentoSemDestinoController::class, 'baixarEmTitulo'])
            ->whereNumber('id')->name('cobranca.sem-destino.baixar');
        Route::post('/cobranca/sem-destino/{id}/devolver', [PagamentoSemDestinoController::class, 'devolver'])
            ->whereNumber('id')->name('cobranca.sem-destino.devolver');
        Route::post('/cobranca/sem-destino/{id}/devolvido-pelo-banco', [PagamentoSemDestinoController::class, 'devolvidoPeloBanco'])
            ->whereNumber('id')->name('cobranca.sem-destino.devolvido');

        // Onda 4d.6 — Cobrar cartão via CardToken (PCI-DSS SAQ-A, sem PAN local).
        // Driver suportado: Asaas (BR nativo + 3DS). Inter/C6/BCB lançam
        // DriverNotSupportedException. Frontend tokeniza no widget Asaas.
        Route::post('/cobranca/cartao', [CobrancaController::class, 'storeCartao'])
            ->name('cobranca.cartao');

        // Contas a pagar virou a aba "A pagar" da Visão unificada ([W] 2026-12-10). A tela
        // antiga e a baixa própria saíram; a baixa é a da Unificada (POST /unificado/{id}/baixar).
        Route::redirect('/contas-pagar', '/financeiro/unificado?lente=pagar')->name('contas-pagar.index');

        // Contas bancarias — cadastro de complemento de boleto (ADR TECH-0003)
        Route::get('/contas-bancarias', [ContaBancariaController::class, 'index'])->name('contas-bancarias.index');
        // Cadastro da conta (core `accounts`) — tela única de contas desde 2026-10-27, decisão [W].
        Route::post('/contas-bancarias', [ContaBancariaController::class, 'store'])->name('contas-bancarias.store');
        Route::put('/contas-bancarias/{accountId}/cadastro', [ContaBancariaController::class, 'atualizar'])
            ->whereNumber('accountId')->name('contas-bancarias.atualizar');
        Route::post('/contas-bancarias/{accountId}/encerrar', [ContaBancariaController::class, 'encerrar'])
            ->whereNumber('accountId')->name('contas-bancarias.encerrar');
        Route::post('/contas-bancarias/{accountId}/reativar', [ContaBancariaController::class, 'reativar'])
            ->whereNumber('accountId')->name('contas-bancarias.reativar');
        Route::post('/contas-bancarias/{accountId}', [ContaBancariaController::class, 'upsert'])
            ->whereNumber('accountId')
            ->name('contas-bancarias.upsert');

        // Extrato bancário — leitura via Banking API (US-RB-046)
        // Entrada sem id (sidebar/topnav) → resolve pra 1ª conta do business (bug B4).
        Route::get('/extrato', [ExtratoController::class, 'selecionar'])->name('extrato.selecionar');
        Route::get('/extrato/{contaBancariaId}', [ExtratoController::class, 'index'])
            ->whereNumber('contaBancariaId')
            ->name('extrato.index');

        // Relatórios (DRE / Fluxo / Resumo) — US-FIN-014
        Route::get('/relatorios', [RelatoriosController::class, 'index'])->name('relatorios.index');
        Route::get('/relatorios/export-csv', [RelatoriosController::class, 'exportCsv'])->name('relatorios.export-csv');

        // Alias legacy /financeiro/dashboard → Visão Unificada (Dashboard deprecado 2026-06-06).
        Route::redirect('/dashboard', '/financeiro/unificado', 301)->name('dashboard.alias');

        // Wagner 2026-05-21 Fase 6 Soft (wrapper Inertia) — caixa do turno read-only.
        // Lifecycle (abrir/fechar) continua na header POS via CashRegisterController core;
        // esta tela é só descoberta + histórico no Financeiro.
        // Permission gate `view_cash_register` no Controller.
        Route::get('/caixa', [CaixaController::class, 'index'])->name('caixa.index');
        // US-FIN-099: sangria, suprimento e aprovação do fechamento (função desligada por empresa: 404).
        Route::post('/caixa/{turno}/movimentos', [MovimentoDoCaixaController::class, 'store'])->whereNumber('turno')->name('caixa.movimentos');
        Route::post('/caixa/{turno}/aprovar', [MovimentoDoCaixaController::class, 'aprovar'])->whereNumber('turno')->name('caixa.aprovar');
        // ADR 0183 PR C — backfill manual: lança fin_titulo retroativo pra caixa
        // fechado pré-Observer. Idempotente. Permission financeiro.lancamentos.create.
        Route::post('/caixa/{id}/lancar', [CaixaController::class, 'lancar'])
            ->whereNumber('id')
            ->name('caixa.lancar');

        // Categorias livres (CRUD complementar ao plano de contas)
        Route::get('/categorias', [CategoriaController::class, 'index'])->name('categorias.index');
        Route::post('/categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::put('/categorias/{id}', [CategoriaController::class, 'update'])
            ->whereNumber('id')
            ->name('categorias.update');
        Route::delete('/categorias/{id}', [CategoriaController::class, 'destroy'])
            ->whereNumber('id')
            ->name('categorias.destroy');
        Route::post('/categorias/{id}/toggle', [CategoriaController::class, 'toggleAtivo'])
            ->whereNumber('id')
            ->name('categorias.toggle');

        // Onda 18 (2026-05-19) #48 — Plano de Contas tela dedicada.
        // Resolve workaround do botão "Plano de contas" no header /unificado
        // que apontava pra /categorias (Onda 16). Tela hierárquica BR 47 entries.
        Route::get('/plano-contas', [PlanoContaController::class, 'index'])
            ->name('plano-contas.index');
        // US-FIN-070 · UC-FLX-20 — classe de custo da conta (fixa/variável/nenhuma) para o custeio RKW.
        Route::patch('/plano-contas/{id}/classe-custo', [PlanoContaController::class, 'classeCusto'])
            ->whereNumber('id')
            ->name('plano-contas.classe-custo');

        // Onda 19 (2026-05-19) #49 — Conciliação OFX MVP.
        // Upload arquivo OFX → parser → linhas pendentes → fuzzy match → user aprova.
        // (Até 2026-09-23 estas 5 rotas tinham um `SetSessionData` só delas — ver #6476;
        // agora ele vem do grupo acima.)
        // US-FIN-100 — rotinas com prévia, desligadas por empresa (sem nenhuma ligada, 404).
        Route::get('/rotinas', [\Modules\Financeiro\Http\Controllers\RotinasController::class, 'index'])->name('rotinas.index');
        Route::post('/rotinas/{rotina}/previa', [\Modules\Financeiro\Http\Controllers\RotinasController::class, 'previa'])->where('rotina', '[a-z-]+')->name('rotinas.previa');
        Route::get('/rotinas/arquivo/{id}', [\Modules\Financeiro\Http\Controllers\RotinasController::class, 'arquivo'])->whereNumber('id')->name('rotinas.arquivo');
        Route::post('/rotinas/{rotina}', [\Modules\Financeiro\Http\Controllers\RotinasController::class, 'store'])->where('rotina', '[a-z-]+')->name('rotinas.store');

        Route::get('/conciliacao', [ConciliacaoController::class, 'index'])
            ->name('conciliacao.index');
        Route::post('/conciliacao/upload', [ConciliacaoController::class, 'upload'])
            ->name('conciliacao.upload');
        Route::post('/conciliacao/aplicar-regras', [ConciliacaoController::class, 'aplicarRegras'])
            ->name('conciliacao.aplicar-regras');
        Route::post('/conciliacao/{lineId}/match', [ConciliacaoController::class, 'match'])
            ->whereNumber('lineId')
            ->name('conciliacao.match');
        // US-FIN-099: a linha do extrato vira lançamento já pago (função desligada por empresa: 404).
        Route::post('/conciliacao/{lineId}/lancar', [ConciliacaoController::class, 'lancar'])
            ->whereNumber('lineId')
            ->name('conciliacao.lancar');
        Route::post('/conciliacao/{lineId}/ignorar', [ConciliacaoController::class, 'ignorar'])
            ->whereNumber('lineId')
            ->name('conciliacao.ignorar');
        // Reabrir (undo) conciliação/ignore → volta a pendente + audit-log.
        Route::post('/conciliacao/{lineId}/reabrir', [ConciliacaoController::class, 'reabrir'])
            ->whereNumber('lineId')
            ->name('conciliacao.reabrir');

        // Onda 23 (2026-05-20) US-FIN-029 — OCR boleto upload (OpenAI Vision).
        // KILLER feature vs Conta Azul. Endpoint não cria titulo direto —
        // retorna campos extraídos pra UI preview/confirm → user envia POST /unificado.
        Route::post('/unificado/ocr-boleto', [UnificadoController::class, 'ocrBoleto'])
            ->name('unificado.ocr-boleto');

        // Onda 20 (2026-05-19) #50 — Anexos NF / comprovante por título.
        Route::get('/unificado/{id}/anexos', [UnificadoController::class, 'listarAnexos'])
            ->whereNumber('id')
            ->name('unificado.anexos.list');
        Route::post('/unificado/{id}/anexos', [UnificadoController::class, 'anexar'])
            ->whereNumber('id')
            ->name('unificado.anexos.store');
        // US-FIN-026 (Onda 22) — download stream binário (business_id scope no Controller).
        Route::get('/unificado/{id}/anexos/{anexoId}/download', [UnificadoController::class, 'baixarAnexo'])
            ->whereNumber('id')
            ->whereNumber('anexoId')
            ->name('unificado.anexos.download');
        Route::delete('/unificado/{id}/anexos/{anexoId}', [UnificadoController::class, 'removerAnexo'])
            ->whereNumber('id')
            ->whereNumber('anexoId')
            ->name('unificado.anexos.destroy');

        // Onda 21 (2026-05-19) #55 — Workflow aprovação pagamento.
        Route::post('/unificado/{id}/solicitar-aprovacao', [UnificadoController::class, 'solicitarAprovacao'])
            ->whereNumber('id')
            ->name('unificado.solicitar-aprovacao');
        Route::post('/unificado/{id}/aprovar', [UnificadoController::class, 'aprovar'])
            ->whereNumber('id')
            ->name('unificado.aprovar');
        Route::post('/unificado/{id}/rejeitar', [UnificadoController::class, 'rejeitar'])
            ->whereNumber('id')
            ->name('unificado.rejeitar');

        // Onda 31 (2026-05-20) #57 US-FIN-037 — Portal Advisor (Fase 1 MVP).
        // Tela admin onde owner do business adiciona seu contador (grant access).
        // Permission gate `financeiro.advisor.grant` enforce no Controller.
        Route::get('/configuracoes/contador', [AdvisorAccessController::class, 'index'])
            ->name('configuracoes.contador.index');
        Route::post('/configuracoes/contador/grant', [AdvisorAccessController::class, 'grant'])
            ->name('configuracoes.contador.grant');
        Route::delete('/configuracoes/contador/{accessId}', [AdvisorAccessController::class, 'revoke'])
            ->whereNumber('accessId')
            ->name('configuracoes.contador.revoke');
    });

// ════════════════════════════════════════════════════════════════════════════
// Onda 31 (2026-05-20) #57 US-FIN-037 — Portal Advisor (login isolado).
// Guard `web-advisor` (config/auth.php) — NÃO usa stack UltimatePOS
// (SetSessionData/AdminSidebarMenu/CheckUserLogin) porque advisor não tem
// business_id e nem sidebar do POS.
// ════════════════════════════════════════════════════════════════════════════
Route::middleware(['web'])
    ->prefix('advisor')
    ->name('advisor.')
    ->group(function () {
        // Login (guest only).
        Route::get('/login', [AdvisorAuthController::class, 'showLogin'])
            ->middleware('guest:web-advisor')
            ->name('login.show');
        Route::post('/login', [AdvisorAuthController::class, 'login'])
            ->middleware('guest:web-advisor')
            ->name('login');

        // Logout + dashboard (auth-only).
        Route::post('/logout', [AdvisorAuthController::class, 'logout'])
            ->middleware('auth:web-advisor')
            ->name('logout');
        Route::get('/', [AdvisorPortalController::class, 'index'])
            ->middleware('auth:web-advisor')
            ->name('dashboard');

        // US-FIN-102 — o contador cria a própria senha pelo link que chegou no e-mail dele, e vê o cliente que o convidou.
        Route::get('/senha/{contador}', [AdvisorAuthController::class, 'senha'])->whereNumber('contador')->middleware(['guest:web-advisor', 'signed', 'throttle:20,1'])->name('senha.mostrar');
        Route::post('/senha/{contador}', [AdvisorAuthController::class, 'gravarSenha'])->whereNumber('contador')->middleware(['guest:web-advisor', 'signed', 'throttle:20,1'])->name('senha.gravar');
        Route::get('/cliente/{empresa}', [AdvisorPortalController::class, 'cliente'])->whereNumber('empresa')->middleware('auth:web-advisor')->name('cliente');
        Route::get('/cliente/{empresa}/contas', [AdvisorPortalController::class, 'contas'])->whereNumber('empresa')->middleware('auth:web-advisor')->name('cliente.contas');
    });

// ── US-FIN-081 · página pública para o cliente pagar o título (sem login) ──
// A empresa vem do token (só o sha256 fica no banco), nunca da URL. Throttle 30/min/IP contra
// varredura de token; `web` dá sessão + CSRF ao formulário. Flag desligada = 404 (no controller).
Route::middleware(['web', 'throttle:30,1'])
    ->prefix('pagar')
    ->name('financeiro.pagamento-publico.')
    ->group(function () {
        Route::get('{token}', [PagamentoPublicoController::class, 'mostrar'])->where('token', '[A-Za-z0-9]{48}')->name('mostrar');
        Route::post('{token}/{metodo}', [PagamentoPublicoController::class, 'pagar'])
            ->where(['token' => '[A-Za-z0-9]{48}', 'metodo' => 'pix|boleto'])->name('pagar');
    });
