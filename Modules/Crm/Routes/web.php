<?php

// use App\Http\Controllers\Modules;
// use Illuminate\Support\Facades\Route;

use Modules\Crm\Http\Controllers\Vendas as V;

Route::middleware('web', 'authh', 'SetSessionData', 'auth', 'language', 'timezone', 'ContactSidebarMenu', 'CheckContactLogin')->prefix('contact')->group(function () {
    Route::resource('contact-dashboard', 'Modules\Crm\Http\Controllers\DashboardController');
    Route::get('contact-profile', [Modules\Crm\Http\Controllers\ManageProfileController::class, 'getProfile']);
    Route::post('contact-password-update', [Modules\Crm\Http\Controllers\ManageProfileController::class, 'updatePassword']);
    Route::post('contact-profile-update', [Modules\Crm\Http\Controllers\ManageProfileController::class, 'updateProfile']);
    Route::get('contact-purchases', [Modules\Crm\Http\Controllers\PurchaseController::class, 'getPurchaseList']);
    Route::get('contact-sells', [Modules\Crm\Http\Controllers\SellController::class, 'getSellList']);
    Route::get('contact-ledger', [Modules\Crm\Http\Controllers\LedgerController::class, 'index']);
    Route::get('contact-get-ledger', [Modules\Crm\Http\Controllers\LedgerController::class, 'getLedger']);
    // 'as'=>'contact' prefixa route names → contact.bookings.{index,create,...}
    // Evita colisão com Route::resource('bookings', Restaurant\BookingController) em routes/web.php:510
    // (bug pré-existente — route:cache falhava no deploy 2026-05-14)
    Route::resource('bookings', 'Modules\Crm\Http\Controllers\ContactBookingController', ['as' => 'contact']);
    Route::resource('order-request', 'Modules\Crm\Http\Controllers\OrderRequestController');
    Route::get('products/list', [\App\Http\Controllers\ProductController::class, 'getProducts']);
    Route::get('order-request/get_product_row/{variation_id}/{location_id}', [Modules\Crm\Http\Controllers\OrderRequestController::class, 'getProductRow']);
});

Route::middleware('web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin')->prefix('crm')->group(function () {
    Route::get('commissions', [Modules\Crm\Http\Controllers\ContactLoginController::class, 'commissions']);
    Route::get('all-contacts-login', [Modules\Crm\Http\Controllers\ContactLoginController::class, 'allContactsLoginList']);
    Route::resource('contact-login', 'Modules\Crm\Http\Controllers\ContactLoginController')->except(['show']);
    // Onda F-backend (2026-12-14): gaveta de edição do login na tela React (UC-CRMLOG-07).
    Route::get('contact-login/{id}/dados', [Modules\Crm\Http\Controllers\ContactLoginController::class, 'dados'])->whereNumber('id')->name('crm.logins.dados');
    Route::patch('contact-login/{id}/dados', [Modules\Crm\Http\Controllers\ContactLoginController::class, 'salvarDados'])->whereNumber('id')->name('crm.logins.salvar');
    // Aba Garantia de Acompanhamentos (US-CRM-094, fatia 3); 404 com CRM_GARANTIA_SLA_ENABLED desligada.
    Route::post('follow-ups/garantia', [Modules\Crm\Http\Controllers\ScheduleController::class, 'abrirGarantia']);
    Route::resource('follow-ups', 'Modules\Crm\Http\Controllers\ScheduleController')->except(['show']);
    Route::get('todays-follow-ups', [Modules\Crm\Http\Controllers\ScheduleController::class, 'getTodaysSchedule']);
    Route::get('lead-follow-ups', [Modules\Crm\Http\Controllers\ScheduleController::class, 'getLeadSchedule']);
    Route::get('get-invoices', [Modules\Crm\Http\Controllers\ScheduleController::class, 'getInvoicesForFollowUp']);
    Route::get('get-followup-groups', [Modules\Crm\Http\Controllers\ScheduleController::class, 'getFollowUpGroups']);
    Route::get('all-users-call-logs', [Modules\Crm\Http\Controllers\CallLogController::class, 'allUsersCallLog']);

    Route::resource('follow-up-log', 'Modules\Crm\Http\Controllers\ScheduleLogController');

    // Wave 15 D8 Security — throttle 10/min em rotas Install (setup, idempotente mas pesado).
    Route::middleware('throttle:10,1')->group(function () {
        Route::get('install', [Modules\Crm\Http\Controllers\InstallController::class, 'index']);
        Route::post('install', [Modules\Crm\Http\Controllers\InstallController::class, 'install']);
        Route::match(['get', 'post'], 'install/uninstall', [Modules\Crm\Http\Controllers\InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [Modules\Crm\Http\Controllers\InstallController::class, 'update']);
    });

    // US-CRM-092 · ADR 0441 — funil de vendas em kanban (negócios em crm_deals). Permissões crm.funil.*.
    Route::get('funil', [Modules\Crm\Http\Controllers\FunilController::class, 'index'])->name('crm.funil.index');
    Route::post('funil', [Modules\Crm\Http\Controllers\FunilController::class, 'store'])->name('crm.funil.store');
    Route::patch('funil/{id}/etapa', [Modules\Crm\Http\Controllers\FunilController::class, 'mover'])->whereNumber('id')->name('crm.funil.mover');

    // US-CRM-099 a US-CRM-113 — venda e implantação. Toda função nasce desligada por empresa (`crm_recursos`): rota de função desligada responde 404.
    Route::get('vendas', [V\PainelDeVendasController::class, 'index'])->name('crm.vendas.index');
    Route::prefix('vendas/ajustes')->name('crm.vendas.ajustes.')->group(function () {
        Route::get('/', [V\AjustesDeVendasController::class, 'index'])->name('index');
        Route::post('funcao', [V\AjustesDeVendasController::class, 'funcao'])->name('funcao');
        Route::put('valor/{chave}', [V\AjustesDeVendasController::class, 'ajuste'])->where('chave', '[a-z_]+')->name('valor');
        Route::post('funis/{id?}', [V\AjustesDeVendasController::class, 'funil'])->whereNumber('id')->name('funil');
        Route::delete('funis/{id}', [V\AjustesDeVendasController::class, 'encerrarFunil'])->whereNumber('id')->name('funil.encerrar');
        Route::post('precos/{id?}', [V\AjustesDeVendasController::class, 'preco'])->whereNumber('id')->name('preco');
        Route::post('modelos/{id?}', [V\AjustesDeVendasController::class, 'modelo'])->whereNumber('id')->name('modelo');
        Route::post('formularios/{id?}', [V\AjustesDeVendasController::class, 'formulario'])->whereNumber('id')->name('formulario');
        Route::post('importar', [V\AjustesDeVendasController::class, 'importar'])->middleware('throttle:20,1')->name('importar');
        Route::delete('importar/{lote}', [V\AjustesDeVendasController::class, 'desfazerImportacao'])->whereNumber('lote')->name('importar.desfazer');
    });
    Route::name('crm.negocios.')->group(function () {
        Route::get('funil/exportar', [V\NegocioController::class, 'exportar'])->name('exportar');
        Route::post('negocios/transferir', [V\NegocioController::class, 'transferir'])->name('transferir');
        Route::post('negocios/em-massa', [V\NegocioController::class, 'moverVarios'])->name('massa');
        Route::get('negocios/conversas', [V\NegocioController::class, 'conversas'])->name('conversas');
        Route::post('negocios/da-conversa/{conversa}', [V\NegocioController::class, 'daConversa'])->whereNumber('conversa')->name('da-conversa');
        Route::get('negocios/{id}', [V\NegocioController::class, 'show'])->whereNumber('id')->name('show');
        Route::patch('negocios/{id}', [V\NegocioController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('negocios/{id}/etapa', [V\NegocioController::class, 'etapa'])->whereNumber('id')->name('etapa');
        Route::post('negocios/{id}/reabrir', [V\NegocioController::class, 'reabrir'])->whereNumber('id')->name('reabrir');
        Route::post('negocios/{id}/tarefas', [V\NegocioController::class, 'tarefa'])->whereNumber('id')->name('tarefa');
        Route::patch('negocios/{id}/tarefas/{tarefa}', [V\NegocioController::class, 'mudarTarefa'])->whereNumber(['id', 'tarefa'])->name('tarefa.mudar');
        Route::post('negocios/{id}/anotacoes', [V\NegocioController::class, 'anotar'])->whereNumber('id')->name('anotar');
        Route::put('negocios/{id}/pessoas', [V\NegocioController::class, 'pessoas'])->whereNumber('id')->name('pessoas');
        Route::post('negocios/{id}/ia', [V\NegocioController::class, 'ia'])->whereNumber('id')->middleware('throttle:20,1')->name('ia');
    });
    Route::name('crm.ofertas.')->group(function () {
        Route::get('negocios/{id}/proposta/{oferta?}', [V\OfertaController::class, 'form'])->whereNumber(['id', 'oferta'])->name('form');
        Route::post('negocios/{id}/proposta/{oferta?}', [V\OfertaController::class, 'salvar'])->whereNumber(['id', 'oferta'])->name('salvar');
        Route::post('ofertas/{id}/link', [V\OfertaController::class, 'link'])->whereNumber('id')->name('link');
        Route::post('ofertas/{id}/aprovar', [V\OfertaController::class, 'aprovar'])->whereNumber('id')->name('aprovar');
        Route::post('ofertas/{id}/aceite', [V\OfertaController::class, 'aceite'])->whereNumber('id')->name('aceite');
        Route::post('ofertas/{id}/cancelar', [V\OfertaController::class, 'cancelar'])->whereNumber('id')->name('cancelar');
        Route::get('ofertas/{id}/pdf', [V\OfertaController::class, 'pdf'])->whereNumber('id')->name('pdf');
    });
    Route::name('crm.contratos.')->group(function () {
        Route::get('negocios/{id}/contrato/pdf', [V\ContratoController::class, 'pdf'])->whereNumber('id')->name('pdf');
        Route::post('negocios/{id}/contrato/assinado', [V\ContratoController::class, 'assinado'])->whereNumber('id')->middleware('throttle:20,1')->name('assinado');
        Route::get('negocios/{id}/contrato/assinado', [V\ContratoController::class, 'baixarAssinado'])->whereNumber('id')->name('assinado.baixar');
        Route::post('negocios/{id}/mensalidade', [V\ContratoController::class, 'mensalidade'])->whereNumber('id')->name('mensalidade');
        Route::patch('negocios/{id}/mensalidade', [V\ContratoController::class, 'atualizarMensalidade'])->whereNumber('id')->name('mensalidade.atualizar');
    });
    Route::prefix('implantacoes')->name('crm.implantacoes.')->group(function () {
        Route::get('/', [V\ImplantacaoController::class, 'index'])->name('index');
        Route::post('/', [V\ImplantacaoController::class, 'store'])->name('store');
        Route::get('{id}', [V\ImplantacaoController::class, 'show'])->whereNumber('id')->name('show');
        Route::post('{id}/acao', [V\ImplantacaoController::class, 'acao'])->whereNumber('id')->name('acao');
        Route::post('{id}/link', [V\ImplantacaoController::class, 'link'])->whereNumber('id')->name('link');
        Route::post('{id}/tarefas/{tarefa?}', [V\ImplantacaoController::class, 'tarefa'])->whereNumber(['id', 'tarefa'])->name('tarefa');
        Route::post('{id}/registros/{registro?}', [V\ImplantacaoController::class, 'registro'])->whereNumber(['id', 'registro'])->name('registro');
    });
    Route::prefix('migracao')->name('crm.migracao.')->group(function () {
        Route::get('/', [V\MigracaoController::class, 'index'])->name('index');
        Route::get('{id}/totais', [V\MigracaoController::class, 'totais'])->whereNumber('id')->name('totais');
        Route::post('preencher', [V\MigracaoController::class, 'preencher'])->name('preencher');
        Route::post('liberar', [V\MigracaoController::class, 'liberar'])->name('liberar');
        Route::patch('{id}', [V\MigracaoController::class, 'organizar'])->whereNumber('id')->name('organizar');
        Route::post('{id}/situacao', [V\MigracaoController::class, 'mudar'])->whereNumber('id')->name('mudar');
        Route::get('{id}/conferir', [V\MigracaoController::class, 'conferir'])->whereNumber('id')->name('conferir');
    });

    Route::resource('leads', 'Modules\Crm\Http\Controllers\LeadController');
    Route::get('lead/{id}/convert', [Modules\Crm\Http\Controllers\LeadController::class, 'convertToCustomer']);
    Route::get('lead/{id}/post-life-stage', [Modules\Crm\Http\Controllers\LeadController::class, 'postLifeStage']);

    // Wave 15 D8 Security — throttle 20/min em send-notification (envia massa email/SMS — anti-abuso/spam).
    Route::middleware('throttle:20,1')
        ->get('{id}/send-campaign-notification', [Modules\Crm\Http\Controllers\CampaignController::class, 'sendNotification']);
    // Onda F-backend: enviar pela tela React é POST (o GET acima segue só para a Blade). Mesmo throttle.
    Route::middleware('throttle:20,1')
        ->post('campaigns/{id}/enviar', [Modules\Crm\Http\Controllers\CampaignController::class, 'enviar'])->whereNumber('id')->name('crm.campanhas.enviar');
    Route::resource('campaigns', 'Modules\Crm\Http\Controllers\CampaignController');
    Route::get('dashboard', [Modules\Crm\Http\Controllers\CrmDashboardController::class, 'index']);

    Route::get('reports', [Modules\Crm\Http\Controllers\ReportController::class, 'index']);
    Route::get('follow-ups-by-user', [Modules\Crm\Http\Controllers\ReportController::class, 'followUpsByUser']);
    Route::get('follow-ups-by-contact', [Modules\Crm\Http\Controllers\ReportController::class, 'followUpsContact']);
    Route::get('lead-to-customer-report', [Modules\Crm\Http\Controllers\ReportController::class, 'leadToCustomerConversion']);
    Route::get('lead-to-customer-details/{user_id}', [Modules\Crm\Http\Controllers\ReportController::class, 'showLeadToCustomerConversionDetails']);
    Route::get('call-log', [Modules\Crm\Http\Controllers\CallLogController::class, 'index'], ['only' => ['index']]);
    // Wave 15 D8 Security — throttle 30/min em mass-delete (bulk DELETE — anti-abuso destrutivo).
    Route::middleware('throttle:30,1')
        ->post('mass-delete-call-log', [Modules\Crm\Http\Controllers\CallLogController::class, 'massDestroy']);

    Route::get('edit-proposal-template', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'getEdit']);
    Route::post('update-proposal-template', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'postEdit']);
    Route::get('view-proposal-template', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'getView']);
    // Wave 15 D8 Security — throttle 30/min em send-proposal (envia email; anti-abuso).
    Route::middleware('throttle:30,1')
        ->get('send-proposal', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'send']);
    Route::delete('delete-proposal-media/{id}', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'deleteProposalMedia']);
    Route::resource('proposal-template', 'Modules\Crm\Http\Controllers\ProposalTemplateController')->except(['show', 'edit', 'update', 'destroy']);
    Route::resource('proposals', 'Modules\Crm\Http\Controllers\ProposalController')->except(['create', 'edit', 'update', 'destroy']);
    Route::get('settings', [Modules\Crm\Http\Controllers\CrmSettingsController::class, 'index']);
    Route::post('update-settings', [Modules\Crm\Http\Controllers\CrmSettingsController::class, 'updateSettings']);
    Route::get('order-request', [Modules\Crm\Http\Controllers\OrderRequestController::class, 'listOrderRequests']);
    Route::get('b2b-marketplace', [Modules\Crm\Http\Controllers\CrmMarketplaceController::class, 'index']);
    Route::post('save-marketplace', [Modules\Crm\Http\Controllers\CrmMarketplaceController::class, 'save']);
    Route::get('import-leads', [Modules\Crm\Http\Controllers\CrmMarketplaceController::class, 'importLeads']);
    // Onda F-backend: a tela React importa por POST (mudança de estado não vai por GET); o GET fica para a Blade.
    Route::middleware('throttle:10,1')
        ->post('import-leads', [Modules\Crm\Http\Controllers\CrmMarketplaceController::class, 'importLeads'])->name('crm.marketplace.importar');
    // Onda F-backend: trocar o status do pedido de cliente na própria lista (UC-CRMPED-07).
    Route::patch('order-request/{id}/status', [Modules\Crm\Http\Controllers\OrderRequestController::class, 'mudarStatus'])->whereNumber('id')->name('crm.pedidos.status');
    // Onda F-backend: gaveta do modelo de proposta e reenvio de proposta (UC-CRMMOD-07 · UC-CRMPRO-09).
    Route::get('proposal-template/dados', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'dados'])->name('crm.modelo.dados');
    Route::patch('proposal-template/dados', [Modules\Crm\Http\Controllers\ProposalTemplateController::class, 'salvarDados'])->name('crm.modelo.salvar');
    Route::middleware('throttle:30,1')
        ->post('proposals/{id}/reenviar', [Modules\Crm\Http\Controllers\ProposalController::class, 'reenviar'])->whereNumber('id')->name('crm.propostas.reenviar');
});

// ADR 0179 Wave C-BE -- Cliente drawer cadastro autosave + lookups BR.
//
// Stack middleware canon UPOS Admin (copiada literal do grupo /cliente raiz
// em routes/web.php:132): 'setData','auth','SetSessionData','language',
// 'timezone','AdminSidebarMenu','CheckUserLogin'. Pre-flight LICOES F3
// T-AP-3 (middleware fantasma) -- NAO inventamos middleware 'tenant'.
//
// `setData` = popula `session('user.business_id')` que ClienteAutosaveController
// usa pra multi-tenant scope (ADR 0093 IRREVOGAVEL). `CheckUserLogin` recusa
// usuarios sem business_id valido.
//
// 5 endpoints PATCH cadastrais + 2 endpoints GET lookup (BrLookupService
// proxy ViaCEP/BrasilAPI com cache Redis -- evita rate limit federal pra
// Larissa biz=4 ~30 cadastros/dia em pico).
//
// Refs:
//   - memory/decisions/0179-cliente-drawer-760px-substitui-show-fullpage.md
//   - memory/requisitos/Crm/RUNBOOK-Cliente-drawer-760px.md §4 Wave C
//   - resources/js/Pages/Cliente/Index.charter.md v3
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->prefix('cliente')
    ->name('cliente.')
    ->group(function () {
        // POST /cliente/draft -- cria placeholder vazio + retorna id pro drawer
        // 760 abrir em modo "novo cliente" (substitui /contacts/create Blade legacy).
        // Throttle 30/min anti-abuso (Larissa biz=4 max ~30 cadastros/dia).
        Route::post('draft', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'draft'])
            ->middleware('throttle:30,1')
            ->name('draft.create');

        // 5 endpoints autosave (Q2 inline -- debounce 800ms client-side).
        Route::patch('{id}/identificacao', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'identificacao'])
            ->whereNumber('id')
            ->name('autosave.identificacao');
        Route::patch('{id}/contato', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'contato'])
            ->whereNumber('id')
            ->name('autosave.contato');
        Route::patch('{id}/endereco', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'endereco'])
            ->whereNumber('id')
            ->name('autosave.endereco');
        Route::patch('{id}/comercial', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'comercial'])
            ->whereNumber('id')
            ->name('autosave.comercial');
        Route::patch('{id}/classificacao', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'classificacao'])
            ->whereNumber('id')
            ->name('autosave.classificacao');

        // ADR 0188 Onda 4 -- multi-type papeis (4 flags is_X · Drawer secao "Papeis").
        // Contato pode ter N papeis simultaneos sem duplicar cadastro (insight Delphi
        // WR Comercial). Backend invariante: >=1 papel ativo (anti soft-delete acidental).
        Route::patch('{id}/papeis', [\Modules\Crm\Http\Controllers\ClienteAutosaveController::class, 'papeis'])
            ->whereNumber('id')
            ->name('autosave.papeis');

        // US-CRM-078 -- multiplos enderecos do contato (matriz/filial/casa/obra).
        // Tab Endereco do drawer 760 vira LISTA (add/editar/remover/marcar padrao).
        // Multi-tenant Tier 0 (ADR 0093): endereco escopado por business_id + contact_id.
        Route::get('{id}/enderecos', [\Modules\Crm\Http\Controllers\ContactAddressController::class, 'index'])
            ->whereNumber('id')
            ->name('enderecos.index');
        Route::post('{id}/enderecos', [\Modules\Crm\Http\Controllers\ContactAddressController::class, 'store'])
            ->whereNumber('id')
            ->name('enderecos.store');
        Route::patch('{id}/enderecos/{addressId}', [\Modules\Crm\Http\Controllers\ContactAddressController::class, 'update'])
            ->whereNumber('id')->whereNumber('addressId')
            ->name('enderecos.update');
        Route::delete('{id}/enderecos/{addressId}', [\Modules\Crm\Http\Controllers\ContactAddressController::class, 'destroy'])
            ->whereNumber('id')->whereNumber('addressId')
            ->name('enderecos.destroy');
        Route::patch('{id}/enderecos/{addressId}/padrao', [\Modules\Crm\Http\Controllers\ContactAddressController::class, 'setDefault'])
            ->whereNumber('id')->whereNumber('addressId')
            ->name('enderecos.padrao');

        // Wagner 2026-05-27 -- sub-tab "Placas" do OssTab drawer 760 (read-only).
        // Daniela @ Martinho cadastrou Heinig + pediu ver caminhoes basculantes
        // direto no drawer Cliente sem abrir /oficina-auto/veiculos separado.
        // Endpoint condicional ao modulo OficinaAuto: gate no FRONTEND via prop
        // oficinaauto_enabled + gate no BACKEND dentro do proprio index(), que
        // checa ModuleUtil::isModuleInstalled('OficinaAuto') antes de tocar
        // Vehicle e devolve paginador vazio quando o modulo nao esta instalado.
        // A rota fica sempre registrada de proposito.
        //
        // ⚠️ Ate 2026-08-13 esta linha afirmava que o controller "retorna [] se
        // Vehicle model inexistente" — nao retornava: nao havia gate nenhum, e a
        // query so nao estourava porque a tabela `vehicles` viaja no
        // database/schema/mysql-schema.sql. Gate real posto no controller.
        Route::get('{id}/veiculos', [\Modules\Crm\Http\Controllers\ClienteVeiculosController::class, 'index'])
            ->whereNumber('id')
            ->name('veiculos.index');

        // 2026-11-17 — removidas as 8 rotas GET /cliente/{id}/{ledger,sales,payments,documents,
        // activities,persons,subscriptions,rewards} (ClienteOssDataController). Nenhuma tela as
        // chamava e elas não conferiam permissão: qualquer usuário logado da empresa lia extrato,
        // vendas, pagamentos e pessoas de contato de qualquer cliente digitando o endereço. As abas
        // da ficha usam /cliente/{id}/sales-json, payments-json, rewards-json, subscriptions-json,
        // anexos e /contacts/ledger (ContactController), que conferem permissão.

        // 2 endpoints lookup (cache Redis: CEP 90d, CNPJ 30d).
        // Wave 15 D8 Security -- throttle 60/min anti-abuso pro caso de
        // Auth bypassado em prod (defensivo): Larissa biz=4 ~30 cadastros/dia
        // = ~5 lookup/min em pico = cabe folgado em 60/min.
        Route::middleware('throttle:60,1')->group(function () {
            Route::get('lookup/cep/{cep}', [\Modules\Crm\Http\Controllers\ClienteLookupController::class, 'cep'])
                ->where('cep', '\d{5}-?\d{3}|\d{8}')
                ->name('lookup.cep');
            Route::get('lookup/cnpj/{cnpj}', [\Modules\Crm\Http\Controllers\ClienteLookupController::class, 'cnpj'])
                ->where('cnpj', '[\d./\-]{14,18}')
                ->name('lookup.cnpj');
            // Lookup SEFAZ ConsultaCadastro (ADR 0186) -- chain de cert + IE oficial.
            // Throttle compartilhado (60/min) -- mesma franquia que CEP/CNPJ
            // (fluxo unico de cadastro). Query param obrigatorio ?uf=XX.
            Route::get('lookup/cnpj/{cnpj}/sefaz', [\Modules\Crm\Http\Controllers\ClienteLookupController::class, 'cnpjSefaz'])
                ->where('cnpj', '[\d./\-]{14,18}')
                ->name('lookup.cnpj.sefaz');
        });
    });

// Wave E -- Tab IA endpoints (ADR 0179 Q4 Default ON pra todos).
//
// 3 endpoints POST LLM (resumo/segmento/proxima-acao via Modules/Crm/Ai/Agents)
// + 1 endpoint GET deterministico (score-risco, zero LLM -- 8 sinais canon
// que espelham resources/js/Pages/Cliente/_show/RiscoClienteCard.tsx).
//
// Middleware stack canon UPOS Admin (copiada LITERAL do grupo /cliente Wave C
// linha 101 acima -- NAO inventamos middleware 'tenant'). Pre-flight LICOES
// F3 T-AP-3 (middleware fantasma) -- usa setData+SetSessionData canon pra
// popular session('user.business_id') que ClienteIaController usa em todo
// query (Tier 0 ADR 0093 IRREVOGAVEL).
//
// Throttle defensivo 30/min anti-abuso custo Brain B (Wagner regride pra
// gate copiloto.admin.custos se hit rate alto). Q4 explicito: sem gate
// quota inicial -- Default ON pra todos.
//
// Refs:
//   - memory/decisions/0179-cliente-drawer-760px-substitui-show-fullpage.md §Q4
//   - Modules/Crm/Http/Controllers/ClienteIaController.php
//   - Modules/Crm/Ai/Agents/Cliente*Agent.php
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->prefix('cliente')
    ->name('cliente.')
    ->group(function () {
        // O resumo e a pontuação partem do que o cliente comprou e deve (UC-SEGU-41).
        Route::middleware(['throttle:30,1', 'confere.leitura:devido'])->group(function () {
            Route::post('{id}/ia/resumo', [\Modules\Crm\Http\Controllers\ClienteIaController::class, 'resumo'])
                ->whereNumber('id')
                ->name('ia.resumo');
            Route::post('{id}/ia/segmento', [\Modules\Crm\Http\Controllers\ClienteIaController::class, 'segmento'])
                ->whereNumber('id')
                ->name('ia.segmento');
            Route::post('{id}/ia/proxima-acao', [\Modules\Crm\Http\Controllers\ClienteIaController::class, 'proximaAcao'])
                ->whereNumber('id')
                ->name('ia.proxima-acao');
            Route::get('{id}/ia/score-risco', [\Modules\Crm\Http\Controllers\ClienteIaController::class, 'scoreRisco'])
                ->whereNumber('id')
                ->name('ia.score-risco');
        });
    });

// Wave F -- Tab Auditoria endpoints (ADR 0179 -- LGPD Art. 18)
//
// Timeline Spatie ActivityLog v4.8 (subject_type=App\Contact + subject_id +
// scope explicito where('activity_log.business_id', $bizId) defesa Tier 0
// ADR 0093 IRREVOGAVEL) + CSV export UTF-8 BOM (Excel BR abre acentos certo).
//
// 2 endpoints:
//   GET /cliente/{id}/auditoria          -> timeline paginada JSON (20/pg, max 100)
//   GET /cliente/{id}/auditoria/export   -> download CSV streaming chunk(500)
//
// Reusa MESMO middleware stack canon UPOS Admin (copia literal do grupo Wave C
// linha 101 acima): 'setData','auth','SetSessionData','language','timezone',
// 'AdminSidebarMenu','CheckUserLogin'. `setData` popula session('user.business_id')
// que ClienteAuditoriaController usa em todo query Tier 0.
//
// Permission gate amplo (LGPD Art. 18 direito de acesso): customer.view OU
// supplier.view OU equivalente .view_own. NAO exige .update (leitura).
//
// Refs:
//   - memory/decisions/0179-cliente-drawer-760px-substitui-show-fullpage.md §Wave F
//   - resources/js/Pages/Cliente/_drawer/AuditoriaTab.tsx
//   - Modules/Crm/Http/Controllers/ClienteAuditoriaController.php
//   - prototipo-ui/cowork/Wagner/legado/clientes/HANDOFF_CLIENTES.md §6
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin'])
    ->prefix('cliente')
    ->name('cliente.')
    ->group(function () {
        Route::get('{id}/auditoria', [\Modules\Crm\Http\Controllers\ClienteAuditoriaController::class, 'index'])
            ->whereNumber('id')
            ->name('auditoria.index');
        Route::get('{id}/auditoria/export', [\Modules\Crm\Http\Controllers\ClienteAuditoriaController::class, 'export'])
            ->whereNumber('id')
            ->name('auditoria.export');
    });

// ── US-CRM-105 e US-CRM-110 · páginas do cliente, sem login ──
// A empresa vem do token (só o sha256 fica no banco), nunca da URL. Limite de 30 por minuto contra varredura; `web` dá sessão e CSRF.
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::prefix('proposta')->name('crm.proposta.publica.')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
        Route::get('{token}', [V\OfertaPublicaController::class, 'mostrar'])->name('mostrar');
        Route::post('{token}/aceitar', [V\OfertaPublicaController::class, 'aceitar'])->name('aceitar');
        Route::post('{token}/recusar', [V\OfertaPublicaController::class, 'recusar'])->name('recusar');
        Route::get('{token}/pdf', [V\OfertaPublicaController::class, 'pdf'])->name('pdf');
    });
    Route::prefix('implantacao')->name('crm.implantacao.publica.')->where(['token' => '[A-Za-z0-9]{48}'])->group(function () {
        Route::get('{token}', [V\ImplantacaoPublicaController::class, 'mostrar'])->name('mostrar');
        Route::post('{token}/tarefas/{tarefa}', [V\ImplantacaoPublicaController::class, 'tarefa'])->whereNumber('tarefa')->name('tarefa');
        Route::post('{token}/aceitar', [V\ImplantacaoPublicaController::class, 'aceitar'])->name('aceitar');
    });
});
