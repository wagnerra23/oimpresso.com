<?php

/*
 * Parâmetros do Modules/Nutricao (ADR 0461 · lote 4).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `nutricao_module`
 * do superadmin + permissão `nutricao.access` do papel. Pacote desligado por padrão.
 */
return [
    'name' => 'Nutricao',

    // Papel da equipe do LinhaCuidado que escreve aqui (config linhacuidado.papeis → conselho CRN).
    'papel' => 'nutricionista',
    'conselho' => 'CRN',

    // Partes do prontuário nutricional (Res. CFN 594/2017).
    'tipos_registro' => [
        'anamnese' => 'Anamnese',
        'diagnostico' => 'Diagnóstico nutricional',
        'conduta' => 'Conduta',
        'evolucao' => 'Evolução',
    ],

    // Faixas plausíveis da antropometria de adulto — barram erro de digitação, não fazem diagnóstico.
    'faixas' => [
        'peso_kg' => [20, 400],
        'altura_cm' => [100, 250],
        'cintura_cm' => [40, 250],
    ],

    /*
     * Base TACO (US-NUT-003): só entra com os termos de reuso comercial conferidos. Até lá NÃO há
     * tabela de alimentos embutida e o plano sai por texto e porções. Ligar é decisão [W] depois da
     * conferência; a base licenciada (TBCA) é a US-NUT-007 (Premium).
     */
    // Literal, sem env(): o Larastan recusa env() fora de config/ da raiz (noEnvCallsOutsideOfConfig).
    // Liga-se por decisão [W], trocando aqui depois de conferir os termos de reuso.
    'taco_liberada' => false,

    /*
     * Termo de telenutrição (US-NUT-006 · Res. CFN 760/2023). Mudar o texto exige nova versão: o
     * aceite guarda o hash do texto, e o aceite de versão anterior deixa de valer.
     */
    'termo_telenutricao' => [
        'versao' => '2026-12',
        'texto' => 'Termo de consentimento para atendimento nutricional a distância (Resolução CFN 760/2023). '
            .'Fui informado de que a consulta acontece por meio digital, com os mesmos deveres éticos e de sigilo da consulta presencial; '
            .'de que o nutricionista pode indicar consulta presencial quando a avaliação a distância não for suficiente; '
            .'de que a conexão, o local e o aparelho que uso podem afetar a qualidade do atendimento e a segurança dos meus dados; '
            .'de que o atendimento é registrado no meu prontuário nutricional; '
            .'e de que posso retirar este consentimento a qualquer momento, sem prejuízo do atendimento presencial.',
    ],
];