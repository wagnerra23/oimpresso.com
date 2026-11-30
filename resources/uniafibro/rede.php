<?php

/*
 * Dados da rede no site uniafibro.com.br: associações, biblioteca de leis, notícias e agenda.
 *
 * Por enquanto o conteúdo fica aqui, versionado. Depois as associações enviam pelo painel e a
 * Uniafibro aprova antes de publicar ([W] 2026-11-30: "o conteúdo vai vir depois com os usuários").
 *
 * Regras:
 * - Só entra lei conferida no site oficial da Câmara, da Prefeitura, da Alesc ou do Planalto.
 *   Lei sem texto oficial achado entra como 'verificacao', sem link.
 * - Associação: só dado público (nome, cidade, Instagram da própria associação). Nada de pessoa.
 * - Notícia e evento: só com aprovação [W], sem nome nem foto de pessoa sem autorização assinada.
 * - Os textos explicativos de cada lei continuam nas páginas de Direitos (campo 'guia').
 */

return [
    'associacoes' => [
        'agfesc' => [
            'sigla' => 'AGFESC',
            'nome' => 'Associação Girassóis Fibromiálgicos do Extremo Sul Catarinense',
            'cidade' => 'Criciúma',
            'regiao' => 'Sul',
            'desde' => '2020',
            'instagram' => 'assgirassoisfibromialgicossc',
            'historia' => 'Em 2020, em plena pandemia, um grupo de mulheres com fibromialgia se reuniu em Criciúma. Levou a demanda à Prefeitura, à Câmara e à Unesc, e a universidade criou o AMASF, ambulatório gratuito pelo SUS. Hoje tem 14 núcleos no Sul, grupos com a Unisul em Tubarão e já levou a causa a uma audiência pública em Brasília.',
        ],
        'aficor' => [
            'sigla' => 'AFICOR',
            'nome' => 'Associação de Fibromiálgicos de Concórdia e Região do Alto Uruguai Catarinense',
            'cidade' => 'Concórdia',
            'regiao' => 'Oeste',
            'desde' => '2021',
            'instagram' => 'aficor2021',
            'historia' => 'A primeira a nascer no Oeste. Já fez cinco congressos regionais sobre fibromialgia em Concórdia, o último em novembro de 2026.',
        ],
        'arefi' => [
            'sigla' => 'AREFI',
            'nome' => 'Associação dos Fibromiálgicos de Indaial e Região',
            'cidade' => 'Indaial',
            'regiao' => 'Vale do Itajaí',
            'desde' => '',
            'instagram' => 'arefi_regional_fibromialgia',
            'historia' => '',
        ],
        'afibromar' => [
            'sigla' => 'AFIBROMAR',
            'nome' => 'Associação de Fibromialgia de Maravilha e Região',
            'cidade' => 'Maravilha',
            'regiao' => 'Oeste',
            'desde' => '',
            'instagram' => 'afibromar2025',
            'historia' => '',
        ],
        'afasj' => [
            'sigla' => 'AFASJ',
            'nome' => 'Associação de Fibromialgia e Amigos de São José',
            'cidade' => 'São José',
            'regiao' => 'Grande Florianópolis',
            'desde' => '',
            'instagram' => 'associacaofibromialgiaamigossj',
            'historia' => '',
        ],
        'afagas' => [
            'sigla' => 'AFAGAS',
            'nome' => 'Associação de Fibromialgia de Gaspar',
            'cidade' => 'Gaspar',
            'regiao' => 'Vale do Itajaí',
            'desde' => '',
            'instagram' => 'afagas2026',
            'historia' => '',
        ],
        'ascaf' => [
            'sigla' => 'ASCAF',
            'nome' => 'Associação Sul Cocalense de Apoio aos Fibromiálgicos',
            'cidade' => 'Cocal do Sul',
            'regiao' => 'Sul',
            'desde' => '',
            'instagram' => 'ascaf10',
            'historia' => '',
        ],
    ],

    // Cidades da biblioteca: as das associações e as da região delas com lei já conhecida.
    'cidades' => [
        'criciuma' => ['nome' => 'Criciúma', 'associacao' => 'agfesc'],
        'tubarao' => ['nome' => 'Tubarão', 'associacao' => 'agfesc'],
        'laguna' => ['nome' => 'Laguna', 'associacao' => 'agfesc'],
        'cocal-do-sul' => ['nome' => 'Cocal do Sul', 'associacao' => 'ascaf'],
        'concordia' => ['nome' => 'Concórdia', 'associacao' => 'aficor'],
        'maravilha' => ['nome' => 'Maravilha', 'associacao' => 'afibromar'],
        'indaial' => ['nome' => 'Indaial', 'associacao' => 'arefi'],
        'gaspar' => ['nome' => 'Gaspar', 'associacao' => 'afagas'],
        'sao-jose' => ['nome' => 'São José', 'associacao' => 'afasj'],
    ],

    // nivel: federal | estadual | municipal (com 'cidade'). situacao: vigor | verificacao.
    'leis' => [
        [
            'nivel' => 'federal', 'numero' => 'Lei 15.176', 'data' => '23/07/2025',
            'titulo' => 'Programa nacional e equiparação à pessoa com deficiência',
            'resumo' => 'Cria o programa nacional de proteção da pessoa com fibromialgia no SUS e permite a equiparação à pessoa com deficiência depois da avaliação biopsicossocial.',
            'situacao' => 'vigor', 'oficial' => 'https://www.planalto.gov.br/ccivil_03/_ato2023-2026/2025/lei/L15176.htm',
            'guia' => 'lei-federal', 'nota' => '',
        ],
        [
            'nivel' => 'federal', 'numero' => 'Lei 14.705', 'data' => '25/10/2023',
            'titulo' => 'Atendimento pelo SUS',
            'resumo' => 'Diretrizes para o atendimento das pessoas com fibromialgia, fadiga crônica e dor regional complexa no Sistema Único de Saúde.',
            'situacao' => 'vigor', 'oficial' => 'https://www.planalto.gov.br/ccivil_03/_ato2023-2026/2023/lei/L14705.htm',
            'guia' => 'lei-federal', 'nota' => '',
        ],
        [
            'nivel' => 'estadual', 'numero' => 'Lei 18.928', 'data' => '10/06/2024',
            'titulo' => 'Fibromialgia como deficiência em Santa Catarina',
            'resumo' => 'Inclui a fibromialgia (CID M79.7) entre as deficiências da lei estadual e permite ao governo criar a carteira estadual de identificação (CIPF).',
            'situacao' => 'vigor', 'oficial' => 'https://portalelegis.alesc.sc.gov.br/documentos/K9XMa',
            'guia' => 'lei-estadual-sc', 'nota' => '',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'criciuma', 'numero' => 'Lei 8.394', 'data' => '13/07/2023',
            'titulo' => 'Pessoa com deficiência no município',
            'resumo' => 'A pessoa com fibromialgia é considerada pessoa com deficiência em Criciúma, com os direitos das leis e decretos municipais. A Câmara derrubou o veto do prefeito.',
            'situacao' => 'vigor', 'oficial' => 'https://www.camaracriciuma.sc.gov.br/lei-municipal/lei-ordinaria-28/lei-8394-2023-8394',
            'guia' => 'leis-municipais', 'nota' => 'Conferida pela Uniafibro no site da Câmara',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'criciuma', 'numero' => 'Lei 7.764', 'data' => '12/08/2020',
            'titulo' => 'Atendimento preferencial, vaga e ônibus',
            'resumo' => 'Atendimento preferencial em estabelecimentos públicos e privados, vaga de estacionamento com credenciamento e assento preferencial no ônibus municipal.',
            'situacao' => 'vigor', 'oficial' => 'https://www.camaracriciuma.sc.gov.br/lei-municipal/lei-ordinaria-28/lei-no-7764-de-12-de-agosto-de-2020-7764',
            'guia' => 'leis-municipais', 'nota' => 'Conferida pela Uniafibro no site da Câmara',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'criciuma', 'numero' => 'Decreto SG 2.343', 'data' => '2025',
            'titulo' => 'Regras para servidores municipais',
            'resumo' => 'Regulamenta a Lei 8.394/2023 para quem é servidor da prefeitura, com avaliação biopsicossocial. Ainda não achamos o texto publicado.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Citado no Requerimento 19/2026 da Câmara',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'tubarao', 'numero' => 'Lei de 2025', 'data' => 'agosto de 2025',
            'titulo' => 'Fibromialgia como deficiência em Tubarão',
            'resumo' => 'Aprovada pela Câmara em agosto de 2025, segundo notícia da UNITV. Ainda estamos conferindo o número e o texto oficial.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Fonte por enquanto: notícia da UNITV',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'laguna', 'numero' => 'Lei de 2024', 'data' => 'abril de 2024',
            'titulo' => 'Pessoa com deficiência em Laguna',
            'resumo' => 'Lei aprovada em abril de 2024. Ainda estamos conferindo o número e o texto oficial.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Fonte por enquanto: notícia do Agora Laguna',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'laguna', 'numero' => 'Lei de 2025', 'data' => 'outubro de 2025',
            'titulo' => 'Jornada reduzida para servidores',
            'resumo' => 'Reduz a jornada de servidores municipais com fibromialgia. Ainda estamos conferindo o número e o texto oficial.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Fonte por enquanto: notícia do Agora Laguna',
        ],
    ],

    // Preenchido pelo painel das associações, com aprovação da Uniafibro.
    // evento: ['associacao','data' (Y-m-d),'hora','titulo','local','cidade','link']
    // noticia: ['associacao','data' (Y-m-d),'titulo','resumo','link']
    'eventos' => [],
    'noticias' => [],
];
