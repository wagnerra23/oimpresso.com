<?php

/*
 * Parâmetros do Modules/DiagnosticoFibro (ADR 0458). Nada aqui liga o módulo: habilitar é o pacote
 * `diagnosticofibro_module` do superadmin + o modo gravado por empresa (D4), que nasce desligado.
 */
return [
    'name' => 'DiagnosticoFibro',

    // Versão do algoritmo gravada em cada troca de modo: a constante única do núcleo (US-DFIB-006),
    // lida pelo adaptador — fora dele ninguém cita Core/ (US-DFIB-008).
    'versao_algoritmo' => \Modules\DiagnosticoFibro\Services\DfibConfirmacao::VERSAO_NUCLEO,

    // Versões liberadas no sistema de qualidade (qms/). Vazia: nenhuma, logo produção é recusada.
    'versoes_liberadas' => [],

    // Uso pretendido (ADR 0458 D2): a frase que vai à Anvisa. Fixa: mudá-la é mudança T4 (qms/06).
    // `qms/finalidade.md` guarda a mesma frase byte a byte (DfibQmsEsqueletoTest · US-DFIB-001).
    'uso_pretendido' => 'Software que, a partir de respostas a questionários e da confirmação item a item pelo médico, calcula o índice de dor generalizada (WPI), a escala de gravidade dos sintomas (SSS) e a verificação dos critérios do American College of Rheumatology 2016 (Wolfe et al., 2016) para fibromialgia em adultos, exibindo o cálculo completo. Não emite diagnóstico; a decisão diagnóstica é exclusiva do médico.',

    'faixa_pesquisa' => 'USO INVESTIGACIONAL',

    // Texto obrigatório da tela (D2): o software apoia; quem decide é o médico.
    'frase_apoio' => 'Apoio à verificação dos critérios do ACR 2016; a decisão é do médico.',

    // Termos proibidos nos textos do módulo (D2 · US-DFIB-009, DfibLinguagemTest): o software apoia a
    // verificação dos critérios, não diagnostica. Casam como palavra inteira, sem diferenciar caixa.
    'termos_proibidos' => [
        'diagnostica', 'diagnosticar', 'diagnosticado', 'diagnosticada', 'detecta fibromialgia', 'detectar fibromialgia',
        'detecção de fibromialgia', 'identifica fibromialgia', 'confirma fibromialgia', 'você tem fibromialgia',
        'diagnóstico automático', 'diagnóstico confirmado',
    ],

    // Diagnósticos diferenciais que o médico conclui antes de registrar (D2 · US-DFIB-010/011).
    'diferenciais' => [
        'artrite_reumatoide' => 'Artrite reumatoide',
        'lupus' => 'Lúpus eritematoso sistêmico',
        'hipotireoidismo' => 'Hipotireoidismo',
    ],

    // Commit gravado em cada registro (D8). Vazio = lê `.git/HEAD` (DfibConfirmacao::commit()).
    // Sem env() aqui: config de módulo fica fora de config/ e o env() devolveria null com cache.
    'commit_sha' => null,
];
