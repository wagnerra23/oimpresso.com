<?php

use App\Http\Middleware\SoComTodasAsContas;
use Illuminate\Support\Facades\Route;
use Modules\Associacoes\Http\Controllers\AssembleiasController;
use Modules\Associacoes\Http\Controllers\GestaoDaAssociacaoController;
use Modules\Associacoes\Http\Controllers\MensalidadesController;
use Modules\Associacoes\Http\Controllers\AssociacoesController;
use Modules\Associacoes\Http\Controllers\DocumentosAssociacaoController;
use Modules\Associacoes\Http\Controllers\DossieController;
use Modules\Associacoes\Http\Controllers\EntidadeDossieController;
use Modules\Associacoes\Http\Controllers\RedePrivadaController;
use Modules\Associacoes\Http\Controllers\EmpresasDaRedeController;
use Modules\Associacoes\Http\Controllers\AssociadasController;
use Modules\Associacoes\Http\Controllers\CarteirinhaController;
use Modules\Associacoes\Http\Controllers\ConferirCarteirinhaController;
use Modules\Associacoes\Http\Controllers\ImportarAssociadosController;
use Modules\Associacoes\Http\Controllers\InicioController;
use Modules\Associacoes\Http\Controllers\InstallController;
use Modules\Associacoes\Http\Controllers\PacienteDossieController;
use Modules\Associacoes\Http\Controllers\PainelController;
use Modules\Associacoes\Http\Controllers\PortalAssociadaController;
use Modules\Associacoes\Http\Controllers\PortalLinkController;
use Modules\Associacoes\Http\Middleware\AssociacoesLiberado;

/*
 * Rotas Install 1-clique (ADR 0024). Ficam fora do gate do pacote: instalar acontece antes
 * de qualquer empresa ter o pacote. As telas entram nas ondas 3 a 5 da ADR 0451.
 */
Route::middleware(['web', 'authh', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])
    ->prefix('associacoes')
    ->group(function () {
        Route::post('install', [InstallController::class, 'install']);
        Route::get('install', [InstallController::class, 'index']);
        Route::match(['get', 'post'], 'install/uninstall', [InstallController::class, 'uninstall']);
        Route::match(['get', 'post'], 'install/update', [InstallController::class, 'update']);
    });

/*
 * Telas do módulo (ADR 0451). Todas atrás do pacote + `associacoes.access` (AssociacoesLiberado);
 * o alcance por associação (D4) é aplicado em cada consulta por AssociacoesAcesso::restringir().
 * Cada onda escreve só no seu bloco, para sessões paralelas não colidirem.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        // ── onda 3 · associações e documentos (US-ASSOC-002) ──
        Route::get('lista', [AssociacoesController::class, 'index'])->name('lista');
        Route::post('lista', [AssociacoesController::class, 'store'])->name('store');
        Route::put('{id}', [AssociacoesController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('{id}/diretoria', [AssociacoesController::class, 'diretoria'])->whereNumber('id')->name('diretoria');
        Route::post('{id}/documentos', [DocumentosAssociacaoController::class, 'store'])->whereNumber('id')->name('documentos.store');
        Route::post('documentos/{documento}/tirar', [DocumentosAssociacaoController::class, 'tirar'])->whereNumber('documento')->name('documentos.tirar');
        Route::get('documentos/{documento}/arquivo', [DocumentosAssociacaoController::class, 'arquivo'])->whereNumber('documento')->name('documentos.arquivo');

        // ── onda 4 · associadas e consentimentos (US-ASSOC-003) ──
        Route::get('associadas', [AssociadasController::class, 'index'])->name('associadas.index');
        Route::get('associadas/contatos', [AssociadasController::class, 'contatos'])->name('associadas.contatos');
        Route::post('associadas', [AssociadasController::class, 'store'])->name('associadas.store');
        Route::post('associadas/{id}/desligar', [AssociadasController::class, 'desligar'])->whereNumber('id')->name('associadas.desligar');
        Route::post('associadas/{id}/consentimentos/{finalidade}/revogar', [AssociadasController::class, 'revogarConsentimento'])
            ->whereNumber('id')->where('finalidade', '[a-z_]{1,40}')->name('associadas.consentimentos.revogar');

        // ── onda 5 · painel da associação (US-ASSOC-004) e da plataforma (ADR 0469 · US-ASSOC-026) ──
        Route::get('/', [PainelController::class, 'index'])->name('painel');
        Route::get('plataforma', [PainelController::class, 'plataforma'])->name('plataforma');
    });

/*
 * ── onda 6 · área da associada no app (US-ASSOC-005 · ADR 0451 D6) ──
 *
 * 6a) Gerar e revogar o link + PIN. Mesmo portão das telas (pacote + `associacoes.access`); o
 *     controller exige `associacoes.editar` e o alcance D4 sobre a associação da associada.
 *     O botão "Área" da tela de associadas chama estas rotas (UC-ASSOCI-09).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::post('associadas/{id}/portal', [PortalLinkController::class, 'store'])->whereNumber('id')->name('associadas.portal.store');
        Route::delete('associadas/{id}/portal', [PortalLinkController::class, 'destroy'])->whereNumber('id')->name('associadas.portal.destroy');
    });

/*
 * 6b) Área PÚBLICA da associada: sem auth, sem SetSessionData, sem o middleware do pacote — a
 *     associada não é usuária do sistema. Abre com o link do app do paciente (PortaDaAssociada · ADR 0488):
 *     o business viaja ASSINADO no token e cada leitura filtra por ele. O PIN é o do app (a trava de PINs
 *     errados mora no núcleo). O link antigo da área, com PIN próprio, saiu em 2026-12-05 ([W]).
 */
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('associacoes/m/{token}')
    ->name('associacoes.membro.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('/', [PortalAssociadaController::class, 'show'])->name('show');
        // ADR 0470: "Vou participar" da próxima assembleia.
        Route::post('assembleias/{assembleia}/confirmar', [PortalAssociadaController::class, 'confirmarAssembleia'])->whereNumber('assembleia')->name('assembleias.confirmar');
        // US-ASSOC-024 (falta fechada · UC-AMB-75): "Pagar a mensalidade" leva ao link de pagamento do Financeiro.
        Route::post('mensalidade/pagar', [PortalAssociadaController::class, 'pagarMensalidade'])
            ->middleware('throttle:10,60')->name('mensalidade.pagar');
        Route::post('consentimentos/{finalidade}', [PortalAssociadaController::class, 'aceitarConsentimento'])
            ->where('finalidade', '[a-z_]{1,40}')->name('consentimentos.store');
        Route::delete('consentimentos/{finalidade}', [PortalAssociadaController::class, 'revogarConsentimento'])
            ->where('finalidade', '[a-z_]{1,40}')->name('consentimentos.destroy');
        // US-ASSOC-038 · ADR 0486 D3: "Minha aposentadoria" — conta de tempo da LC 142 sobre o extrato do CNIS.
        Route::get('aposentadoria', [\Modules\Associacoes\Http\Controllers\PortalAposentadoriaController::class, 'show'])->name('aposentadoria.show');
        Route::post('aposentadoria/extrato', [\Modules\Associacoes\Http\Controllers\PortalAposentadoriaController::class, 'extrato'])
            ->middleware('throttle:10,60')->name('aposentadoria.extrato');
        Route::post('aposentadoria/dados', [\Modules\Associacoes\Http\Controllers\PortalAposentadoriaController::class, 'dados'])->name('aposentadoria.dados');
        Route::delete('aposentadoria', [\Modules\Associacoes\Http\Controllers\PortalAposentadoriaController::class, 'apagar'])->name('aposentadoria.apagar');
        // PR C4 · ADR 0474: "Meus profissionais" — convidar, permissões por profissional, revogar.
        Route::get('profissionais', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'show'])->name('profissionais.show');
        Route::post('profissionais/convites', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'convidar'])
            ->middleware('throttle:10,60')->name('profissionais.convidar');
        Route::delete('profissionais/convites/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'cancelarConvite'])->whereNumber('id')->name('profissionais.convites.destroy');
        Route::patch('profissionais/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'alterar'])->whereNumber('id')->name('profissionais.alterar');
        Route::delete('profissionais/{id}', [\Modules\Associacoes\Http\Controllers\PortalProfissionaisController::class, 'revogar'])->whereNumber('id')->name('profissionais.revogar');
    });

/*
 * PR C4 · ADR 0474 D5: a associação vê, na ficha, os profissionais indicados e o que escreveram no plano.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::get('associadas/{id}/profissionais', \Modules\Associacoes\Http\Controllers\ProfissionaisDoAssociadoController::class)
            ->whereNumber('id')->name('associadas.profissionais');
    });

/*
 * ── dossiê privado da rede ([W] 2026-12-02) ──
 * Dossiê por associação (administrador do sistema ou associação Premium, só a dela), biblioteca de
 * leis, mapeamento nacional e tarefas (só o administrador: RedePrivadaController::exigirRede).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::get('{id}/dossie', [DossieController::class, 'show'])->whereNumber('id')->name('dossie');
        Route::post('associadas/{id}/carteirinha', [CarteirinhaController::class, 'salvar'])->whereNumber('id')->name('associadas.carteirinha');
        Route::get('associadas/{id}/dossie', [PacienteDossieController::class, 'show'])->whereNumber('id')->name('associadas.dossie');
        Route::post('{id}/dossie/notas', [DossieController::class, 'notas'])->whereNumber('id')->name('dossie.notas');
        Route::post('{id}/plano', [DossieController::class, 'plano'])->whereNumber('id')->name('plano');
        Route::post('{id}/empresa', [DossieController::class, 'criarEmpresa'])->whereNumber('id')->name('empresa');
        Route::post('{id}/assinatura', [DossieController::class, 'assinar'])->whereNumber('id')->name('assinatura');

        Route::get('leis', [RedePrivadaController::class, 'leis'])->name('leis');
        Route::post('leis', [RedePrivadaController::class, 'salvarLei'])->name('leis.store');
        Route::post('leis/importar-site', [RedePrivadaController::class, 'importarLeisDoSite'])->name('leis.importar');
        Route::put('leis/{id}', [RedePrivadaController::class, 'salvarLei'])->whereNumber('id')->name('leis.update');
        Route::delete('leis/{id}', [RedePrivadaController::class, 'apagarLei'])->whereNumber('id')->name('leis.destroy');

        Route::get('mapa', [RedePrivadaController::class, 'mapa'])->name('mapa');
        Route::post('mapa/importar', [RedePrivadaController::class, 'importar'])->name('mapa.importar');
        // Dossiê da entidade mapeada, antes de ser cliente (US-ASSOC-031): só o superadmin; tela e PDF A4.
        Route::get('mapa/{id}/dossie', [EntidadeDossieController::class, 'show'])->whereNumber('id')->name('mapa.dossie');
        Route::get('mapa/{id}/dossie.pdf', [EntidadeDossieController::class, 'pdf'])->whereNumber('id')->name('mapa.dossie.pdf');
        // Plataforma · Entidades (ADR 0477 · US-ASSOC-030): ficha, pesquisa de nível e ativação. Só superadmin.
        Route::post('mapa', [RedePrivadaController::class, 'novaEntidade'])->name('mapa.store');
        Route::get('mapa/{id}', [RedePrivadaController::class, 'entidade'])->whereNumber('id')->name('mapa.entidade');
        Route::get('mapa/{id}/{aba}', [RedePrivadaController::class, 'entidade'])->whereNumber('id')
            ->where('aba', 'pesquisa|documentos|contatos|ativar')->name('mapa.entidade.aba');
        Route::put('mapa/{id}', [RedePrivadaController::class, 'salvarEntidade'])->whereNumber('id')->name('mapa.update');
        Route::post('mapa/{id}/proximo-passo', [RedePrivadaController::class, 'proximoPasso'])->whereNumber('id')->name('mapa.proximo-passo');
        Route::post('mapa/{id}/oportunidades', [RedePrivadaController::class, 'oportunidade'])->whereNumber('id')->name('mapa.oportunidades.store');
        Route::delete('mapa/{id}/oportunidades/{op}', [RedePrivadaController::class, 'tirarOportunidade'])->whereNumber('id')
            ->where('op', '[a-z0-9]{1,20}')->name('mapa.oportunidades.destroy');
        Route::post('mapa/{id}/contatos', [RedePrivadaController::class, 'contato'])->whereNumber('id')->name('mapa.contatos.store');
        Route::post('mapa/{id}/documentos', [RedePrivadaController::class, 'documento'])->whereNumber('id')->name('mapa.documentos.store');
        Route::delete('mapa/{id}/documentos/{doc}', [RedePrivadaController::class, 'tirarDocumento'])->whereNumber('id')
            ->where('doc', '[a-z0-9]{1,20}')->name('mapa.documentos.destroy');
        Route::post('mapa/{id}/pesquisa', [RedePrivadaController::class, 'pesquisa'])->whereNumber('id')->name('mapa.pesquisa');
        Route::post('mapa/{id}/decisao', [RedePrivadaController::class, 'decisao'])->whereNumber('id')->name('mapa.decisao');
        Route::post('mapa/{id}/tarefas', [RedePrivadaController::class, 'tarefaDaEntidade'])->whereNumber('id')->name('mapa.tarefas.store');
        Route::post('mapa/{id}/ativar', [RedePrivadaController::class, 'ativar'])->whereNumber('id')->name('mapa.ativar');
        Route::post('tarefas/{id}', [RedePrivadaController::class, 'tarefa'])->whereNumber('id')->name('tarefas.feito');
    });

/*
 * ── gestão da rede: mensalidade das associadas e assembleias (ADR 0470) ──
 * Mesmo portão das telas (pacote + `associacoes.access`); o alcance D4 é aplicado no controller,
 * e gravar exige `associacoes.editar`.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        // Telas da associação (canvas aprovado, ADR 0470 D6): mensalidades, lembretes, documentos e dossiê.
        Route::get('mensalidades', [MensalidadesController::class, 'index'])->middleware(SoComTodasAsContas::class)->name('mensalidades');
        Route::post('mensalidades/gerar', [MensalidadesController::class, 'gerarMes'])->middleware(SoComTodasAsContas::class)->name('mensalidades.gerar');
        Route::post('mensalidades/lote', [MensalidadesController::class, 'lote'])->name('mensalidades.lote');
        Route::get('mensalidades/exportar', [MensalidadesController::class, 'exportar'])->middleware(SoComTodasAsContas::class)->name('mensalidades.exportar');
        Route::get('mensalidades/lembretes', [GestaoDaAssociacaoController::class, 'lembretes'])->name('mensalidades.lembretes');
        Route::post('mensalidades/lembretes/{chave}', [GestaoDaAssociacaoController::class, 'salvarLembrete'])->where('chave', '[a-z0-9_]{1,30}')->name('mensalidades.lembretes.salvar');
        Route::get('documentos', [GestaoDaAssociacaoController::class, 'documentos'])->name('documentos');
        Route::get('dossie', [GestaoDaAssociacaoController::class, 'dossie'])->name('dossie.da-empresa');
        Route::post('{id}/diretoria/membros', [GestaoDaAssociacaoController::class, 'diretoria'])->whereNumber('id')->name('diretoria.membros');
        Route::post('{id}/mensalidade-regra', [GestaoDaAssociacaoController::class, 'regraMensalidade'])->whereNumber('id')->name('mensalidade.regra');

        Route::get('associadas/{id}/mensalidade', [AssociadasController::class, 'mensalidade'])->whereNumber('id')->name('associadas.mensalidade');
        Route::post('associadas/{id}/mensalidade', [AssociadasController::class, 'gerarMensalidade'])->whereNumber('id')->name('associadas.mensalidade.gerar');

        // Cada associação é uma empresa (ADR 0470 D0): a lista e o convocar são da empresa, sem id.
        Route::get('assembleias', [AssembleiasController::class, 'indexDaEmpresa'])->name('assembleias');
        Route::post('assembleias', [AssembleiasController::class, 'storeDaEmpresa'])->name('assembleias.store');
        // Uso interno: a ficha da associação filtra pela dela (empresa legada com várias fichas).
        Route::get('{id}/assembleias', [AssembleiasController::class, 'index'])->whereNumber('id')->name('assembleias.da-ficha');
        Route::post('{id}/assembleias', [AssembleiasController::class, 'store'])->whereNumber('id')->name('assembleias.da-ficha.store');
        Route::post('assembleias/{assembleia}/presencas', [AssembleiasController::class, 'presencas'])->whereNumber('assembleia')->name('assembleias.presencas');
        Route::post('assembleias/{assembleia}/deliberacoes', [AssembleiasController::class, 'deliberacoes'])->whereNumber('assembleia')->name('assembleias.deliberacoes');
        Route::post('assembleias/{assembleia}/realizada', [AssembleiasController::class, 'realizada'])->whereNumber('assembleia')->name('assembleias.realizada');
        Route::post('assembleias/{assembleia}/cancelar', [AssembleiasController::class, 'cancelar'])->whereNumber('assembleia')->name('assembleias.cancelar');
        Route::post('assembleias/{assembleia}/ata', [AssembleiasController::class, 'ata'])->whereNumber('assembleia')->name('assembleias.ata');
    });

/*
 * ── T1 · cada associação é uma empresa (ADR 0464 · US-ASSOC-006) ──
 *
 * Mesmo portão das telas (pacote + `associacoes.access`). Desde a ADR 0469 (sem papel de rede) a
 * tela e o vínculo são só do superadmin na empresa da plataforma; a adesão por código saiu.
 * Criar a empresa da associação continua no dossiê (DossieController::criarEmpresa).
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes/empresas')
    ->name('associacoes.empresas.')
    ->group(function () {
        Route::get('/', [EmpresasDaRedeController::class, 'index'])->name('index');
        Route::post('{id}/vinculo', [EmpresasDaRedeController::class, 'vincular'])->whereNumber('id')->name('vincular');
        Route::delete('{id}/vinculo', [EmpresasDaRedeController::class, 'desvincular'])->whereNumber('id')->name('desvincular');
    });

/*
 * ── C2 · carteirinha digital conferível (US-ASSOC-027) ──
 * O QR da carteirinha do associado abre aqui. Pública (quem confere pode não ter login); o business
 * vem assinado no código (CarteirinhaConferivel). De fora mostra só iniciais; a associação logada vê
 * o nome. Throttle por IP, como a conferência de documento do Fisio.
 */
Route::middleware(['web', 'throttle:30,1'])
    ->get('associacoes/carteirinha/{codigo}', [ConferirCarteirinhaController::class, 'show'])
    ->where('codigo', '[A-Za-z0-9_\-]{1,120}\.[a-f0-9]{32}')
    ->name('associacoes.carteirinha.conferir');

/*
 * ── US-ASSOC-048 · conferência do voucher de parceiro ──
 * O QR do voucher abre aqui. Pública (o parceiro não tem login); o código é aleatório e a empresa vem
 * da própria linha do voucher. Mostra só iniciais e o número da carteirinha. Throttle por IP.
 */
Route::middleware(['web', 'throttle:30,1'])
    ->get('associacoes/voucher/{codigo}', [\Modules\Associacoes\Http\Controllers\ConferirVoucherController::class, 'show'])
    ->where('codigo', '[A-Za-z0-9\-]{10,11}')
    ->name('associacoes.voucher.conferir');
// US-ASSOC-049: o parceiro marca o uso com o código de 6 números do associado. Throttle mais curto
// que a conferência, e o voucher trava depois de 10 códigos errados (VouchersDosParceiros::MAX_TENTATIVAS).
Route::middleware(['web', 'throttle:10,1'])
    ->post('associacoes/voucher/{codigo}/usar', [\Modules\Associacoes\Http\Controllers\ConferirVoucherController::class, 'usar'])
    ->where('codigo', '[A-Za-z0-9\-]{10,11}')
    ->name('associacoes.voucher.usar');

/*
 * ── E1-01 · cadastro em 30 segundos pelo link e QR da associação (ADR 0478) ──
 *
 * Público: sem auth e sem SetSessionData; a empresa vem da linha do código (CadastroPeloLink).
 * Throttle por IP. Código ruim, associação parada ou pacote desligado = o mesmo estado vazio.
 */
Route::middleware(['web', 'throttle:20,1'])
    ->prefix('associacoes/entrar/{codigo}')
    ->name('associacoes.entrar.')
    ->where(['codigo' => '[a-z0-9]{1,32}'])
    ->group(function () {
        Route::get('/', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'show'])->name('show');
        Route::post('/', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'store'])->name('store');
    });

// E1-02 · a ficha que já existia confirma pelo link do WhatsApp + PIN (prova de posse). Público, throttle por IP.
Route::middleware(['web', 'throttle:20,1'])
    ->prefix('associacoes/confirmar/{token}')
    ->name('associacoes.confirmar.')
    ->where(['token' => '[A-Za-z0-9]{1,64}'])
    ->group(function () {
        Route::get('/', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'confirmarShow'])->name('show');
        Route::post('/', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'confirmarStore'])->name('store');
    });


/*
 * ── PR U1 · espaço da associação (ADR 0475) ──
 * Início, importar associados e a ficha única. Mesmo portão das telas (pacote + `associacoes.access`);
 * prévia e gravação da importação exigem `associacoes.editar` no controller.
 */
// (E1) O cartaz com o QR e a troca do código ficam no mesmo grupo: `associacoes.editar` + alcance no controller.
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::get('inicio', [InicioController::class, 'index'])->name('inicio');
        Route::get('associados/importar', [ImportarAssociadosController::class, 'index'])->name('associados.importar');
        Route::post('associados/importar/previa', [ImportarAssociadosController::class, 'previa'])->name('associados.importar.previa');
        Route::post('associados/importar', [ImportarAssociadosController::class, 'gravar'])->name('associados.importar.gravar');
        Route::get('associados/importar/modelo.{formato}', [ImportarAssociadosController::class, 'modelo'])
            ->where('formato', 'xlsx|csv')->name('associados.importar.modelo');
        Route::get('associados/{id}', [PacienteDossieController::class, 'show'])->whereNumber('id')->name('associados.ficha');
        Route::get('associados/do-paciente/{paciente}', [PacienteDossieController::class, 'doPaciente'])->whereNumber('paciente')->name('associados.do-paciente');
        // E1-01 (ADR 0478): cartaz com o QR do cadastro pelo link e troca do código.
        Route::get('{id}/cadastro-pelo-link', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'cartaz'])->whereNumber('id')->name('cadastro-link');
        Route::post('{id}/cadastro-pelo-link/trocar', [\Modules\Associacoes\Http\Controllers\CadastroPeloLinkController::class, 'trocar'])->whereNumber('id')->name('cadastro-link.trocar');
    });

/*
 * ── atividades e relatórios da associação (US-ASSOC-035 · US-ASSOC-036) ──
 * Canvas AssocAtividades, AssocRelatorioAtividades e AssocRelatorios. Mesmo portão das telas (pacote +
 * `associacoes.access`); o alcance D4 é aplicado no controller e gravar exige `associacoes.editar`.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::get('atividades', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'index'])->name('atividades');
        Route::post('atividades', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'store'])->name('atividades.store');
        Route::get('atividades/relatorio', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'relatorio'])->name('atividades.relatorio');
        Route::post('atividades/relatorio', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'guardarRelatorio'])->name('atividades.relatorio.guardar');
        Route::put('atividades/{atividade}', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'update'])->whereNumber('atividade')->name('atividades.update');
        Route::post('atividades/{atividade}/lista', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'lista'])->whereNumber('atividade')->name('atividades.lista');
        Route::get('relatorios', [\Modules\Associacoes\Http\Controllers\RelatoriosController::class, 'index'])->name('relatorios');
    });

/*
 * ── onda C · motor de documentos e de processos (US-ASSOC-007 · 008 · 009 · 012 · 013 · 014 · ADR 0463 D3/D4) ──
 * Gestão: mesmo portão das telas (pacote + `associacoes.access`); alcance D4 no controller e gravar exige
 * `associacoes.editar`. Área da associada: link + PIN (PortaDaAssociada), throttle por IP como o portal.
 *
 * ── onda D · gestão, parcerias e extras do associado (US-ASSOC-006/010/011/012/044/045/046) ──
 * Telas da associação: mesmo portão (pacote + `associacoes.access`); alcance D4 e `associacoes.editar`
 * são conferidos no controller.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes')
    ->name('associacoes.')
    ->group(function () {
        Route::post('documentos/{documento}/conferir', [DocumentosAssociacaoController::class, 'conferir'])->whereNumber('documento')->name('documentos.conferir');
        Route::get('processos', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'index'])->name('processos');
        Route::post('processos', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'abrir'])->name('processos.abrir');
        Route::post('processos/modelos', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'storeModelo'])->name('processos.modelos.store');
        Route::post('processos/modelos/prontos', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'instalarProntos'])->name('processos.modelos.prontos');
        Route::post('processos/{processo}/avancar', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'avancar'])->whereNumber('processo')->name('processos.avancar');
        Route::post('processos/{processo}/notas', [\Modules\Associacoes\Http\Controllers\ProcessosController::class, 'anotar'])->whereNumber('processo')->name('processos.notas');
        Route::post('associados/{id}/laudo/conferencia', \Modules\Associacoes\Http\Controllers\ConferenciaDoLaudoController::class)->whereNumber('id')->name('associados.laudo.conferencia');
        // US-ASSOC-012: presença pelo celular (só número) e relatório do mês sem digitação.
        Route::post('atividades/{atividade}/presenca', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'presenca'])->whereNumber('atividade')->name('atividades.presenca');
        Route::get('atividades/relatorio-do-mes', [\Modules\Associacoes\Http\Controllers\AtividadesController::class, 'relatorioMes'])->name('atividades.relatorio-mes');
        // US-ASSOC-045 · US-ASSOC-011: pesquisas (só somadas) e link do painel do gabinete.
        Route::post('relatorios/pesquisas', [\Modules\Associacoes\Http\Controllers\RelatoriosController::class, 'criarPesquisa'])->name('relatorios.pesquisas.store');
        Route::post('relatorios/pesquisas/{pesquisa}/encerrar', [\Modules\Associacoes\Http\Controllers\RelatoriosController::class, 'encerrarPesquisa'])->whereNumber('pesquisa')->name('relatorios.pesquisas.encerrar');
        Route::post('relatorios/parcerias/{projeto}/link', [\Modules\Associacoes\Http\Controllers\RelatoriosController::class, 'linkDaParceria'])->whereNumber('projeto')->name('relatorios.parcerias.link');
        // US-ASSOC-044 · US-ASSOC-046: o que a associação oferece no app (parceiros e aulas do Premium).
        Route::get('para-o-associado', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'index'])->name('para-o-associado');
        Route::post('para-o-associado/parceiros', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'salvarParceiro'])->name('para-o-associado.parceiros.store');
        // US-ASSOC-050: a tabela do parceiro colada de uma vez (prévia em JSON, depois grava).
        Route::post('para-o-associado/parceiros/tabela/previa', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'previaTabela'])->name('para-o-associado.parceiros.tabela.previa');
        Route::post('para-o-associado/parceiros/tabela', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'gravarTabela'])->name('para-o-associado.parceiros.tabela');
        Route::put('para-o-associado/parceiros/{parceiro}', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'salvarParceiro'])->whereNumber('parceiro')->name('para-o-associado.parceiros.update');
        Route::post('para-o-associado/vouchers/{voucher}/aprovar', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'aprovarVoucher'])->whereNumber('voucher')->name('para-o-associado.vouchers.aprovar');
        Route::post('para-o-associado/vouchers/{voucher}/recusar', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'recusarVoucher'])->whereNumber('voucher')->name('para-o-associado.vouchers.recusar');
        Route::post('para-o-associado/aulas', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'criarAula'])->name('para-o-associado.aulas.store');
        Route::post('associadas/{id}/aula-avaliacao', [\Modules\Associacoes\Http\Controllers\ParaOAssociadoController::class, 'avaliacao'])->whereNumber('id')->name('associadas.aula-avaliacao');
        // US-ASSOC-010: "lançado no Argus" na etapa da emissão, sem integração.
        Route::post('associadas/{id}/carteirinha/argus', [CarteirinhaController::class, 'argus'])->whereNumber('id')->name('associadas.carteirinha.argus');
        // Ficha: busca do contato do núcleo que representa a associação.
        Route::get('{id}/contatos-representante', [AssociacoesController::class, 'contatosRepresentante'])->whereNumber('id')->name('contatos-representante');
        // US-ASSOC-006: termo de operador LGPD (minuta) e o aceite da associação.
        Route::get('contrato-operador', [\Modules\Associacoes\Http\Controllers\ContratoOperadorController::class, 'show'])->name('contrato-operador');
        Route::post('contrato-operador/aceite', [\Modules\Associacoes\Http\Controllers\ContratoOperadorController::class, 'aceitar'])->name('contrato-operador.aceite');
    });

// Telas do associado: mesmo link + PIN da área (PortaDaAssociada · ADR 0488), throttle por IP.
Route::middleware(['web', 'throttle:60,1'])
    ->prefix('associacoes/m/{token}')
    ->name('associacoes.membro.')
    ->where(['token' => '[A-Za-z0-9_\-\.]{1,512}'])
    ->group(function () {
        Route::get('documentos', [\Modules\Associacoes\Http\Controllers\PortalDocumentosController::class, 'show'])->name('documentos.show');
        Route::post('documentos', [\Modules\Associacoes\Http\Controllers\PortalDocumentosController::class, 'enviar'])
            ->middleware('throttle:20,60')->name('documentos.enviar');
        Route::post('negativas', [\Modules\Associacoes\Http\Controllers\PortalDocumentosController::class, 'negativa'])
            ->middleware('throttle:20,60')->name('negativas.store');
        Route::get('descontos', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'descontos'])->name('descontos');
        // US-ASSOC-048: o associado pede o voucher do parceiro e abre para imprimir.
        Route::post('descontos/{parceiro}/voucher', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'pedirVoucher'])
            ->whereNumber('parceiro')->middleware('throttle:20,60')->name('vouchers.pedir');
        Route::get('vouchers/{voucher}', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'voucher'])->whereNumber('voucher')->name('vouchers.show');
        Route::get('pesquisas', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'pesquisas'])->name('pesquisas');
        Route::post('pesquisas/{pesquisa}', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'responder'])->whereNumber('pesquisa')->name('pesquisas.responder');
        Route::delete('pesquisas/{pesquisa}', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'retirar'])->whereNumber('pesquisa')->name('pesquisas.retirar');
        Route::get('aulas', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'aulas'])->name('aulas');
        Route::post('aulas/{aula}/inscricao', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'inscrever'])->whereNumber('aula')->name('aulas.inscrever');
        Route::delete('aulas/{aula}/inscricao', [\Modules\Associacoes\Http\Controllers\PortalExtrasController::class, 'sair'])->whereNumber('aula')->name('aulas.sair');
    });

// US-ASSOC-011: painel da parceria para o gabinete. Público por link ASSINADO (empresa e projeto na assinatura).
Route::middleware(['web', 'signed', 'throttle:30,1'])
    ->get('associacoes/parceria/{empresa}/{projeto}', [\Modules\Associacoes\Http\Controllers\PainelDaParceriaController::class, 'show'])
    ->whereNumber('empresa')->whereNumber('projeto')
    ->name('associacoes.parceria.painel');

/*
 * ── gestão da associação (US-ASSOC-060): associados, contas, assembleia, eventos, doações, voluntários e histórico ──
 * Mesmo portão das telas; cada função nasce desligada e desligada responde 404. Tela: Gestao/Painel.
 */
Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', AssociacoesLiberado::class])
    ->prefix('associacoes/gestao')
    ->name('associacoes.gestao.')
    ->group(function () {
        $ler = \Modules\Associacoes\Http\Controllers\GestaoAssociativaController::class;
        $faz = \Modules\Associacoes\Http\Controllers\GestaoAssociativaAcoesController::class;
        Route::get('/', [$ler, 'painel'])->name('painel');
        Route::get('associados', [$ler, 'associadosTela'])->name('associados');
        Route::get('associados.csv', [$ler, 'associadosCsv'])->name('associados.csv');
        Route::get('contas', [$ler, 'contas'])->middleware(SoComTodasAsContas::class)->name('contas');
        Route::get('assembleias', [$ler, 'assembleias'])->name('assembleias');
        Route::get('assembleias/{id}/aptos.csv', [$ler, 'aptosCsv'])->whereNumber('id')->name('aptos.csv');
        Route::get('eventos', [$ler, 'eventos'])->name('eventos');
        Route::get('doacoes', [$ler, 'doacoes'])->name('doacoes');
        Route::get('voluntarios', [$ler, 'voluntarios'])->name('voluntarios');
        Route::get('historico', [$ler, 'historico'])->name('historico');
        Route::get('funcoes', [$ler, 'funcoes'])->name('funcoes');
        Route::get('contatos.json', [$ler, 'contatosJson'])->name('contatos');
        Route::post('funcoes/{funcao}', [$faz, 'funcao'])->where('funcao', '[a-z_]+')->name('funcoes.definir');
        Route::post('perfis', [$faz, 'perfis'])->name('perfis');
        Route::post('mandato', [$faz, 'mandato'])->name('mandato');
        Route::post('associados/{id}/{acao}', [$faz, 'associado'])->whereNumber('id')->whereIn('acao', ['aprovar', 'recusar', 'categoria', 'interesses', 'dependente', 'acordo', 'exclusao', 'transferir', 'voltar', 'parar_mensalidade'])->name('associado');
        Route::post('cargos/{id}', [$faz, 'cargo'])->whereNumber('id')->name('cargo');
        Route::post('parcerias/{id}', [$faz, 'parceria'])->whereNumber('id')->name('parceria');
        Route::post('dependentes/{id}/encerrar', [$faz, 'dependente'])->whereNumber('id')->name('dependente');
        Route::post('exclusoes/{id}/{etapa}', [$faz, 'exclusao'])->whereNumber('id')->whereIn('etapa', ['defesa', 'decidir', 'recurso', 'concluir'])->name('exclusao');
        Route::post('categorias/{id?}', [$faz, 'categoria'])->whereNumber('id')->name('categoria');
        Route::post('atrasados/mensagens', [$faz, 'mensagens'])->middleware(SoComTodasAsContas::class)->name('mensagens');
        Route::post('acordos/{id}/desfazer', [$faz, 'desfazerAcordo'])->whereNumber('id')->middleware(SoComTodasAsContas::class)->name('acordo.desfazer');
        Route::post('pareceres', [$faz, 'parecer'])->middleware(SoComTodasAsContas::class)->name('parecer');
        Route::post('pareceres/{id}/concordar', [$faz, 'parecer'])->whereNumber('id')->middleware(SoComTodasAsContas::class)->name('parecer.concordar');
        Route::post('contribuicoes', [$faz, 'contribuicao'])->middleware(SoComTodasAsContas::class)->name('contribuicao');
        Route::post('transparencia', [$faz, 'transparencia'])->name('transparencia');
        Route::post('assembleias/{id}/instalar', [$faz, 'instalar'])->whereNumber('id')->name('instalar');
        Route::post('votacoes', [$faz, 'votacao'])->name('votacao');
        Route::post('votacoes/{id}/{acao}', [$faz, 'votacao'])->whereNumber('id')->whereIn('acao', ['links', 'apurar', 'recibos'])->name('votacao.acao');
        Route::post('eventos', [$faz, 'evento'])->name('evento');
        Route::post('eventos/{id}/cancelar', [$faz, 'evento'])->whereNumber('id')->name('evento.cancelar');
        Route::post('inscricoes/{id}/{acao}', [$faz, 'inscricao'])->whereNumber('id')->whereIn('acao', ['presenca', 'cancelar'])->name('inscricao');
        Route::post('doadores', [$faz, 'doador'])->name('doador');
        Route::post('doadores/{id}/{acao}', [$faz, 'doador'])->whereNumber('id')->whereIn('acao', ['parar', 'recibo'])->name('doador.acao');
        Route::post('doacoes/{id}/receber', [$faz, 'doacao'])->whereNumber('id')->name('doacao');
        Route::post('voluntarios', [$faz, 'voluntario'])->name('voluntario');
        Route::post('voluntarios/{id}/{acao}', [$faz, 'voluntario'])->whereNumber('id')->whereIn('acao', ['horas', 'certificado'])->name('voluntario.acao');

        // Alimentos doados e cestas (US-ASSOC-061) e empréstimo de bens (US-ASSOC-062).
        $ali = \Modules\Associacoes\Http\Controllers\AlimentosDoadosController::class;
        Route::get('alimentos', [$ali, 'alimentos'])->name('alimentos');
        Route::post('alimentos', [$ali, 'cadastrar'])->name('alimentos.cadastrar');
        Route::post('alimentos/entradas', [$ali, 'receber'])->name('alimentos.receber');
        Route::post('alimentos/entradas/{id}/{acao}', [$ali, 'entrada'])->whereNumber('id')->whereIn('acao', ['retirar', 'cancelar', 'prestacao'])->name('alimentos.entrada');
        Route::post('alimentos/cestas', [$ali, 'cesta'])->name('alimentos.cesta');
        Route::post('alimentos/cestas/{id}/itens', [$ali, 'item'])->whereNumber('id')->name('alimentos.item');
        Route::post('alimentos/familias', [$ali, 'familia'])->name('alimentos.familia');
        Route::post('alimentos/familias/{id}/{acao}', [$ali, 'daFamilia'])->whereNumber('id')->whereIn('acao', ['entregar', 'encerrar'])->name('alimentos.familia.acao');
        Route::post('alimentos/entregas/{id}/{acao}', [$ali, 'entrega'])->whereNumber('id')->whereIn('acao', ['confirmar', 'cancelar'])->name('alimentos.entrega');
        $emp = \Modules\Associacoes\Http\Controllers\EmprestimosController::class;
        Route::get('emprestimos', [$emp, 'emprestimos'])->name('emprestimos');
        Route::post('emprestimos/bens', [$emp, 'bem'])->name('emprestimos.bem');
        Route::post('emprestimos/bens/{id}/{acao}', [$emp, 'doBem'])->whereNumber('id')->whereIn('acao', ['emprestar', 'conserto'])->name('emprestimos.bem.acao');
        Route::post('emprestimos/{id}/devolver', [$emp, 'devolver'])->whereNumber('id')->name('emprestimos.devolver');
        Route::post('emprestimos/consertos/{id}/pronto', [$emp, 'consertoPronto'])->whereNumber('id')->name('emprestimos.conserto.pronto');
    });

/* Páginas por link, sem login (US-ASSOC-060): votar, inscrição, termo, certificado e transparência. */
Route::middleware(['web', 'throttle:30,1'])->prefix('a')->name('associacoes.')->group(function () {
    $p = \Modules\Associacoes\Http\Controllers\PortasDaAssociacaoController::class;
    Route::get('voto/{token}', [$p, 'votar'])->where('token', '[A-Za-z0-9]{40}')->name('votar');
    Route::post('voto/{token}', [$p, 'enviarVoto'])->where('token', '[A-Za-z0-9]{40}')->name('votar.enviar');
    Route::get('evento/{codigo}', [$p, 'evento'])->where('codigo', '[a-z0-9]{12}')->name('evento');
    Route::post('evento/{codigo}', [$p, 'inscrever'])->where('codigo', '[a-z0-9]{12}')->name('evento.enviar');
    Route::get('termo/{token}', [$p, 'termo'])->where('token', '[A-Za-z0-9]{40}')->name('termo');
    Route::post('termo/{token}', [$p, 'aceitarTermo'])->where('token', '[A-Za-z0-9]{40}')->name('termo.enviar');
    Route::get('certificado/{codigo}', [$p, 'certificado'])->where('codigo', '[A-Za-z0-9]{12}')->name('certificado');
    Route::get('transparencia/{codigo}', [$p, 'transparencia'])->where('codigo', '[a-z0-9]{12}')->name('transparencia');
});
