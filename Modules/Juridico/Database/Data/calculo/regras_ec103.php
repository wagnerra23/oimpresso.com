<?php

/*
 * Parâmetros das regras de aposentadoria do RGPS. Fonte: texto da EC 103/2019 (planalto.gov.br/ccivil_03/
 * constituicao/emendas/emc/emc103.htm), Lei 8.213/91 (arts. 25, 29, 29-C, 48, 52, 53), Lei 9.876/99,
 * Lei 13.183/2015 (art. 29-C, regra 85/95 progressiva) e LC 142/2013 (arts. 3º e 8º). Anos em anos civis.
 */

return [
    'fonte' => 'EC 103/2019 arts. 15–26; Lei 8.213/91 arts. 29-C, 48, 53; LC 142/2013 art. 8º',
    'atualizado_em' => '2026-12-04',
    'data_ec103' => '2019-11-13',
    // Lei 8.213 art. 29-C (Lei 13.183/2015): 85/95 até 30/12/2018; 86/96 de 31/12/2018 (a próxima, 87/97 em 31/12/2020, a EC encerrou antes).
    'direito_adquirido' => [
        'tempo_anos' => ['M' => 35, 'F' => 30],
        'pontos_8696' => ['M' => 96, 'F' => 86],
        'idade_aposentadoria_idade' => ['M' => 65, 'F' => 60],
        'carencia_meses' => 180,
        'fator_a' => 0.31,
        'bonus_tc_mulher' => 5,
    ],
    // Art. 15: pontos 96/86 em 2019, +1 por ano a partir de 1º/1/2020, até 105 (H) / 100 (M); tempo 35/30.
    'art15' => ['pontos_2019' => ['M' => 96, 'F' => 86], 'pontos_max' => ['M' => 105, 'F' => 100], 'tempo_anos' => ['M' => 35, 'F' => 30]],
    // Art. 16: idade 61/56 em 2019, +6 meses por ano a partir de 1º/1/2020, até 65/62; tempo 35/30.
    'art16' => ['idade_2019' => ['M' => 61.0, 'F' => 56.0], 'idade_max' => ['M' => 65.0, 'F' => 62.0], 'tempo_anos' => ['M' => 35, 'F' => 30]],
    // Art. 17: em 13/11/2019 faltavam até 2 anos (33/28); pedágio de 50% do que faltava; valor = média × fator.
    'art17' => ['tempo_minimo_ec' => ['M' => 33, 'F' => 28], 'tempo_anos' => ['M' => 35, 'F' => 30], 'pedagio' => 0.5],
    // Art. 18: idade 65 (H) / 60 (M) +6 meses por ano a partir de 2020 até 62; 15 anos de contribuição.
    'art18' => ['idade_2019' => ['M' => 65.0, 'F' => 60.0], 'idade_max' => ['M' => 65.0, 'F' => 62.0], 'tempo_anos' => ['M' => 15, 'F' => 15]],
    // Art. 19 (permanente, transitória até lei): 65/62 anos; 20 (H) / 15 (M) anos de contribuição.
    'art19' => ['idade' => ['M' => 65.0, 'F' => 62.0], 'tempo_anos' => ['M' => 20, 'F' => 15]],
    // Art. 20: idade 60/57; tempo 35/30; pedágio de 100% do que faltava em 13/11/2019; valor 100% da média.
    'art20' => ['idade' => ['M' => 60.0, 'F' => 57.0], 'tempo_anos' => ['M' => 35, 'F' => 30], 'pedagio' => 1.0],
    // Art. 26 §2º e §5º: 60% + 2 pontos por ano que exceder 20 (H) / 15 (M).
    'coeficiente' => ['base' => 0.60, 'por_ano' => 0.02, 'anos_isentos' => ['M' => 20, 'F' => 15]],
    // Auxílio por incapacidade temporária: 91% do SB (Lei 8.213 art. 61), limitado à média dos 12 últimos SC (art. 29 §10).
    'incapacidade_temporaria' => ['coeficiente' => 0.91, 'ultimos' => 12],
    // LC 142/2013 art. 8º: por tempo 100%; por idade 70% + 1% por grupo de 12 contribuições, até 30%.
    'lc142' => ['tempo' => 1.00, 'idade_base' => 0.70, 'idade_por_grupo' => 0.01, 'idade_max_extra' => 0.30],
    // Aposentadoria por idade antiga (Lei 8.213 art. 50): 70% + 1% por grupo de 12 contribuições, até 100%.
    'idade_antiga' => ['base' => 0.70, 'por_grupo' => 0.01, 'max' => 1.00],
    // BPC (Lei 8.742/93 art. 20): 65 anos ou deficiência; renda familiar per capita ≤ 1/4 do salário mínimo (§3º).
    'bpc' => ['idade' => 65, 'renda_per_capita_fracao_sm' => 0.25],
];
