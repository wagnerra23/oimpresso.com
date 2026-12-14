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
    // grava a versão e o sha256 do texto que o paciente viu. v2 (US-NP-006, D6): o texto passa a dizer, antes do
    // botão, que revogar vale só para os próximos envios e que o já aceito fica com quem recebeu, na guarda dele.
    // O prazo de guarda por tipo de destino segue [a conferir] com a consultoria LGPD (D6): enquanto isso o texto
    // não cita número — a guarda é a do destino, e um número fixo aqui seria promessa errada.
    'consentimento_texto_versao' => 'np-envio-v2',
    'consentimento_texto' => 'Autorizo esta clínica a enviar uma cópia do meu histórico, só com os tipos de dado e o período '
        .'que marquei, para a clínica ou associação que me entregou o código. A cópia chega lá pendente e só passa a fazer '
        .'parte do registro deles quando alguém de lá aceitar. Nada é enviado agora: o envio acontece depois, e cada envio fica registrado. '
        .'Posso revogar esta autorização quando quiser, aqui no portal. Revogar vale para os próximos envios e cancela o que ainda não '
        .'foi aceito. O que a clínica ou associação já aceitou passa a ser registro dela e segue as regras dela, inclusive o tempo que '
        .'ela é obrigada a guardar o prontuário. Revogar não apaga a cópia de todo lugar.',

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

    // Autorizações de outros donos na tela de autorizações do app (ADR 0488 D4 · US-NP-018 passo d): classes
    // que implementam Modules\NucleoPaciente\Contracts\AutorizacoesDoPortal. Cada módulo se registra sozinho.
    'portal_autorizacoes' => [],

    /*
     * Diário do dia no app (US-ASSOC-039 · UC-AAMAIS): perguntas opcionais, uma por vez, cada uma pulável.
     * Lista FECHADA: resposta fora das opções é recusada e nada é gravado. Mudar o texto não muda o dado
     * já gravado (guarda-se a chave da opção).
     */
    'diario' => [
        'perguntas' => [
            'sono' => ['titulo' => 'Como você dormiu?', 'opcoes' => ['bem' => 'Bem', 'mais_ou_menos' => 'Mais ou menos', 'mal' => 'Mal']],
            'cansaco' => ['titulo' => 'E o cansaço hoje?', 'opcoes' => ['pouco' => 'Pouco', 'medio' => 'Médio', 'muito' => 'Muito']],
            'humor' => ['titulo' => 'Como está o seu humor?', 'opcoes' => ['bem' => 'Bem', 'mais_ou_menos' => 'Mais ou menos', 'pra_baixo' => 'Pra baixo']],
            'ajudou' => ['titulo' => 'O que ajudou hoje?', 'opcoes' => ['descanso' => 'Descanso', 'calor' => 'Calor', 'remedio' => 'Remédio', 'movimento' => 'Movimento', 'conversa' => 'Conversa', 'nada' => 'Nada']],
        ],
        // Dia de crise (UC-AACRISE-02): caminho de urgência, sem diagnóstico. Texto fixo, sem cálculo.
        'urgencia' => [
            ['rotulo' => 'SAMU', 'numero' => '192'],
            ['rotulo' => 'CVV (apoio emocional)', 'numero' => '188'],
        ],
    ],

    /*
     * Lembretes do app (US-ASSOC-047 · UC-AACONTA-02/03): só para quem ligou cada um, pelo WhatsApp da
     * empresa (contrato do núcleo `AvisaClienteWhatsapp`). Desligado por padrão: ligar manda mensagem a
     * pessoas reais. O texto não leva nome de remédio nem dose.
     */
    'lembretes' => [
        // LIGADO 2026-12-05 por [W]. Cada pessoa ainda liga o seu no app; ninguém recebe sem ter ligado.
        'ligado' => true,
        'horario' => '19:30',
        'textos' => [
            'diario' => 'Oi! Como foi o seu dia? Se quiser, marque a dor no app. Para parar estes lembretes, desligue em Lembretes no app.',
            'remedio' => 'Hora do remédio que você marcou. Para parar estes lembretes, desligue em Lembretes no app.',
        ],
    ],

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
