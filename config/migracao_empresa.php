<?php

declare(strict_types=1);

/*
 * Regras de `empresa:migrar` (mover os dados de uma empresa do grupo para outra).
 *
 * Tabela com `business_id` que não aparece aqui VAI, mantendo o id. A rotina se recusa a gravar quando acha
 * algo que estas regras não resolvem (gatilho que proíbe UPDATE, chave única repetida, chave primária composta).
 * Os nomes aceitam `*` no fim.
 */
return [
    // Desligada: sem esta chave só a prévia (leitura) roda. Ligar em produção exige o sim do [W].
    'ligada' => (bool) env('MIGRACAO_EMPRESA_LIGADA', false),

    'ficam' => [
        // Plataforma e papel de dona do sistema.
        'subscriptions', 'roles', 'reference_counts', 'advisor_business_access', 'support_access_logs', 'usabilidade_eventos',
        'mcp_*', 'forja_*', 'acesso_*', 'app_idempotencia', 'app_menu_preferencias', 'ai_usage_log', 'aiassistance_history',
        'jana_business_profile', 'jana_memoria_metricas', 'jana_cache_semantico',
        'jana_negative_cache', 'dashboard_configurations', '_bkp_*', 'empresa_migra*', 'plano_adicionais',
        // Fila de trabalhos: cada um leva a empresa dentro dele, e a fila anda durante a migração.
        'jobs',
        // A base de conhecimento é espelho de mcp_memory_documents, que fica: ir sem ela deixaria cada texto sem a origem.
        'kb_*',
        // Só inclusão: mudar a empresa seria alterar a prova.
        'arquivos_audit_log', 'fin_trilha', 'mkt_webhook_log', 'pcp_apontamentos', 'pcp_eventos', 'pcp_romaneio*',
        'estoque_fechamentos',
        // Liga/desliga por empresa: refeito à mão no destino. A trilha encadeada depende desta tabela.
        'fin_recursos', 'crm_recursos', 'crm_vendas_ajustes', 'comvis_recursos', 'empresa_funcoes', 'fsm_modelos_empresa',
        // Envio com hora marcada: indo junto, uma mensagem antiga poderia sair para o cliente em nome do destino.
        'whatsapp_mensagens_agendadas',
        // Saúde, direitos e associações: o prontuário não muda de empresa, então o módulo fica inteiro.
        'assoc_*', 'captacao_*', 'clinica_*', 'dfib_*', 'dr_*', 'ef_*', 'fisio_*', 'jr_*', 'lc_*', 'med_*', 'np_*', 'nut_*',
        'psi_*', 'ss_*', 'to_*', 'vivafibro_*',
        // Ponto: marcação e competência fechada são imutáveis (Portaria 671/2021).
        'ponto_*',
    ],

    // Chave única repetida: a linha do destino vale e a da origem fica na origem.
    'colisao_fica' => [
        'nfse_provider_configs', 'nfe_dfe_nsu_state', 'nfe_cte_nsu_state', 'nfe_contadores', 'nfe_aliquotas_simples', 'nfe_operacoes_fiscais', 'payment_gateway_credentials',
        'jana_assuntos', 'jana_metas', 'consulta_os_empresas', 'vestuario_settings', 'fin_contabil_contas',
    ],

    // Chave única repetida: a linha do destino continua e recebe estes campos da origem.
    'colisao_herda' => [
        // O resto (emissão automática, contingência, e-mail da nota) segue o destino, para a mudança não ligar nada sozinha.
        'nfe_business_configs' => ['regime', 'reforma_tributaria_modo', 'tributacao_default'],
        // As duas filas padrão nascem sozinhas quando alguém abre a Caixa Unificada, então apagar no destino não resolve.
        // A conversa guarda o apelido (slug), que é o mesmo nas duas.
        'whatsapp_queues' => ['label', 'hue', 'sla_minutes', 'dist', 'trigger_tags', 'members', 'regras', 'sort_order'],
    ],

    // Chave única repetida: quem apontava para a linha da origem passa a apontar para a do destino.
    'colisao_funde' => ['rb_plans', 'fin_planos_conta'],

    // Chave única repetida em número de documento antigo: a linha vai com um sufixo.
    'colisao_sufixo' => ['rb_invoices' => 'numero_documento'],

    // Colunas que apontam para outra tabela sem chave estrangeira no banco: [tabela => [coluna => tabela apontada]].
    'vinculos' => [
        'fin_titulos' => ['cliente_id' => 'contacts'],
        'fin_titulo_lembretes' => ['titulo_id' => 'fin_titulos'],
        'payment_gateway_credentials' => ['conta_bancaria_id' => 'accounts'],
        'cobrancas' => ['payment_gateway_credential_id' => 'payment_gateway_credentials'],
        'fin_pausas_regua' => ['cliente_id' => 'contacts'],
        'conversations' => ['contact_id' => 'contacts', 'channel_id' => 'channels'],
        'messages' => ['conversation_id' => 'conversations'],
        'whatsapp_messages' => ['conversation_id' => 'whatsapp_conversations'],
    ],

    // Colunas com outro nome que também guardam contacts.id, além de *contact_id, *contato_id e *cliente_id.
    'colunas_de_contato' => ['fornecedor_id', 'supplier_id', 'customer_id', 'destinatario_id', 'remetente_id'],

    // Cliente que está nas duas: fica o da origem, com o histórico. Destes campos vale o do destino, que é o da cobrança.
    // `legacy_id` do destino é o CPF/CNPJ: é por ele que a carga do Delphi e a conferência de mensalidades acham o cliente.
    'cliente_prevalece_destino' => [
        'legacy_id', 'cpf_cnpj', 'tax_number', 'email', 'email_billing', 'mobile', 'canal_cobranca', 'contact_status', 'cobrar_custo_boleto',
        'rua', 'numero', 'bairro', 'cep', 'zip_code', 'city', 'state', 'city_id', 'address_line_1', 'address_line_2',
    ],
    // Destes, o do destino só completa o que falta: um "não quero receber" da origem nunca é trocado.
    'cliente_completa' => ['email_consent', 'consent_updated_at', 'whatsapp_consent', 'whatsapp_opt_in_at', 'is_customer'],
];
