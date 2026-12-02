<?php

/*
 * Parâmetros do Modules/TerapiaOcupacional (ADR 0461 · lote 8).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `terapiaocupacional_module`
 * do superadmin + permissão `terapiaocupacional.access` do papel. Pacote desligado por padrão.
 */
return [
    'name' => 'TerapiaOcupacional',

    // Papel da equipe do LinhaCuidado que escreve aqui (config linhacuidado.papeis → conselho CREFITO).
    'papel' => 'terapeuta_ocupacional',
    'conselho' => 'CREFITO',

    // Guarda mínima do prontuário (Res. COFFITO 415/2012). O registro nunca se apaga; a data fica gravada.
    'guarda_anos' => 5,

    // Partes do prontuário de TO (Res. COFFITO 415/2012).
    'tipos_registro' => [
        'perfil_ocupacional' => 'Perfil ocupacional',
        'diagnostico' => 'Diagnóstico terapêutico-ocupacional',
        'prognostico' => 'Prognóstico terapêutico-ocupacional',
        'evolucao' => 'Evolução',
    ],

    /*
     * Instrumentos que aparecem e aceitam resposta (US-TO-002). Barthel e Lawton são de domínio público
     * [a conferir pela responsável técnica]. O WHODAS 2.0 é gratuito, mas a OMS pede registro do
     * usuário antes do uso: ligado em local, staging e testes; vazio em qualquer outro ambiente até o
     * registro ser feito. Liberar em produção = PR nesta chave, depois do registro (SPEC US-TO-002).
     * COPM e MIF ficam fora: exigem licença (US-TO-006).
     */
    'instrumentos_liberados' => in_array(config('app.env'), ['local', 'staging', 'testing'], true)
        ? ['whodas12', 'whodas36', 'barthel', 'lawton']
        : ['barthel', 'lawton'],
];