<?php

return [
    'name' => 'Superadmin',
    'module_version' => '4.0',
    // US-RB-075, decisão de [W] em 24/12/2026: empresa NOVA em teste grátis usa os módulos do pacote até o fim do teste, e a
    // mensalidade paga estende a licença NOVA. As duas chaves levam a regra também a quem já existia; veja antes com
    // `php artisan rb:regras-novas`, que conta quem mudaria.
    'teste_com_modulos' => (bool) env('SUPERADMIN_TESTE_COM_MODULOS', false),
    'renovar_com_pagamento' => (bool) env('SUPERADMIN_RENOVAR_COM_PAGAMENTO', false),
];
