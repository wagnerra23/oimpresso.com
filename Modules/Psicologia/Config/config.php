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

    /*
     * Escalas da US-PSI-004. Só os pontos por item são gravados: o texto dos itens fica com o
     * instrumento oficial que o psicólogo aplica (nada de conteúdo de terceiros embutido aqui).
     * PHQ-9, GAD-7 e PCS são de uso livre e nenhuma é teste restrito do SATEPSI.
     * O HADS exige licença (DoD da US-PSI-004): fica DESLIGADO até a licença ser confirmada, e
     * ligar é decisão [W] por env. Nenhuma escala de sono entra sem a mesma confirmação.
     */
    'escalas' => [
        'phq9' => ['nome' => 'PHQ-9 (depressão)', 'itens' => 9, 'max_item' => 3, 'ativa' => true],
        'gad7' => ['nome' => 'GAD-7 (ansiedade)', 'itens' => 7, 'max_item' => 3, 'ativa' => true],
        'pcs' => ['nome' => 'PCS (catastrofização da dor)', 'itens' => 13, 'max_item' => 4, 'ativa' => true],
        'hads' => ['nome' => 'HADS (ansiedade e depressão hospitalar)', 'itens' => 14, 'max_item' => 3, 'ativa' => (bool) env('PSICOLOGIA_HADS_LICENCIADA', false)],
    ],
];