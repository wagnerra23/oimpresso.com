<?php

/*
 * Oportunidades para as associações da rede e o que cada uma exige.
 *
 * Fonte única: lida pela página pública /oportunidades (UniafibroRedeController) e pela
 * prontidão do painel (Modules\Associacoes\Services\ProntidaoDaRede), que cruza com os
 * documentos que cada associação já enviou. [W] 2026-11-30: "faça todos".
 *
 * Base legal (Lei 13.019/2014, texto compilado no Planalto):
 * - art. 33, V, a: 1, 2 ou 3 anos de existência com CNPJ ativo, para parceria com Município,
 *   DF ou Estado/União; cada ente pode reduzir o prazo se nenhuma organização o atingir.
 * - art. 33, § 1º: acordo de cooperação (sem dinheiro) só exige o estatuto adequado (inciso I).
 * - art. 34: certidões (II), estatuto registrado (III), ata da diretoria atual (V), relação dos
 *   dirigentes (VI) e comprovação do endereço (VII).
 * Emenda impositiva estadual para entidade sem fins lucrativos: só com termo de colaboração ou
 * fomento (Casa Civil SC, resposta ao Pedido de Informação 0128/2023).
 *
 * 'requisitos' usa as chaves de 'documentos'. 'anos' = existência mínima (0 = não há).
 * Não inventar requisito: o que varia por edital ou por cidade fica dito em 'nota'.
 */

return [
    'documentos' => [
        'cnpj' => 'CNPJ ativo',
        'estatuto' => 'Estatuto registrado em cartório',
        'ata_diretoria' => 'Ata de eleição da diretoria atual',
        'relacao_dirigentes' => 'Relação dos dirigentes (nome, RG, CPF e endereço)',
        'comprovante_endereco' => 'Comprovante de que funciona no endereço declarado',
        'certidao' => 'Certidões negativas (Receita, INSS/FGTS, estado e município) em dia',
        'conta_bancaria' => 'Conta bancária em nome da associação',
        'relatorio_anual' => 'Relatório de atividades (prova a experiência)',
        'utilidade_publica_municipal' => 'Título de utilidade pública municipal',
        'utilidade_publica_estadual' => 'Título de utilidade pública estadual',
    ],

    'oportunidades' => [
        'acordo-cooperacao' => [
            'titulo' => 'Acordo de cooperação',
            'resumo' => 'Parceria sem dinheiro com a prefeitura, uma universidade ou o posto de saúde: sala para os encontros, piscina para hidroterapia, estagiários de fisioterapia, psicologia e nutrição.',
            'com_quem' => 'Prefeitura, universidade, posto de saúde',
            'anos' => 0,
            'requisitos' => ['cnpj', 'estatuto'],
            'base' => 'Lei 13.019/2014, art. 33, § 1º',
            'nota' => 'O primeiro passo de toda associação nova: não precisa de tempo de existência.',
        ],
        'fomento-municipal' => [
            'titulo' => 'Parceria com dinheiro da prefeitura',
            'resumo' => 'Termo de fomento ou de colaboração, em geral por chamamento público dos fundos municipais de Saúde ou de Assistência Social.',
            'com_quem' => 'Prefeitura',
            'anos' => 1,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'certidao', 'conta_bancaria', 'relatorio_anual'],
            'base' => 'Lei 13.019/2014, arts. 33 e 34',
            'nota' => 'A prefeitura pode reduzir o prazo de 1 ano se nenhuma organização o cumprir.',
        ],
        'emenda-vereador' => [
            'titulo' => 'Emenda de vereador',
            'resumo' => 'Nas cidades cuja Lei Orgânica tem emenda impositiva, o vereador indica um valor do orçamento para a associação.',
            'com_quem' => 'Câmara de Vereadores',
            'anos' => 1,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'certidao', 'conta_bancaria', 'relatorio_anual'],
            'base' => 'Lei 13.019/2014, arts. 33 e 34 · Lei Orgânica de cada cidade',
            'nota' => 'Confira na Câmara se a cidade tem emenda impositiva e até quando o vereador indica.',
        ],
        'emenda-deputado-estadual' => [
            'titulo' => 'Emenda de deputado estadual',
            'resumo' => 'Emenda impositiva da Alesc: o deputado indica o valor no orçamento do estado e o repasse sai por termo de fomento ou de colaboração.',
            'com_quem' => 'Deputados estaduais (Alesc)',
            'anos' => 3,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'certidao', 'conta_bancaria', 'relatorio_anual'],
            'base' => 'Lei 13.019/2014, art. 33, V, a · Casa Civil SC, Pedido de Informação 0128/2023',
            'nota' => 'O título de utilidade pública estadual ainda não é obrigatório, mas ajuda: há proposta na Alesc para repasse direto às entidades que o têm.',
        ],
        'emenda-deputado-federal' => [
            'titulo' => 'Emenda de deputado federal ou senador',
            'resumo' => 'Emenda ao orçamento da União, executada por um ministério em parceria com a associação.',
            'com_quem' => 'Deputados federais e senadores de SC',
            'anos' => 3,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'certidao', 'conta_bancaria', 'relatorio_anual'],
            'base' => 'Lei 13.019/2014, arts. 33 e 34',
            'nota' => '',
        ],
        'editais-privados' => [
            'titulo' => 'Editais de fundações e empresas',
            'resumo' => 'Programas de responsabilidade social que financiam projetos de saúde, inclusão e geração de renda.',
            'com_quem' => 'Fundações e empresas',
            'anos' => 0,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'conta_bancaria', 'relatorio_anual'],
            'base' => 'Regras de cada edital',
            'nota' => 'Cada edital pede coisas diferentes; estes são os documentos que quase todos pedem.',
        ],
        'conselhos' => [
            'titulo' => 'Vaga nos conselhos municipais',
            'resumo' => 'Cadeira no Conselho de Saúde e no Conselho dos Direitos da Pessoa com Deficiência, onde a cidade decide para onde vai o dinheiro.',
            'com_quem' => 'Conselhos municipais',
            'anos' => 0,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria'],
            'base' => 'Regimento de cada conselho',
            'nota' => 'A eleição das entidades acontece a cada mandato do conselho; pergunte a data na secretaria.',
        ],
        'utilidade-publica' => [
            'titulo' => 'Título de utilidade pública',
            'resumo' => 'Reconhecimento por lei municipal ou estadual. Abre portas para convênios e dá credibilidade para quem doa.',
            'com_quem' => 'Câmara de Vereadores · Alesc',
            'anos' => 0,
            'requisitos' => ['cnpj', 'estatuto', 'ata_diretoria', 'relatorio_anual'],
            'base' => 'Em SC: Lei 18.269/2021 · nas cidades, a lei municipal',
            'nota' => 'O pedido é feito por um vereador ou deputado, que apresenta o projeto de lei.',
        ],
    ],

    // Agenda anual da rede. 'mes' = 1..12; 'quando' = texto livre.
    'agenda' => [
        ['mes' => 1, 'quando' => 'Janeiro a março', 'titulo' => 'Relatório e contas do ano anterior', 'texto' => 'Assembleia, relatório de atividades e prestação de contas. São a base de quase todo pedido do ano.'],
        ['mes' => 5, 'quando' => '12 de maio', 'titulo' => 'Dia Mundial da Fibromialgia · Maio Roxo', 'texto' => 'Sessão na Câmara, iluminação de prédios públicos e matéria na imprensa. Melhor mês para aparecer.'],
        ['mes' => 7, 'quando' => 'Julho e agosto', 'titulo' => 'Visitar vereadores e deputados', 'texto' => 'Antes do orçamento do ano seguinte chegar à Câmara e à Alesc: apresentar a associação e o projeto.'],
        ['mes' => 9, 'quando' => 'Setembro a dezembro', 'titulo' => 'Pedir a emenda', 'texto' => 'As emendas são feitas durante a votação do orçamento do ano seguinte. Fora dessa época, só no outro ano.'],
        ['mes' => 0, 'quando' => 'O ano todo', 'titulo' => 'Certidões em dia', 'texto' => 'Certidão vence. Renovar antes de cada pedido e guardar no painel da associação.'],
    ],
];
