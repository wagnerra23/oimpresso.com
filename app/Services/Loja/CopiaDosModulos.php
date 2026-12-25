<?php

declare(strict_types=1);

namespace App\Services\Loja;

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
        'contact_autorizados' => ['Pessoas autorizadas', 'contact_id', ['nome' => 'Nome', 'parentesco' => 'Parentesco', 'doc_final' => 'Final do documento', 'created_at' => 'Cadastrada em', 'deleted_at' => 'Retirada em']],
        'crm_call_logs' => ['Ligações', 'contact_id', ['start_time' => 'Quando', 'call_type' => 'Tipo', 'mobile_number' => 'Número', 'mobile_name' => 'Nome', 'duration' => 'Duração em segundos']],
        'crm_schedules' => ['Contatos marcados', 'contact_id', ['start_datetime' => 'Quando', 'title' => 'Assunto', 'schedule_type' => 'Tipo', 'status' => 'Situação']],
        'crm_proposals' => ['Propostas enviadas', 'contact_id', ['created_at' => 'Quando', 'subject' => 'Assunto', 'body' => 'Texto']],
        'crm_deals' => ['Negociações', 'contact_id', ['created_at' => 'Quando', 'titulo' => 'Título', 'stage' => 'Etapa', 'valor_estimado' => 'Valor previsto']],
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
        'fisio_patient_social' => ['Dados sociais', 'patient_id>fisio_patients', ['sexo' => 'Sexo', 'genero' => 'Gênero', 'raca_cor' => 'Raça ou cor', 'cns' => 'Cartão do SUS', 'renda_familiar' => 'Renda familiar', 'situacao_trabalho' => 'Trabalho', 'escolaridade' => 'Escolaridade', 'como_chegou' => 'Como chegou']],
        'assoc_associadas' => ['Associação', 'contact_id', ['entrou_em' => 'Entrada', 'situacao' => 'Situação', 'desligada_em' => 'Saída', 'desconto_motivo' => 'Motivo do desconto']],
        'assoc_dependentes' => ['Dependentes', 'associada_id>assoc_associadas', ['nome' => 'Nome', 'parentesco' => 'Parentesco', 'nascimento' => 'Nascimento', 'encerrado_em' => 'Encerrado em']],
        'assoc_evento_inscricoes' => ['Eventos', 'associada_id>assoc_associadas', ['created_at' => 'Inscrição', 'nome' => 'Nome', 'celular' => 'Celular', 'situacao' => 'Situação']],
        'assoc_consentimentos' => ['Autorizações na associação', 'associada_id>assoc_associadas', ['concedido_em' => 'Quando', 'finalidade' => 'Para quê', 'canal' => 'Canal', 'revoked_at' => 'Retirada em']],
        'assoc_carteirinhas' => ['Carteirinha', 'associada_id>assoc_associadas', ['created_at' => 'Pedida em', 'etapa' => 'Etapa', 'recado' => 'Recado']],
        'assoc_doadores' => ['Doações', 'contact_id', ['desde' => 'Desde', 'valor' => 'Valor', 'mensal' => 'Todo mês', 'parou_em' => 'Parou em']],
        'captacao_frequencias' => ['Presença em oficinas', 'contact_id', ['dia' => 'Dia', 'oficina' => 'Oficina', 'presente' => 'Presente']],
        'jr_casos' => ['Casos no jurídico', 'contact_id', ['created_at' => 'Aberto em', 'titulo' => 'Título', 'tipo' => 'Tipo', 'area' => 'Área', 'situacao' => 'Situação']],
        'jr_cobrancas' => ['Honorários', 'contact_id', ['descricao' => 'Descrição', 'valor' => 'Valor', 'vence_em' => 'Vencimento']],
    ];

    /** Não entra. Com texto, o LEIA-ME avisa quando há registro; nulo é controle interno, sem dado novo da pessoa. */
    public const FORA = [
        'jr_partes' => ['contact_id', 'participação em processo'], 'jr_cadastros' => ['contact_id', 'cadastro enviado ao escritório'], 'jr_barreiras' => ['contact_id', 'impedimentos registrados pelo escritório'],
        'fin_dados_bancarios' => ['contato_id', 'chave Pix para receber'], 'rb_cartoes_salvos' => ['contact_id', 'cartão salvo para cobrança'], 'fin_contratos' => ['contato_id', 'contratos'], 'comvis_contratos' => ['contato_id', 'contratos de manutenção'],
        'oficina_contratos_frota' => ['contact_id', 'contrato de frota'], 'devolucao_rmas' => ['contact_id', 'devoluções'], 'devolucaos' => ['contact_id', 'devoluções'], 'cv_ordens_producao' => ['contato_id', 'ordens de produção'], 'comvis_empenhos' => ['contato_id', 'empenhos'],
        'comvis_campanhas' => ['contato_id', 'campanhas'], 'comvis_parceiros' => ['contato_id', 'cadastro de parceiro'], 'captacao_aportes' => ['contact_id', 'apoio a projetos'], 'assoc_cadastros_pendentes' => ['contact_id', 'pedido de cadastro na associação'],
        'assoc_assembleia_confirmacoes' => ['contact_id', 'participação em assembleias'], 'assoc_assembleia_presencas' => ['contact_id', 'participação em assembleias'], 'loja_faccao_ordens' => ['contact_id', 'ordens de costura'], 'loja_franqueados' => ['contact_id', 'contrato de franquia'],
        'loja_funcionarias' => ['contact_id', 'desconto de funcionária'], 'loja_nivel_da_venda' => ['contact_id', 'nível no programa de pontos'], 'loja_chamadas' => ['contact_id', 'convites da loja'], 'fin_dda_boletos' => ['contact_id', 'boletos recebidos'],
        'estoque_com_terceiros' => ['contact_id', 'material da empresa com a pessoa'], 'estoque_de_terceiros' => ['contact_id', 'material da pessoa na empresa'], 'mfg_remessas' => ['contact_id', 'serviços encomendados'],
        'compras_contratos' => ['contact_id', 'fornecimento'], 'compras_cotacao_fornecedores' => ['contact_id', 'fornecimento'], 'compras_cotacao_links' => ['contact_id', 'fornecimento'], 'compras_cotacao_respostas' => ['contact_id', 'fornecimento'],
        'compras_entregas' => ['contact_id', 'fornecimento'], 'compras_inspecoes' => ['contact_id', 'fornecimento'], 'compras_prazo_fornecedor' => ['contact_id', 'fornecimento'], 'whatsapp_reminders' => ['contact_id', 'lembretes da equipe'],
        'clinica_atendimentos' => ['contact_id', 'prontuário de saúde'], 'clinica_historicos' => ['contact_id', 'prontuário de saúde'], 'clinica_rascunhos' => ['contact_id', 'prontuário de saúde'], 'fisio_patients' => ['contact_id', 'prontuário de saúde'],
        'np_pacientes' => ['contact_id', 'prontuário de saúde'], 'np_contribuicoes' => ['contact_id', 'prontuário de saúde'], 'np_compartilhamentos' => ['contact_id', 'prontuário de saúde'], 'np_convites_profissional' => ['contact_id', 'prontuário de saúde'], 'dfib_avaliacoes' => ['contact_id', 'prontuário de saúde'],
        'comvis_padroes_cor' => ['contato_id', null], 'comvis_regras_preco' => ['contato_id', null], 'forja_motor_regras_cliente' => ['contato_id', null], 'acesso_apagados' => ['contact_id', null], 'clinica_acessos' => ['contact_id', null], 'crm_lead_users' => ['contact_id', null],
        'crm_rfm_clientes' => ['contact_id', null], 'customer_memory' => ['contact_id', 'resumo das conversas'], 'fin_cobradores' => ['cliente_id', null], 'fin_conciliacao_regras' => ['cliente_id', null], 'fin_pausas_regua' => ['cliente_id', null],
        'fin_titulo_agrupamentos' => ['cliente_id', null], 'journal_entries' => ['contact_id', null], 'rb_bloqueios' => ['contact_id', null], 'rb_carteira_mensal' => ['contact_id', null], 'user_contact_access' => ['contact_id', null], 'whatsapp_contact_bot_overrides' => ['contact_id', null],
        'whatsapp_jana_correcoes' => ['contact_id', null], 'whatsapp_regua_envios' => ['contact_id', null],
    ];

    /** @return array<string, array{colunas: list<string>, linhas: iterable<int, list<mixed>>}> */
    public function assuntos(int $businessId, int $contactId): array
    {
        $saida = [];
        foreach (self::ENTRA as $tabela => [$assunto, $caminho, $colunas]) {
            if (! Schema::hasTable($tabela)) {
                continue;
            }
            $colunas = array_intersect_key($colunas, array_flip(Schema::getColumnListing($tabela)));
            $saida[$assunto] = ['colunas' => array_values($colunas), 'linhas' => PessoasNosModulos::daFicha(DB::table($tabela)->where($tabela.'.business_id', $businessId), $caminho, $businessId, $contactId)
                ->orderBy('id')->select(array_keys($colunas))->cursor()->map(fn ($l) => array_values((array) $l))];
        }

        return $saida;
    }

    /** O que a empresa guarda e não está na cópia, em palavras. @return list<string> */
    public function faltam(int $businessId, int $contactId): array
    {
        $faltam = [];
        foreach (self::FORA as $tabela => [$caminho, $nome]) {
            if ($nome !== null && ! in_array($nome, $faltam, true) && Schema::hasTable($tabela)
                && PessoasNosModulos::daFicha(DB::table($tabela)->where($tabela.'.business_id', $businessId), $caminho, $businessId, $contactId)->exists()) {
                $faltam[] = $nome;
            }
        }

        return $faltam;
    }
}
