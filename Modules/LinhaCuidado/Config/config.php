<?php

/*
 * Parâmetros do Modules/LinhaCuidado (ADR 0461).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote
 * `linhacuidado_module` do superadmin + permissão `linhacuidado.access` do papel.
 */
return [
    'name' => 'LinhaCuidado',

    // A 1ª linha de cuidado (US-LC-001). Cada empresa ganha a sua linha na primeira tela aberta.
    'linhas' => [
        'fibromialgia' => 'Fibromialgia',
    ],

    // Papéis da equipe (ADR 0461 D3 · US-LC-002): papel => [rótulo, conselho]. O conselho sai do
    // papel, nunca do formulário. Paciente e cuidador fazem parte da equipe, sem conselho.
    'papeis' => [
        'medico' => ['rotulo' => 'Médico(a)', 'conselho' => 'CRM'],
        'fisioterapeuta' => ['rotulo' => 'Fisioterapeuta', 'conselho' => 'CREFITO'],
        'terapeuta_ocupacional' => ['rotulo' => 'Terapeuta ocupacional', 'conselho' => 'CREFITO'],
        'psicologo' => ['rotulo' => 'Psicólogo(a)', 'conselho' => 'CRP'],
        'nutricionista' => ['rotulo' => 'Nutricionista', 'conselho' => 'CRN'],
        'educador_fisico' => ['rotulo' => 'Profissional de educação física', 'conselho' => 'CREF'],
        'assistente_social' => ['rotulo' => 'Assistente social', 'conselho' => 'CRESS'],
        'paciente' => ['rotulo' => 'Paciente', 'conselho' => null],
        'cuidador' => ['rotulo' => 'Cuidador(a)', 'conselho' => null],
    ],
];
