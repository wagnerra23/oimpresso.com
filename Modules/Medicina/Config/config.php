<?php

/*
 * Parâmetros do Modules/Medicina (ADR 0461 · lote 2).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote `medicina_module`
 * do superadmin (mais o `linhacuidado_module`, de que o Medicina depende) + permissão do papel.
 */
return [
    'name' => 'Medicina',

    // Especialidade declarada no perfil do médico (US-MED-001). Não muda o que o médico pode
    // fazer: toda nota com a marca de psiquiatria fica restrita a médicos (US-MED-005).
    'especialidades' => [
        'reumatologia' => 'Reumatologia',
        'medicina_dor' => 'Medicina da dor',
        'clinica_medica' => 'Clínica médica / MFC',
        'psiquiatria' => 'Psiquiatria',
        'outra' => 'Outra especialidade',
    ],

    // CID-10 favoritos do prontuário (US-MED-001). M79.7 abre a lista. O campo aceita qualquer
    // código CID-10 bem formado; a lista só acelera os mais usados na linha da fibromialgia.
    'cid_favoritos' => [
        'M79.7' => 'Fibromialgia',
        'M79.1' => 'Mialgia',
        'R52.2' => 'Outra dor crônica',
        'G47.0' => 'Distúrbios do início e da manutenção do sono',
        'F32.9' => 'Episódio depressivo não especificado',
        'F41.1' => 'Ansiedade generalizada',
        'M54.5' => 'Dor lombar baixa',
        'E03.9' => 'Hipotireoidismo não especificado',
        'E55.9' => 'Deficiência de vitamina D não especificada',
        'M35.3' => 'Polimialgia reumática',
        'M06.9' => 'Artrite reumatoide não especificada',
        'M32.9' => 'Lúpus eritematoso disseminado não especificado',
        'G93.3' => 'Síndrome da fadiga pós-viral',
    ],

    // Guarda mínima do prontuário médico: 20 anos a partir do último registro (CFM 1.821/2007).
    'guarda_anos' => 20,

    /*
     * Questionários que o médico aplica e cujo escore o oimpresso calcula (US-MED-003).
     * A tela diz "escore calculado" — nunca diagnóstico nem faixa interpretativa (RDC 657/2022,
     * ADR 0461 D8). Rótulos curtos dos itens; a escala de resposta vai em `opcoes`.
     *
     * WPI e SSS (ACR 2016) NÃO estão aqui: a soma e o critério moram só no núcleo regulado do
     * DiagnosticoFibro (ADR 0458 D7). O Medicina mostra a avaliação ASSINADA de lá, pelo contrato
     * do núcleo `ForneceAvaliacaoAssinada`.
     */
    'instrumentos' => [
        'phq9' => [
            'nome' => 'PHQ-9',
            'periodo' => 'Nas últimas 2 semanas',
            'opcoes' => ['Nenhuma vez', 'Vários dias', 'Mais da metade dos dias', 'Quase todos os dias'],
            'itens' => [
                'Pouco interesse ou prazer em fazer as coisas',
                'Sentir-se para baixo, deprimido(a) ou sem esperança',
                'Dificuldade para dormir, ou dormir demais',
                'Cansaço ou pouca energia',
                'Pouco apetite, ou comer demais',
                'Sentir-se mal consigo mesmo(a)',
                'Dificuldade para se concentrar',
                'Lentidão ou agitação que outras pessoas notam',
                'Pensamentos de que seria melhor estar morto(a) ou de se ferir',
            ],
            // Item que, pontuado, pede ao médico revisar com o paciente. Não é diagnóstico.
            'item_atencao' => 8,
        ],
        'gad7' => [
            'nome' => 'GAD-7',
            'periodo' => 'Nas últimas 2 semanas',
            'opcoes' => ['Nenhuma vez', 'Vários dias', 'Mais da metade dos dias', 'Quase todos os dias'],
            'itens' => [
                'Sentir-se nervoso(a), ansioso(a) ou no limite',
                'Não conseguir parar ou controlar a preocupação',
                'Preocupar-se demais com coisas diferentes',
                'Dificuldade para relaxar',
                'Inquietação a ponto de ser difícil ficar parado(a)',
                'Ficar facilmente aborrecido(a) ou irritado(a)',
                'Sentir medo, como se algo terrível fosse acontecer',
            ],
        ],
        'isi' => [
            'nome' => 'ISI',
            'periodo' => 'Nas últimas 2 semanas',
            'opcoes' => ['0', '1', '2', '3', '4'],
            'itens' => [
                'Dificuldade para pegar no sono (0 nenhuma · 4 muito grave)',
                'Dificuldade para manter o sono (0 nenhuma · 4 muito grave)',
                'Despertar cedo demais (0 nenhum · 4 muito grave)',
                'Insatisfação com o sono atual (0 muito satisfeito · 4 muito insatisfeito)',
                'Quanto os outros percebem o problema de sono (0 nada · 4 extremamente)',
                'Preocupação com o problema de sono (0 nada · 4 extremamente)',
                'Interferência do sono no dia a dia (0 nada · 4 extremamente)',
            ],
        ],
    ],

    /*
     * Receita pela Memed (US-MED-002 · ADR 0461 D6). Ponto de integração preparado, NÃO ligado:
     * o Medicina não tem prescritor próprio. Antes de ligar, confirmar se a Memed cobre a receita
     * de controle especial pelo SNCR (RDC Anvisa 1.000/2025) [a conferir]. Quem implementar
     * a US registra uma classe que cumpre `Modules\Medicina\Contracts\PrescricaoEletronica`.
     */
    'memed' => [
        // Ligar só com o contrato da Memed assinado e um adaptador registrado no provider.
        'habilitado' => (bool) env('MEDICINA_MEMED_HABILITADO', false),
    ],

    /*
     * Kit de exames do diagnóstico diferencial da fibromialgia (US-MED-006). Lista de PEDIDO: o médico
     * escolhe o que pede; o sistema não interpreta resultado nem sugere hipótese (ADR 0461 D8).
     */
    'kit_exames' => [
        'hemograma' => 'Hemograma completo',
        'vhs' => 'VHS',
        'pcr' => 'Proteína C reativa (PCR)',
        'tsh' => 'TSH',
        'cpk' => 'CPK',
        'fan' => 'Fator antinuclear (FAN)',
        'vitamina_d' => '25-OH vitamina D',
        'vitamina_b12' => 'Vitamina B12',
        'ferritina' => 'Ferritina',
    ],
];
