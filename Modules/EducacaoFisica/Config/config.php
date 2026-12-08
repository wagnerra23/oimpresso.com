<?php

/*
 * Parâmetros do Modules/EducacaoFisica (ADR 0461 · lote 7).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `educacaofisica_module`
 * do superadmin + permissão `educacaofisica.access` do papel. Pacote desligado por padrão.
 */
return [
    'name' => 'EducacaoFisica',

    // Papéis da equipe do LinhaCuidado que prescrevem aqui => conselho exigido (config linhacuidado.papeis).
    // O fisioterapeuta entra só para o pilates (TRF-1, 2026): pilates aceita CREF e CREFITO.
    'papeis' => [
        'educador_fisico' => 'CREF',
        'fisioterapeuta' => 'CREFITO',
    ],

    // Modalidades do plano individual. `conselhos` = quem pode prescrever cada uma.
    'modalidades' => [
        'treino_funcional' => ['rotulo' => 'Treino funcional', 'conselhos' => ['CREF']],
        'caminhada' => ['rotulo' => 'Caminhada orientada', 'conselhos' => ['CREF']],
        'hidroginastica' => ['rotulo' => 'Hidroginástica', 'conselhos' => ['CREF']],
        'fortalecimento' => ['rotulo' => 'Fortalecimento', 'conselhos' => ['CREF']],
        'pilates' => ['rotulo' => 'Pilates', 'conselhos' => ['CREF', 'CREFITO']],
    ],

    // Res. CONFEF 542/2024: prescrição a distância vale no máximo 30 dias.
    'distancia_dias' => 30,

    // Termo de consentimento eletrônico (Res. CONFEF 542/2024). Mudou o texto, sobe a versão.
    'termo' => [
        'versao' => 'confef-542-2024-v1',
        'texto' => 'Fui informado(a) dos objetivos, da frequência, dos sinais de alerta e de que posso parar a qualquer momento. '
            .'Concordo em fazer os exercícios do plano individual prescrito pelo profissional abaixo e em informar a dor das 24 horas '
            .'seguintes e o esforço percebido (Borg) para o ajuste da dose. Quando o plano for a distância, ele vale por até 30 dias.',
    ],

    // Faixas do plano (barram erro de digitação). Borg na escala CR10 (0 a 10); dor de 0 a 10.
    'faixas' => [
        'frequencia_semanal' => [1, 7],
        'volume_min' => [5, 180],
        'nivel' => [1, 20],
    ],

    // Bateria de testes (US-EF-004): faixas plausíveis de adulto e reavaliação a cada 6 a 12 semanas.
    'faixas_testes' => [
        'tc6_m' => [0, 1200],
        'sentar_levantar_30s' => [0, 60],
        'tug_s' => [1, 120],
    ],
    'reavaliacao_semanas' => [6, 12],
    // Turmas (US-EF-005): a partir de quantas faltas seguidas o paciente entra na lista "retomar".
    'retomada_faltas' => 2,

    // Encaminhamento anexado à passagem.
    'encaminhamento' => [
        'disco' => 'local',
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        'max_kb' => 10240,
    ],
];
