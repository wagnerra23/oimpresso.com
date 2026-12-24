<?php

declare(strict_types=1);

return [

    /*
     * US-FIN-097 · assinatura "pausada até" uma data volta sozinha quando a data chega (rb:generate-invoices),
     * sem cobrar os meses parados. Empresas separadas por vírgula; vazio = desligado em todas. Ligar é decisão [W]:
     * quem está esquecido na pausa passa a ser cobrado. Antes, `rb:conferir-assinaturas --business=N` lista quem volta.
     */
    'retomar_business_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('RB_RETOMAR_PAUSADAS_BIZ', ''))
    ))),

];
