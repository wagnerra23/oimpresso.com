<?php

use App\Http\Middleware\FiltroDeUmValorSo;
use Illuminate\Support\Facades\Route;
use Modules\Fiscal\Http\Controllers\AcoesController;
use Modules\Fiscal\Http\Controllers\AliquotaDaDasController;
use Modules\Fiscal\Http\Controllers\CockpitController;
use Modules\Fiscal\Http\Controllers\ConfigController;
use Modules\Fiscal\Http\Controllers\ContabilidadeController;
use Modules\Fiscal\Http\Controllers\DasController;
use Modules\Fiscal\Http\Controllers\TransporteController;
use Modules\Fiscal\Http\Controllers\DfeController;
use Modules\Fiscal\Http\Controllers\EmitenteController;
use Modules\Fiscal\Http\Controllers\EventosController;
use Modules\Fiscal\Http\Controllers\InstallController;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\Fiscal\Http\Controllers\NfseCockpitController;
use Modules\Fiscal\Http\Controllers\CorrecaoDaRecusaController;
use Modules\Fiscal\Http\Controllers\NotasDeTesteController;
use Modules\Fiscal\Http\Controllers\OperacoesController;
use Modules\Fiscal\Http\Controllers\PaletteSearchController;
use Modules\Fiscal\Http\Controllers\RascunhosController;
use Modules\Fiscal\Http\Controllers\SpedController;
use Modules\Fiscal\Http\Middleware\FiscalLiberado;

/*
|--------------------------------------------------------------------------
| Web Routes — Fiscal (cockpit unificado)
|--------------------------------------------------------------------------
| Padrão UltimatePOS (alinhado com Modules/Financeiro/Routes/web.php).
| Cockpit thin agregador: lê NfeBrasil + NFSe — não duplica backend.
*/

// Install routes (acessadas via /manage-modules link "Install").
// Pattern reutilizado de Modules/Financeiro/Routes/web.php.
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('fiscal')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

// Rotas operacionais do módulo Fiscal — cockpit + sub-páginas (PR #1: só NF-e).
// Stack canônico UltimatePOS + CheckUserLogin (usuário de login liberado) + FiscalLiberado
// (pacote `fiscal_module` na assinatura da empresa — o menu e a API do app já exigiam;
// a URL direta não). A permissão de cada tela segue no controller dela.
Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', FiscalLiberado::class, FiltroDeUmValorSo::class])
    ->prefix('fiscal')
    ->name('fiscal.')
    ->group(function () {
        // Cockpit raiz (sub-página 1 do design — PR #2 Wave consolidada).
        Route::get('/', [CockpitController::class, 'index'])->name('cockpit');

        // Cockpit NF-e · NFC-e (sub-página 2 do design — PR #1).
        Route::get('/nfe', [NfeCockpitController::class, 'index'])->name('nfe.index');
        // Itens, Eventos SEFAZ e Auditoria da gaveta da nota (UC-FNFE-88), pedidos ao abrir.
        Route::get('/nfe/{nota}/detalhe', [NfeCockpitController::class, 'detalhe'])
            ->whereNumber('nota')->name('nfe.detalhe');
        Route::get('/nfe/{nota}/gnre', [NfeCockpitController::class, 'gnre'])->whereNumber('nota')->middleware('throttle:20,1')->name('nfe.gnre');

        // Cockpit NFS-e (sub-página 3 do design — PR #2 Wave consolidada).
        Route::get('/nfse', [NfseCockpitController::class, 'index'])->name('nfse.index');

        // Eventos timeline (sub-página 5 do design — PR #2 Wave consolidada).
        // CC-e + Cancelamento + EPEC + Manifestação destinatário.
        Route::get('/eventos', [EventosController::class, 'index'])->name('eventos.index');

        // Export CSV da timeline (Onda 7). Respeita os filtros ativos (tipo +
        // período) — o conjunto filtrado, não a página de 50 nem a tabela inteira.
        // Throttle 6/min: até 20 queries por download (chunk 500 × cap 10k),
        // mesma razão do `sped.icms-ipi` acima.
        Route::get('/eventos/export', [EventosController::class, 'exportarCsv'])
            ->middleware('throttle:6,1')
            ->name('eventos.export');

        // Enviar p/ contabilidade (UC-FNFE-94): o pacote mensal de XML ao contador
        // (PacoteXmlContadorService, US-NFE-073) pela tela. Permissões no controller.
        Route::get('/contabilidade/resumo', [ContabilidadeController::class, 'resumo'])
            ->name('contabilidade.resumo');
        Route::get('/contabilidade/pacote', [ContabilidadeController::class, 'pacote'])
            ->middleware('throttle:6,1')->name('contabilidade.pacote');
        Route::get('/contabilidade/relatorio', [ContabilidadeController::class, 'relatorio'])
            ->middleware('throttle:6,1')->name('contabilidade.relatorio');
        Route::post('/contabilidade/enviar', [ContabilidadeController::class, 'enviar'])
            ->middleware('throttle:3,1')->name('contabilidade.enviar');

        // Manifesto DF-e (sub-página 4 — PR #3 Wave final).
        Route::get('/dfe', [DfeController::class, 'index'])->name('dfe.index');
        Route::get('/dfe/{recebido}/pedido', [DfeController::class, 'pedido'])->whereNumber('recebido')->middleware('throttle:30,1')->name('dfe.pedido');
        Route::get('/dfe/{recebido}/difal', [DfeController::class, 'difal'])->whereNumber('recebido')->middleware('throttle:30,1')->name('dfe.difal');

        // Cert/Cfg fiscal (sub-página 6 — PR #3 Wave final).
        Route::get('/config', [ConfigController::class, 'index'])->name('config.index');
        // Cadastro do contador (playbook Fiscal thread 15c) — mesmo gate da tela (fiscal.config.edit).
        Route::post('/config/contador', [ConfigController::class, 'salvarContador'])
            ->middleware('throttle:20,1')->name('config.contador');
        // Envio automático do DANFE por empresa (2026-11-19) — mesmo gate da tela.
        Route::post('/config/envio', [ConfigController::class, 'salvarEnvio'])
            ->middleware('throttle:20,1')->name('config.envio');
        // Dados da empresa que saem na nota (função `cadastro_emitente`) — mesmo gate da tela.
        Route::get('/config/emitente/consulta', [EmitenteController::class, 'consultar'])
            ->middleware('throttle:20,1')->name('config.emitente.consulta');
        Route::post('/config/emitente', [EmitenteController::class, 'salvar'])
            ->middleware('throttle:20,1')->name('config.emitente');
        // Funções da nota por empresa (nascem desligadas) — mesmo gate da tela.
        Route::post('/config/funcoes', [ConfigController::class, 'salvarFuncoes'])
            ->middleware('throttle:20,1')->name('config.funcoes');
        // Alíquotas do Simples que saíram na DAS do mês — mesmo gate da tela.
        Route::post('/config/aliquota-das', AliquotaDaDasController::class)
            ->middleware('throttle:20,1')->name('config.aliquota-das');

        // SPED & Livros (sub-página 7 — PR #3 Wave final, placeholder).
        Route::get('/sped', [SpedController::class, 'index'])->name('sped.index');

        // Apuração do DAS (US-FISCAL-030 fatia 2) — só leitura, atrás da flag por empresa useV2FiscalDas.
        Route::get('/das', [DasController::class, 'index'])->name('das');

        // MDF-e · CT-e (US-FISCAL-029, ADR 0444) — lista, rascunho, transmissão e frete contratado.
        // Atrás da flag useV2FiscalTransporte ou das funções `mdfe`, `cte` e `cte_do_frete` da empresa (desligadas → 404).
        Route::get('/transporte', [TransporteController::class, 'index'])->name('transporte');
        Route::post('/transporte/mdfe', [TransporteController::class, 'storeMdfe'])
            ->middleware('throttle:20,1')->name('transporte.mdfe');
        Route::post('/transporte/cte', [TransporteController::class, 'storeCte'])
            ->middleware('throttle:20,1')->name('transporte.cte');
        Route::post('/transporte/frete/buscar', [TransporteController::class, 'buscarFretes'])
            ->middleware('throttle:6,1')->name('transporte.frete.buscar');
        Route::get('/transporte/frete/{id}/xml', [TransporteController::class, 'xmlDoFrete'])->whereNumber('id')->name('transporte.frete.xml');
        Route::post('/transporte/{tipo}/{id}/{acao}', [TransporteController::class, 'acao'])
            ->whereIn('tipo', ['mdfe', 'cte'])->whereNumber('id')->whereIn('acao', ['transmitir', 'cancelar', 'encerrar', 'condutor'])
            ->middleware('throttle:20,1')->name('transporte.acao');
        Route::get('/transporte/{tipo}/{id}/{formato}', [TransporteController::class, 'arquivo'])
            ->whereIn('tipo', ['mdfe', 'cte'])->whereNumber('id')->whereIn('formato', ['pdf', 'xml'])->name('transporte.arquivo');

        // Notas a transmitir (UC-VLOJ-658, 659 e 666): o que a condicional e a transferência deixaram em rascunho. Só o clique
        // da pessoa transmite. Sem `nota_da_condicional` nem `transferencia_com_nota` ligada na empresa: 404.
        Route::get('/rascunhos', [RascunhosController::class, 'index'])->name('rascunhos');
        Route::get('/rascunhos/{id}', [RascunhosController::class, 'ver'])->whereNumber('id')->name('rascunhos.ver');
        Route::post('/rascunhos/{id}/credito', [RascunhosController::class, 'credito'])->whereNumber('id')->middleware('throttle:30,1')->name('rascunhos.credito');
        Route::post('/rascunhos/{id}/descartar', [RascunhosController::class, 'descartar'])->whereNumber('id')->middleware('throttle:30,1')->name('rascunhos.descartar');
        Route::post('/rascunhos/{id}/transmitir', [RascunhosController::class, 'transmitir'])->whereNumber('id')->middleware('throttle:30,1')->name('rascunhos.transmitir');

        // ─── PR #8 Wave: SPED Fiscal EFD-ICMS/IPI ────────────────────────
        // Download TXT layout CONFAZ v3.1.1 (perfil A) por ano+mês.
        // Throttle 3/min (gera arquivo pesado; evita abuso).
        Route::get('/sped/icms-ipi/{ano}/{mes}', [SpedController::class, 'gerar'])
            ->whereNumber('ano')
            ->whereNumber('mes')
            ->middleware('throttle:3,1')
            ->name('sped.icms-ipi');

        // EFD-Contribuições do Lucro Presumido, desligada por empresa (função `sped_contribuicoes`).
        // Com `?resumo=1` responde os totais e as pendências; sem ele, baixa o arquivo.
        Route::get('/sped/contribuicoes/{ano}/{mes}', [SpedController::class, 'contribuicoes'])
            ->whereNumber('ano')->whereNumber('mes')
            ->middleware('throttle:6,1')->name('sped.contribuicoes');

        // Saldos do Bloco K (função `sped_saldos`, desligada → 404): conferir o mês e guardar o arquivo entregue.
        Route::get('/sped/saldos/{ano}/{mes}', [SpedController::class, 'saldos'])
            ->whereNumber('ano')->whereNumber('mes')->middleware('throttle:12,1')->name('sped.saldos');
        Route::post('/sped/entregue', [SpedController::class, 'guardarEntregue'])->middleware('throttle:12,1')->name('sped.entregue');

        // Notas do mês contra o SPED, antes de entregar. Só lê; não baixa o arquivo.
        Route::get('/sped/conferir/{ano}/{mes}', [SpedController::class, 'conferir'])
            ->whereNumber('ano')->whereNumber('mes')
            ->middleware('throttle:6,1')->name('sped.conferir');

        // ─── Onda 10: o bypass de superadmin deixa de ser silencioso ─────
        // Só ALTERNA o bypass da própria sessão do superadmin, e só ele pode
        // chamar (403 pra qualquer outro perfil). NÃO toca
        // `fiscal.sped_simples_only_lock`: a flag global é decisão de [W] e
        // segue fail-secure em `config/fiscal.php`. Ver SpedController::trava.
        Route::post('/sped/trava', [SpedController::class, 'trava'])
            ->middleware('throttle:20,1')
            ->name('sped.trava');

        // ─── PR #4 Wave Ações Mutação ──────────────────────────────────
        // Cancelar NFe/NFC-e (delega NfeService::cancelar — FSM cascade ADR 0143).
        // Throttle 30/min anti-DOS (pattern Modules/NfeBrasil — protege SEFAZ).
        Route::post('/acoes/nfe/{emissao}/cancelar', [AcoesController::class, 'cancelarNfe'])
            ->whereNumber('emissao')
            ->middleware('throttle:30,1')
            ->name('acoes.nfe.cancelar');

        // Manifestação em LOTE — a mesma ação pras N DF-e selecionadas (US-FISCAL-008).
        // UM hit de throttle pro lote inteiro: o laço é sequencial DENTRO do request, com uma
        // ida à SEFAZ por nota. N POSTs do navegador estourariam o `throttle:30,1` da rota por
        // linha no 31º item, deixando parte manifestada sem relatório.
        // Declarada ANTES da rota por linha só por clareza de leitura — `whereNumber('recebido')`
        // já impediria a colisão com o literal `lote`.
        Route::post('/acoes/dfe/lote', [AcoesController::class, 'manifestarDfeLote'])
            ->middleware('throttle:30,1')
            ->name('acoes.dfe.lote');

        // Manifestar DF-e (cienciar/confirmar/desconhecer/nao_realizada).
        // Delega ManifestacaoService Modules/NfeBrasil.
        Route::post('/acoes/dfe/{recebido}/{acao}', [AcoesController::class, 'manifestarDfe'])
            ->whereNumber('recebido')
            ->where('acao', 'cienciar|confirmar|desconhecer|nao_realizada')
            ->middleware('throttle:30,1')
            ->name('acoes.dfe.manifestar');

        // ─── PR #5 Wave: CCe + Inutilização ──────────────────────────────
        // Carta de Correção (tpEvento 110110) — delega NfeCartaCorrecaoService.
        Route::post('/acoes/nfe/{emissao}/cce', [AcoesController::class, 'cartaCorrecao'])
            ->whereNumber('emissao')
            ->middleware('throttle:30,1')
            ->name('acoes.nfe.cce');

        // Inutilização faixa numérica (SEFAZ cstat=102) — delega NfeInutilizacaoService.
        Route::post('/acoes/nfe/inutilizar', [AcoesController::class, 'inutilizar'])
            ->middleware('throttle:30,1')
            ->name('acoes.nfe.inutilizar');

        // ─── PR #6 Wave: Retransmitir NFe rejeitada/denegada ─────────────
        // Delega NfeService::retransmitir (UPDATE preservation contract CONFAZ Art. 14).
        Route::post('/acoes/nfe/{emissao}/retransmitir', [AcoesController::class, 'retransmitir'])
            ->whereNumber('emissao')
            ->middleware('throttle:30,1')
            ->name('acoes.nfe.retransmitir');

        // R-NFE-039 · NF-e de devolução de uma nota autorizada (delega DevolucaoService).
        Route::post('/acoes/nfe/{emissao}/devolucao', [AcoesController::class, 'devolucao'])
            ->whereNumber('emissao')
            ->middleware('throttle:30,1')
            ->name('acoes.nfe.devolucao');

        // Onda 1 Devolução V3.2 · a mesma NF-e, a partir da devolução de venda registrada (atrás de
        // nfebrasil.devolucao_pela_venda; desligada responde 404).
        Route::post('/acoes/venda-devolucao/{sellReturn}/nfe', [AcoesController::class, 'devolucaoDaVenda'])
            ->whereNumber('sellReturn')
            ->middleware('throttle:30,1')
            ->name('acoes.venda_devolucao.nfe');

        // Nota que não é venda (remessa, retorno, consignação, transferência, complemento, estorno).
        // Função `corrigir_recusa` por empresa; desligada responde 404. GET só mostra, POST corrige o cliente e reenvia.
        Route::get('/acoes/nfe/{emissao}/correcao', [CorrecaoDaRecusaController::class, 'previa'])->whereNumber('emissao')->middleware('throttle:20,1')->name('acoes.nfe.correcao');
        Route::post('/acoes/nfe/{emissao}/correcao', [CorrecaoDaRecusaController::class, 'aplicar'])->whereNumber('emissao')->middleware('throttle:10,1')->name('acoes.nfe.correcao.aplicar');
        // Função `notas_de_teste` por empresa; desligada responde 404. Só vai à homologação (NotaDeTeste).
        Route::post('/acoes/teste/{passo}', NotasDeTesteController::class)->middleware('throttle:30,1')->name('acoes.teste');
        // Função `operacoes` por empresa; desligada responde 404.
        Route::get('/nfe/operacoes', [OperacoesController::class, 'buscar'])->middleware('throttle:60,1')->name('nfe.operacoes');
        Route::post('/acoes/operacoes/previa', [OperacoesController::class, 'previa'])->middleware('throttle:30,1')->name('acoes.operacoes.previa');
        Route::post('/acoes/operacoes', [OperacoesController::class, 'emitir'])->middleware('throttle:30,1')->name('acoes.operacoes');

        // ─── PR #7 Wave: ⌘K palette cross-fiscal ────────────────────────
        // Busca global em notas + DF-e (throttle 60/min — usuário digita rápido).
        Route::get('/palette/search', [PaletteSearchController::class, 'search'])
            ->middleware('throttle:60,1')
            ->name('palette.search');
    });
