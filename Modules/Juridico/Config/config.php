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
    // Nas telas do escritório, que tem o próprio cliente e o próprio contrato de honorários.
    'aviso_escritorio' => 'A análise do caso e a orientação jurídica são do advogado. O sistema não promete resultado.',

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
    ],
    // Meio gravado quando o próprio associado escolhe no app do paciente (US-JURIDICO-011). Fica fora de `meios`
    // porque a equipe não pode registrá-lo por ele.
    'meio_app' => 'Escolha feita pelo próprio associado no app',

    // Lembrete que o app mostra antes da lista de advogados (US-JURIDICO-011).
    'aviso_app' => 'Escolher um advogado aqui é opcional. Você pode baixar o seu dossiê no Direitos e levar a qualquer advogado ou à Defensoria Pública. A lista está em ordem alfabética e não é indicação.',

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

    // Resultado do caso encerrado (US-JURIDICO-008). É só o que o relatório da associação conta.
    'resultados_caso' => [
        'deferido' => 'Deferido',
        'negado' => 'Negado',
        'outro' => 'Encerrado sem decisão',
    ],

    /*
     * Relatório para a associação (US-JURIDICO-008): só contagens por tipo de caso, sem nome, sem dado de saúde e
     * sem nada do que o advogado escreve. Contagem entre 1 e `relatorio_minimo - 1` aparece como "menos de N",
     * para que um caso raro não aponte para uma pessoa. 5 é o piso usual de supressão de célula pequena (o CMS
     * americano usa 11); com 3, numa associação pequena, "2 negados de auxílio-doença" já aponta alguém. A supressão
     * complementar é o total da coluna sumir quando alguma linha dela foi protegida (RelatorioDaAssociacao).
     */
    'relatorio_minimo' => 5,

    /*
     * Documentos que o advogado gera (US-JURIDICO-003). O texto sai do modelo com os campos preenchidos e
     * é assinado fora do sistema, no assinador ICP-Brasil de cada parte; aqui se confere o .p7s.
     */
    'modelos' => [
        'procuracao' => ['rotulo' => 'Procuração', 'versao' => '1.0', 'assinantes' => ['outorgante']],
        'contrato_honorarios' => ['rotulo' => 'Contrato de honorários', 'versao' => '1.0', 'assinantes' => ['outorgante', 'advogado']],
        // Peças (US-JURIDICO-010): chegam pré-preenchidas com o dossiê liberado; o advogado revisa, gera e assina.
        'requerimento_inss' => ['rotulo' => 'Requerimento ao INSS', 'versao' => '1.0', 'assinantes' => ['advogado']],
        'recurso_crps' => ['rotulo' => 'Recurso ao CRPS', 'versao' => '1.0', 'assinantes' => ['advogado']],
        'peticao_inicial' => ['rotulo' => 'Petição inicial', 'versao' => '1.0', 'assinantes' => ['advogado']],
        'peticao_geral' => ['rotulo' => 'Petição inicial (outras ações)', 'versao' => '1.0', 'assinantes' => ['advogado']],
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
        // CPP, arts. 798 e 798-A: dias corridos, com a mesma pausa de 20/12 a 20/01, que não vale para réu preso, Lei Maria da Penha e medida urgente.
        'criminal' => ['rotulo' => 'Criminal', 'contagem' => 'penais'],
        'criminal_sem_pausa' => ['rotulo' => 'Criminal: réu preso, Maria da Penha ou urgente', 'contagem' => 'penais_ja'],
    ],
    'feriados_nacionais' => ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'],
    // Prazo que a caixa de casos destaca como próximo.
    'dias_alerta' => 5,

    /*
     * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007), só se ele pediu no app. O advogado marca o
     * prazo como perícia, recurso ou audiência e escreve o que levar. A mensagem leva o tipo, a data e o que levar;
     * nunca a descrição do prazo nem conteúdo jurídico. Sai em cada antecedência de `aviso_dias_antes` (dias antes do
     * vencimento: 2 e a véspera), no horário abaixo, pelo número de saída da associação no módulo Whatsapp (as
     * regras de envio são as do Fisio). Um aviso por prazo e por antecedência.
     */
    'avisos_associado' => [
        'pericia' => 'Perícia',
        'recurso' => 'Recurso',
        'audiencia' => 'Audiência',
    ],
    'aviso_dias_antes' => [2, 1],
    'aviso_horario' => '09:00',

    /*
     * Exportação para a ferramenta de cálculo do advogado (US-JURIDICO-004). As duas aceitam o PDF do CNIS
     * como entrada; o pacote leva o PDF (quando o advogado o anexou), a planilha dos vínculos lidos aqui e o
     * resumo do caso, sem nenhum valor de benefício. Layout da planilha [a conferir com cada parceiro].
     */
    'destinos_exportacao' => [
        'calculo_juridico' => 'Cálculo Jurídico',
        'previdenciarista' => 'Previdenciarista',
    ],

    /*
     * Gestão do escritório (US-JURIDICO-030). Área do direito e etapa do caso; `cliente` é o que a pessoa lê no
     * link dela, sem termo jurídico.
     */
    'areas' => ['previdenciario' => 'Previdenciário', 'trabalhista' => 'Trabalhista', 'civel' => 'Cível', 'familia' => 'Família e sucessões', 'consumidor' => 'Consumidor', 'tributario' => 'Tributário', 'empresarial' => 'Empresarial', 'criminal' => 'Criminal', 'administrativo' => 'Administrativo', 'outra' => 'Outra'],
    'etapas' => [
        'analise' => ['rotulo' => 'Análise', 'cliente' => 'O escritório está estudando o seu caso.'],
        'documentos' => ['rotulo' => 'Documentos', 'cliente' => 'Estamos juntando os documentos.'],
        'inicial' => ['rotulo' => 'Preparando a peça', 'cliente' => 'Estamos escrevendo o pedido.'],
        'andamento' => ['rotulo' => 'Em andamento', 'cliente' => 'O pedido foi entregue e está sendo analisado.'],
        'audiencia' => ['rotulo' => 'Audiência ou perícia', 'cliente' => 'Há uma audiência ou perícia marcada ou por marcar.'],
        'decisao' => ['rotulo' => 'Aguardando decisão', 'cliente' => 'Falta a decisão.'],
        'recurso' => ['rotulo' => 'Recurso', 'cliente' => 'A decisão está sendo revista por outro órgão.'],
        'execucao' => ['rotulo' => 'Recebimento', 'cliente' => 'A decisão saiu e estamos cuidando do cumprimento.'],
    ],
    'compromissos' => ['audiencia' => 'Audiência', 'pericia' => 'Perícia', 'reuniao' => 'Reunião', 'diligencia' => 'Diligência', 'tarefa' => 'Tarefa'],

    // Diário de Justiça Eletrônico Nacional (consulta pública do CNJ) e DataJud. Só usados com a função ligada.
    'diario' => ['url' => 'https://comunicaapi.pje.jus.br/api/v1/comunicacao'],
    'datajud' => ['url' => 'https://api-publica.datajud.cnj.jus.br', 'chave' => null],

    /* Funções que cada escritório liga em Gestão › Funções. Nascem desligadas. */
    'funcoes' => [
        'diario' => ['grupo' => 'Processo', 'rotulo' => 'Buscar publicações pela OAB', 'ajuda' => 'Todo dia busca no Diário Eletrônico Nacional. Cada publicação fica na lista até alguém tratar.'],
        'tribunal' => ['grupo' => 'Processo', 'rotulo' => 'Buscar andamento no tribunal', 'ajuda' => 'Traz os movimentos da base pública do CNJ, sem repetir. Precisa da chave configurada.'],
        'conflito' => ['grupo' => 'Processo', 'rotulo' => 'Conferir conflito ao abrir o caso', 'ajuda' => 'No "Novo caso" da lista, avisa quando o cliente é parte contrária em outro caso. Só abre depois de alguém marcar que conferiu.'],
        'proximo_passo' => ['grupo' => 'Processo', 'rotulo' => 'Próximo passo automático', 'ajuda' => 'Ao mudar a etapa, cria as tarefas que você definiu, para quem cuida do caso.'],
        'dupla_conferencia' => ['grupo' => 'Prazo', 'rotulo' => 'Duas pessoas em cada prazo', 'ajuda' => 'O prazo só pode ser cumprido depois que outra pessoa conferir a data.'],
        'comprovante' => ['grupo' => 'Prazo', 'rotulo' => 'Exigir comprovante', 'ajuda' => 'Cumprir o prazo pede o número do protocolo ou o arquivo.'],
        'aviso_advogado' => ['grupo' => 'Prazo', 'rotulo' => 'Avisar o advogado', 'ajuda' => 'Aviso dentro do sistema, todo dia, até alguém marcar como cumprido. Vai para o substituto quando a pessoa está fora.', 'ajustes' => ['dias' => ['rotulo' => 'Dias antes', 'tipo' => 'inteiro', 'padrao' => 5, 'min' => 0, 'max' => 30]]],
        'honorarios' => ['grupo' => 'Dinheiro', 'rotulo' => 'Honorários no Financeiro', 'ajuda' => 'Contrato fixo, por mês, por êxito ou por hora. Cada parcela vira uma conta a receber, uma vez só.', 'ajustes' => ['mensal_sozinho' => ['rotulo' => 'Lançar o honorário do mês no dia 1º', 'tipo' => 'sim_nao', 'padrao' => false]]],
        'dinheiro_do_cliente' => ['grupo' => 'Dinheiro', 'rotulo' => 'Dinheiro do cliente separado', 'ajuda' => 'Guarda o que entrou para o cliente fora das contas do escritório. O caso só encerra com o saldo zerado.'],
        'aprovacao_peca' => ['grupo' => 'Peça', 'rotulo' => 'Aprovação antes de protocolar', 'ajuda' => 'Quem escreveu não aprova a própria peça.'],
        'ia_peca' => ['grupo' => 'Peça', 'rotulo' => 'Rascunho por inteligência artificial', 'ajuda' => 'Usa só andamentos, provas conferidas e o que você colar, com a fonte de cada fato. Só vale depois que um advogado aceitar. Usa o limite de respostas da empresa.'],
        'portal_cliente' => ['grupo' => 'Cliente', 'rotulo' => 'Cliente acompanha pelo link', 'ajuda' => 'Mostra a etapa em palavras simples, os próximos compromissos e o que você escreveu para ele. Nunca o andamento cru.'],
        'pre_cadastro' => ['grupo' => 'Cliente', 'rotulo' => 'Pré-cadastro pelo link', 'ajuda' => 'A pessoa conta o caso e envia documentos. Recusado, os dados e arquivos são apagados.'],
        'correspondente' => ['grupo' => 'Equipe', 'rotulo' => 'Correspondente', 'ajuda' => 'Quem faz a diligência recebe um link, entrega o relato e presta contas.'],
        'unidades' => ['grupo' => 'Equipe', 'rotulo' => 'Unidades separadas', 'ajuda' => 'Cada pessoa vê os casos da unidade dela. O gestor vê todas, menos o caso sigiloso.'],
        'parado' => ['grupo' => 'Equipe', 'rotulo' => 'Aviso de caso parado', 'ajuda' => 'Mostra no painel o caso sem andamento, etapa nova ou compromisso.', 'ajustes' => ['dias' => ['rotulo' => 'Dias parado', 'tipo' => 'inteiro', 'padrao' => 60, 'min' => 5, 'max' => 365]]],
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
     * Cálculo previdenciário próprio (US-JURIDICO-009 · decisão [W] de 2026-12-04, ADR 0489): tempo, regras da EC 103
     * e RMI estimada a partir do CNIS do caso. Ligado por decisão [W] de 2026-12-04, depois de conferir os casos de
     * referência (scripts/juridico/calculo-casos.php) e os dados oficiais em Database/Data/calculo/.
     */
    'calculo' => [
        'ligado' => true,
    ],
];
