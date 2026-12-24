<?php

declare(strict_types=1);

// Chaves do Superadmin que dependem de decisão [W]. O resto da configuração do módulo é somado por mergeConfigFrom.
return [
    // US-RB-075 · a empresa em teste grátis usa os módulos do pacote até o fim do teste. Nasce desligado.
    'teste_com_modulos' => (bool) env('SUPERADMIN_TESTE_COM_MODULOS', false),
];
