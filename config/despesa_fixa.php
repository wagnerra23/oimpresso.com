<?php

declare(strict_types=1);

return [

    /*
     * US-FIN-096 · a despesa fixa (is_recurring) nasce sozinha às 23h35, uma vez por ciclo. Empresas separadas por
     * vírgula; vazio = desligado em todas. Ligar é decisão [W]: a despesa fixa esquecida no cadastro volta a nascer.
     */
    'business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('FIN_DESPESA_FIXA_BIZ', ''))
    ))),

];
