<?php

/*
 * Expectativa de sobrevida (Es) por idade exata — Tábua Completa de Mortalidade do IBGE, AMBOS OS SEXOS
 * (Lei 8.213/91 art. 29 §8º; Decreto 3.266/1999: o IBGE publica no DOU até 1º de dezembro a tábua do ano
 * anterior). Vigência usada no fator: a tábua do ano A vale para DIB de 01/12/(A+1) a 30/11/(A+2).
 * Idade sem valor aqui = dado não transcrito: o cálculo falha dizendo qual falta (nunca interpola).
 *
 * 2017 — Resolução IBGE nº 3, de 23/11/2018 (DOU 29/11/2018), transcrita de normasbrasil.com.br; 40 a 80.
 * 2018 — IBGE Agência de Notícias 29/11/2019 (idades 40, 50, 60, 70, 80).
 * 2022 — IBGE, "Tábua Completa de Mortalidade – Ambos os Sexos – 2022" (PDF da Agência; idades 60 a 65).
 * 2024 — IBGE, "Tábuas completas de mortalidade para o Brasil – 2024" (biblioteca.ibge.gov.br tcmb_2024.pdf);
 *        40 a 80. Conferência: e0 = 76,6 (Agência IBGE 28/11/2025).
 * Faltam (a transcrever): 2019, 2020, 2021, 2023, 2025 e as idades ausentes de 2018 e 2022.
 */

return [
    'fonte' => 'IBGE — Tábuas Completas de Mortalidade, ambos os sexos (ver cabeçalho por ano)',
    'atualizado_em' => '2026-12-04',
    'tabuas' => [
        2017 => [
            40 => 39.3, 41 => 38.4, 42 => 37.5, 43 => 36.6, 44 => 35.7, 45 => 34.8, 46 => 34.0, 47 => 33.1,
            48 => 32.2, 49 => 31.4, 50 => 30.5, 51 => 29.7, 52 => 28.8, 53 => 28.0, 54 => 27.2, 55 => 26.4,
            56 => 25.6, 57 => 24.8, 58 => 24.0, 59 => 23.2, 60 => 22.4, 61 => 21.6, 62 => 20.9, 63 => 20.1,
            64 => 19.4, 65 => 18.7, 66 => 18.0, 67 => 17.3, 68 => 16.6, 69 => 15.9, 70 => 15.2, 71 => 14.6,
            72 => 14.0, 73 => 13.3, 74 => 12.7, 75 => 12.2, 76 => 11.6, 77 => 11.1, 78 => 10.5, 79 => 10.0,
            80 => 9.6,
        ],
        2018 => [40 => 39.5, 50 => 30.7, 60 => 22.6, 70 => 15.3, 80 => 9.6],
        2022 => [60 => 21.9, 61 => 21.1, 62 => 20.4, 63 => 19.6, 64 => 18.9, 65 => 18.1],
        2024 => [
            40 => 39.8, 41 => 38.9, 42 => 38.0, 43 => 37.1, 44 => 36.2, 45 => 35.3, 46 => 34.4, 47 => 33.5,
            48 => 32.6, 49 => 31.8, 50 => 30.9, 51 => 30.0, 52 => 29.2, 53 => 28.3, 54 => 27.5, 55 => 26.6,
            56 => 25.8, 57 => 25.0, 58 => 24.2, 59 => 23.4, 60 => 22.6, 61 => 21.8, 62 => 21.0, 63 => 20.3,
            64 => 19.5, 65 => 18.8, 66 => 18.0, 67 => 17.3, 68 => 16.6, 69 => 15.9, 70 => 15.2, 71 => 14.6,
            72 => 13.9, 73 => 13.2, 74 => 12.5, 75 => 11.9, 76 => 11.3, 77 => 10.7, 78 => 10.1, 79 => 9.5,
            80 => 9.0,
        ],
    ],
];
