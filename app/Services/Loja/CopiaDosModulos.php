<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que os módulos guardam da pessoa e entra na cópia que ela pede (UC-DPESL-03): uma planilha por assunto. O que não entra
 * está em `FORA`, com o nome que o LEIA-ME usa quando ela tem algo ali. O teste que lê o banco acusa a tabela nova que
 * ninguém classificou. O caminho até a ficha é o mesmo de {@see PessoasNosModulos}.
 */
final class CopiaDosModulos
{
    /** tabela => [assunto, caminho até a ficha, coluna => título] */
    public const ENTRA = [
        'bookings' => ['Reservas de horário', 'contact_id', ['booking_start' => 'Início', 'booking_end' => 'Fim', 'booking_status' => 'Situação', 'booking_note' => 'Observação']],
        'oficina_agendamentos' => ['Agendamentos da oficina', 'contact_id', ['inicio' => 'Início', 'status' => 'Situação', 'observacao' => 'Observação', 'motivo_cancelamento' => 'Motivo do cancelamento']],
        'service_orders' => ['Ordens de serviço', 'contact_id', ['id' => 'Número', 'entered_at' => 'Entrada', 'order_type' => 'Tipo', 'status' => 'Situação', 'delivery_address' => 'Endereço', 'mileage_at_service' => 'Quilometragem', 'notes' => 'Observação', 'completed_at' => 'Concluída em', 'delivered_at' => 'Entregue em']],
        'repair_job_sheets' => ['Ordens de conserto', 'contact_id', ['job_sheet_no' => 'Número', 'created_at' => 'Aberta em', 'serial_no' => 'Número de série', 'defects' => 'Defeito', 'product_condition' => 'Estado do aparelho', 'pick_up_on_site_addr' => 'Endereço da retirada', 'delivery_date' => 'Entrega', 'estimated_cost' => 'Valor previsto']],
        'vehicles' => ['Veículos', 'contact_id', ['plate' => 'Placa', 'secondary_plate' => 'Outra placa', 'brand' => 'Marca', 'model' => 'Modelo', 'model_year' => 'Ano', 'color' => 'Cor', 'chassis' => 'Chassi', 'renavam' => 'Renavam', 'mileage_at_entry' => 'Quilometragem', 'notes' => 'Observação']],
        'cascos_cobrados' => ['Cascos de peça', 'contact_id', ['created_at' => 'Quando', 'venda' => 'Venda', 'quantidade' => 'Quantidade', 'valor_total' => 'Valor pago', 'quantidade_devolvida' => 'Devolvidos', 'valor_devolvido' => 'Valor devolvido', 'devolver_ate' => 'Devolver até']],
        'contact_autorizados' => ['Pessoas autorizadas', 'contact_id', ['nome' => 'Nome', 'parentesco' => 'Parentesco', 'doc_final' => 'Final do documento', 'created_at' => 'Cadastrada em', 'deleted_at' => 'Retirada em']],
        'crm_call_logs' => ['Ligações', 'contact_id', ['start_time' => 'Quando', 'call_type' => 'Tipo', 'mobile_number' => 'Número', 'mobile_name' => 'Nome', 'duration' => 'Duração em segundos']],
        'crm_schedules' => ['Contatos marcados', 'contact_id', ['start_datetime' => 'Quando', 'title' => 'Assunto', 'schedule_type' => 'Tipo', 'status' => 'Situação']],
        'crm_proposals' => ['Propostas enviadas', 'contact_id', ['created_at' => 'Quando', 'subject' => 'Assunto', 'body' => 'Texto']],
        'crm_deals' => ['Negociações', 'contact_id', ['created_at' => 'Quando', 'titulo' => 'Título', 'stage' => 'Etapa', 'valor_estimado' => 'Valor previsto']],
        'crm_ofertas' => ['Propostas comerciais', 'contact_id', ['created_at' => 'Quando', 'titulo' => 'Título', 'situacao' => 'Situação', 'valida_ate' => 'Vale até', 'decidida_em' => 'Respondida em', 'decidida_por' => 'Quem respondeu']],
        'crm_fechamentos' => ['Contratos fechados', 'contact_id', ['inicio' => 'Início', 'valor_mensal' => 'Valor por mês', 'valor_unico' => 'Valor único', 'aceito_por' => 'Aceito por', 'aceito_em' => 'Aceito em']],
        'crm_implantacoes' => ['Implantações', 'contact_id', ['titulo' => 'Título', 'situacao' => 'Situação', 'inicio' => 'Início', 'prazo' => 'Prazo', 'aceita_por' => 'Aceita por']],
        'whatsapp_atendimentos' => ['Atendimentos', 'contact_id', ['aberto_em' => 'Aberto em', 'assunto' => 'Assunto', 'solucao' => 'Solução', 'resolvido_em' => 'Resolvido em']],
        'whatsapp_contratos_de_suporte' => ['Contratos de suporte', 'contact_id', ['nome' => 'Nome', 'inicio' => 'Início', 'fim' => 'Fim']],
        'whatsapp_dados_do_cliente' => ['Outros contatos dela', 'contact_id', ['rotulo' => 'O quê', 'valor' => 'Valor']],
        'rb_subscriptions' => ['Mensalidades', 'contact_id', ['status' => 'Situação', 'start_date' => 'Início', 'next_due_date' => 'Próximo vencimento', 'payment_method' => 'Forma', 'contact_phone_cached' => 'Telefone', 'canceled_at' => 'Cancelada em']],
        'rb_invoices' => ['Faturas', 'contact_id', ['numero_documento' => 'Número', 'valor' => 'Valor', 'vencimento' => 'Vencimento', 'status' => 'Situação', 'pago_em' => 'Paga em']],
        'cobrancas' => ['Boletos e Pix', 'contact_id', ['created_at' => 'Quando', 'tipo' => 'Tipo', 'descricao' => 'Descrição', 'valor_centavos' => 'Valor em centavos', 'vencimento' => 'Vencimento', 'status' => 'Situação', 'paga_em' => 'Paga em', 'payer_name' => 'Pagador', 'payer_email' => 'E-mail']],
        'rb_acordos' => ['Acordos', 'contact_id', ['created_at' => 'Quando', 'total_centavos' => 'Total em centavos', 'parcelas' => 'Parcelas', 'status' => 'Situação']],
        'fin_promessas' => ['Promessas de pagamento', 'cliente_id', ['created_at' => 'Quando', 'para' => 'Para', 'valor' => 'Valor', 'conversa' => 'Combinado']],
        'cliente_creditos' => ['Créditos', 'contact_id', ['created_at' => 'Quando', 'valor' => 'Valor', 'usado' => 'Usado', 'vence_em' => 'Vence em']],
        'vestuario_creditos_cliente' => ['Saldo de crédito', 'contact_id', ['updated_at' => 'Atualizado em', 'saldo_credito' => 'Saldo', 'expira_em' => 'Vence em']],
        'vales_presente' => ['Vales', 'contact_id', ['codigo' => 'Código', 'para' => 'Para', 'valor' => 'Valor', 'saldo' => 'Saldo', 'validade' => 'Validade']],
        'consignacao_remessas' => ['Reservas e condicionais', 'contact_id', ['numero' => 'Número', 'tipo' => 'Tipo', 'saida_em' => 'Saída', 'devolver_ate' => 'Devolver até', 'estado' => 'Situação', 'observacao' => 'Observação']],
        'loja_separacoes' => ['Separações e entregas', 'contact_id', ['created_at' => 'Quando', 'modo' => 'Modo', 'endereco' => 'Endereço', 'situacao' => 'Situação', 'recebido_por' => 'Recebido por', 'entregue_em' => 'Entregue em']],
        'loja_espera_tamanho' => ['Espera por tamanho', 'contact_id', ['created_at' => 'Quando', 'quantidade' => 'Quantidade', 'avisado_em' => 'Avisada em', 'encerrado_em' => 'Saiu da espera em']],
        'app_entregas' => ['Entregas assinadas', 'transaction_id>transactions', ['registrado_em' => 'Quando', 'recebido_por' => 'Recebido por', 'documento' => 'Documento', 'volumes' => 'Volumes']],
        'transaction_orcamento_aceites' => ['Respostas a orçamentos', 'transaction_id>transactions', ['decidido_em' => 'Quando', 'decisao' => 'Resposta', 'nome_cliente' => 'Nome', 'comentario' => 'Comentário']],
        'transaction_satisfaction_surveys' => ['Pesquisas de satisfação', 'contact_id', ['created_at' => 'Quando', 'canal' => 'Canal', 'nota' => 'Nota', 'motivo' => 'Motivo']],
        'clients_feedbacks' => ['Opiniões', 'contact_id', ['created_at' => 'Quando', 'canal' => 'Canal', 'reporter_name' => 'Nome', 'literal' => 'Texto']],
        'comvis_orcamentos' => ['Orçamentos', 'contato_id', ['numero' => 'Número', 'data_emissao' => 'Data', 'status' => 'Situação', 'total' => 'Total', 'entregar_a' => 'Entregar a', 'entregar_endereco' => 'Endereço', 'observacoes' => 'Observação']],
        'comvis_visitas' => ['Visitas técnicas', 'contato_id', ['inicio' => 'Início', 'tipo' => 'Tipo', 'endereco' => 'Endereço', 'contato_local' => 'Contato no local', 'telefone_local' => 'Telefone no local', 'status' => 'Situação']],
        'comvis_chamados' => ['Chamados', 'contato_id', ['created_at' => 'Quando', 'quem' => 'Quem', 'telefone' => 'Telefone', 'descricao' => 'Descrição', 'situacao' => 'Situação', 'solucao' => 'Solução']],
        'comvis_locais' => ['Locais atendidos', 'contato_id', ['nome' => 'Nome', 'endereco' => 'Endereço', 'cidade' => 'Cidade', 'responsavel' => 'Responsável', 'telefone' => 'Telefone']],
        'comvis_autorizados' => ['Quem autoriza', 'contato_id', ['nome' => 'Nome', 'created_at' => 'Cadastrada em']],
        'clinica_marcacoes' => ['Pedidos de consulta', 'contact_id', ['pedido_em' => 'Quando', 'nome' => 'Nome', 'celular' => 'Celular', 'canal' => 'Canal', 'resultado' => 'Resultado']],
        'clinica_consultas' => ['Consultas marcadas', 'contact_id', ['inicio' => 'Início', 'duracao_min' => 'Duração em minutos', 'situacao' => 'Situação', 'cancelada_em' => 'Cancelada em']],
        'clinica_espera' => ['Lista de espera', 'contact_id', ['created_at' => 'Quando', 'turno' => 'Turno', 'situacao' => 'Situação']],
        'clinica_responsaveis' => ['Responsáveis', 'contact_id', ['nome' => 'Nome', 'parentesco' => 'Parentesco', 'celular' => 'Celular', 'encerrado_em' => 'Encerrado em']],
        'clinica_pedidos_titular' => ['Pedidos sobre os dados', 'contact_id', ['pedido_em' => 'Quando', 'tipo' => 'Pedido', 'respondido_em' => 'Respondido em']],
        'fisio_appointments' => ['Sessões', 'patient_id>fisio_patients', ['starts_at' => 'Início', 'ends_at' => 'Fim', 'status' => 'Situação', 'cancelled_at' => 'Cancelada em', 'patient_note' => 'Recado da pessoa']],
        'assoc_associadas' => ['Associação', 'contact_id', ['entrou_em' => 'Entrada', 'situacao' => 'Situação', 'desligada_em' => 'Saída', 'desconto_motivo' => 'Motivo do desconto']],
        'assoc_dependentes' => ['Dependentes', 'associada_id>assoc_associadas', ['nome' => 'Nome', 'parentesco' => 'Parentesco', 'nascimento' => 'Nascimento', 'encerrado_em' => 'Encerrado em']],
        'assoc_evento_inscricoes' => ['Eventos', 'associada_id>assoc_associadas', ['created_at' => 'Inscrição', 'nome' => 'Nome', 'celular' => 'Celular', 'situacao' => 'Situação']],
        'assoc_consentimentos' => ['Autorizações na associação', 'associada_id>assoc_associadas', ['concedido_em' => 'Quando', 'finalidade' => 'Para quê', 'canal' => 'Canal', 'revoked_at' => 'Retirada em']],
        'assoc_carteirinhas' => ['Carteirinha', 'associada_id>assoc_associadas', ['created_at' => 'Pedida em', 'etapa' => 'Etapa', 'recado' => 'Recado']],
        'assoc_doadores' => ['Doações', 'contact_id', ['desde' => 'Desde', 'valor' => 'Valor', 'mensal' => 'Todo mês', 'parou_em' => 'Parou em']],
        'assoc_alimento_entradas' => ['Alimentos doados', 'contact_id', ['recebida_em' => 'Recebida em', 'quantidade' => 'Quantidade', 'validade' => 'Validade', 'cancelada_em' => 'Cancelada em']],
        'captacao_frequencias' => ['Presença em oficinas', 'contact_id', ['dia' => 'Dia', 'oficina' => 'Oficina', 'presente' => 'Presente']],
    ];

    public const VENDAS = ['direct_sell.view'];

    public const CONTAS = ['financeiro.contas_receber.view', 'financeiro.dashboard.view'];

    /**
     * Quem gera só leva o que abre no sistema: basta uma destas permissões, e todas veem o assunto inteiro (quem só vê o que é seu
     * não leva a cópia pela metade). Vazio é o que a própria ficha do cliente mostra. O resto vai dito no LEIA-ME.
     */
    public const QUEM = [
        'bookings' => ['crud_all_bookings'], 'oficina_agendamentos' => ['oficinaauto.service_order.view'], 'service_orders' => ['oficinaauto.service_order.view'], 'vehicles' => ['oficinaauto.vehicle.view'],
        'repair_job_sheets' => ['job_sheet.view_all'], 'contact_autorizados' => [], 'crm_call_logs' => ['crm.view_all_call_log'], 'crm_schedules' => ['crm.access_all_schedule'], 'crm_proposals' => ['crm.access_proposal'],
        'cascos_cobrados' => self::VENDAS,
        'crm_deals' => ['crm.funil.ver'], 'crm_ofertas' => ['crm.funil.ver'], 'crm_fechamentos' => ['crm.funil.ver'], 'crm_implantacoes' => ['crm.implantacao.ver'],
        'whatsapp_atendimentos' => ['whatsapp.view-all-phones'], 'whatsapp_contratos_de_suporte' => ['whatsapp.view-all-phones'], 'whatsapp_dados_do_cliente' => ['whatsapp.view-all-phones'], 'rb_subscriptions' => ['recurringbilling.access'], 'rb_invoices' => ['recurringbilling.invoices.view'], 'cobrancas' => ['paymentgateway.cobranca.viewAny', ...self::CONTAS],
        'rb_acordos' => ['recurringbilling.invoices.view'], 'fin_promessas' => self::CONTAS, 'cliente_creditos' => [], 'vestuario_creditos_cliente' => [], 'vales_presente' => self::VENDAS, 'consignacao_remessas' => self::VENDAS,
        'loja_separacoes' => self::VENDAS, 'app_entregas' => self::VENDAS, 'transaction_orcamento_aceites' => self::VENDAS, 'transaction_satisfaction_surveys' => self::VENDAS, 'clients_feedbacks' => ['whatsapp.view-all-phones'],
        'loja_espera_tamanho' => ['sell.create'],
        'comvis_orcamentos' => ['comvis.orcamento.view', 'comvis.orcamento.create'], 'comvis_visitas' => ['comvis.orcamento.create', 'comvis.os.update_status', 'comvis.os.view'],
        'comvis_chamados' => ['comvis.orcamento.create', 'comvis.os.update_status', 'comvis.os.view'], 'comvis_locais' => ['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.view'],
        'comvis_autorizados' => ['comvis.orcamento.view', 'comvis.orcamento.create'], 'clinica_marcacoes' => ['clinica.agenda'], 'clinica_consultas' => ['clinica.agenda'], 'clinica_espera' => ['clinica.agenda'],
        'clinica_responsaveis' => ['clinica.pacientes.ver'], 'clinica_pedidos_titular' => ['clinica.pacientes.ver'], 'fisio_appointments' => ['fisio.access'], 'assoc_associadas' => ['associacoes.access'],
        'assoc_dependentes' => ['associacoes.access'], 'assoc_evento_inscricoes' => ['associacoes.access'], 'assoc_consentimentos' => ['associacoes.access'], 'assoc_carteirinhas' => ['associacoes.access'],
        'assoc_doadores' => ['associacoes.access'], 'captacao_frequencias' => ['captacao.access'],
        'assoc_alimento_entradas' => ['associacoes.alimentos'],
    ];

    /** Não entra. Com texto, o LEIA-ME avisa quando há registro; nulo é controle interno, sem dado novo da pessoa. */
    public const FORA = [
        'jr_casos' => ['contact_id', 'casos no jurídico, pedidos ao advogado'], 'jr_cobrancas' => ['contact_id', 'casos no jurídico, pedidos ao advogado'], 'fisio_patient_social' => ['patient_id>fisio_patients', 'prontuário de saúde'],
        'jr_partes' => ['contact_id', 'participação em processo'], 'jr_cadastros' => ['contact_id', 'cadastro enviado ao escritório'], 'jr_barreiras' => ['contact_id', 'impedimentos registrados pelo escritório'],
        'fin_dados_bancarios' => ['contato_id', 'chave Pix para receber'], 'rb_cartoes_salvos' => ['contact_id', 'cartão salvo para cobrança'], 'fin_contratos' => ['contato_id', 'contratos'], 'comvis_contratos' => ['contato_id', 'contratos de manutenção'],
        'oficina_contratos_frota' => ['contact_id', 'contrato de frota'], 'devolucao_rmas' => ['contact_id', 'devoluções'], 'devolucaos' => ['contact_id', 'devoluções'], 'cv_ordens_producao' => ['contato_id', 'ordens de produção'], 'comvis_empenhos' => ['contato_id', 'empenhos'],
        'vendas_perdidas' => ['contact_id', 'peças que procurou e não havia'],
        'comvis_campanhas' => ['contato_id', 'campanhas'], 'comvis_parceiros' => ['contato_id', 'cadastro de parceiro'], 'captacao_aportes' => ['contact_id', 'apoio a projetos'], 'assoc_cadastros_pendentes' => ['contact_id', 'pedido de cadastro na associação'],
        'assoc_assembleia_confirmacoes' => ['contact_id', 'participação em assembleias'], 'assoc_assembleia_presencas' => ['contact_id', 'participação em assembleias'], 'loja_faccao_ordens' => ['contact_id', 'ordens de costura'], 'loja_franqueados' => ['contact_id', 'contrato de franquia'],
        'loja_funcionarias' => ['contact_id', 'desconto de funcionária'], 'loja_nivel_da_venda' => ['contact_id', 'nível no programa de pontos'], 'loja_chamadas' => ['contact_id', 'convites da loja'], 'fin_dda_boletos' => ['contact_id', 'boletos recebidos'],
        'estoque_com_terceiros' => ['contact_id', 'material da empresa com a pessoa'], 'estoque_de_terceiros' => ['contact_id', 'material da pessoa na empresa'], 'mfg_remessas' => ['contact_id', 'serviços encomendados'],
        'asset_transactions' => ['receiver_contact_id', 'bens emprestados'],
        'compras_contratos' => ['contact_id', 'fornecimento'], 'compras_cotacao_fornecedores' => ['contact_id', 'fornecimento'], 'compras_cotacao_links' => ['contact_id', 'fornecimento'], 'compras_cotacao_respostas' => ['contact_id', 'fornecimento'],
        'compras_entregas' => ['contact_id', 'fornecimento'], 'compras_inspecoes' => ['contact_id', 'fornecimento'], 'compras_prazo_fornecedor' => ['contact_id', 'fornecimento'], 'whatsapp_reminders' => ['contact_id', 'lembretes da equipe'],
        'clinica_atendimentos' => ['contact_id', 'prontuário de saúde'], 'clinica_historicos' => ['contact_id', 'prontuário de saúde'], 'clinica_rascunhos' => ['contact_id', 'prontuário de saúde'],
        'clinica_lancamentos' => ['contact_id', 'prontuário de saúde'], 'clinica_lote_avisos' => ['contact_id', 'prontuário de saúde'], 'fisio_patients' => ['contact_id', 'prontuário de saúde'],
        'np_pacientes' => ['contact_id', 'prontuário de saúde'], 'np_contribuicoes' => ['contact_id', 'prontuário de saúde'], 'np_compartilhamentos' => ['contact_id', 'prontuário de saúde'], 'np_convites_profissional' => ['contact_id', 'prontuário de saúde'], 
        'comvis_padroes_cor' => ['contato_id', null], 'comvis_regras_preco' => ['contato_id', null], 'forja_motor_regras_cliente' => ['contato_id', null], 'acesso_apagados' => ['contact_id', null], 'clinica_acessos' => ['contact_id', null], 'crm_lead_users' => ['contact_id', null],
        'crm_rfm_clientes' => ['contact_id', null], 'customer_memory' => ['contact_id', 'resumo das conversas'], 'fin_cobradores' => ['cliente_id', null], 'fin_conciliacao_regras' => ['cliente_id', null], 'fin_pausas_regua' => ['cliente_id', null],
        'fin_titulo_agrupamentos' => ['cliente_id', null], 'journal_entries' => ['contact_id', null], 'rb_bloqueios' => ['contact_id', null], 'rb_carteira_mensal' => ['contact_id', null], 'user_contact_access' => ['contact_id', null], 'whatsapp_contact_bot_overrides' => ['contact_id', null],
        'commission_rules' => ['contact_id', null], 'gestao_custos_cliente' => ['contact_id', null], 'gestao_horas' => ['contact_id', null], 'whatsapp_apontamentos' => ['contact_id', null],
        'estoque_prazo_do_cliente' => ['contact_id', null], 'estoque_caixa_liberacoes' => ['contact_id', null],
        'whatsapp_jana_correcoes' => ['contact_id', null], 'whatsapp_regua_envios' => ['contact_id', null],
    ];

    /** @param list<string> $permissoes */
    public static function pode(User $quem, array $permissoes): bool
    {
        return $permissoes === [] || $quem->canAny($permissoes);
    }

    /** @return array<string, array{colunas: list<string>, linhas: iterable<int, list<mixed>>}> */
    public function assuntos(int $businessId, int $contactId, User $quem): array
    {
        $saida = [];
        foreach (self::ENTRA as $tabela => [$assunto, $caminho, $colunas]) {
            if (! Schema::hasTable($tabela) || ! self::pode($quem, self::QUEM[$tabela])) {
                continue;
            }
            $colunas = array_intersect_key($colunas, array_flip(Schema::getColumnListing($tabela)));
            $saida[$assunto] = ['colunas' => array_values($colunas), 'linhas' => PessoasNosModulos::daFicha(DB::table($tabela)->where($tabela.'.business_id', $businessId), $caminho, $businessId, $contactId)
                ->orderBy('id')->select(array_keys($colunas))->cursor()->map(fn ($l) => array_values((array) $l))];
        }

        return $saida;
    }

    /** `FORA` e o que o próprio módulo declara, quando só ele pode citar a tabela. @return array<string, array{0: string, 1: string|null}> */
    public static function fora(): array
    {
        return self::FORA + (array) config('dados_da_pessoa.fora_da_copia', []);
    }

    /** O que a empresa guarda e não está na cópia, em palavras. @return list<string> */
    public function faltam(int $businessId, int $contactId, User $quem): array
    {
        $faltam = [];
        $semAcesso = array_filter(self::ENTRA, fn (string $tabela) => ! self::pode($quem, self::QUEM[$tabela]), ARRAY_FILTER_USE_KEY);
        foreach (self::fora() + array_map(fn (array $e) => [$e[1], mb_strtolower($e[0])], $semAcesso) as $tabela => [$caminho, $nome]) {
            if ($nome !== null && ! in_array($nome, $faltam, true) && Schema::hasTable($tabela)
                && PessoasNosModulos::daFicha(DB::table($tabela)->where($tabela.'.business_id', $businessId), $caminho, $businessId, $contactId)->exists()) {
                $faltam[] = $nome;
            }
        }

        return $faltam;
    }
}
