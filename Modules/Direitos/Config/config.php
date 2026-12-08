<?php

/*
 * Parâmetros do Modules/Direitos (ADR 0461 · lote D1).
 *
 * Nada aqui liga o premium para empresa alguma: habilitação é SÓ pelo pacote `direitos_module` do
 * superadmin + permissão `direitos.access` do papel. Pacote desligado por padrão. O guia e o checklist
 * são gratuitos e públicos (/meus-direitos/guia), sem dado pessoal guardado.
 */
return [
    'name' => 'Direitos',

    // Aviso que acompanha TODO texto do módulo (guia, checklist, documento gerado, simulador e WhatsApp).
    'aviso_educativo' => 'Conteúdo educativo. Não é parecer jurídico, não substitui advogado nem a Defensoria Pública e não garante resultado: quem decide é o órgão (INSS, FCEE, município) e, se for o caso, a Justiça.',

    // Pedidos acompanhados no dossiê (US-DIREITOS-006). tipo => [rótulo, órgão].
    'tipos_pedido' => [
        'avaliacao_biopsicossocial' => ['rotulo' => 'Avaliação biopsicossocial', 'orgao' => 'UBS / SUS'],
        'cipf' => ['rotulo' => 'Carteira da pessoa com fibromialgia (CIPF)', 'orgao' => 'FCEE'],
        'beneficio_incapacidade' => ['rotulo' => 'Benefício por incapacidade', 'orgao' => 'INSS'],
        'aposentadoria_incapacidade' => ['rotulo' => 'Aposentadoria por incapacidade permanente', 'orgao' => 'INSS'],
        'aposentadoria_pcd' => ['rotulo' => 'Aposentadoria da pessoa com deficiência (LC 142)', 'orgao' => 'INSS'],
        'bpc' => ['rotulo' => 'BPC/LOAS', 'orgao' => 'INSS'],
        'passe_livre' => ['rotulo' => 'Passe livre', 'orgao' => 'Transporte'],
        'isencao_veiculo' => ['rotulo' => 'Isenções na compra do veículo', 'orgao' => 'Receita / Sefaz / Detran'],
        'horario_especial' => ['rotulo' => 'Horário especial (servidor público)', 'orgao' => 'Órgão empregador'],
        'outro' => ['rotulo' => 'Outro pedido', 'orgao' => ''],
    ],

    /*
     * Situações do pedido e o que pode vir depois de cada uma (US-DIREITOS-006). "decidido" só vai para
     * "recurso" quando o resultado foi indeferido (regra no serviço).
     */
    'situacoes' => [
        'preparando' => ['rotulo' => 'Preparando', 'seguintes' => ['protocolado']],
        'protocolado' => ['rotulo' => 'Protocolado', 'seguintes' => ['pericia_marcada', 'decidido']],
        'pericia_marcada' => ['rotulo' => 'Perícia marcada', 'seguintes' => ['pericia_marcada', 'decidido']],
        'decidido' => ['rotulo' => 'Decidido', 'seguintes' => ['recurso']],
        'recurso' => ['rotulo' => 'Recurso', 'seguintes' => ['pericia_marcada', 'decidido']],
    ],

    /*
     * Prazo de recurso contado da decisão, por órgão. INSS: 30 dias (Decreto 3.048/1999, art. 305 §1º),
     * contados da ciência — a carta de decisão manda; o sistema mostra a data como referência e pede para
     * conferir. Órgão sem prazo cadastrado não ganha data.
     */
    /*
     * Exportar o dossiê (US-DIREITOS-009): versão da autorização que a pessoa dá no app (Modules/NucleoPaciente,
     * finalidade `direitos_exportar_dossie`). Mudou o texto da autorização? Suba a versão: quem autorizou na
     * anterior precisa autorizar de novo.
     */
    'exportacao' => [
        'versao' => 'v1',
    ],

    'prazo_recurso_dias' => [
        'INSS' => 30,
    ],

    /*
     * Lembretes agendados (US-DIREITOS-008, comando `direitos:lembretes`): quantos dias antes da perícia e do
     * fim do prazo de recurso, e a hora do dia em que o comando roda. Só para quem pediu os avisos.
     */
    'lembretes' => [
        'pericia_dias_antes' => 2,
        'recurso_dias_antes' => 5,
        'horario' => '09:00',
    ],
];
