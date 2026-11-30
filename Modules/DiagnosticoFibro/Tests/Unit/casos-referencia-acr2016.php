<?php

/*
 * Casos de referência CONGELADOS do núcleo (ADR 0458 D5 · US-DFIB-007). O sha256 deste arquivo
 * (fins de linha normalizados para \n) está em Core/CASOS-REFERENCIA.sha256: mudar um caso exige
 * atualizar o hash, o que toca o núcleo, e o gate `dfib-dispositivo-gate` exige registro de mudança.
 *
 * Esperados contados à mão pela regra publicada (Wolfe et al. 2016, Semin Arthritis Rheum
 * 46:319-29), não pela saída do código: [(WPI ≥ 7 e SSS ≥ 5) ou (WPI 4–6 e SSS ≥ 9)] e dor em
 * ≥ 4 de 5 regiões (mandíbula, tórax e abdome contam no WPI e não abrem região) e sintomas ≥ 3 meses.
 * Regiões: SE = 1–4 · SD = 5–8 · IE = 9–11 · ID = 12–14 · AX = 15–19.
 * SSS = fadiga + sono + cognição (0–3 cada) + cefaleia + abdome baixo + depressão (0/1 cada).
 * "FPS-41" = caso que já existia no Fisio (PontuacaoQuestionarioTest, UC-FPS-41).
 * Estudo de validação (D9): casos entram depois, por registro de mudança.
 *
 * entrada: [áreas 1–19 com dor, fadiga, sono, cognição, [cefaleia, abdome, depressão], ≥3 meses]
 * esperado: [wpi, sss, regiões, limiar, generalizada, duração, critérios atendidos]
 */
$SE = 'superior_esquerda'; $SD = 'superior_direita'; $IE = 'inferior_esquerda'; $ID = 'inferior_direita'; $AX = 'axial';

return [
    'validos' => [
        'nenhuma dor, nenhum sintoma' => [[[], 0, 0, 0, [], 1], [0, 0, [], false, false, true, false]],
        'FPS-41 WPI 7 e SSS 5: 1º caminho, fronteira inferior' => [[[2, 6, 10, 13, 15, 16, 17], 2, 2, 1, [], 1], [7, 5, [$SE, $SD, $IE, $ID, $AX], true, true, true, true]],
        'FPS-41 WPI 7 e SSS 4: abaixo do 1º caminho' => [[[2, 6, 10, 13, 15, 16, 17], 2, 1, 1, [], 1], [7, 4, [$SE, $SD, $IE, $ID, $AX], false, true, true, false]],
        'FPS-41 WPI 6 e SSS 9: 2º caminho, fronteira inferior' => [[[2, 6, 10, 13, 15, 16], 3, 3, 2, [1], 1], [6, 9, [$SE, $SD, $IE, $ID, $AX], true, true, true, true]],
        'FPS-41 WPI 6 e SSS 8: abaixo do 2º caminho' => [[[2, 6, 10, 13, 15, 16], 3, 3, 2, [], 1], [6, 8, [$SE, $SD, $IE, $ID, $AX], false, true, true, false]],
        'WPI 6 e SSS 5: o 1º caminho não vale abaixo de WPI 7' => [[[2, 6, 10, 13, 15, 16], 2, 2, 1, [], 1], [6, 5, [$SE, $SD, $IE, $ID, $AX], false, true, true, false]],
        'WPI 4 e SSS 9: 2º caminho, menor WPI aceito' => [[[2, 6, 10, 13], 3, 3, 2, [1], 1], [4, 9, [$SE, $SD, $IE, $ID], true, true, true, true]],
        'FPS-41 WPI 4 e SSS 12' => [[[2, 6, 10, 13], 3, 3, 3, [1, 1, 1], 1], [4, 12, [$SE, $SD, $IE, $ID], true, true, true, true]],
        'FPS-41 WPI 3 e SSS 12: abaixo do 2º caminho' => [[[2, 6, 10], 3, 3, 3, [1, 1, 1], 1], [3, 12, [$SE, $SD, $IE], false, false, true, false]],
        'FPS-41 mandíbulas, tórax e abdome não abrem região' => [[[1, 2, 3, 5, 6, 15, 16, 18, 19], 3, 3, 3, [1, 1, 1], 1], [9, 12, [$SE, $SD, $AX], true, false, true, false]],
        'FPS-41 mandíbula sozinha não abre região superior esquerda' => [[[1, 6, 10, 13], 3, 3, 3, [1, 1, 1], 1], [4, 12, [$SD, $IE, $ID], true, false, true, false]],
        'tórax e abdome sozinhos não abrem a região axial' => [[[2, 6, 10, 13, 18, 19], 3, 3, 3, [], 1], [6, 9, [$SE, $SD, $IE, $ID], true, true, true, true]],
        'WPI 7 e SSS 5 em só 2 regiões: limiar sem dor generalizada' => [[[1, 2, 3, 4, 5, 6, 7], 2, 2, 1, [], 1], [7, 5, [$SE, $SD], true, false, true, false]],
        'FPS-41 sintomas há menos de 3 meses' => [[[2, 6, 10, 13, 15, 16, 17], 2, 2, 1, [], 0], [7, 5, [$SE, $SD, $IE, $ID, $AX], true, true, false, false]],
        'tudo no máximo' => [[range(1, 19), 3, 3, 3, [1, 1, 1], 1], [19, 12, [$SE, $SD, $IE, $ID, $AX], true, true, true, true]],
    ],
    // [item → valor que substitui o caso "nenhuma dor"; null = remove o item] → campo recusado
    'invalidos' => [
        'área com 2' => [[3 => 2], 'itens.3'],
        'fadiga com 4' => [[20 => 4], 'itens.20'],
        'cefaleia com 2' => [[23 => 2], 'itens.23'],
        'valor negativo' => [[7 => -1], 'itens.7'],
        'valor decimal' => [[21 => 1.5], 'itens.21'],
        'texto não numérico' => [[15 => 'sim'], 'itens.15'],
        'sem a duração' => [[26 => null], 'itens.26'],
        'item 27 a mais' => [[27 => 0], 'itens'],
    ],
];
