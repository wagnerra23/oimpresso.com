<?php

declare(strict_types=1);

/*
 * Biblioteca de leis da VivaFibro: leis que entram só no sistema, nunca no site ([W] 2026-12-15:
 * "deixar isso só na vivafibro"). O site lê resources/uniafibro/rede.php; este arquivo não.
 *
 * Importado por BibliotecaDeLeis::importarDaVivaFibro() com publicar_site = 0. Lei achada só por busca,
 * sem o texto oficial lido, entra como 'verificacao'. Levantamento completo e fontes:
 * memory/clientes/uniafibro/legislacao-fibromialgia.md.
 */

return [
    [
        'nivel' => 'federal', 'uf' => null, 'cidade' => null, 'numero' => 'Lei 15.422', 'data' => '03/06/2026',
        'titulo' => 'Diretrizes para dor crônica',
        'resumo' => 'Diretrizes para o cuidado da dor crônica e Dia Nacional em 5 de julho.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => '', 'nota' => 'Do levantamento AFIBROVIDAMS; conferir no Planalto',
    ],
    [
        'nivel' => 'federal', 'uf' => null, 'cidade' => null, 'numero' => 'Lei 14.624', 'data' => '2023',
        'titulo' => 'Cordão de girassol',
        'resumo' => 'Cordão de girassol para identificar deficiências ocultas.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => '', 'nota' => 'Do levantamento AFIBROVIDAMS; conferir no Planalto',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'SC', 'cidade' => null, 'numero' => 'Lei 18.862', 'data' => '31/01/2024',
        'titulo' => 'Maio Roxo',
        'resumo' => 'Inclui o Maio Roxo no calendário oficial do estado.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://portalelegis.alesc.sc.gov.br/proposicoes/KXgvD/tramitacoes', 'nota' => 'Conferida no e-Legis em 15/12/2026',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'SC', 'cidade' => null, 'numero' => 'Lei 18.162', 'data' => '14/07/2021',
        'titulo' => 'Programa Estadual de Cuidados',
        'resumo' => 'Programa Estadual de Cuidados à pessoa com fibromialgia. O serviço foi relatado como interrompido em 2025.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://portalelegis.alesc.sc.gov.br/proposicoes/processo-legislativo?search=fibromialgia&arquivados=1', 'nota' => 'Conferida no e-Legis em 15/12/2026; veto parcial',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'SC', 'cidade' => null, 'numero' => 'Lei 19.417', 'data' => '27/08/2025',
        'titulo' => 'Semana da Dor Crônica',
        'resumo' => 'Semana Estadual de Enfrentamento da Dor Crônica.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://portalelegis.alesc.sc.gov.br/proposicoes/Kg1Q0/tramitacoes', 'nota' => 'Conferida no e-Legis em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'São José', 'numero' => 'Lei 6.391', 'data' => '2024',
        'titulo' => 'Pessoa com deficiência no município',
        'resumo' => 'A pessoa com fibromialgia é considerada pessoa com deficiência em São José, para todos os efeitos legais.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmsj.sc.gov.br/proposicoes/pesquisa/0/1/0/88643', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'São José', 'numero' => 'Lei 6.241', 'data' => '31/05/2023',
        'titulo' => 'Carteira municipal (CIPFIBRO)',
        'resumo' => 'Carteira para atendimento preferencial, pedida com relatório médico. 1ª via grátis, vale 5 anos. Regulamentada pelo Decreto 19.347/2023.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmsj.sc.gov.br/proposicoes/pesquisa/0/1/0/76696', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'São José', 'numero' => 'Lei 5.400', 'data' => '12/06/2014',
        'titulo' => 'Semana Municipal da Fibromialgia',
        'resumo' => 'Semana municipal de conscientização, na semana de 12 de maio.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmsj.sc.gov.br/proposicoes/pesquisa/0/1/0/30300', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'Florianópolis', 'numero' => 'Lei 11.252', 'data' => '10/06/2024',
        'titulo' => 'Pessoa com deficiência no município',
        'resumo' => 'Mesmos direitos da pessoa com deficiência em Florianópolis.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmf.sc.gov.br/proposicoes/pesquisa/0/1/0/98663', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'Florianópolis', 'numero' => 'Lei 11.281', 'data' => '30/07/2024',
        'titulo' => 'Prioridade e carteira municipal',
        'resumo' => 'Prioridade em filas, estacionamento, eventos e transporte. Carteira grátis, emitida em até 30 dias, vale 5 anos.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmf.sc.gov.br/proposicoes/pesquisa/0/1/0/99445', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'Florianópolis', 'numero' => 'Lei 11.485', 'data' => '14/11/2025',
        'titulo' => 'Amplia para fadiga crônica e SDRC',
        'resumo' => 'Estende a Lei 11.252 à fadiga crônica e à dor regional complexa.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmf.sc.gov.br/proposicoes/pesquisa/0/1/0/111448', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'SC', 'cidade' => 'Florianópolis', 'numero' => 'Lei 10.941', 'data' => '16/12/2022',
        'titulo' => 'Dia Municipal da Fibromialgia',
        'resumo' => 'Dia municipal de conscientização, 12 de maio.',
        'situacao' => 'vigor', 'confianca' => 'alta', 'oficial' => 'https://www.cmf.sc.gov.br/proposicoes/pesquisa/0/1/0/88239', 'nota' => 'Conferida no site da Câmara em 15/12/2026',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MS', 'cidade' => null, 'numero' => 'Lei 6.468', 'data' => '2025',
        'titulo' => 'Pessoa com deficiência, conforme a LBI',
        'resumo' => 'A pessoa com fibromialgia poderá ser reconhecida como PcD desde que atenda aos requisitos da LBI (Lei 13.146/2015). Em vigor desde 03/09/2025; o TJMS já a aplicou em concurso.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://al.ms.gov.br/Noticias/143242/blei-b-portadores-de-fibromialgia-sao-reconhecidos-como-pessoas-com-deficiencia-em-ms', 'nota' => 'Revisada em 15/12/2026 por busca; texto oficial não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MS', 'cidade' => null, 'numero' => 'Lei 3.530', 'data' => '24/06/2008',
        'titulo' => 'Atendimento prioritário',
        'resumo' => 'Prioridade em estabelecimentos comerciais e de serviços. A fibromialgia entrou pela Lei 5.450, de 09/12/2019.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => '', 'nota' => 'Revisada em 15/12/2026 por busca; texto oficial não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MS', 'cidade' => null, 'numero' => 'Resolução CIB/SES-MS 1.365', 'data' => '2026',
        'titulo' => 'Fluxo estadual de avaliação e laudo',
        'resumo' => 'Fluxo no SUS de atendimento, avaliação, laudo, caracterização de deficiência e reabilitação, para fibromialgia, fadiga crônica e dor regional complexa. Não cria carteira.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => '', 'nota' => 'Revisada em 15/12/2026 por busca; DOE nº 12.281, homologada na 400ª reunião da CIB',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'MS', 'cidade' => 'Campo Grande', 'numero' => 'Lei 6.491', 'data' => '2020',
        'titulo' => 'Prioridade e vagas',
        'resumo' => 'Atendimento prioritário em locais públicos e privados e uso das vagas de idosos e gestantes. A carteirinha sai pela Sesau, no Portal Cuida Mais.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Revisada em 15/12/2026 por busca; texto oficial não lido',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'MS', 'cidade' => 'Caarapó', 'numero' => 'Lei 1.610', 'data' => '11/06/2024',
        'titulo' => 'Carteira municipal',
        'resumo' => 'Carteira de identificação, regulamentada pelo Decreto 232/2025 e emitida pela Secretaria Municipal de Saúde.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://caarapo.ms.gov.br/wp-content/uploads/2025/04/Lei-Municipal-1.610_2024-Dispoe-sobre-a-Criacao-da-Carteira-de-identificacao-da-Pessoa-com-Fibromialgia.pdf', 'nota' => 'Revisada em 15/12/2026 por busca; texto oficial não lido',
    ],
    [
        'nivel' => 'municipal', 'uf' => 'MS', 'cidade' => 'Naviraí', 'numero' => 'Lei 2.305', 'data' => '2020',
        'titulo' => 'Prioridade com cartão',
        'resumo' => 'Atendimento prioritário com cartão de identificação.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://transparencia.navirai.ms.gov.br/wp-content/uploads/2021/03/lei2305-20-atendimento-prioritario-as-pessoas-com-fibromialgia.pdf', 'nota' => 'Revisada em 15/12/2026 por busca; texto oficial não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'AM', 'cidade' => null, 'numero' => 'Lei 6.568', 'data' => '06/11/2023',
        'titulo' => 'Fibromialgia na lei da pessoa com deficiência',
        'resumo' => 'Inclui a fibromialgia na Lei Promulgada 241/2015 e dá acesso à carteira CIPcD (Sejusc, app Sasi).',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'AP', 'cidade' => null, 'numero' => 'Lei 2.889', 'data' => '12/09/2023',
        'titulo' => 'Política estadual e direitos de PcD',
        'resumo' => 'Política de atendimento, mesmos direitos da pessoa com deficiência e multa para quem descumprir.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PA', 'cidade' => null, 'numero' => 'Lei 9.940', 'data' => '2023',
        'titulo' => 'Programa estadual e vagas',
        'resumo' => 'Programa de atendimento e vagas de estacionamento (art. 47 da LBI).',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://bancodeleis.alepa.pa.gov.br/arquivos/lei9940_2023_98895.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PA', 'cidade' => null, 'numero' => 'Lei 10.090', 'data' => '2023',
        'titulo' => 'Laudo sem prazo de validade',
        'resumo' => 'Laudo pericial com validade indeterminada.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://bancodeleis.alepa.pa.gov.br/arquivos/lei10090_2023_32135.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RO', 'cidade' => null, 'numero' => 'Lei 5.137', 'data' => '08/11/2021',
        'titulo' => 'Carteira estadual',
        'resumo' => 'Cria a carteira de identificação; órgão emissor não localizado.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://diof.ro.gov.br/data/uploads/2021/11/Suplementar-08-11-2021.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RR', 'cidade' => null, 'numero' => 'Lei 1.922', 'data' => '18/01/2024',
        'titulo' => 'Fibromialgia no Estatuto da PcD',
        'resumo' => 'Inclui a fibromialgia como deficiência no Estatuto estadual (Lei 965/2014).',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://atos.tjrr.jus.br/files/compilado095346202406206674346ad1b1a.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RR', 'cidade' => null, 'numero' => 'Lei 1.949', 'data' => '08/03/2024',
        'titulo' => 'Política estadual',
        'resumo' => 'Política de proteção; diagnóstico por reumatologista, fisiatra ou especialista em dor.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'TO', 'cidade' => null, 'numero' => 'Lei 3.989', 'data' => '22/07/2022',
        'titulo' => 'Carteira estadual (CIPF)',
        'resumo' => 'Carteira emitida pela SES-TO, online ou presencial, com prioridade em filas. Regulamentada pelo Decreto 7.010/2025.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'TO', 'cidade' => null, 'numero' => 'Lei 4.349', 'data' => '08/01/2024',
        'titulo' => 'Política estadual',
        'resumo' => 'Política de proteção; alteração de 2026 incluiria equiparação a PcD (a confirmar).',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.al.to.leg.br/arquivo/68216', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MA', 'cidade' => null, 'numero' => 'Lei 11.543', 'data' => '2021',
        'titulo' => 'Direitos da pessoa com deficiência',
        'resumo' => 'Estende à fibromialgia os direitos da pessoa com deficiência: prioridade e vagas.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MA', 'cidade' => null, 'numero' => 'Lei 12.556', 'data' => '05/05/2025',
        'titulo' => 'Laudo sem prazo de validade',
        'resumo' => 'Laudo com validade indeterminada, inclusive para benefícios estaduais e aposentadoria do servidor.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PI', 'cidade' => null, 'numero' => 'Lei 7.944', 'data' => '09/01/2023',
        'titulo' => 'Política estadual',
        'resumo' => 'Política de proteção e estudos epidemiológicos, sem carteira.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://sapl.al.pi.leg.br/media/sapl/public/normajuridica/2023/5500/7.944_9_janeiro.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'CE', 'cidade' => null, 'numero' => 'Lei 17.585', 'data' => '03/08/2021',
        'titulo' => 'Atendimento prioritário',
        'resumo' => 'Prioridade de atendimento; atestado basta; carteira facultativa por associações. Alterada pela Lei 18.787/2024.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www2.al.ce.gov.br/legislativo/legislacao5/leis2021/lei17585pl45919.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RN', 'cidade' => null, 'numero' => 'Lei 11.122', 'data' => '02/06/2022',
        'titulo' => 'Política estadual',
        'resumo' => 'Política de proteção; notícias citam equiparação a PcD, prioridade e vagas (artigo não conferido).',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.al.rn.leg.br/storage/legislacao/2022/mao9hfr2u8ovy2xjmen404o8shy7vn.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PB', 'cidade' => null, 'numero' => 'Lei 11.530', 'data' => '03/12/2019',
        'titulo' => 'Atendimento prioritário',
        'resumo' => 'Prioridade em estabelecimentos.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://sapl.al.pb.leg.br/media/sapl/public/normajuridica/2019/13453/13453_texto_integral.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PE', 'cidade' => null, 'numero' => 'Lei 16.690', 'data' => '11/11/2019',
        'titulo' => 'Atendimento prioritário e carteira',
        'resumo' => 'Prioridade em serviços públicos e privados; carteira emitida pela SES-PE, online desde 2026.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://legis.alepe.pe.gov.br/texto.aspx?id=47971', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'AL', 'cidade' => null, 'numero' => 'Lei 8.293', 'data' => '18/08/2020',
        'titulo' => 'Prioridade, vagas e cartão',
        'resumo' => 'Filas preferenciais, vagas e cartão gratuito emitido pela SESAU com laudo.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'AL', 'cidade' => null, 'numero' => 'Lei 8.460', 'data' => '23/06/2021',
        'titulo' => 'Política estadual e PcD',
        'resumo' => 'Política de proteção; art. 3º considera a pessoa com fibromialgia PcD para todos os efeitos.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'SE', 'cidade' => null, 'numero' => 'Lei 9.293', 'data' => '27/09/2023',
        'titulo' => 'Direitos da pessoa com deficiência',
        'resumo' => 'Estende à pessoa com fibromialgia os direitos da pessoa com deficiência.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://al.se.leg.br/Legislacao/Ordinaria/2023/O92952023.pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'SE', 'cidade' => null, 'numero' => 'Carteira Cipfibro (lei de 2023)', 'data' => '18/08/2023',
        'titulo' => 'Carteira estadual (Cipfibro)',
        'resumo' => 'Carteira válida por 5 anos, emitida pelo Instituto de Identificação da SSP, regulamentada por decreto. Número da lei a confirmar (9.261?).',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'BA', 'cidade' => null, 'numero' => 'Lei 14.886', 'data' => '15/04/2025',
        'titulo' => 'Programa Estadual de Cuidados',
        'resumo' => 'Programa de cuidados no SUS, campanhas e pesquisa; sem regulamentação localizada.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RJ', 'cidade' => null, 'numero' => 'Lei 8.714', 'data' => '27/01/2020',
        'titulo' => 'Tratamento Fora de Domicílio',
        'resumo' => 'Estende o TFD do SUS a pacientes com fibromialgia.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RJ', 'cidade' => null, 'numero' => 'Lei 11.283', 'data' => '2026',
        'titulo' => 'Carteira estadual (Cipfibro)',
        'resumo' => 'Atendimento preferencial; carteira com relatório médico, 5 anos, revalidação sem novo relatório.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MG', 'cidade' => null, 'numero' => 'Lei 24.031', 'data' => '05/01/2022',
        'titulo' => 'Atendimento no SUS',
        'resumo' => 'Diretrizes no SUS para fibromialgia e fadiga crônica: exames, medicamentos, práticas integrativas.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.almg.gov.br/legislacao-mineira/texto/LEI/24031/2022/', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MG', 'cidade' => null, 'numero' => 'Lei 24.508', 'data' => '16/10/2023',
        'titulo' => 'Direitos de PcD com avaliação',
        'resumo' => 'Direitos estaduais de PcD para quem se enquadrar no conceito de deficiência (não é automático).',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.almg.gov.br/legislacao-mineira/texto/LEI/24508/2023/', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'ES', 'cidade' => null, 'numero' => 'Lei 12.086', 'data' => '12/04/2024',
        'titulo' => 'Política estadual e PcD',
        'resumo' => 'Política de proteção; art. 3º considera PcD para todos os efeitos; diagnóstico por especialista.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'ES', 'cidade' => null, 'numero' => 'Lei 12.961', 'data' => '16/10/2026',
        'titulo' => 'Carteira estadual (CEIPF)',
        'resumo' => 'Cria a carteira estadual; emissão depende de regulamento.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PR', 'cidade' => null, 'numero' => 'Lei 22.278', 'data' => '2024',
        'titulo' => 'Pessoa com deficiência',
        'resumo' => 'Reconhece a pessoa com fibromialgia como PcD no estado.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'PR', 'cidade' => null, 'numero' => 'Lei 22.755', 'data' => '2025',
        'titulo' => 'Atendimento prioritário',
        'resumo' => 'Inclui a fibromialgia no atendimento prioritário (Lei 14.165/2003).',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'RS', 'cidade' => null, 'numero' => 'Lei 15.606', 'data' => '29/04/2021',
        'titulo' => 'Política estadual (Lei Daniel Lenz)',
        'resumo' => 'Política de proteção e centros de referência. No SUS, Nota Técnica SES-RS 15/2023 orienta a atenção primária.',
        'situacao' => 'verificacao', 'confianca' => 'baixa', 'oficial' => '', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'GO', 'cidade' => null, 'numero' => 'Lei 19.197', 'data' => '07/01/2016',
        'titulo' => 'Atenção integral no SUS',
        'resumo' => 'Política de atenção integral no SUS; alterada pela Lei 22.190/2023.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://legisla.casacivil.go.gov.br/api/v2/pesquisa/legislacoes/98380/pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'GO', 'cidade' => null, 'numero' => 'Lei 20.873', 'data' => '08/10/2020',
        'titulo' => 'Prioridade e vagas',
        'resumo' => 'Atendimento preferencial e vagas; Lei 24.361/2026 cria cartão no veículo e o laço roxo.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://legisla.casacivil.go.gov.br/api/v2/pesquisa/legislacoes/103468/pdf', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MT', 'cidade' => null, 'numero' => 'Lei 11.554', 'data' => '04/11/2021',
        'titulo' => 'Política estadual e PcD',
        'resumo' => 'Art. 3º: pessoa com fibromialgia é PcD para todos os efeitos legais.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.al.mt.gov.br/norma-juridica/urn:lex:br;mato.grosso:estadual:lei.ordinaria:2021-11-04;11554/gerar-pdf-redacao', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'MT', 'cidade' => null, 'numero' => 'Lei 12.599', 'data' => '05/07/2024',
        'titulo' => 'Carteira estadual',
        'resumo' => 'Carteira emitida pela SES-MT, digital ou impressa; regulamentação cobrada em 2025.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.al.mt.gov.br/norma-juridica/urn:lex:br;mato.grosso:estadual:lei.ordinaria:2024-07-05;12599/gerar-pdf-redacao', 'nota' => 'Busca em 15/12/2026, texto não lido',
    ],
    [
        'nivel' => 'estadual', 'uf' => 'DF', 'cidade' => null, 'numero' => 'Lei 7.336', 'data' => '2023',
        'titulo' => 'Pessoa com deficiência (suspensa)',
        'resumo' => 'Equiparava a PcD. Art. 1º suspenso pelo TJDFT em jun/2025; o STF manteve a suspensão.',
        'situacao' => 'verificacao', 'confianca' => 'media', 'oficial' => 'https://www.tjdft.jus.br/institucional/imprensa/noticias/2025/junho/tjdft-suspende-lei-que-equipara-fibromialgia-a-deficiencia-no-df', 'nota' => 'Suspensa: não usar como direito',
    ],
];
