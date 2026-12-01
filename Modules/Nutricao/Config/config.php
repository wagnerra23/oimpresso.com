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
];