<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * Todo arquivo que manda mensagem (WhatsApp, SMS ou e-mail) está classificado aqui: ou passa pela
 * trava do envio automático a cliente, ou diz por que fica fora ([W] 2026-12-23).
 *
 * Arquivo novo que manda mensagem e não está na lista REPROVA: sem isto, um aviso novo a cliente
 * nasceria por fora da trava sem ninguém ver. Se o envio é automático e vai a cliente, chame
 * `TravaDeEnvioAoCliente::permite()` antes de mandar e ponha o arquivo como TRAVA.
 */
const PONTO_TRAVA = 'TRAVA';

const PONTOS_DE_ENVIO = [
    // ── Automático a cliente: pergunta à trava ──
    'Modules/Arquivos/Jobs/AvisarTitularJob.php' => PONTO_TRAVA,
    'Modules/Crm/Http/Controllers/CampaignController.php' => PONTO_TRAVA,
    'Modules/Crm/Services/CampaignService.php' => PONTO_TRAVA,
    'Modules/Financeiro/Jobs/ReguaCobrancaJob.php' => PONTO_TRAVA,
    'Modules/Financeiro/Services/EnvioDeCobrancaAoCliente.php' => PONTO_TRAVA,
    'Modules/Whatsapp/Jobs/EnviarItemBroadcastJob.php' => PONTO_TRAVA,
    'Modules/Whatsapp/Jobs/NotificarClienteCancelamentoJob.php' => PONTO_TRAVA,
    'Modules/Whatsapp/Services/Atendimento/EnvioAutomatico.php' => PONTO_TRAVA,
    'Modules/Whatsapp/Services/Atendimento/RotinaDoAtendimento.php' => PONTO_TRAVA,
    'Modules/Whatsapp/Services/BotMenu/MenuDeAtendimento.php' => PONTO_TRAVA,
    'app/Console/Commands/AutoSendPaymentReminder.php' => PONTO_TRAVA,
    'app/Jobs/PesquisaSatisfacaoEntregaJob.php' => PONTO_TRAVA,
    'app/Utils/NotificationUtil.php' => PONTO_TRAVA,

    // ── A trava está um passo antes ou depois ──
    'Modules/Whatsapp/Jobs/DespacharMensagemDoSistemaJob.php' => PONTO_TRAVA,
    'Modules/Crm/Console/SendScheduleNotification.php' => 'a trava está em ScheduleNotification::via (login de cliente)',
    'Modules/Superadmin/Console/SubscriptionExpiryAlert.php' => 'a trava está em SendSubscriptionExpiryAlert::via',

    // ── Exceções do [W]: saúde, e o link da oficina ──
    'Modules/Fisio/Jobs/CobrarAvaliacaoDoEstudoJob.php' => 'exceção [W]: saúde',
    'Modules/Fisio/Jobs/EnviarConfirmacaoConsultaJob.php' => 'exceção [W]: saúde',
    'Modules/Fisio/Jobs/EnviarLembreteDiarioJob.php' => 'exceção [W]: saúde',
    'Modules/TerapiaOcupacional/Services/Pacing/DiarioDePacing.php' => 'exceção [W]: saúde',
    'Modules/OficinaAuto/Jobs/EnviarLinkAprovacaoWhatsappJob.php' => 'exceção [W]: link com PIN da oficina',

    // ── Nota fiscal ──
    'Modules/NFSe/Jobs/EnviarNfseAoTomadorJob.php' => 'nota fiscal',
    'Modules/NfeBrasil/Listeners/EnviarDanfeNFCePorEmail.php' => 'nota fiscal',
    'Modules/NfeBrasil/Listeners/EnviarDanfePorEmail.php' => 'nota fiscal',
    'Modules/NfeBrasil/Services/PacoteXmlContadorService.php' => 'nota fiscal, ao contador',
    'Modules/NfeBrasil/Http/Controllers/RevisaoContadorLinkController.php' => 'uma pessoa manda, ao contador',
    'Modules/NfeBrasil/Services/Tributacao/EnvioAoContador.php' => 'uma pessoa manda, ao contador da empresa dela',
    'app/Http/Controllers/NfeController.php' => 'nota fiscal, uma pessoa manda',
    'app/Services/EnviarXmlController.php' => 'nota fiscal, uma pessoa manda',

    // ── Uma pessoa manda ──
    'Modules/Crm/Http/Controllers/ProposalController.php' => 'uma pessoa manda',
    'Modules/Financeiro/Jobs/ConvidarContadorJob.php' => 'uma pessoa manda (convite de acesso ao contador)',
    'Modules/Fisio/Jobs/EnviarDocumentoWhatsappJob.php' => 'uma pessoa manda (botão)',
    'Modules/Fisio/Jobs/EnviarProgramaWhatsappJob.php' => 'uma pessoa manda (botão)',
    'Modules/NucleoPaciente/Support/ConvitesProfissionais.php' => 'uma pessoa manda (o paciente convida)',
    'Modules/Repair/Utils/RepairUtil.php' => 'uma pessoa manda (marca SMS ou e-mail na OS)',
    'Modules/Superadmin/Http/Controllers/CommunicatorController.php' => 'uma pessoa manda',
    'Modules/Whatsapp/Http/Controllers/Admin/InboxController.php' => 'uma pessoa manda (atendimento)',
    'Modules/Whatsapp/Http/Controllers/Api/AppAtendimentoController.php' => 'uma pessoa manda (atendimento)',
    'Modules/Whatsapp/Http/Controllers/Admin/ConversaAtendimentoController.php' => 'uma pessoa manda (de novo o que falhou)',
    'Modules/Whatsapp/Jobs/SendMediaJob.php' => 'uma pessoa manda (atendimento)',
    'Modules/Whatsapp/Services/Macros/MacroExecutor.php' => 'uma pessoa manda (atendimento)',
    'app/Http/Controllers/PessoasPorPlanilhaController.php' => 'uma pessoa manda (convite de acesso à própria equipe)',
    'app/Http/Controllers/BusinessController.php' => 'uma pessoa manda (teste da configuração)',
    'app/Http/Controllers/ContactController.php' => 'uma pessoa manda (extrato)',
    'app/Http/Controllers/NotificationController.php' => 'uma pessoa manda',
    'app/Http/Controllers/NotificationTemplateController.php' => 'uma pessoa manda (teste do modelo)',

    // ── Senha, conta e assinatura do próprio oimpresso ──
    'Modules/Connector/Http/Controllers/Api/UserController.php' => 'senha',
    'app/Services/Acesso/HistoricoDeEntradas.php' => 'conta: a própria pessoa é avisada de entrada em lugar novo (desligado por empresa)',
    'Modules/Superadmin/Http/Controllers/BusinessController.php' => 'senha',
    'Modules/Superadmin/Http/Controllers/DataController.php' => 'conta nova: aviso interno e boas-vindas a quem se cadastrou',
    'Modules/Superadmin/Http/Controllers/SubscriptionController.php' => 'aviso interno',
    'Modules/Superadmin/Http/Controllers/BaseController.php' => 'aviso interno',
    'Modules/Connector/Http/Controllers/Api/BusinessController.php' => 'aviso interno',

    // ── Dono, equipe e monitoramento ──
    'Modules/AssetManagement/Utils/AssetUtil.php' => 'equipe',
    'Modules/Cms/Services/CmsLeadService.php' => 'equipe (contato novo do site)',
    'Modules/ComunicacaoVisual/Console/Commands/AvisosDoDiaCommand.php' => 'equipe (só o sino)',
    'Modules/Essentials/Http/Controllers/DocumentShareController.php' => 'equipe',
    'Modules/Essentials/Http/Controllers/EssentialsLeaveController.php' => 'equipe',
    'Modules/Essentials/Http/Controllers/EssentialsMessageController.php' => 'equipe',
    'Modules/Essentials/Http/Controllers/PayrollController.php' => 'equipe',
    'Modules/Essentials/Http/Controllers/ToDoController.php' => 'equipe',
    'Modules/Essentials/Services/TarefasNaProducao.php' => 'equipe',
    'Modules/Essentials/Services/TodoService.php' => 'equipe',
    'Modules/Financeiro/Services/Rotinas/AvisoDoDia.php' => 'equipe (só o sino, para a pessoa escolhida)',
    'Modules/Fiscal/Console/Commands/CertHealthCheckCommand.php' => 'dono (certificado vencendo)',
    'Modules/Fisio/Services/CheckinDoPortal.php' => 'equipe (sinal de alerta)',
    'Modules/Fisio/Services/PreAnamneseDoPortal.php' => 'equipe (sinal de alerta)',
    'Modules/Jana/Console/Commands/JanaWeeklyDigestCommand.php' => 'dono',
    'Modules/Jana/Listeners/NotificarDesvioListener.php' => 'equipe',
    'Modules/Jana/Services/IaFora/AvisoDaIaFora.php' => 'equipe',
    'Modules/Juridico/Services/Escritorio/PrazosDoEscritorio.php' => 'equipe (só o sino do advogado)',
    'Modules/Spreadsheet/Http/Controllers/SpreadsheetController.php' => 'equipe',
    'app/Jobs/Acesso/GerarCopiaDosDados.php' => 'equipe (só o sino, para quem pediu a cópia)',
    'app/Listeners/AvisaFalhaDaCopia.php' => 'equipe da plataforma (só o sino)',
    'app/Services/Loja/AvisosDaLoja.php' => 'equipe (sino interno, chave da loja)',
    'Modules/Woocommerce/Console/WooCommerceSyncOrder.php' => 'dono',

    // ── Encanamento: quem chama já está na lista ──
    'Modules/Whatsapp/Services/Drivers/WhatsmeowDriver.php' => 'encanamento',
    'Modules/Whatsapp/Services/Inbox/EnvioDeTextoNoCanal.php' => 'encanamento',
];

/** Contrato que a própria trava cobre: só pode ser chamado com exceção declarada ou sem ela. */
const EXCECOES_PELO_CONTRATO = [
    'Modules/Associacoes/Services/AvisosDoAssociado.php',
    'Modules/Direitos/Services/AcompanhamentoDePedido.php',
    'Modules/Financeiro/Services/EnvioDeCobrancaAoCliente.php',
    'Modules/Juridico/Services/AvisosDePrazo.php',
    'Modules/NucleoPaciente/Jobs/EnviarLembretesDoAppJob.php',
    'Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php',
];

/** @return array<string, string> caminho => código sem comentário */
function fontesDeProducao(): array
{
    static $fontes = null;
    if ($fontes !== null) {
        return $fontes;
    }
    $raiz = dirname(__DIR__, 3);
    $fontes = [];
    foreach (Finder::create()->files()->name('*.php')->in([$raiz.'/app', $raiz.'/Modules'])->exclude('Tests')->notPath('#(^|/)Tests/#') as $f) {
        $fontes[str_replace('\\', '/', substr($f->getPathname(), strlen($raiz) + 1))] = $f->getContents();
    }

    return $fontes;
}

function codigoSemComentario(string $fonte): string
{
    $saida = '';
    foreach (token_get_all($fonte) as $t) {
        $saida .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $t[1]) : $t;
    }

    return $saida;
}

it('todo arquivo que manda mensagem está classificado, e nenhum da lista sobrou', function () {
    $envia = '#Mail::(to|raw|send|html|queue|later)\(|Notification::(route|send|sendNow)\(|->notify(Now)?\(new|->sendSms\('
        .'|SendWhatsappMessageJob::dispatch|\$jobWhatsapp::dispatch|/chat/send/|(envio|NoCanal::class\))->despachar\(|/instances/\{\$instanceId\}/(text|media|interactive)#';
    $achados = [];
    foreach (fontesDeProducao() as $caminho => $fonte) {
        if (preg_match($envia, $fonte) === 1 && preg_match($envia, codigoSemComentario($fonte)) === 1) {
            $achados[] = $caminho;
        }
    }
    sort($achados);

    expect(array_values(array_diff($achados, array_keys(PONTOS_DE_ENVIO))))->toBe([], 'manda mensagem e não está classificado')
        ->and(array_values(array_diff(array_keys(PONTOS_DE_ENVIO), $achados)))->toBe([], 'está na lista e não manda mais');
});

it('quem está como TRAVA pergunta à trava antes de mandar', function () {
    $fontes = fontesDeProducao();
    $pontos = array_keys(PONTOS_DE_ENVIO, PONTO_TRAVA, true);
    array_push($pontos, 'Modules/Whatsapp/Services/Notify/NotificadorClienteWhatsapp.php',
        'Modules/Crm/Notifications/ScheduleNotification.php', 'Modules/Superadmin/Notifications/SendSubscriptionExpiryAlert.php');

    foreach ($pontos as $caminho) {
        expect(preg_match('/TravaDeEnvioAoCliente::class\)->permite(Todos)?\(/', codigoSemComentario($fontes[$caminho] ?? '')))->toBe(1, $caminho);
    }
});

it('só as exceções escolhidas pelo [W] e a 2ª via pedida na tela saem da trava', function () {
    $fora = [];
    foreach (fontesDeProducao() as $caminho => $fonte) {
        if ($caminho !== 'app/Services/Envio/TravaDeEnvioAoCliente.php' && str_contains($fonte, '->foraDaTrava(')) {
            $fora[] = $caminho;
        }
    }
    sort($fora);

    expect($fora)->toBe(EXCECOES_PELO_CONTRATO);
});
