<?php

return [
    /*
    | Rotina diária que perdeu o minuto (deploy em andamento, rotina longa antes dela)
    | ainda roda se o atraso for de até N minutos e o dia não tiver virado.
    | 0 desliga a recuperação; o registro e o vigia continuam.
    */
    'recuperar_ate_minutos' => (int) env('AGENDA_RECUPERAR_ATE_MINUTOS', 60),
];
