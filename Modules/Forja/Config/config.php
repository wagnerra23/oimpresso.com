<?php

return [
    'name'           => 'Forja',
    'module_version' => '0.1',

    /*
    | Project default — quando o BoardController não recebe filtro `project=`,
    | usa este `key` (lookup em mcp_jira_projects). Wagner trabalha
    | majoritariamente no projeto COPI (Copiloto). Mude pra null pra mostrar
    | tasks de todos os projetos.
    */
    'default_project_key' => env('PROJECTMGMT_DEFAULT_PROJECT', 'COPI'),

    /*
    | Workflow default exibido nas colunas do Kanban. ADR 0070 define ENUM
    | em mcp_tasks.status; este array controla a ORDEM e quais colunas
    | aparecem (cancelled é oculto por default — filtra-se no Backlog).
    */
    'kanban_columns' => [
        'backlog',
        'todo',
        'doing',
        'review',
        'done',
    ],

    /*
    | Motor de decisão (ADR 0496) — fase 1, ciclo do caixa. Números de partida
    | marcados como estimativa no desenho; ajustáveis aqui sem deploy de código.
    */
    'motor' => [
        'controle_percent'      => 10,     // % dos casos que o motor NÃO trata (grupo de controle)
        'limiar_minimo'         => 2000.0, // aviso na hora: o maior entre este valor...
        'limiar_percent'        => 0.03,   // ...e 3% do faturamento dos últimos 30 dias
        'max_imediatos_dia'     => 2,
        'top_resumo'            => 3,
        // Resumo da manhã: a IA só reescreve o texto da regra se ligado, e todo número
        // dela tem de estar no texto da regra (ADR 0496 item 6). Desligado por padrão.
        'resumo_ia'             => false,
        // Conversa com o dono: LIGADA (aprovada pelo Wagner em 2026-12-12). A IA só reescreve a
        // resposta já montada por regra, com os mesmos números (número a mais = fica a da regra);
        // não recebe a pergunta, não decide e não envia. Sem chave do provedor de IA configurada
        // (ou com copiloto.dry_run), fica a resposta da regra (redigido_por = regra).
        'conversa_ia'           => true,
        // Leitor de respostas: a IA só escolhe um dos rótulos fixos. Desligado por padrão.
        'leitor_ia'             => false,
        // Envio a cliente final (ADR 0497, aceita em 2026-12-12): a chave GERAL está ligada,
        // mas nada sai sem a chave da EMPRESA (`forja_motor_politicas.envio_cliente`, desligada
        // por padrão, o dono liga na tela) e sem o recibo do dono com o hash do texto exato que
        // ele viu (ou a regra de envio do dono, ADR 0498). Desligar aqui para tudo de uma vez.
        // Não há chave de ambiente de propósito: mudar é mudança de código revisada.
        'envio_cliente'         => true,
        // Só estas ações podem mandar mensagem ao cliente. Ação fora da lista nunca envia,
        // mesmo aprovada e com as duas chaves ligadas (a tarefa fecha só com a mensagem pronta).
        'envio_cliente_acoes'   => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        // Rascunho para qualquer pessoa (US-FORJA-014, onda B): a mensagem que o dono aprovou no cartão
        // para FORNECEDOR, FUNCIONÁRIO ou PARCEIRO. Chave GERAL de emergência, ligada; quem decide é a
        // chave da EMPRESA por tipo de destinatário (`forja_motor_politicas.envio_fornecedor`,
        // `envio_funcionario`, `envio_parceiro`), todas desligadas por padrão, separadas da do cliente.
        // Nada sai sem o recibo do dono com o hash do texto exato que ele viu. Sem env de propósito.
        'envio_pessoas'         => true,
        // Regra de envio do dono (ADR 0498) e degrau "faz e me avisa": chave geral de emergência.
        // false = nada é aprovado sozinho, e todo cartão volta a esperar a aprovação do dono.
        'envio_por_regra'       => true,
        'regra_envio_min_titulos_pagos' => 3,  // padrão e mínimo da regra de envio (ADR 0498)
        // Desfazer nos primeiros minutos (onda B): a aprovação do dono de uma ação que sai da empresa
        // (mensagem ao cliente) espera N minutos antes de o executor rodar; nesse tempo o dono desfaz
        // e o cartão volta para decidir. 0 = sem janela; nunca acima de 60. Ação interna não espera.
        'desfazer_minutos'      => 5,
        // Degraus de confiança (onda B): depois de N aprovações seguidas do dono sem editar e sem
        // recusar, a tela SUGERE subir o degrau daquele tipo de tarefa. Nunca sobe sozinho.
        'degrau_sugestao_aprovacoes' => 10,
        // "Já falei com ele" (na recusa ou na conversa, onda C): o motor não propõe nada que mande
        // algo a essa pessoa por N dias. É o padrão; o dono escolhe outro na memória do gerente.
        'silencio_ja_falei_dias' => 7,
        // "Cedo demais" na recusa (onda C): cada recusa assim nos últimos N dias tira uma fatia da
        // chance daquele tipo de cartão naquela faixa, nunca abaixo do piso (nunca zera). Fica fora
        // dos pesos medidos e do grupo de controle.
        'cedo_demais_dias'  => 90,
        'cedo_demais_queda' => 0.15,
        'cedo_demais_piso'  => 0.5,
        // O mesmo cartão recusado com "cedo demais" não volta enquanto estiver na mesma faixa de
        // atraso (até N dias): o "mais tarde" do dono é a próxima faixa.
        'cedo_demais_adia_dias' => 30,
        'envio_intervalo_horas' => 48,   // nunca abaixo de 24 entre mensagens ao mesmo cliente
        'envio_horario'         => ['dias' => [1, 2, 3, 4, 5], 'de' => '08:00', 'ate' => '18:00'],
        // Avisos ao DONO no WhatsApp dele (US-FORJA-014), pelo canal de WhatsApp da própria empresa:
        // resumo da manhã na hora que o dono escolhe e check-in de 3 em 3 horas só com cartão urgente
        // novo, com o link assinado da tela do celular. Vai só ao dono (`business.owner_id`), nunca a
        // cliente. QUEM DECIDE é a chave da EMPRESA (`forja_motor_politicas.resumo_whatsapp`, desligada
        // por padrão; o dono liga em /forja/motor, "Avisos no meu WhatsApp", e escolhe a hora em
        // `hora_resumo`). Esta aqui é só a chave geral de emergência: false = nenhum aviso sai de
        // nenhuma empresa. Sem módulo Whatsapp, o padrão só registra no log (SoRegistraAvisoAoUsuario).
        // Sem env de propósito (config cacheada lê env como null): mudar é mudança de código revisada.
        'aviso_dono_celular'    => true,
        // Mesma ideia para o aviso da Jana ao dono no app (D17), sem Firebase (ADR 0428): vira notificação no
        // sino e na tela do app. Sem chave por empresa: vale com o motor ligado. Só emergência.
        'aviso_dono_app'        => true,
        // Check-in: dias (ISO, 1 = segunda) e faixa de horas no fuso da EMPRESA (`business.time_zone`).
        'aviso_dono_horario'    => ['dias' => [1, 2, 3, 4, 5, 6, 7], 'de' => '09:00', 'ate' => '22:00'],
        'aviso_dono_checkin_horas' => 3,   // um check-in por bloco de N horas a partir de `de`
        // O resumo da manhã ainda sai até N horas depois da hora escolhida (rodada perdida, canal caído).
        'aviso_dono_resumo_janela_horas' => 3,
        // Horas que o dono pode escolher para o resumo (de 30 em 30 min), no fuso da empresa.
        'aviso_dono_resumo_de'  => '06:00',
        'aviso_dono_resumo_ate' => '11:30',
        // Pedido de link novo pelo WhatsApp (mensagem que não é código, resumo nem pergunta): no máximo
        // 1 a cada N minutos.
        'aviso_dono_resposta_minutos' => 2,
        // Código curto do cartão no WhatsApp do dono (US-FORJA-014): o dono responde, do celular dele, o
        // código que o cartão mostra ("ABC4") para aprovar, ou "desfaz ABC4" para desfazer na janela de
        // desfazer. Vale só para aquele cartão, uma vez, por N minutos (padrão 30, de 5 a 120), e só
        // enquanto o texto do cartão for o mesmo de quando o código foi mostrado. Cobrança e pagamento
        // NUNCA se aprovam por código: a resposta manda o link assinado. Só vale com "Avisos no meu
        // WhatsApp" ligado na empresa. `codigo_whatsapp` é a chave geral de emergência (false = nenhum
        // código aparece nem é aceito). Depois de N códigos errados seguidos, por M minutos só pelo link.
        'codigo_whatsapp'              => true,
        'codigo_whatsapp_minutos'      => 30,
        'codigo_whatsapp_erros'        => 5,
        'codigo_whatsapp_bloqueio_minutos' => 15,
        // Validade do link da tela do celular (rota assinada), em horas: de 1 a 24.
        'celular_link_horas'    => 12,
        // Gerente de gabinete (US-FORJA-014, onda B): tarefas do gerente, lembretes, rotinas e vigias
        // criados pelo dono na conversa (comando forja:motor:gerente, de 15 em 15 min). Sem env de
        // propósito: false = o gerente não cria nem dispara nada em nenhuma empresa.
        'gerente_ligado'           => true,
        // Vigias só medem e avisam nesta faixa do dia (fuso America/Sao_Paulo).
        'gerente_vigia_horario'    => ['de' => '07:00', 'ate' => '22:00'],
        // "Cobra todos os vencidos": no máximo N cartões por tarefa (os maiores valores primeiro).
        'gerente_limite_cobrancas' => 20,
        // Quantos dias o gerente acompanha pagamento (cobrança) ou estoque (reposição) depois de aprovado.
        'gerente_acompanhar_dias'  => 14,
        // Aviso de lembrete, rotina ou vigia que ninguém marcou fecha sozinho depois de N dias.
        'gerente_aviso_dias'       => 7,
        // Tarefas feitas ficam N dias na tela.
        'gerente_feito_dias'       => 7,
        // Lembretes, rotinas e vigias por empresa (ativos, pausados e esperando escolha).
        'gerente_max_rotinas'      => 50,
        // Trabalho longo em segundo plano (US-FORJA-017, onda C): o dono pede um levantamento e o
        // gerente faz sozinho num job na fila, só com ferramentas de leitura da própria empresa.
        // IA: o mesmo caminho do redator da conversa (laravel/ai, openai gpt-4o-mini), só com chave
        // configurada e fora do modo de ensaio; false = só os assuntos que a regra sabe planejar.
        'trabalho_longo_ia'                       => true,
        // Teto de gasto com IA por empresa por dia, em US$ (conservador). Bateu → o trabalho para com o motivo.
        'trabalho_longo_teto_dia_usd'             => 0.50,
        // Custo que se reserva antes de cada chamada (o teto não é furado por uma chamada a mais).
        'trabalho_longo_custo_estimado_usd'       => 0.02,
        // Preço do modelo para estimar o custo pelos tokens (US$ por milhão de tokens).
        'trabalho_longo_preco_entrada_usd_milhao' => 0.15,
        'trabalho_longo_preco_saida_usd_milhao'   => 0.60,
        // Limites por trabalho: leituras de dados (passos) e tempo, contado do primeiro passo.
        'trabalho_longo_max_passos'               => 6,
        'trabalho_longo_max_minutos'              => 10,
        // Trabalhos longos abertos ao mesmo tempo por empresa, e cartões de proposta por trabalho.
        'trabalho_longo_max_abertos'              => 3,
        'trabalho_longo_max_cartoes'              => 10,
        // Fila do job (com worker próprio no Kernel: a `default` está atrás de um gate).
        'trabalho_longo_fila'                     => 'forja-motor',
        'avisar_atraso_os_dias_nova_data' => 2,
        // Onda D · ações das antigas revisões (UC-MOTOR-320 a 329): dias de prorrogação pedidos ao
        // fornecedor no furo de caixa; margem mínima da proposta de preço do produto (a do orçamento
        // vem da regra da fonte); tamanho da lista de ligação das vendas do mês.
        'pedir_prorrogacao_dias'          => 15,
        'margem_minima'                   => 0.20,
        'lista_ligacao_max'               => 10,
        // Onda C · e-mail e agenda do dono (US-FORJA-018): o gerente LÊ o Gmail/Google Agenda ou o
        // Outlook/calendário do dono, por OAuth, só com escopos de leitura. Desligado em cada empresa
        // até o administrador configurar `services.google`/`services.microsoft` e o dono clicar em
        // Conectar. Esta é só a chave geral de emergência: false = nenhuma conta é lida nem conectada.
        'email_agenda_ligado'           => true,
        'email_dias_guardar'            => 14,  // remetente, assunto e data de cada e-mail somem depois disso
        'email_dias_uteis_sem_resposta' => 1,   // e-mail de contato sem resposta há MAIS que isso vira cartão
        'email_max_por_rodada'          => 50,  // mensagens lidas por conta em cada rodada de 15 min
        'email_timeout_segundos'        => 10,  // cada chamada ao provedor; fora do ar não trava a rodada
        'compromisso_aviso_minutos'     => 60,  // "compromisso próximo": começa dentro destes minutos
        // Onda D, parte 3 · seis fontes novas (a empresa inteira). Os fatos de outro módulo chegam pelo
        // contrato `SinaisDoModulo`; sem o módulo, a fonte fica vazia. Nenhuma delas manda nada: só revisa.
        'pagar_sem_saldo_dias'         => 7,    // contas a pagar que vencem de hoje até hoje + N dias
        'pagar_sem_saldo_max'          => 10,   // cartões por ciclo, as maiores faltas primeiro
        'conciliar_dias'               => 5,    // lançamento do extrato sem conciliar há N dias ou mais
        'conciliar_sucesso'            => 0.8,  // rendeu = esta parte dos lançamentos do cartão conciliada
        'insatisfeito_dias'            => 30,   // nota baixa respondida nos últimos N dias
        'whatsapp_horas_sem_resposta'  => 4,    // conversa de contato sem resposta há N horas ou mais
        'negocio_parado_dias'          => 14,   // negócio do funil sem mexer há N dias ou mais
        'negocio_parado_max'           => 20,   // cartões por ciclo, os de maior valor ponderado primeiro
        'compra_dias_atraso'           => 1,    // pedido de compra com a data prometida N dias para trás
        // Aprendizado entre empresas: só somas por ação, com ao menos N empresas (k-anonimato),
        // entrando como k pseudo-observações no prior da chance (ADR 0496 item 5).
        'pesos_globais_min_empresas' => 5,
        'pesos_globais_peso'         => 4,
        'expira_dias'           => 7,      // proposta sem decisão vira `expirada`
        'janela_resultado_dias' => 14,     // quando medir se a cobrança rendeu
        'sucesso_min_percent'   => 0.5,    // rendeu = recuperou ao menos metade do valor em jogo
        'minutos_cobranca'      => 3,      // minutos do dono para aprovar uma cobrança
        'risco_cobranca'        => 0.1,
        // Previsão de atraso por cliente (PrevisaoDeAtraso): histórico de pagamento de 12 meses
        // da própria empresa, puxado para a média da empresa com peso de k títulos.
        'previsao_atraso_k'             => 4,
        'previsao_atraso_min_titulos'   => 3,   // abaixo disso: "sem histórico", vale a média da empresa
        'previsao_atraso_limiar'        => 0.6, // lembrar antes do vencimento a partir desta chance de atraso
        'previsao_atraso_dias_a_frente' => 5,   // títulos que vencem de hoje até hoje + N dias

        // Onda D, parte 4 (US-FORJA-014): fontes de produção, instalação, nota recebida e ponto.
        // O fato mora no módulo dono (SinaisDoModulo); aqui só os números de cada regra.
        'dias_cobrar_aprovacao_arte'       => 2,    // arte enviada ao cliente sem resposta há N dias
        'janela_cobrar_aprovacao_arte'     => 7,
        'dias_cobrar_aprovacao_oficina'    => 3,    // orçamento da oficina sem resposta há N dias (como orcamento_dias_parado)
        'janela_cobrar_aprovacao_oficina'  => 7,
        'janela_confirmar_instalacao'      => 7,
        'dias_revisar_refugo'              => 7,    // refugo lançado nos últimos N dias
        'base_dias_revisar_refugo'         => 90,   // o "normal" da empresa: refugo ÷ quantidade nestes N dias
        'limite_revisar_refugo_percent'    => 10,   // cartão a partir do maior entre este % ...
        'fator_revisar_refugo'             => 2,    // ... e N vezes o normal da empresa
        'janela_revisar_refugo'            => 14,
        'dias_manifestar_nota_recebida'    => 15,   // nota de fornecedor com prazo de manifestar em até N dias
        'janela_manifestar_nota_recebida'  => 15,
        'sucesso_manifestar_nota_recebida' => 0.5,  // rendeu = ao menos metade das notas manifestadas
        'dias_ajustar_ponto'               => 1,    // divergência de ponto dos últimos N dias (até ontem)
        'janela_ajustar_ponto'             => 7,
        'dias_programar_ferias'            => 60,   // férias cujo prazo para dar acaba em até N dias
        'janela_programar_ferias'          => 30,
        // Pedidos de pessoas esperando decisão (intercorrência, marcação do celular, licença): só avisa.
        'dias_decidir_pessoas'             => 60,   // pedido mais velho que N dias não vira cartão
        'janela_decidir_pessoas'           => 7,

        // Objetivos que rodam quando a política da empresa não escolhe (null = todos).
        'objetivos_ligados' => ['caixa', 'vendas', 'entrega', 'margem', 'fiscal'],

        // Catálogo de fontes, na ordem de desempate. Classe ausente é ignorada.
        // Cada fonte = um tipo de ação (FonteDeTarefas). Nenhuma envia nada: só propõe (ADR 0497).
        'fontes' => [
            // Caixa
            \Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte::class,      // cobrar_cliente
            \Modules\Forja\Services\Motor\Fontes\TituloGrandeVencendoFonte::class,  // lembrar_titulo_grande
            \Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte::class,        // lembrar_antes_vencimento
            \Modules\Forja\Services\Motor\Fontes\FuroDeCaixaFonte::class,           // revisar_furo_caixa
            \Modules\Forja\Services\Motor\Fontes\ContaAPagarSemSaldoFonte::class,   // pagar_conta_vencendo (onda D: sinal do Financeiro)
            \Modules\Forja\Services\Motor\Fontes\ExtratoSemConciliarFonte::class,   // conciliar_extrato (onda D: sinal do Financeiro)
            \Modules\Forja\Services\Motor\Fontes\PagamentoEsperandoAprovacaoFonte::class, // aprovar_pagamento (etapa 5: contrato do Financeiro)
            \Modules\Forja\Services\Motor\Fontes\BoletoDaMensalidadeFonte::class,  // resolver_boleto_mensalidade (sinal do RecurringBilling)
            // Vendas
            \Modules\Forja\Services\Motor\Fontes\OrcamentoParadoFonte::class,       // lembrar_orcamento
            \Modules\Forja\Services\Motor\Fontes\OrcamentoOficinaEsperandoFonte::class, // cobrar_aprovacao_oficina (sinal da OficinaAuto)
            \Modules\Forja\Services\Motor\Fontes\ClienteParadoFonte::class,         // reativar_cliente
            \Modules\Forja\Services\Motor\Fontes\VendasAbaixoDaMetaFonte::class,    // revisar_vendas_mes
            \Modules\Forja\Services\Motor\Fontes\EmailSemRespostaFonte::class,      // responder_email (onda C: e-mail e agenda)
            \Modules\Forja\Services\Motor\Fontes\ClienteInsatisfeitoFonte::class,   // atender_cliente_insatisfeito (onda D: pesquisa da entrega)
            \Modules\Forja\Services\Motor\Fontes\WhatsappSemRespostaFonte::class,   // responder_whatsapp (onda D: sinal do Whatsapp)
            \Modules\Forja\Services\Motor\Fontes\NegocioParadoFonte::class,         // retomar_negocio (onda D: sinal do Crm)
            // Entrega
            \Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte::class,            // avisar_atraso_os
            \Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte::class,         // repor_estoque
            \Modules\Forja\Services\Motor\Fontes\CompraAtrasadaFonte::class,        // cobrar_fornecedor_atraso (onda D: pedido de compra)
            \Modules\Forja\Services\Motor\Fontes\ArteEsperandoAprovacaoFonte::class, // cobrar_aprovacao_arte (onda D)
            \Modules\Forja\Services\Motor\Fontes\InstalacaoEmRiscoFonte::class,     // confirmar_instalacao (onda D)
            \Modules\Forja\Services\Motor\Fontes\PontoComDivergenciaFonte::class,   // ajustar_ponto (onda D)
            \Modules\Forja\Services\Motor\Fontes\FeriasVencendoFonte::class,        // programar_ferias (onda D)
            \Modules\Forja\Services\Motor\Fontes\IntercorrenciaPendenteFonte::class, // decidir_intercorrencia (só avisa)
            \Modules\Forja\Services\Motor\Fontes\MarcacaoForaDoLocalFonte::class,   // decidir_marcacao_celular (só avisa)
            \Modules\Forja\Services\Motor\Fontes\LicencaPendenteFonte::class,       // decidir_licenca (só avisa)
            // Margem
            \Modules\Forja\Services\Motor\Fontes\MargemOrcamentoFonte::class,       // revisar_margem_orcamento
            \Modules\Forja\Services\Motor\Fontes\MargemProdutoFonte::class,         // revisar_preco_produto
            \Modules\Forja\Services\Motor\Fontes\RefugoAcimaDoNormalFonte::class,   // revisar_refugo (onda D)
            // Fiscal
            \Modules\Forja\Services\Motor\Fontes\CertificadoVencendoFonte::class,   // renovar_certificado
            \Modules\Forja\Services\Motor\Fontes\NfeRejeitadaFonte::class,          // corrigir_nfe_rejeitada
            \Modules\Forja\Services\Motor\Fontes\MensalidadeSemNfseFonte::class,    // emitir_nfse_mensalidade (sinal do RecurringBilling)
            \Modules\Forja\Services\Motor\Fontes\NotaSemManifestacaoFonte::class,   // manifestar_nota_recebida (onda D, só propõe)
        ],

        // Regras de conflito: ação => ações que, no mesmo assunto, a derrubam.
        'conflitos' => [
            'reativar_cliente'      => ['cobrar_cliente'],         // não reativar quem está sendo cobrado
            'lembrar_titulo_grande' => ['cobrar_cliente'],         // quem já deve vencido entra na cobrança
            'lembrar_antes_vencimento' => ['cobrar_cliente', 'lembrar_titulo_grande'], // um cartão por cliente
            'lembrar_orcamento'     => ['revisar_margem_orcamento'], // revisar o preço antes de insistir
            // Onda D: não insistir num negócio com quem está sendo cobrado ou acabou de dar nota baixa.
            'retomar_negocio'       => ['cobrar_cliente', 'atender_cliente_insatisfeito'],
        ],

        // Ciclo de eventos (a cada 15 min, 07h–20h): só ações com prazo curto.
        // Onda C: `responder_email` também, para o cartão aparecer no dia útil seguinte sem esperar as 05:30.
        // Onda D: `responder_whatsapp` também (o prazo é em horas).
        'acoes_eventos' => ['corrigir_nfe_rejeitada', 'avisar_atraso_os', 'lembrar_titulo_grande', 'lembrar_antes_vencimento', 'responder_email', 'responder_whatsapp'],
    ],
];
