<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Acesso\PlanoDaEmpresa;
use App\Services\VivaFibro\SituacaoAssinatura;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fim do teste ou inadimplência = só leitura (C1-07 · ADR 0476 D3).
 *
 * GET/HEAD/OPTIONS passam sempre: ver e exportar nunca param. Escrita de usuário de uma empresa
 * VivaFibro em `somente_leitura` volta 403 com o aviso. Passam também: sair, trocar a própria
 * senha, o profissional trocar de associação, o superadmin (suporte) e a ESCRITA CLÍNICA
 * ({@see self::CLINICAS}). Um teste-trava confere que todo nome/padrão casa com rota registrada. Empresa sem
 * assinatura VivaFibro não é afetada.
 *
 * Regra do dono (inegociável): cobrança nunca bloqueia o prontuário — ver o prontuário, registrar
 * atendimento, anexar exames, ajustar o plano de cuidado, emitir e assinar documento clínico e
 * agendar/desmarcar/marcar o atendimento na agenda nunca param; cadastros, financeiro e configurações
 * param em só leitura.
 */
class SomenteLeituraSemAssinatura
{
    public const PLANO_VENCIDO = 'O plano da empresa venceu e o sistema está em somente leitura. Você continua vendo e exportando tudo; renove em Minha assinatura para voltar a gravar.';

    /**
     * Escritas que continuam liberadas (nome de rota; curinga só dentro do recurso): sair da conta, trocar a senha e o profissional que
     * atende em várias associações trocar de associação (LinhaCuidado, ADR 0472) — senão ele ficaria
     * preso na empresa sem pagamento e não chegaria ao prontuário das outras.
     */
    private const LIBERADAS = ['logout', 'user.updatePassword', 'password.update', 'password.email', 'profissional.empresas.entrar',
        // provar que é a pessoa (código, senha vencida, senha de novo), cuidar do próprio segundo fator e trocar de empresa:
        // sem isso ela não chega nem ao prontuário
        'acesso.passo.*', 'acesso.senha.confirmar', 'perfil.fator.*', 'minhas-empresas.entrar',
        // proteção do paciente nunca para: a associação retira a autorização LGPD de um associado
        'associacoes.associadas.consentimentos.revogar',
        // idem no Jurídico: o associado retira a autorização dada ao advogado
        'juridico.autorizacoes.revogar',
        // renovar/conferir o registro no conselho do profissional (sem ele não escreve nem assina)
        'linha-cuidado.profissionais.registros.*',
        // sair de um estudo é revogação do participante
        'fisio.pesquisa.participantes.saida',
        // revogar o convite que o paciente deu a um profissional (NucleoPaciente)
        'nucleopaciente.convites.revogar',
        // exportação que usa POST (só gera o arquivo ou guarda a preferência do lote): exportar nunca para
        'fisio.fiscal.lote-receita-saude', 'nfe-brasil.emissoes.lote.xml', 'nfe-brasil.emissoes.lote.danfe', 'sells.bulk-export',
        // cálculo, simulação e prévia que usam POST e não gravam nada
        'direitos.simulador.calcular', 'associacoes.associados.importar.previa', 'comvis.api.calcular', 'producao.aproveitamento.simular',
        'vestuario.remarcacao.previa', 'sells.icms-st', 'notification-templates.previa',
        'nfe-brasil.*naturezas.conferir', 'nfe-brasil.*import.preview',
        // bater o ponto e dar ciência no espelho são do trabalhador: a mensalidade da empresa não impede
        'ponto.api.marcar', 'ponto.mobile.marcar', 'ponto.api.espelho.ciencia', 'ponto.mobile.espelho.ciencia'];

    /**
     * Escrita clínica (prontuário, evolução, registro, laudo, SOAP, adendo, plano) que NUNCA para por
     * cobrança. Lista fechada por NOME de rota (Modules/<M>/Routes/web.php), com curinga só dentro do
     * recurso clínico. Lista: ver o prontuário, registrar atendimento, anexar exames, ajustar o plano de cuidado, emitir e assinar documento clínico e agendar/desmarcar/marcar o atendimento na agenda nunca param; cadastros, financeiro e configurações param em só leitura.
     * Fica de fora, de propósito: cadastro de paciente/profissional, bloqueio de
     * horário, lista de espera e configurações da agenda, modelos de documento, pacotes/financeiro/
     * fiscal, biblioteca, portal e envio por WhatsApp.
     */
    private const CLINICAS = [
        // Fisio: registro de atendimento (append-only), laudo BPS, avaliação, medicamentos e plano de exercícios
        'fisio.pacientes.registros.*', 'fisio.pacientes.laudos-bps.store', 'fisio.laudos-bps.*',
        'fisio.pacientes.questionarios.store', 'fisio.pacientes.questionarios.pedidos.*', 'fisio.pacientes.progressao.store',
        'fisio.pacientes.medicamentos.store', 'fisio.medicamentos.*',
        'fisio.pacientes.programas.store', 'fisio.programas.update', 'fisio.programas.itens.*', 'fisio.programas.protocolo',
        // Fisio: emitir documento clínico (atestado, receituário, comparecimento…) e o certificado de quem
        // assina (sem ele não assina); agendar, desmarcar e marcar o atendimento (confirmado/chegou/em
        // atendimento/realizado/faltou) na agenda
        'fisio.pacientes.documentos-clinica.store', 'fisio.recepcao.comparecimento.store', 'fisio.meu-certificado.store',
        'fisio.agenda.atendimentos.store', 'fisio.agenda.atendimentos.cancelar', 'fisio.agenda.atendimentos.status',
        // Fisio: anexar exame/documento ao paciente e aceitar/recusar o que o paciente mandou (tirar do
        // prontuário, transcrição por IA e sua configuração ficam de fora)
        'fisio.pacientes.documentos.*', 'fisio.documentos.aceitar', 'fisio.documentos.recusar',
        // Medicina: SOAP, adendo, alergias, medicamentos em uso e escores
        'medicina.registros.*', 'medicina.alergias.*', 'medicina.medicamentos.*', 'medicina.escores.*',
        // Nutrição: registro e antropometria
        'nutricao.registros.*', 'nutricao.antropometria.*',
        // Psicologia: registro e evolução; revogar autorização é proteção do paciente (dar autorização nova, não)
        'psicologia.registros.*', 'psicologia.evolucoes.*', 'psicologia.autorizacoes.revogar',
        // Serviço Social: laudo (seções, conclusão, assinatura) e documentos/sigilo do caso
        'servico-social.laudos.store', 'servico-social.secoes.*', 'servico-social.conclusao.*',
        'servico-social.documentos.*', 'servico-social.sigiloso.*',
        // Terapia Ocupacional: registro, instrumentos, plano de pacing e termo de telessaúde
        'terapiaocupacional.registros.*', 'terapiaocupacional.instrumentos.*', 'terapiaocupacional.pacing.cota.store',
        'terapiaocupacional.termo.store',
        // Educação Física: passagem de cuidado, prescrição e ajuste de dose
        'educacaofisica.passagens.store', 'educacaofisica.prescricoes.*', 'educacaofisica.ajustes.*',
        // DiagnosticoFibro: avaliação, conferência, registro, assinatura e encerramento (cadastro de médico fica de fora)
        'dfib.avaliacoes.store', 'dfib.conferir', 'dfib.registrar', 'dfib.assinar', 'dfib.encerrar',
        // LinhaCuidado: assinatura ICP-Brasil de documento clínico (Nutrição, Medicina, Serviço Social), metas e
        // criação e ajuste do plano de cuidado (vínculos de profissional ficam de fora)
        'assinaturas.assinar', 'linha-cuidado.store', 'linha-cuidado.metas.*', 'linha-cuidado.plano.update',
        // equipe do plano de cuidado: entrar, sair, coordenar (só o vínculo ao plano; não cria usuário nem empresa)
        'linha-cuidado.equipe.*',
        // Clinica: registrar e aceitar atendimento
        'clinica.atendimentos.store', 'clinica.atendimentos.aceitar',
        // Clínica: bloquear lote recolhido, anotar dose, perda e temperatura (cadastro, entrada e contagem ficam de fora)
        'clinica.gestao.lotes.recolher', 'clinica.gestao.controlados.usar', 'clinica.gestao.controlados.perda', 'clinica.gestao.vacinas.aplicar', 'clinica.gestao.vacinas.leitura',
        // NucleoPaciente: aceitar/recusar o que o paciente enviou ao profissional
        'nucleopaciente.recebimentos.*',
    ];

    /** Endereços antigos que gravam por GET: ativar, duplicar, tirar anexo, marcar prato pronto. São gravação do mesmo jeito. */
    public const GRAVAM_POR_GET = ['contacts/update-status/*', 'products/activate/*', 'delete-media/*', 'sells/duplicate/*', 'toggle-subscription/*',
        'selling-price-group/activate-deactivate/*', 'discount/activate/*', 'account/activate/*', 'account/delete-account-transaction/*',
        'business-location/activate-deactivate/*', 'stock-adjustments/remove-expired-stock/*', 'repair/delete-media/*', 'modules/kitchen/mark-as-cooked/*',
        'modules/orders/mark-as-served/*', 'modules/orders/mark-line-order-as-served/*', 'sells/convert-to-draft/*', 'sells/convert-to-proforma/*',
        'sells/copy-quotation/*', 'revert-sale-import/*', 'barcodes/set_default/*', 'invoice-schemes/set_default/*', 'account/close/*',
        'pause-resume-service-staff-timer/*', 'mark-as-available/*', 'crm/lead/*/convert', 'crm/lead/*/post-life-stage', 'crm/*/send-campaign-notification'];

    /** No aplicativo: sair, aviso lido, agenda do paciente, preferência de menu, conta que não grava e consulta de pagamento. */
    private const DO_APLICATIVO = ['app.sair', 'app.notificacoes.*', 'app.agendamentos.*', 'app.perfil-menu.update', 'app.orcamentos.calcular', 'app.pagamentos.consultar'];

    public function __construct(private readonly SituacaoAssinatura $situacao, private readonly ?PlanoDaEmpresa $plano = null) {}

    /** `$so = 'plano'`: na API vale só o plano do ERP; a situação da VivaFibro é das telas dela. */
    public function handle(Request $request, Closure $next, string $so = ''): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && ! $request->is(...self::GRAVAM_POR_GET)) {
            return $next($request);
        }
        $user = $request->user();
        if ($user === null || $request->routeIs(...self::LIBERADAS, ...self::CLINICAS, ...self::DO_APLICATIVO)) {
            return $next($request);
        }
        // Na API a regra vem primeiro: desligada, o pedido segue sem consultar permissão nem banco.
        if ($so === 'plano' && ! $this->plano?->somenteLeitura((int) $user->business_id)) {
            return $next($request);
        }
        // O usuário central do programa de mesa atende todas as empresas; o plano da dele não é o de quem ele atende.
        // E o programa instalado segue também com o usuário da empresa, como em `ModuloDoPlano`: parar no meio deixa os dois lados diferentes.
        if ($user->can('superadmin') || $so === 'plano' && ($request->routeIs('connector.delphi.*') || in_array((int) $user->getAuthIdentifier(), array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true))) {
            return $next($request);
        }
        $empresa = (int) (($request->hasSession() ? $request->session()->get('user.business_id') : null) ?: $user->business_id);
        $daVivaFibro = $so !== 'plano' && $this->situacao->somenteLeitura($empresa);
        // Plano do ERP vencido, com a regra ligada pela plataforma: renovar segue possível.
        if (! $daVivaFibro && ($request->is('subscription', 'subscription/*') || ! $this->plano?->somenteLeitura($empresa))) {
            return $next($request);
        }

        $aviso = $daVivaFibro ? $this->situacao->aviso($empresa) : self::PLANO_VENCIDO;
        // Visita Inertia: volta para a tela com o aviso no flash de erro (o toast da casca mostra).
        if ($request->header('X-Inertia')) {
            return redirect()->back(303)->with('status', ['success' => 0, 'msg' => $aviso]);
        }
        $corpo = ['message' => $aviso, 'bloqueio' => SituacaoAssinatura::SOMENTE_LEITURA];

        return $request->expectsJson() ? response()->json($corpo, 403) : response($aviso, 403);
    }
}
