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
];
