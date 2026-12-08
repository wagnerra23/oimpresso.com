<?php

/*
 * Parâmetros do Modules/Psicologia (ADR 0461).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote
 * `psicologia_module` do superadmin + permissão `psicologia.access` do papel.
 */
return [
    'name' => 'Psicologia',

    // Res. CFP 001/2009 art. 2º: o que o registro documental contém. Cada registro é de um tipo.
    'tipos_registro' => [
        'demanda' => 'Avaliação de demanda e objetivos do trabalho',
        'evolucao' => 'Evolução do trabalho',
        'encaminhamento' => 'Encaminhamento',
        'encerramento' => 'Encerramento',
    ],

    // Res. CFP 001/2009 art. 4º: guarda mínima de 5 anos. Nenhum registro é apagado.
    'guarda_anos' => 5,

    // A evolução para a equipe é curta: o que a equipe precisa para cuidar, sem o conteúdo da sessão.
    'evolucao_max' => 600,

    // Res. CFP 06/2019: cada documento tem o seu modelo. Laudo e parecer entram depois (US-PSI-005).
    'tipos_documento' => [
        'declaracao' => 'Declaração (comparecimento, horário, acompanhamento)',
        'atestado' => 'Atestado psicológico',
        'relatorio' => 'Relatório psicológico',
        'relatorio_multiprofissional' => 'Relatório multiprofissional',
    ],

    // A declaração não cita sintoma, estado psicológico nem diagnóstico (Res. CFP 06/2019). Casam no início
    // da palavra ("depress" pega depressão e depressivo); código CID é checado à parte no Model.
    'declaracao_proibe' => ['sintoma', 'diagnóstic', 'transtorno', 'depress', 'ansiedade', 'ansios', 'pânico', 'fobia', 'tept', 'tdah', 'crise'],
];