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

    /*
     * Instrumentos comuns e marcos (US-LC-003 · ADR 0461 D2/D8). Sem `licenca` = não aparece nem grava.
     * FIQR: licença comercial da Mapi Research Trust a confirmar por [W] (ADR 0461 "a conferir") —
     * ligar em produção é PR nesta chave depois da licença. PGIC e EVA são de domínio público.
     * ACR 2016/FSQ ficam fora: a soma é do Modules/DiagnosticoFibro (ADR 0458 D7 · ADR 0485 D3).
     */
    'marcos' => ['basal' => 0, 's4' => 4, 's8' => 8, 's12' => 12],
    'instrumentos' => [
        'fiqr' => ['rotulo' => 'FIQR', 'marcos' => ['basal', 's4', 's8', 's12'], 'minimo' => 0, 'maximo' => 10, 'itens' => 21, 'escala' => [0, 100],
            'licenca' => (bool) env('LC_FIQR_LICENCA', false)],
        'pgic' => ['rotulo' => 'PGIC (impressão global de mudança)', 'marcos' => ['s4', 's8', 's12'], 'minimo' => 1, 'maximo' => 7, 'itens' => 1, 'escala' => [1, 7], 'licenca' => true],
        'eva' => ['rotulo' => 'EVA de dor', 'marcos' => ['basal', 's4', 's8', 's12'], 'minimo' => 0, 'maximo' => 10, 'itens' => 1, 'escala' => [0, 10], 'licenca' => true],
    ],

    /*
     * Trilha educativa de neurociência da dor (US-LC-009 · ADR 0461 D2). Texto próprio, curto e
     * educativo: explica a dor, não promete melhora nem indica tratamento. Mudar o texto é PR aqui.
     */
    'trilha_dor' => [
        'o-que-e-dor' => ['titulo' => 'O que é a dor', 'texto' => 'A dor é um aviso que o cérebro produz para proteger o corpo. Ela é real, mesmo quando os exames vêm normais.'],
        'sistema-sensivel' => ['titulo' => 'Um sistema de alarme mais sensível', 'texto' => 'Na fibromialgia o sistema que avisa sobre perigo fica mais sensível e dispara com estímulos que antes não doíam.'],
        'sono-e-estresse' => ['titulo' => 'Sono, estresse e dor', 'texto' => 'Noites mal dormidas e períodos de estresse costumam aumentar a sensibilidade. Observar esses dias ajuda você e a equipe.'],
        'movimento' => ['titulo' => 'Movimento com segurança', 'texto' => 'Movimentar-se aos poucos, no ritmo combinado com a equipe, é parte do cuidado. Sentir algum incômodo no começo pode acontecer.'],
        'crises' => ['titulo' => 'Dias de crise', 'texto' => 'Crises vêm e vão. Ter um plano para o dia ruim, combinado com a equipe, ajuda a atravessá-lo.'],
        'equipe' => ['titulo' => 'Você e a equipe', 'texto' => 'Cada profissional cuida de uma parte. Conte o que mudou entre as consultas: isso orienta as decisões da equipe.'],
    ],
];