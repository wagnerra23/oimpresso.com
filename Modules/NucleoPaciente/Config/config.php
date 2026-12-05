<?php

/*
 * Parâmetros do Modules/NucleoPaciente (ADR 0459; nome provisório, o final é de [W] — D1).
 * Nada aqui liga o módulo: habilitar é o pacote `nucleopaciente_module` do superadmin.
 */
return [
    'name' => 'NucleoPaciente',

    // FHIR R4 (D4). Perfis da RNDS entram quando houver (onda 5 da ADR 0457).
    'fhir_versao' => '4.0.1',

    // Validade do convite gerado pelo destino (D2 · US-NP-004).
    'convite_validade_dias' => 7,

    // Consentimento de envio (D2/D5 · US-NP-005). Mudou o texto? Suba a versão: cada consentimento
    // grava a versão e o sha256 do texto que o paciente viu. O texto de revogação e guarda (D6) é a US-NP-006.
    'consentimento_texto_versao' => 'np-envio-v1',
    'consentimento_texto' => 'Autorizo esta clínica a enviar uma cópia do meu histórico, só com os tipos de dado e o período '
        .'que marquei, para a clínica ou associação que me entregou o código. A cópia chega lá pendente e só passa a fazer '
        .'parte do registro deles quando alguém de lá aceitar. Nada é enviado agora: o envio acontece depois, e cada envio fica registrado.',

    // Tipos que o paciente pode marcar hoje (D5): só os que já têm adaptador. Patient vai sempre, com o mínimo.
    'tipos_envio' => ['Encounter', 'Observation', 'QuestionnaireResponse'],

    // Limite de cada arquivo (exame, receita, laudo) DENTRO do pacote, em KB (D4 · US-NP-010). Acima dele o
    // `DocumentReference` vai sem o binário, só com o tamanho, e diz para pedir a cópia à clínica.
    // DECISÃO ABERTA para [W] (a SPEC marca "[a conferir]"): 2048 é o default conservador desta entrega.
    'documento_max_kb' => 2048,

    // Convite do PACIENTE ao profissional dele (ADR 0474 D2 · C4-01): link de uso único que vence em N dias.
    'convite_profissional_dias' => 7,

    /*
     * App do paciente (ADR 0485 D4): link + PIN com trava. O link vale `validade_dias` (gerar outro revoga o
     * anterior); o PIN de 4 dígitos trava após `max_tentativas` erros por `lockout_minutos`. Sem chave aqui,
     * vale o valor antigo de `fisio.portal.*`. `pacotes`: qualquer um destes pacotes do superadmin liga o app
     * para a empresa (hoje só o do Fisio, que era o portão de antes).
     */
    'portal' => [
        'pacotes' => ['fisio_module'],
    ],

    // Cartões de outros módulos no app do paciente: classes que implementam
    // Modules\NucleoPaciente\Contracts\CartaoDoPortal. Cada módulo se registra pelo próprio ServiceProvider.
    'portal_extensoes' => [],

    // Agendas que aparecem em "Minhas consultas" do app do paciente (ADR 0485 D4, etapa 2): classes que
    // implementam Modules\NucleoPaciente\Contracts\FonteDeAgendaDoPortal. Cada módulo se registra sozinho.
    'portal_agendas' => [],

    // Telas de saúde do app (US-ASSOC-040 a 043): classes que implementam
    // Modules\NucleoPaciente\Contracts\FonteDeSaudeDoApp (programa, diário, histórico). Cada módulo se registra sozinho.
    'portal_saude' => [],

    'saude' => [
        // Documento guardado pela pessoa (foto ou PDF), em KB.
        'documento_max_kb' => 10240,
        // Receita lida pela foto (ADR 0487 item 3): DESLIGADA até a consultoria regulatória confirmar que a
        // transcrição fica fora do dispositivo médico. Ligada, cada item volta para a pessoa conferir.
        'receita_pela_foto' => false,
        // Classe que implementa Modules\NucleoPaciente\Contracts\LeitorDeReceita. Nenhuma por padrão: sem
        // leitor, a conferência abre vazia e a pessoa escreve olhando a foto.
        'leitor_receita' => null,
    ],
];
