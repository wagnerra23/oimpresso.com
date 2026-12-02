<?php

/*
 * Parâmetros do Modules/TerapiaOcupacional (ADR 0461 · lote 8).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `terapiaocupacional_module`
 * do superadmin + permissão `terapiaocupacional.access` do papel. Pacote desligado por padrão.
 */
return [
    'name' => 'TerapiaOcupacional',

    // Papel da equipe do LinhaCuidado que escreve aqui (config linhacuidado.papeis → conselho CREFITO).
    'papel' => 'terapeuta_ocupacional',
    'conselho' => 'CREFITO',

    // Guarda mínima do prontuário (Res. COFFITO 415/2012). O registro nunca se apaga; a data fica gravada.
    'guarda_anos' => 5,

    // Partes do prontuário de TO (Res. COFFITO 415/2012).
    'tipos_registro' => [
        'perfil_ocupacional' => 'Perfil ocupacional',
        'diagnostico' => 'Diagnóstico terapêutico-ocupacional',
        'prognostico' => 'Prognóstico terapêutico-ocupacional',
        'evolucao' => 'Evolução',
    ],

    /*
     * Instrumentos que aparecem e aceitam resposta (US-TO-002). Nenhum dos três é de domínio público para
     * uso dentro de um software comercial (pesquisa de 2026-12-02, memory/requisitos/TerapiaOcupacional/LICENCAS.md):
     *  - WHODAS 2.0: a OMS pede licença para incluir o instrumento em prontuário eletrônico;
     *  - Barthel: a Mapi Research Trust cobra de empresa de TI e de organização de saúde;
     *  - Lawton: copyright da Gerontological Society of America ("used by permission of the Publisher").
     * Por isso ficam ligados só em local, staging e testes. Ligar em produção = PR nesta chave, um
     * instrumento por vez, depois da licença dele registrada no LICENCAS.md. COPM e MIF: US-TO-006.
     */
    'instrumentos_liberados' => in_array(config('app.env'), ['local', 'staging', 'testing'], true)
        ? ['whodas12', 'whodas36', 'barthel', 'lawton']
        : [],

    // Modalidade do atendimento registrado (Res. COFFITO 619/2025). Telessaúde exige termo aceito (US-TO-005).
    'modalidades' => [
        'presencial' => 'Presencial',
        'tele_sincrona' => 'Telessaúde síncrona',
        'tele_assincrona' => 'Telessaúde assíncrona',
    ],

    /*
     * Termo de telessaúde (US-TO-005 · Res. COFFITO 619/2025, art. 1º, II e IV, e art. 5º; LGPD). Texto-modelo
     * a conferir pela responsável técnica e pelo jurídico. Mudou o texto → nova versão; o termo emitido
     * guarda o texto e o hash da versão que o paciente aceitou.
     */
    'termo_telessaude' => [
        'versao' => '2026-12-v1',
        'texto' => "Termo de consentimento para atendimento de terapia ocupacional por telessaúde\n\n"
            ."1. O atendimento a distância é uma opção, usada quando o presencial não for possível, e não substitui as consultas presenciais indispensáveis ao diagnóstico, ao tratamento e ao prognóstico (Res. COFFITO nº 619/2025, art. 1º, I e III).\n"
            ."2. Autorizo o atendimento nas modalidades indicadas abaixo e sei que posso revogar este consentimento a qualquer momento pelo app, sem prejuízo do atendimento presencial (art. 1º, II).\n"
            ."3. Cada atendimento a distância fica registrado no meu prontuário, com as condutas e a evolução (art. 1º, IV, e art. 5º).\n"
            ."4. Meus dados de saúde são tratados com sigilo e privacidade, só pela equipe do meu plano de cuidado, conforme a Lei nº 13.709/2018 (LGPD) e as normas do COFFITO (art. 3º e art. 4º).\n"
            ."5. Os registros do diário de energia e dor que eu fizer no app são lidos pela terapeuta ocupacional da minha equipe; o app pode me enviar lembretes e alertas de ritmo pelo WhatsApp se eu tiver autorizado mensagens.",
    ],

    // Diário de pacing (US-TO-004). Bloco = tempo de atividade que conta na cota do dia.
    'pacing' => [
        'periodos' => ['manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'],
        'bloco_minutos' => 30,
        'cota_maxima' => 24,
        // Pico: blocos do dia acima da cota × fator. Queda: no dia seguinte, energia média cai ou dor média
        // sobe pelo menos estes pontos (escala 0 a 10). Sinal para a TO conversar; não é diagnóstico.
        'pico_fator' => 1.5,
        'queda_energia' => 3,
        'subida_dor' => 3,
    ],
];