<?php

/*
 * Parâmetros do Modules/NucleoPaciente (ADR 0459; nome provisório, o final é de [W] — D1).
 * Nada aqui liga o módulo: habilitar é o pacote `nucleopaciente_module` do superadmin.
 */
return [
    'name' => 'NucleoPaciente',

    // FHIR R4 (D4). Perfis da RNDS entram quando houver (onda 5 da ADR 0457).
    'fhir_versao' => '4.0.1',

    // Validade do convite gerado pelo destino (D2 · US-NP-004).
    'convite_validade_dias' => 7,
];
