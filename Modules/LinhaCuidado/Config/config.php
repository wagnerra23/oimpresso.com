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

    /*
     * Registro do conselho conferido (US-LC-017 · ADR 0472). Sem conferência válida o profissional
     * lê o que a permissão deixa e não escreve no prontuário — onde a empresa tem a linha de cuidado.
     * Driver `manual`: uma pessoa confere na consulta pública do conselho e grava a fonte (o sistema
     * não raspa site). `teste`: só fora de produção (testes e E2E).
     */
    'conselho' => [
        'exigir_conferencia' => (bool) env('LC_CONSELHO_EXIGE_CONFERENCIA', true),
        'driver' => env('LC_CONSELHO_DRIVER', 'manual'),
        'drivers' => [
            'manual' => \Modules\LinhaCuidado\Services\Profissional\Conselho\ConsultaManual::class,
            'teste' => \Modules\LinhaCuidado\Services\Profissional\Conselho\ConsultaDeTeste::class,
        ],
        // Conferência vale por este tempo; depois, nova conferência.
        'validade_dias' => (int) env('LC_CONSELHO_VALIDADE_DIAS', 365),
        // Onde conferir: consulta pública de cada conselho (mostrada na tela de profissionais).
        'consultas_publicas' => [
            'CRM' => 'https://portal.cfm.org.br/busca-medicos/',
            'CRP' => 'https://cadastro.cfp.org.br/',
            'CRN' => 'https://www.cfn.org.br/',
            'CREFITO' => 'https://www.coffito.gov.br/',
            'CREF' => 'https://www.confef.org.br/',
            'CRESS' => 'https://www.cfess.org.br/',
        ],
        'teste_situacoes' => [],
    ],

    /*
     * Assinatura ICP-Brasil do prontuário e do laudo conjunto (US-LC-018 · ADR 0472 · Res. CFM 1.821).
     * `a1a3`: o profissional assina no assinador dele e envia o .p7s; `nuvem`: PSC credenciado (sem
     * contrato ainda, recusa); `teste`: só fora de produção.
     */
    'assinatura' => [
        'driver' => env('LC_ASSINATURA_DRIVER', 'a1a3'),
        'drivers' => [
            'a1a3' => \Modules\LinhaCuidado\Services\Assinatura\Drivers\CmsDestacadoIcpBrasil::class,
            'nuvem' => \Modules\LinhaCuidado\Services\Assinatura\Drivers\NuvemSemFornecedor::class,
            'teste' => \Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste::class,
        ],
        'cadeia' => env('LC_ICP_CADEIA', ''),
        // Sem a cadeia configurada, o a1a3 recusa (um autoassinado com O=ICP-Brasil passaria).
        'exigir_cadeia' => (bool) env('LC_ICP_EXIGE_CADEIA', true),
        'emissor' => env('LC_ICP_EMISSOR', 'ICP-Brasil'),
    ],

    /*
     * Seções de outros módulos no Dossiê do paciente (ADR 0485 D2): classes que implementam
     * Modules\LinhaCuidado\Contracts\SecaoDoDossie. Cada módulo se registra pelo próprio
     * ServiceProvider; aqui fica vazio.
     */
    'dossie_secoes' => [],
];