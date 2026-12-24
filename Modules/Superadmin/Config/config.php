<?php

return [
    'name' => 'Superadmin',
    'module_version' => '4.0',
    // US-RB-075: empresa em teste grátis usa os módulos do pacote até o fim do teste. Desligado: decisão de [W].
    'teste_com_modulos' => (bool) env('SUPERADMIN_TESTE_COM_MODULOS', false),
];
