<?php

return [
    'name' => 'Superadmin',
    'module_version' => '4.0',

    // Empresa nova com CPF ou CNPJ que já é de outra: desligado, avisa e cria; ligado, recusa (UC-SANEG-23).
    'recusar_documento_repetido' => (bool) env('SUPERADMIN_RECUSAR_DOCUMENTO_REPETIDO', false),
];
