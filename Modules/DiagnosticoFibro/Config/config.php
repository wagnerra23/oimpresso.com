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

    // Aviso ao paciente (D12 · US-DFIB-015): o ÚNICO texto sobre a avaliação que pode chegar ao paciente.
    // Vai no documento assinado em campo próprio (`aviso_paciente`), separado do anexo técnico. Sem
    // escore, limiar nem conclusão do critério, e sem número (DfibAvisoPacienteTest): mostrar o resultado
    // ao paciente reabre a avaliação regulatória (D6).
    'aviso_paciente' => 'Nesta avaliação, seu médico usou um software de apoio para conferir as respostas dos questionários. A decisão é do médico; converse com ele sobre ela.',

    // Limites do critério (D9 · qms/01 §6). Fonte única no componente regulado: o mesmo JSON que a tela
    // importa (CR-DFIB-0005), para que mudar o texto continue passando pelo dfib-dispositivo-gate.
    'limites_criterio' => json_decode((string) file_get_contents(__DIR__.'/../Resources/js/Regulado/limites-criterio.json'), true),

    // Dados de entrada da ficha técnica (US-DFIB-016 · D12): o que o cálculo recebe e o que o registro guarda.
    'dados_entrada' => [
        'Itens 1 a 19: dor em cada uma das 19 áreas do índice de dor generalizada (sim/não).',
        'Itens 20 a 22: fadiga, sono não reparador e sintomas cognitivos (0 a 3 cada).',
        'Itens 23 a 25: cefaleia, dor ou cólica abdominal baixa e depressão nos últimos 6 meses (sim/não).',
        'Item 26: sintomas há 3 meses ou mais (sim/não).',
        'Cada item chega pré-preenchido pelo questionário do paciente e só entra no cálculo depois de confirmado ou corrigido pelo médico.',
        'Registro de cada uso: valor do paciente e valor confirmado, diagnósticos diferenciais considerados, decisão e motivo do médico, versão do núcleo, commit e modo. O paciente entra só pelo identificador do contato, sem nome nem documento.',
    ],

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

    // RIPD da VivaFibro (ADR 0473): o módulo declara o próprio texto livre que fica em claro no banco
    // (App\Support\Clinico\CamposEmClaro lê daqui; o teste C1-09 confere contra o schema).
    'ripd' => [
        'grupo' => 'Diagnóstico de fibromialgia',
        'em_claro' => [
            'dfib_registros.motivo' => 'o motivo, os diagnósticos diferenciais e os itens anotados no registro e no encerramento',
            'dfib_registros.diferenciais' => 'o motivo, os diagnósticos diferenciais e os itens anotados no registro e no encerramento',
            'dfib_registros.itens' => 'o motivo, os diagnósticos diferenciais e os itens anotados no registro e no encerramento',
            'dfib_registros.saida_nucleo' => 'o motivo, os diagnósticos diferenciais e os itens anotados no registro e no encerramento',
            'dfib_encerramentos.motivo' => 'o motivo, os diagnósticos diferenciais e os itens anotados no registro e no encerramento',
        ],
        'estruturados' => [
            'dfib_avaliacoes.itens_paciente' => 'CID, escores e respostas de questionário',
        ],
        'tecnicos' => [
            'dfib_assinaturas.prontuario_motivo' => 'código de por que o documento não foi entregue ao prontuário',
        ],
    ],
];
