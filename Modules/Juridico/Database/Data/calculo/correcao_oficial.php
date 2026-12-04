<?php

/*
 * Tabelas OFICIAIS de fatores acumulados de correção dos salários de contribuição, por mês da DIB, como publicadas
 * pelo MPS (art. 5º das portarias mensais: "tabelas … na rede mundial de computadores"). Quando a DIB tem tabela
 * aqui, o cálculo usa ela e não a série derivada de indices_correcao.php.
 *
 * Formato: 'AAAA-MM' (mês da DIB) => ['fonte' => 'Portaria MPS nº …', 'fatores' => ['AAAA-MM' => 1.234567, …]].
 * Vazio em 2026-12-04: a tabela do sítio do MPS não foi alcançada por esta sessão (ver CALCULO-FONTES.md).
 */

return [
    'fonte' => 'Portarias mensais do MPS (tabela do sítio do Ministério)',
    'atualizado_em' => '2026-12-04',
    'tabelas' => [],
];
