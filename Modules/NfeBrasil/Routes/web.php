<?php

use App\Http\Middleware\FiltroDeUmValorSo;
use Illuminate\Support\Facades\Route;
use Modules\NfeBrasil\Http\Controllers\CertificadoController;
use Modules\NfeBrasil\Http\Controllers\ConfigDefaultController;
use Modules\NfeBrasil\Http\Controllers\ContingenciaController;
use Modules\NfeBrasil\Http\Controllers\EmpresaFiscalLookupController;
use Modules\NfeBrasil\Http\Controllers\ImportRegrasController;
use Modules\NfeBrasil\Http\Controllers\InstallController;
use Modules\NfeBrasil\Http\Controllers\NfeInutilizacaoController;
use Modules\NfeBrasil\Http\Controllers\NfeStatusController;
use Modules\NfeBrasil\Http\Controllers\PropostaDeImpostosController;
use Modules\NfeBrasil\Http\Controllers\RevisaoContadorController;
use Modules\NfeBrasil\Http\Controllers\RevisaoContadorLinkController;
use Modules\NfeBrasil\Http\Controllers\SugestaoFiscalController;
use Modules\NfeBrasil\Http\Controllers\LojaEmissoraController;
use Modules\NfeBrasil\Http\Controllers\NaturezaDosProdutosController;
use Modules\NfeBrasil\Http\Controllers\NaturezaOperacaoController;
use Modules\NfeBrasil\Http\Controllers\TributacaoController;
use Modules\Fiscal\Http\Middleware\FiscalLiberado;
use Modules\NfeBrasil\Http\Middleware\PermissaoNfe;

/*
|--------------------------------------------------------------------------
| Web Routes — NfeBrasil
|--------------------------------------------------------------------------
*/

// Install routes (acessadas via /manage-modules link "Install").
// Pattern reutilizado de Modules/Connector/Routes/web.php.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('nfebrasil')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Lote 3.3 da auditoria NfeBrasil (N5-06, decisão [W] B-03 2026-11-10): todo grupo autenticado
// de /nfe-brasil/* exige o pacote `fiscal_module` na assinatura da empresa, pelo mesmo middleware
// do /fiscal (FiscalLiberado → FiscalPacote, regra única). Antes, o pacote só era checado no menu,
// e quem conhecesse a URL emitia sem o pacote. Ficam FORA, de propósito: a página assinada do
// contador e o DANFE por link assinado (sem login, sem sessão de empresa).

// O `Route::resource('nfebrasil', NfeBrasilController)` do scaffold nWidart saiu em
// 2026-10-27: o index devolvia "Hello World" e create/show/edit apontavam pra views que
// nunca existiram. Nenhum link no app nem acesso registrado em produção. As telas
// fiscais reais estão nos grupos abaixo.

// US-NFE-041 — gerenciamento do certificado A1 (upload + status)
// Permissão `nfe.configuracao.manage` validada no FormRequest.
// Stack canônica oimpresso: web + auth + language + timezone + AdminSidebarMenu
// (mesmo de Modules/Financeiro/Routes/web.php).
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/configuracao')
    ->group(function () {
        // Tela GET legacy → redirect 302 pra /fiscal/config (UNIFICADA — Wagner 2026-05-27).
        // Mantém bookmarks/deeplinks externos vivos. Page Pages/NfeBrasil/Configuracao/Certificado.tsx
        // foi removida — todo fluxo de cert/ambiente/testar usa Fiscal/Config.tsx agora.
        Route::get('certificado', fn () => redirect('/fiscal/config', 302))
            ->name('nfe-brasil.certificado.status');
        // POSTs continuam como API endpoints — consumidos pelo Fiscal/Config.tsx
        // via Inertia useForm. ZERO duplicação de lógica (comment em ConfigController).
        Route::post('certificado', [CertificadoController::class, 'upload'])
            ->name('nfe-brasil.certificado.upload');
        // Lote 3.2 (N5-05): ping na SEFAZ com o A1 da empresa — antes bastava login.
        Route::post('certificado/testar', [CertificadoController::class, 'testar'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TESTAR_CERTIFICADO)
            ->name('nfe-brasil.certificado.testar');
        Route::post('certificado/ambiente', [CertificadoController::class, 'updateAmbiente'])
            ->name('nfe-brasil.certificado.ambiente');
        // A loja que emite com o próprio CNPJ, pela tela (UC-FCFG-39). O gate é o mesmo do certificado e do ambiente.
        Route::post('lojas/{loja}', [LojaEmissoraController::class, 'gravar'])->whereNumber('loja')->name('nfe-brasil.lojas.gravar');
        Route::post('lojas/{loja}/certificado', [LojaEmissoraController::class, 'certificado'])->whereNumber('loja')->name('nfe-brasil.lojas.certificado');
    });

// US-NFE-006 / ADR TECH-0002 — contingência SEFAZ (EPEC / off-line NFC-e).
// Permissão `nfe.contingencia.manage` (nome fixado pela ADR) validada no
// AtivarContingenciaRequest; o desativar checa no controller (não tem FormRequest
// porque não tem payload a validar).
// Só POST: ativar contingência é ATO, e ato não entra por GET — link/prefetch/crawler
// não pode mudar o modo de emissão fiscal de um tenant.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/contingencia')
    ->group(function () {
        Route::post('ativar', [ContingenciaController::class, 'ativar'])
            ->name('nfe-brasil.contingencia.ativar');
        Route::post('desativar', [ContingenciaController::class, 'desativar'])
            ->name('nfe-brasil.contingencia.desativar');
    });

// US-NFE-010 fase 2 — UI tributação (regras NCM + config default).
// Permissão `nfe.tributacao.manage` validada no FormRequest.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/tributacao')
    ->name('nfe-brasil.tributacao.')
    ->group(function () {
        Route::get('/', [TributacaoController::class, 'index'])->name('index');

        // Per-business auto-emission gate (ADR 0093 multi-tenant Tier 0).
        // Lote 3.2 (N5-04): mesma permissão das outras mutações da tributação.
        Route::post('auto-emission/toggle', [TributacaoController::class, 'toggleAutoEmission'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)
            ->name('auto-emission.toggle');

        // Config default (Nível 4 cascade)
        Route::get('config-default', [ConfigDefaultController::class, 'show'])->name('config.show');
        Route::post('config-default', [ConfigDefaultController::class, 'upsert'])->name('config.upsert');

        // Configurar pelo certificado — leitura read-only (playbook Fiscal thread 21)
        Route::get('empresa-fiscal', [EmpresaFiscalLookupController::class, 'show'])
            ->name('empresa-fiscal');

        // Simulador read-only (playbook Fiscal thread 08 · D-SIM) — chama a montagem da emissão.
        Route::get('simular', [TributacaoController::class, 'simular'])->name('simular');

        // Sugestões da Jana (playbook Fiscal thread 10 · D-IA) — a Jana sugere, só uma pessoa aplica.
        Route::get('sugestoes', [SugestaoFiscalController::class, 'index'])->name('sugestoes.index');
        Route::post('sugestoes/gerar', [SugestaoFiscalController::class, 'gerar'])->name('sugestoes.gerar');
        Route::post('sugestoes/{id}/aceitar', [SugestaoFiscalController::class, 'aceitar'])
            ->whereNumber('id')->name('sugestoes.aceitar');
        Route::post('sugestoes/{id}/descartar', [SugestaoFiscalController::class, 'descartar'])
            ->whereNumber('id')->name('sugestoes.descartar');

        // Proposta de impostos da IA (UC-NFTR-111 a 116): só vira regra no aceite do contador.
        Route::middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)->group(function () {
            Route::get('proposta-ia', [PropostaDeImpostosController::class, 'index'])->name('proposta-ia.index');
            Route::post('proposta-ia', [PropostaDeImpostosController::class, 'gerar'])->middleware('throttle:6,1')->name('proposta-ia.gerar');
            Route::post('proposta-ia/{id}/tirar', [PropostaDeImpostosController::class, 'tirar'])->whereNumber('id')->name('proposta-ia.tirar');
        });

        // Revisão do contador (playbook Fiscal thread 15a) — permissão própria nfe.tributacao.aceitar.
        Route::get('revisoes', [RevisaoContadorController::class, 'index'])->name('revisoes.index');
        Route::post('revisoes/{id}/aceitar', [RevisaoContadorController::class, 'aceitar'])
            ->whereNumber('id')->name('revisoes.aceitar');
        Route::post('revisoes/{id}/ajuste', [RevisaoContadorController::class, 'ajuste'])
            ->whereNumber('id')->name('revisoes.ajuste');
        // Link de revisão para o contador sem conta (thread 15b) — quem envia é a empresa (manage).
        Route::post('revisoes/link', [RevisaoContadorLinkController::class, 'enviar'])->name('revisoes.link');
        Route::get('revisoes/envios', [RevisaoContadorLinkController::class, 'envios'])->name('revisoes.envios');

        // Mercadoria ou serviço, produto por produto (UC-NFTR-110): sem isso não se sabe se sai NF-e ou NFS-e.
        Route::get('naturezas-dos-produtos', [NaturezaDosProdutosController::class, 'index'])->name('naturezas-produtos.index');
        Route::post('naturezas-dos-produtos', [NaturezaDosProdutosController::class, 'gravar'])->middleware('throttle:60,1')->name('naturezas-produtos.gravar');

        // Templates tributários L1 (US-NFE-TPL-001)
        Route::post('templates/{slug}/aplicar', [TributacaoController::class, 'aplicarTemplate'])
            ->where('slug', '[a-z0-9\-]+')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)
            ->name('templates.aplicar');

        // Naturezas de operação (RUNBOOK-tributacao §Naturezas · onda 3a) — atrás da flag
        // useV2NfeNaturezas; com ela desligada o controller responde 404.
        // Onda 5: naturezas para escolher ao emitir — permissão de emitir, não de configurar.
        Route::get('naturezas/lancamento', [NaturezaOperacaoController::class, 'paraLancamento'])
            ->middleware(PermissaoNfe::class.':nfebrasil.emit.manage')
            ->name('naturezas.lancamento');
        Route::middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)->group(function () {
            Route::get('naturezas', [NaturezaOperacaoController::class, 'index'])->name('naturezas.index');
            Route::post('naturezas', [NaturezaOperacaoController::class, 'store'])->name('naturezas.store');
            Route::post('naturezas/conferir', [NaturezaOperacaoController::class, 'conferir'])->name('naturezas.conferir');
            Route::put('naturezas/{id}', [NaturezaOperacaoController::class, 'update'])
                ->whereNumber('id')->name('naturezas.update');
        });

        // CRUD regras
        // Abrir as telas de regra e de import também pede nfe.tributacao.manage (UC-NFRF-11 ·
        // UC-NFIM-14): antes só o salvar/importar pedia, e quem não tinha via o form e levava 403.
        Route::get('regras/create', [TributacaoController::class, 'create'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)
            ->name('regras.create');
        Route::post('regras', [TributacaoController::class, 'store'])->name('regras.store');
        Route::get('regras/{id}/edit', [TributacaoController::class, 'edit'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)
            ->whereNumber('id')->name('regras.edit');
        Route::put('regras/{id}', [TributacaoController::class, 'update'])
            ->whereNumber('id')->name('regras.update');
        Route::delete('regras/{id}', [TributacaoController::class, 'destroy'])
            ->whereNumber('id')->name('regras.destroy');

        // Import CSV em massa (US-NFE-010 fase 3)
        Route::get('import', [ImportRegrasController::class, 'show'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::TRIBUTACAO)
            ->name('import.show');
        Route::post('import/preview', [ImportRegrasController::class, 'preview'])->name('import.preview');
        Route::post('import/aplicar', [ImportRegrasController::class, 'aplicar'])->name('import.aplicar');
    });

// Página pública do contador (playbook Fiscal thread 15b · D-CONTADOR caminho 1). SEM login: o
// acesso é a URL assinada (14 dias, presa ao business) + o código de 6 dígitos do e-mail. As rotas
// de ação não são assinadas — exigem a sessão que o código liberou (RevisaoContadorLinkController).
Route::middleware(['web', 'throttle:30,1'])
    ->prefix('nfe-brasil/contador')
    ->name('nfe-brasil.contador.')
    ->group(function () {
        Route::get('revisao/{business}/{link}', [RevisaoContadorLinkController::class, 'show'])
            ->whereNumber(['business', 'link'])->middleware('signed')->name('revisao');
        Route::post('revisao/{business}/{link}', [RevisaoContadorLinkController::class, 'codigo'])
            ->whereNumber(['business', 'link'])->middleware('signed')->name('codigo');
        Route::get('link/{link}/regras.csv', [RevisaoContadorLinkController::class, 'csv'])
            ->whereNumber('link')->name('csv');
        Route::post('link/{link}/revisoes/{id}/aceitar', [RevisaoContadorLinkController::class, 'aceitar'])
            ->whereNumber(['link', 'id'])->name('aceitar');
        Route::post('link/{link}/revisoes/{id}/ajuste', [RevisaoContadorLinkController::class, 'ajuste'])
            ->whereNumber(['link', 'id'])->name('ajuste');
    });

// US-WA-321 — DANFE por link assinado, sem login: anexo do aviso por WhatsApp (o driver busca o PDF
// pela URL). A empresa e a emissão vêm na URL assinada; trocar qualquer um invalida a assinatura.
Route::middleware(['web', 'throttle:30,1', 'signed'])
    ->get('nfe-brasil/danfe/{business}/{emissao}', [\Modules\NfeBrasil\Http\Controllers\DanfePublicaController::class, 'show'])
    ->whereNumber(['business', 'emissao'])
    ->name('nfe-brasil.danfe-publica');

// US-NFE-002 fase 2C — endpoint JSON polling-friendly pra status NFC-e pós-venda.
// UI cockpit POS chama a cada 2s após dispatch do Job, até receber status terminal
// (autorizada/rejeitada/denegada). Não exige broadcast daemon — funciona em runtime
// Hostinger sem violar ADR 0058/0062.
//
// US-NFE-MANUAL — endpoints emissão manual (POST emitir + reenviar email + GET DANFE PDF).
// Reusa NfeService.emitirParaTransaction com modelo configurável (55 NFe / 65 NFC-e).
Route::middleware(['web', 'auth', 'SetSessionData', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/api')
    ->name('nfe-brasil.api.')
    ->group(function () {
        Route::get('transactions/{tx}/nfe-status', [NfeStatusController::class, 'show'])
            ->whereNumber('tx')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::CONSULTA)
            ->name('transactions.nfe-status');
        // Lista todas emissões da TX (NFC-e 65 + NFe 55) — alimenta SaleSheet section Fiscal.
        Route::get('transactions/{tx}/emissoes', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'listar'])
            ->whereNumber('tx')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::CONSULTA)
            ->name('transactions.emissoes');
        // UC-VSHOW-41: o XML real e os avisos (nota repetida, preço fora do comum) antes de transmitir.
        Route::get('transactions/{tx}/previa', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'previa'])
            ->whereNumber('tx')
            ->middleware([PermissaoNfe::class.':'.PermissaoNfe::CONSULTA, 'throttle:30,1'])
            ->name('transactions.previa');
        // US-NFE-069 · UC-FLX-27: as duas partes (NF-e + NFS-e) antes de confirmar a emissão.
        Route::get('transactions/{tx}/separacao', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'separacao'])
            ->whereNumber('tx')
            ->name('transactions.separacao');
    });

// US-NFE-MANUAL — POST endpoints de ação fiscal + GET DANFE PDF.
// Web stack normal pra session+CSRF; mesmo middleware do API acima.
Route::middleware(['web', 'auth', 'SetSessionData', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil')
    ->name('nfe-brasil.')
    ->group(function () {
        // Throttle 30/min anti-DOS — protege resource externo SEFAZ (latência 2-15s)
        // CONFAZ Ajuste SINIEF 07/2005 — disparos descontrolados podem ban IP no webservice
        Route::post('transactions/{tx}/emitir', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'emitir'])
            ->whereNumber('tx')
            ->middleware('throttle:30,1')
            ->name('transactions.emitir');
        Route::post('emissoes/{id}/reenviar-email', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'reenviarEmail'])
            ->whereNumber('id')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::REENVIAR)
            ->name('emissoes.reenviar-email');
        Route::get('emissoes/{id}/danfe-pdf', [\Modules\NfeBrasil\Http\Controllers\NfeEmissaoController::class, 'danfePdf'])
            ->whereNumber('id')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::CONSULTA)
            ->name('emissoes.danfe-pdf');
        // Barra de lote do Cockpit Fiscal (UC-FCKP-21..23). Mesmo gate da ação de UMA nota.
        Route::post('emissoes/lote/xml', [\Modules\NfeBrasil\Http\Controllers\NfeLoteController::class, 'xml'])
            ->middleware([PermissaoNfe::class.':'.PermissaoNfe::CONSULTA, 'throttle:10,1'])
            ->name('emissoes.lote.xml');
        Route::post('emissoes/lote/danfe', [\Modules\NfeBrasil\Http\Controllers\NfeLoteController::class, 'danfe'])
            ->middleware([PermissaoNfe::class.':'.PermissaoNfe::CONSULTA, 'throttle:10,1'])
            ->name('emissoes.lote.danfe');
        Route::post('emissoes/lote/reenviar-email', [\Modules\NfeBrasil\Http\Controllers\NfeLoteController::class, 'reenviarEmail'])
            ->middleware([PermissaoNfe::class.':'.PermissaoNfe::REENVIAR, 'throttle:10,1'])
            ->name('emissoes.lote.reenviar-email');
    });

// Page Inertia demo da fase 2C — badge reativo via useNfceStatus.
// Acesso: /nfe-brasil/transactions/{tx}/status. Usuário consulta status de
// uma venda já finalizada; serve também de dogfooding antes integração POS.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/transactions')
    ->name('nfe-brasil.transactions.')
    ->group(function () {
        Route::get('{tx}/status', [NfeStatusController::class, 'showPage'])
            ->whereNumber('tx')
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::CONSULTA)
            ->name('status');
    });

// US-SELL-030 — Inutilização SEFAZ de faixa de números fiscais NFe.
// Permissão: `fiscal.inutilizar` (role per-business, seeder NfeFiscalActionsSeeder).
// Refs: SPEC.md US-SELL-030 + CONFAZ Ajuste SINIEF 07/2005 Art. 14
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/inutilizacoes')
    ->name('nfe-brasil.inutilizacoes.')
    ->group(function () {
        Route::get('/', [NfeInutilizacaoController::class, 'index'])
            ->middleware(PermissaoNfe::class.':'.PermissaoNfe::INUTILIZACOES)
            ->name('index');
        Route::post('/', [NfeInutilizacaoController::class, 'store'])->name('store');
    });

// US-NFE-052 (ADR 0116 caso Gold) — UI Manifestação do Destinatário.
// Permissão `nfe.manifestacao.view` (index + JSON) + `nfe.manifestacao.manage` (mutations).
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('nfe-brasil/manifestacao')
    ->name('nfe-brasil.manifestacao.')
    ->group(function () {
        Route::get('/', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'index'])
            ->name('index');

        // Eventos individuais
        Route::post('{id}/cienciar', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'cienciar'])
            ->whereNumber('id')->name('cienciar');
        Route::post('{id}/confirmar', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'confirmar'])
            ->whereNumber('id')->name('confirmar');
        Route::post('{id}/desconhecer', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'desconhecer'])
            ->whereNumber('id')->name('desconhecer');
        Route::post('{id}/nao-realizada', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'naoRealizada'])
            ->whereNumber('id')->name('nao-realizada');

        // Bulk + sync
        Route::post('bulk/confirmar', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'bulkConfirmar'])
            ->name('bulk.confirmar');
        Route::post('sync-now', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'syncNow'])
            ->name('sync-now');

        // JSON pra LinkedApps fetch lazy
        Route::get('{id}/itens', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'listarItens'])
            ->whereNumber('id')->name('itens');
        Route::get('{id}/eventos', [\Modules\NfeBrasil\Http\Controllers\ManifestacaoController::class, 'listarEventos'])
            ->whereNumber('id')->name('eventos');
    });
