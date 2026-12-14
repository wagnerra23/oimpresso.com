<?php

/*
 * Limite máximo do salário de contribuição / teto dos benefícios do RGPS e salário mínimo (piso), por vigência.
 * Cada entrada vale da competência indicada até a véspera da seguinte.
 *
 * TETO — fonte: IEPREV, "Tabela dos Tetos Previdenciários do INSS" (ieprev.com.br/ferramentas/tabela-dos-tetos-
 * previdenciarios-do-inss), lida em 2026-12-04; cada linha remete à portaria interministerial de reajuste do ano
 * (a última: Portaria Interministerial MPS/MF nº 13, de 9/1/2026). Conferência por 2º caminho: Previdenciarista,
 * "Tabela histórica de tetos" (mar/1994 582,86 Portaria 929/1994; jan/2026 8.475,55 PI MPS/MF 13/2026, +3,90%).
 * Ajustes intra-ano que a fonte não lista (ex.: ago/2006) ficam de fora até serem transcritos de fonte oficial.
 *
 * SALÁRIO MÍNIMO — fonte: ingracio.adv.br, "Tabela do salário mínimo de 1994 a 2026", lida em 2026-12-04;
 * conferência: koetzadvocacia.com.br (1994 64,79 · 1995 100,00 · …) e PI MPS/MF 13/2026 (1.621,00 em 2026).
 */

return [
    'fonte' => 'IEPREV (teto) e ingracio.adv.br (salário mínimo), conferidos com Previdenciarista/Koetz e PI MPS/MF 13/2026',
    'atualizado_em' => '2026-12-04',
    'teto' => [
        '1994-03' => 582.86, '1995-05' => 832.66, '1996-05' => 957.56, '1997-06' => 1031.87,
        '1998-06' => 1081.50, '1998-12' => 1200.00, '1999-06' => 1255.32, '2000-06' => 1328.25,
        '2001-06' => 1430.00, '2002-06' => 1561.56, '2003-06' => 1869.34, '2004-01' => 2400.00,
        '2004-05' => 2508.72, '2005-05' => 2668.15, '2006-04' => 2801.56, '2007-04' => 2894.28,
        '2008-03' => 3038.99, '2009-02' => 3218.90, '2010-01' => 3467.40, '2011-01' => 3691.74,
        '2012-01' => 3916.20, '2013-01' => 4159.00, '2014-01' => 4390.24, '2015-01' => 4663.75,
        '2016-01' => 5189.82, '2017-01' => 5531.31, '2018-01' => 5645.80, '2019-01' => 5839.45,
        '2020-01' => 6101.06, '2021-01' => 6433.57, '2022-01' => 7087.22, '2023-01' => 7507.49,
        '2024-01' => 7786.02, '2025-01' => 8157.41, '2026-01' => 8475.55,
    ],
    'salario_minimo' => [
        '1994-07' => 64.79, '1994-09' => 70.00, '1995-05' => 100.00, '1996-05' => 112.00,
        '1997-05' => 120.00, '1998-05' => 130.00, '1999-05' => 136.00, '2000-06' => 151.00,
        '2001-06' => 180.00, '2002-06' => 200.00, '2003-06' => 240.00, '2004-05' => 260.00,
        '2005-05' => 300.00, '2006-04' => 350.00, '2007-04' => 380.00, '2008-03' => 415.00,
        '2009-02' => 465.00, '2010-01' => 510.00, '2011-01' => 540.00, '2011-03' => 545.00,
        '2012-01' => 622.00, '2013-01' => 678.00, '2014-01' => 724.00, '2015-01' => 788.00,
        '2016-01' => 880.00, '2017-01' => 937.00, '2018-01' => 954.00, '2019-01' => 998.00,
        '2020-01' => 1039.00, '2020-02' => 1045.00, '2021-01' => 1100.00, '2022-01' => 1212.00,
        '2023-01' => 1302.00, '2023-05' => 1320.00, '2024-01' => 1412.00, '2025-01' => 1518.00,
        '2026-01' => 1621.00,
    ],
];
