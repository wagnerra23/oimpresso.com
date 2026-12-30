<?php

/*
 * Conferência diária do estoque (US-ESTOQUE-097), só leitura. O aviso vai para a equipe da plataforma, nunca para cliente.
 * NASCE DESLIGADA. Ligar é decisão do [W]: ESTOQUE_CONFERENCIA_DIARIA_ENABLED=true no `.env` do servidor.
 */
return [
    'conferencia_diaria' => [
        'enabled' => (bool) env('ESTOQUE_CONFERENCIA_DIARIA_ENABLED', false),
        'dias' => 2, // janela do movimento em dobro: cobre uma noite em que a rotina não rodou
    ],
];
