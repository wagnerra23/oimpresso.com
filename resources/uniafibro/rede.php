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
 * - Associação: só dado público (nome, cidade, Instagram, WhatsApp e e-mail DA ASSOCIAÇÃO). Nada de
 *   pessoa: 'diretoria' lista só os CARGOS; nome só com autorização assinada.
 * - Campos da associação: os 4 primeiros blocos (encontros, como_entrar, oferece, contato) aparecem
 *   sempre, com "ainda não informado" quando vazios; os outros só aparecem quando preenchidos.
 * - As cidades atendidas vêm de 'cidades' (cada cidade aponta a associação que a atende).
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
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Grupos com a Unisul em Tubarão: hidroterapia, alongamento, nutrição e psicologia',
                'Ambulatório gratuito pelo SUS (AMASF, na Unesc)',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [
                'Unesc (AMASF)',
                'Unisul',
            ],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [
                'Criação do AMASF, ambulatório gratuito pelo SUS na Unesc',
                '14 núcleos no Sul do estado',
                'A causa levada a uma audiência pública em Brasília',
            ],
        ],
        'aficor' => [
            'sigla' => 'AFICOR',
            'nome' => 'Associação de Fibromiálgicos de Concórdia e Região do Alto Uruguai Catarinense',
            'cidade' => 'Concórdia',
            'regiao' => 'Oeste',
            'desde' => '2021',
            'instagram' => 'aficor2021',
            'historia' => 'A primeira a nascer no Oeste. Já fez cinco congressos regionais sobre fibromialgia em Concórdia, o último em novembro de 2026.',
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Palestras em empresas e escolas',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [
                'Universidade do Contestado (UNC) — cursos de Medicina e Psicologia',
            ],
            'cnpj' => '',
            'utilidade_publica' => 'Estadual — Lei nº 19.025, de 24/07/2024',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [
                'Cinco congressos regionais sobre fibromialgia, o último em novembro de 2026',
                'Declarada de utilidade pública estadual pela Lei nº 19.025/2024',
                'Representa a rede Uniafibro no Grande Oeste, junto com a AFIBROMAR',
            ],
        ],
        'arefi' => [
            'sigla' => 'AREFI',
            'nome' => 'Associação dos Fibromiálgicos de Indaial e Região',
            'cidade' => 'Indaial',
            'regiao' => 'Vale do Itajaí',
            'desde' => '',
            'instagram' => 'arefi_regional_fibromialgia',
            'historia' => 'Grupo de voluntários que atende Indaial e região na busca de direitos e garantias para uma vida mais leve.',
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Seminários sobre fibromialgia',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [
                'AFABLU — Associação de Fibromiálgicos de Blumenau',
            ],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [
                'Parceira da AFABLU no 2º Seminário Regional de Fibromialgia, em Blumenau (outubro de 2026)',
            ],
        ],
        'afibromar' => [
            'sigla' => 'AFIBROMAR',
            'nome' => 'Associação de Fibromialgia de Maravilha e Região',
            'cidade' => 'Maravilha',
            'regiao' => 'Oeste',
            'desde' => '',
            'instagram' => 'afibromar2025',
            'historia' => 'Grupo para pessoas com fibromialgia de Maravilha e região, no Oeste de Santa Catarina.',
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Brechó solidário',
                'Informação sobre direitos, como a avaliação biopsicossocial e a carteira CIPF',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [
                'Doar peças para o Brechó Solidário',
                'Empresa Amiga: empresas que apoiam a associação',
            ],
            'diretoria' => [],
            'conquistas' => [
                'Representa a rede Uniafibro no Grande Oeste, junto com a AFICOR',
            ],
        ],
        'afasj' => [
            'sigla' => 'AFASJ',
            'nome' => 'Associação de Fibromialgia e Amigos de São José',
            'cidade' => 'São José',
            'regiao' => 'Grande Florianópolis',
            'desde' => '',
            'instagram' => 'associacaofibromialgiaamigossj',
            'historia' => 'Associação de Fibromialgia e Amigos de São José: acolhimento, união e luta pelos direitos das pessoas com fibromialgia.',
            'encontros' => 'Um encontro por mês.',
            'como_entrar' => 'Leve laudo médico, documento com foto e comprovante de residência.',
            'mensalidade' => '',
            'oferece' => [
                'Encontros de acolhimento',
                'Visitas às unidades de saúde para apresentar a associação',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [],
        ],
        'afagas' => [
            'sigla' => 'AFAGAS',
            'nome' => 'Associação de Fibromialgia de Gaspar',
            'cidade' => 'Gaspar',
            'regiao' => 'Vale do Itajaí',
            'desde' => '',
            'instagram' => 'afagas2026',
            'historia' => 'Um grupo de pessoas dispostas a batalhar por seus direitos e por um atendimento digno e com respeito. O lema: "Não é eu, não é você, e sim nós".',
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Arte que Cura: oficinas de arte',
                'Oficina Arte que Cura',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [
                'Participou da 11ª Conferência Municipal de Saúde de Gaspar (novembro de 2026)',
            ],
        ],
        'ascaf' => [
            'sigla' => 'ASCAF',
            'nome' => 'Associação Sul Cocalense de Apoio aos Fibromiálgicos',
            'cidade' => 'Cocal do Sul',
            'regiao' => 'Sul',
            'desde' => '',
            'instagram' => 'ascaf10',
            'historia' => 'Associação Sul Cocalense de Apoio aos Fibromiálgicos, de Cocal do Sul.',
            'encontros' => '',
            'como_entrar' => '',
            'mensalidade' => '',
            'oferece' => [
                'Atividades físicas ao ar livre',
                'Encontros de convivência',
            ],
            'whatsapp' => '',
            'email' => '',
            'parceiros' => [
                'Secretaria Municipal de Saúde de Cocal do Sul',
            ],
            'cnpj' => '',
            'utilidade_publica' => '',
            'estatuto_url' => '',
            'contas_url' => '',
            'ajudar' => [],
            'diretoria' => [],
            'conquistas' => [],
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
            'nivel' => 'municipal', 'cidade' => 'tubarao', 'numero' => 'Lei 4.027', 'data' => '2014',
            'titulo' => 'Semana Municipal da Fibromialgia',
            'resumo' => 'Institui a Semana Municipal de Conscientização e Enfrentamento à Fibromialgia, na semana de 12 de maio.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Fonte por enquanto: notícia da Folha Regional',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'tubarao', 'numero' => 'Lei 5.545', 'data' => '21/09/2021',
            'titulo' => 'Atendimento preferencial e atendimento especializado',
            'resumo' => 'Inclui quem tem fibromialgia nos programas de atendimento médico especializado do município e garante atendimento preferencial em empresas públicas, concessionárias e permissionárias de serviço público. Regulamentada pelo Decreto 6.421/2022; vale com o cartão municipal da fibromialgia, pedido no Protocolo Web ou no Facilita Tubarão.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Decreto 6.421/2022 e cartão municipal noticiados pela Prefeitura; falta conferir o texto da lei no site oficial',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'tubarao', 'numero' => 'Projeto de Lei 40/2025', 'data' => 'agosto de 2025',
            'titulo' => 'Fibromialgia como deficiência em Tubarão',
            'resumo' => 'Reconhece a fibromialgia como deficiência no município, com atendimento prioritário, acessibilidade e isenção de taxa de inscrição em concurso e de taxas municipais. Aprovado pela Câmara em agosto de 2025. Ainda estamos conferindo a sanção e o número da lei.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Projeto 40/2025 no sistema da Câmara de Tubarão e notícia da UNITV',
        ],
        [
            'nivel' => 'municipal', 'cidade' => 'laguna', 'numero' => 'Lei de 2021', 'data' => '2021',
            'titulo' => 'Dia da fibromialgia, fila e vaga preferencial',
            'resumo' => 'Institui o Dia Municipal da Fibromialgia (12 de maio), filas preferenciais e vagas de estacionamento preferencial. Ainda estamos conferindo o número e o texto sancionado.',
            'situacao' => 'verificacao', 'oficial' => '',
            'guia' => '', 'nota' => 'Fonte por enquanto: projeto de lei de 2021 no site da Câmara de Laguna',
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
    'eventos' => [
        ['associacao' => 'afibromar', 'data' => '2026-12-05', 'hora' => '8h às 17h', 'titulo' => 'Brechó Solidário', 'local' => 'Sede do Fla Maravilha, Rua Palmitos, 730, Bela Vista', 'cidade' => 'Maravilha', 'link' => 'https://www.instagram.com/p/DgQnsnLJ3cb/'],
    ],
    'noticias' => [
        ['associacao' => 'afagas', 'data' => '2026-12-01', 'titulo' => 'Recesso de fim de ano', 'resumo' => 'Na primeira quinzena de dezembro a AFAGAS segue compartilhando informativos no grupo. Depois entra em férias e retoma as atividades no próximo ano.', 'link' => 'https://www.instagram.com/p/DgZ04KQvSdr/'],
        ['associacao' => 'afagas', 'data' => '2026-11-30', 'titulo' => 'Conversa na Câmara de Gaspar', 'resumo' => 'A AFAGAS esteve no gabinete de uma vereadora para conversar sobre o papel da associação na cidade.', 'link' => 'https://www.instagram.com/p/DgZzUsAB1Qw/'],
        ['associacao' => 'ascaf', 'data' => '2026-11-30', 'titulo' => 'Encontro ao ar livre em Cocal do Sul', 'resumo' => 'Os fibromiálgicos de Cocal do Sul fizeram exercícios ao ar livre e dividiram um lanche, num passeio organizado com a Secretaria de Saúde.', 'link' => 'https://www.instagram.com/p/DgY8BDksPht/'],
        ['associacao' => 'afagas', 'data' => '2026-11-27', 'titulo' => 'Na Conferência Municipal de Saúde de Gaspar', 'resumo' => 'A AFAGAS participou da conferência que define as prioridades da saúde da cidade e levou as demandas de quem tem fibromialgia.', 'link' => 'https://www.instagram.com/p/DgRIlVuEe14/'],
        ['associacao' => 'afibromar', 'data' => '2026-11-26', 'titulo' => 'Avaliação biopsicossocial: as novas regras em SC', 'resumo' => 'A AFIBROMAR explica a Nota Técnica nº 001/2026 da Secretaria de Saúde: a avaliação é feita na UBS, por pelo menos dois profissionais (um deles médico), e serve para emitir a CIPF.', 'link' => 'https://www.instagram.com/p/DgOWsIJN2kX/'],
        ['associacao' => 'aficor', 'data' => '2026-11-26', 'titulo' => 'Reunião com a Prefeitura de Concórdia', 'resumo' => 'A AFICOR se reuniu com a Prefeitura, a Saúde, o Controle Interno e a Procuradoria para destravar o pedido de fomento da associação.', 'link' => 'https://www.instagram.com/p/DgVsj3jPPub/'],
        ['associacao' => 'afasj', 'data' => '2026-11-26', 'titulo' => 'Visitas às unidades de saúde de São José', 'resumo' => 'A AFASJ visitou as UBS Zanellato (20/11) e Ipiranga (26/11) para apresentar a associação às equipes de saúde.', 'link' => 'https://www.instagram.com/p/DgOKZ4SKtni/'],
        ['associacao' => 'aficor', 'data' => '2026-11-24', 'titulo' => 'Oficinas com Medicina e Psicologia da UNC', 'resumo' => 'Acadêmicos da Universidade do Contestado vão fazer oficinas com a AFICOR sobre mitos e verdades da fibromialgia, uso seguro de medicamentos e acolhimento.', 'link' => 'https://www.instagram.com/p/DgYIdQLI54M/'],
        ['associacao' => 'afibromar', 'data' => '2026-11-16', 'titulo' => 'A rede se organiza por macrorregião', 'resumo' => 'A Uniafibro-SC vai atuar pelas macrorregiões de saúde do estado. No Grande Oeste, a AFICOR e a AFIBROMAR dividem a representação.', 'link' => 'https://www.instagram.com/p/Df0rM4mtD2M/'],
        ['associacao' => 'aficor', 'data' => '2026-11-06', 'titulo' => 'V Congresso Regional de Fibromialgia', 'resumo' => 'O quinto congresso da AFICOR reuniu pacientes e profissionais na Casa da Cultura de Concórdia.', 'link' => 'https://www.instagram.com/p/DfhjOYwFoBe/'],
        ['associacao' => 'agfesc', 'data' => '2026-10-30', 'titulo' => 'Parceria com a Unisul em Tubarão', 'resumo' => 'Em Tubarão, um grupo da AGFESC é acompanhado por um projeto da Unisul, com fisioterapia, nutrição e psicologia.', 'link' => 'https://www.instagram.com/p/DfIFhSLPlGN/'],
        ['associacao' => 'arefi', 'data' => '2026-10-10', 'titulo' => '2º Seminário Regional de Fibromialgia, em Blumenau', 'resumo' => 'A AFABLU promoveu o seminário em parceria com a AREFI, no auditório do SESI, com entrada gratuita.', 'link' => 'https://www.instagram.com/p/Ddqu_TsxV19/'],
    ],
];
