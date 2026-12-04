<?php

/*
 * Parâmetros do Modules/Juridico (ADR 0461 · lote J1).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `juridico_module` do
 * superadmin + permissões `juridico.access` (advogado) e `juridico.autorizar` (equipe que registra a
 * escolha do associado). Pacote desligado por padrão.
 *
 * Regras da OAB que mandam no desenho (Lei 8.906/94 art. 1º II, Provimento 205/2021, TED OAB/SP 2025):
 * o sistema não sugere advogado, não ranqueia, não vende indicação e não divide honorário. Quem escolhe é
 * o associado. Nenhum texto promete resultado.
 */
return [
    'name' => 'Juridico',

    // Aviso que acompanha a caixa de casos, os documentos gerados e a exportação.
    'aviso_oab' => 'A análise do caso e a orientação jurídica são do advogado. O sistema não indica advogado, não avalia profissionais, não promete resultado e não trata de honorários: isso é combinado entre o associado e o advogado escolhido por ele.',

    // Finalidade gravada em toda autorização (LGPD art. 7º I e art. 11 II a: consentimento específico).
    'finalidade' => 'Análise e condução, pelo advogado escolhido, do pedido de benefício ou da ação ligada à fibromialgia.',

    /*
     * O que o associado pode liberar ao advogado, parte por parte (US-JURIDICO-002). Nada além do que for
     * marcado aparece no caso. O dossiê e os documentos são do Direitos; o laudo conjunto é do ServicoSocial;
     * o CNIS é o extrato que o próprio associado entrega e o advogado importa aqui.
     */
    'escopos' => [
        'dossie' => 'Pedidos acompanhados no dossiê (Direitos)',
        'documentos' => 'Documentos gerados no dossiê (Direitos)',
        'laudo_conjunto' => 'Laudo conjunto concluído (ServicoSocial)',
        'cnis' => 'Extrato do CNIS (vínculos e tempo de contribuição)',
    ],

    // Como o associado manifestou a escolha. O termo fica com a associação; aqui fica o registro.
    'meios' => [
        'termo_assinado' => 'Termo de autorização assinado pelo associado',
        'assinatura_digital' => 'Termo assinado digitalmente pelo associado',
        // US-JURIDICO-011: o próprio associado escolheu e confirmou no app do paciente, sem intermediário. Só o app
        // grava este meio; a tela da equipe não o oferece (AutorizacoesController).
        'app' => 'Escolha feita pelo próprio associado no app',
    ],

    // Texto fixo da tela do associado no app (US-JURIDICO-011). A associação não indica advogado (OAB).
    'aviso_app' => 'Você pode levar o seu dossiê a qualquer advogado. A associação não indica advogado.',

    // Tipo de caso (o benefício ou a ação). A conta do VALOR do benefício é da ferramenta de cálculo do advogado.
    'tipos_caso' => [
        'aposentadoria_pcd' => 'Aposentadoria da pessoa com deficiência (LC 142)',
        'beneficio_incapacidade' => 'Benefício por incapacidade',
        'bpc' => 'BPC/LOAS',
        'revisao' => 'Revisão de benefício',
        'outro' => 'Outro',
    ],

    /*
     * Modo escritório (AdvPerícia, lote J2 · ADR 0468). Pacote próprio `juridico_escritorio`, desligado por padrão.
     * O benefício pretendido do caso do escritório; o tipo do caso (acima) segue valendo para os dois modos.
     */
    'beneficios_alvo' => [
        'aposentadoria_pcd' => 'Aposentadoria da pessoa com deficiência (LC 142)',
        'auxilio_incapacidade' => 'Auxílio por incapacidade temporária',
        'aposentadoria_incapacidade' => 'Aposentadoria por incapacidade permanente',
        'bpc' => 'BPC/LOAS da pessoa com deficiência',
    ],

    // Modelos de quesito que valem para cada benefício pretendido (US-JURIDICO-017). A completude do dossiê conta só
    // os quesitos destes modelos. Sem modelo cadastrado, o painel mostra o vazio em vez de uma porcentagem.
    'quesitos_por_beneficio' => [
        'auxilio_incapacidade' => ['incapacidade'],
        'aposentadoria_incapacidade' => ['incapacidade'],
        'aposentadoria_pcd' => ['pcd'],
        'bpc' => ['pcd', 'bpc'],
    ],

    // Forças da ligação prova → quesito na matriz (US-JURIDICO-017). `falta` desfaz a ligação sem apagar a linha.
    'forcas_prova' => [
        'forte' => 'Prova forte',
        'parcial' => 'Prova parcial',
        'falta' => 'Sem prova',
    ],

    // Benefício pretendido → tipo do caso (o tipo é o mesmo catálogo do J1).
    'tipo_por_beneficio' => [
        'auxilio_incapacidade' => 'beneficio_incapacidade',
        'aposentadoria_incapacidade' => 'beneficio_incapacidade',
        'aposentadoria_pcd' => 'aposentadoria_pcd',
        'bpc' => 'bpc',
    ],

    // Tipo de prova do caso do escritório (US-JURIDICO-016).
    'tipos_prova' => [
        'diario' => 'Diário de dor e função',
        'escala' => 'Escala (FIQR e outras)',
        'laudo' => 'Laudo médico',
        'atestado' => 'Atestado',
        'exame' => 'Exame',
        'receita' => 'Receita',
        'relatorio' => 'Relatório de outro profissional',
        'cnis' => 'Extrato do CNIS',
        'processo' => 'Documento do processo',
        'outro' => 'Outro',
    ],

    'situacoes_caso' => [
        'novo' => 'Novo',
        'em_andamento' => 'Em andamento',
        'encerrado' => 'Encerrado',
    ],

    // Resultado do caso, gravado só quando o advogado o encerra (US-JURIDICO-008). Aberto, fica nulo.
    'resultados_caso' => [
        'deferido' => 'Deferido',
        'negado' => 'Negado',
        'sem_resultado' => 'Sem resultado',
    ],

    /*
     * Relatório para a associação (US-JURIDICO-008): só contagens por tipo de caso × situação. Contagem entre 1 e
     * `minimo_publicavel - 1` sai como "menos de 5"; quando só uma célula da linha foi suprimida e o total da linha é
     * publicado, a segunda menor célula não-zero também é ocultada, para ninguém deduzir a pequena por subtração
     * (supressão complementar, como fazem as tabelas agregadas de saúde).
     */
    'relatorio' => [
        'minimo_publicavel' => 5,
    ],

    /*
     * Documentos que o advogado gera (US-JURIDICO-003). O texto sai do modelo com os campos preenchidos e
     * é assinado fora do sistema, no assinador ICP-Brasil de cada parte; aqui se confere o .p7s.
     */
    'modelos' => [
        'procuracao' => ['rotulo' => 'Procuração', 'versao' => '1.0', 'assinantes' => ['outorgante']],
        'contrato_honorarios' => ['rotulo' => 'Contrato de honorários', 'versao' => '1.0', 'assinantes' => ['outorgante', 'advogado']],
    ],

    /*
     * Prazos (US-JURIDICO-005). Processual: dias úteis (CPC art. 219), exclui o dia do começo e inclui o do
     * vencimento (art. 224). Administrativo: dias corridos (Lei 9.784/99 art. 66). Nos dois, vencimento em dia
     * sem expediente passa para o próximo dia útil. Só os feriados nacionais fixos estão aqui: feriado local,
     * ponto facultativo e suspensão de prazo o advogado confere no tribunal ou no órgão.
     */
    'contagens' => [
        'uteis' => 'Dias úteis',
        'corridos' => 'Dias corridos',
    ],
    'tipos_prazo' => [
        'processual' => ['rotulo' => 'Processual', 'contagem' => 'uteis'],
        'administrativo' => ['rotulo' => 'Administrativo', 'contagem' => 'corridos'],
    ],
    'feriados_nacionais' => ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'],
    // Prazo que a caixa de casos destaca como próximo.
    'dias_alerta' => 5,

    /*
     * Exportação para a ferramenta de cálculo do advogado (US-JURIDICO-004). As duas aceitam o PDF do CNIS
     * como entrada; o pacote leva o PDF (quando o advogado o anexou), a planilha dos vínculos lidos aqui e o
     * resumo do caso, sem nenhum valor de benefício. Layout da planilha [a conferir com cada parceiro].
     */
    'destinos_exportacao' => [
        'calculo_juridico' => 'Cálculo Jurídico',
        'previdenciarista' => 'Previdenciarista',
    ],

    // Onde fica o PDF do CNIS que o advogado anexa (disco privado).
    'disco' => 'local',
    'pasta_cnis' => 'juridico/cnis',
    // Arquivos das provas do caso do escritório (US-JURIDICO-016): disco privado, pasta por empresa e caso.
    'pasta_provas' => 'juridico/provas',
    'prova_max_kb' => 20480,
    'cnis_max_kb' => 5120,

    /*
     * Leitura das provas por OCR/IA (US-JURIDICO-016). O resultado é rascunho até o advogado conferir e nunca
     * entra no dossiê sem conferência. Ligada por decisão [W] em 2026-12-03: o arquivo da prova (dado de saúde)
     * só vai a provedor listado em `provedores_sem_treino` — mesma lista do Fisio e do ServicoSocial.
     */
    'ocr' => [
        'ligado' => true,
        'provider' => null,
        'model' => null,
        'provedores_sem_treino' => ['anthropic', 'openai'],
        'max_paginas' => 10,
    ],

    /*
     * Sugestão da IA na matriz prova × quesito (US-JURIDICO-017): rascunho até o advogado aceitar.
     * Ligada por decisão [W] em 2026-12-03; a IA recebe só título, tipo e data das provas.
     */
    'ia_sugestao_matriz' => true,
    // Envia também o texto lido da prova (dado de saúde), só de prova que o advogado já conferiu. Ligado por decisão [W]
    // em 2026-12-03.
    'ia_sugestao_envia_texto' => true,

    /*
     * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007). Desligado por padrão: ligar manda WhatsApp a
     * pessoas reais. Mesmo ligado, só sai se o associado pediu (jr_autorizacoes.avisos_whatsapp) e o advogado marcou
     * o prazo para avisar. O texto leva só a data, o que levar e o nome da associação — nada jurídico.
     */
    'avisos' => [
        'ligado' => (bool) env('JURIDICO_AVISOS_LIGADO', false),
    ],
];
