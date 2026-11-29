<?php

/*
 * Parâmetros do Modules/DiagnosticoFibro (ADR 0458). Nada aqui liga o módulo: habilitar é o pacote
 * `diagnosticofibro_module` do superadmin + o modo gravado por empresa (D4), que nasce desligado.
 */
return [
    'name' => 'DiagnosticoFibro',

    // Versão do algoritmo gravada em cada troca de modo: a constante única do núcleo (US-DFIB-006).
    'versao_algoritmo' => \Modules\DiagnosticoFibro\Core\VersaoNucleo::VERSAO,

    // Versões liberadas no sistema de qualidade (qms/). Vazia: nenhuma, logo produção é recusada.
    'versoes_liberadas' => [],

    'faixa_pesquisa' => 'USO INVESTIGACIONAL',
];
