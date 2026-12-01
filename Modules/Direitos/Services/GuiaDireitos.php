<?php

namespace Modules\Direitos\Services;

/**
 * Guia gratuito "Meus direitos com fibromialgia" (US-DIREITOS-001). Conteúdo informativo, o mesmo da trilha
 * do site da Uniafibro (/direitos), versionado aqui para a tela do sistema. Cada seção traz a base legal e o
 * cuidado que a pessoa deve ter; nenhuma promete resultado. Revisar a cada mudança de norma [a conferir pela
 * assessoria jurídica da Uniafibro antes de divulgar a versão nova].
 *
 * Sem valor em reais: limites de valor mudam e ficam com a fonte oficial citada.
 */
class GuiaDireitos
{
    public const VERSAO = '2026-12-01';

    /**
     * @return list<array{chave: string, titulo: string, resumo: string, pontos: list<string>, base_legal: list<string>, cuidado: string|null}>
     */
    public static function secoes(): array
    {
        return [
            [
                'chave' => 'lei_15176',
                'titulo' => 'O que mudou com a Lei 15.176/2025',
                'resumo' => 'A pessoa com fibromialgia pode ser reconhecida como pessoa com deficiência, para todos os efeitos legais, quando uma avaliação biopsicossocial confirmar que a doença causa impedimento de longo prazo no caso dela.',
                'pontos' => [
                    'O reconhecimento não é automático: depende da avaliação biopsicossocial, feita por equipe multiprofissional.',
                    'A avaliação olha o impedimento, as barreiras do dia a dia, a limitação de atividades e a restrição de participação (Lei 13.146/2015, art. 2º, §1º).',
                    'Reconhecida a deficiência, abrem-se os direitos da pessoa com deficiência: prioridade, aposentadoria da LC 142, BPC (se a renda permitir), isenções, cotas e passe livre, cada um com regras próprias.',
                ],
                'base_legal' => ['Lei 15.176/2025', 'Lei 13.146/2015 (Lei Brasileira de Inclusão), art. 2º'],
                'cuidado' => 'O diagnóstico, sozinho, não basta. O que se prova é como a fibromialgia limita a sua vida.',
            ],
            [
                'chave' => 'lei_14705',
                'titulo' => 'Atendimento no SUS (Lei 14.705/2023)',
                'resumo' => 'A Lei 14.705/2023 traz diretrizes para o atendimento integral da pessoa com fibromialgia no SUS, com cuidado multiprofissional.',
                'pontos' => [
                    'A porta de entrada é a UBS (atenção primária). Peça o atendimento e o encaminhamento por escrito.',
                    'O cuidado envolve médico e outros profissionais (fisioterapia, psicologia, nutrição, educação física, serviço social).',
                    'Guarde cópia de tudo: receitas, encaminhamentos, exames e relatórios. Eles formam o seu dossiê.',
                ],
                'base_legal' => ['Lei 14.705/2023'],
                'cuidado' => null,
            ],
            [
                'chave' => 'avaliacao',
                'titulo' => 'Avaliação biopsicossocial: o que é e o que ainda falta',
                'resumo' => 'É a avaliação da deficiência por equipe multiprofissional e interdisciplinar. É ela que transforma o diagnóstico em direito.',
                'pontos' => [
                    'Em Santa Catarina, a UBS é a porta de entrada e a equipe tem no mínimo dois profissionais de áreas diferentes, sendo um deles médico (Deliberação 500/CIB/2026 e Nota Técnica Conjunta 001/2026 SES/FCEE) [conferir a norma estadual vigente].',
                    'O IFBr-M (Índice de Funcionalidade Brasileiro Modificado) é usado como referência, mas ainda NÃO tem decreto regulamentador que o torne o instrumento oficial único da avaliação biopsicossocial. Cada órgão aplica o seu procedimento até lá.',
                    'CID isolado não basta: o Tribunal de Justiça de Santa Catarina (TJSC) tem decidido que o código da doença no laudo, sozinho, não comprova a deficiência. É preciso mostrar o impedimento no caso concreto.',
                    'Descreva limitações reais e mensuráveis: quanto tempo consegue ficar em pé, que tarefas precisa de ajuda, quantos dias por semana.',
                ],
                'base_legal' => ['Lei 13.146/2015, art. 2º, §1º', 'Lei 15.176/2025'],
                'cuidado' => 'Laudo que diz só "paciente com fibromialgia, CID M79.7" costuma ser recusado. Peça que o laudo descreva as limitações.',
            ],
            [
                'chave' => 'inss',
                'titulo' => 'Os 3 caminhos no INSS',
                'resumo' => 'Benefício por incapacidade, aposentadoria da pessoa com deficiência e BPC são caminhos diferentes, com requisitos diferentes.',
                'pontos' => [
                    'Benefício por incapacidade (temporária ou permanente): para quem não consegue trabalhar; exige qualidade de segurado e, em regra, carência. A perícia médica do INSS decide.',
                    'Aposentadoria da pessoa com deficiência (LC 142/2013): por tempo de contribuição com tempo reduzido conforme o grau (grave: 25 anos homem e 20 mulher; moderada: 29 e 24; leve: 33 e 28) ou por idade (60 anos homem e 55 mulher, com 15 anos de contribuição na condição de pessoa com deficiência). Quem define o grau é a avaliação médica e social do INSS.',
                    'BPC/LOAS (Lei 8.742/1993, art. 20): um salário mínimo por mês para a pessoa com deficiência com impedimento de longo prazo (2 anos ou mais) e renda familiar por pessoa de até 1/4 do salário mínimo. Não exige contribuição; exige CadÚnico atualizado. Não é aposentadoria: não paga 13º e não deixa pensão.',
                ],
                'base_legal' => ['LC 142/2013', 'Lei 8.742/1993, art. 20', 'Lei 8.213/1991'],
                'cuidado' => 'O valor do benefício não é calculado aqui: isso é com advogado ou com o próprio INSS (Meu INSS).',
            ],
            [
                'chave' => 'identificacao',
                'titulo' => 'Carteira e identificação',
                'resumo' => 'Documentos que ajudam a provar a condição no dia a dia.',
                'pontos' => [
                    'Carteira de Identificação da Pessoa com Fibromialgia (CIPF): em Santa Catarina é pedida à FCEE, com o laudo da avaliação biopsicossocial.',
                    'Símbolo de pessoa com deficiência na carteira de identidade: pede-se no órgão de identificação, com atestado médico.',
                    'Alguns municípios têm carteirinha própria: veja as leis da sua cidade.',
                ],
                'base_legal' => ['Normas da FCEE/SC', 'Leis municipais'],
                'cuidado' => null,
            ],
            [
                'chave' => 'isencoes',
                'titulo' => 'Isenções',
                'resumo' => 'Na compra do veículo e em tributos estaduais há isenções para pessoa com deficiência, cada uma com laudo e regra próprios.',
                'pontos' => [
                    'IPI e IOF na compra do carro: pedidos à Receita Federal, com laudo no modelo da Receita. A reforma tributária muda o IPI a partir de 2027 (IBS/CBS), e as regras e os limites de valor do veículo mudam com ela: confira a regra vigente antes de comprar.',
                    'ICMS e IPVA: regras do estado. Em Santa Catarina, consulte a Secretaria da Fazenda e o Detran; o laudo costuma ser feito por policlínica ou junta credenciada.',
                    'Fibromialgia não está na lista de doenças graves que isentam o Imposto de Renda sobre aposentadoria (Lei 7.713/1988, art. 6º, XIV).',
                ],
                'base_legal' => ['Lei 8.989/1995', 'Lei 7.713/1988, art. 6º, XIV', 'Legislação estadual de ICMS e IPVA'],
                'cuidado' => 'Desconfie de quem promete isenção garantida mediante pagamento.',
            ],
            [
                'chave' => 'prioridade',
                'titulo' => 'Prioridade, transporte e trabalho',
                'resumo' => 'Direitos de quem tem a deficiência reconhecida.',
                'pontos' => [
                    'Atendimento prioritário em órgãos públicos, bancos e serviços (Lei 10.048/2000 e Lei 13.146/2015, art. 9º).',
                    'Passe livre interestadual para pessoa com deficiência de baixa renda (Lei 8.899/1994). O intermunicipal segue a regra do estado.',
                    'Vaga reservada de estacionamento, com a credencial do município.',
                    'Cotas em concursos públicos e em empresas com 100 ou mais empregados (Lei 8.213/1991, art. 93).',
                    'Servidor público federal com deficiência tem direito a horário especial, comprovada a necessidade por junta médica oficial (Lei 8.112/1990, art. 98, §2º). Servidor estadual ou municipal: veja o estatuto do seu órgão.',
                ],
                'base_legal' => ['Lei 10.048/2000', 'Lei 13.146/2015', 'Lei 8.899/1994', 'Lei 8.213/1991, art. 93', 'Lei 8.112/1990, art. 98'],
                'cuidado' => null,
            ],
        ];
    }

    /** Onde a pessoa acha as leis da sua cidade e os modelos públicos (site da Uniafibro). */
    public static function linksPublicos(): array
    {
        return [
            ['rotulo' => 'Leis da sua cidade', 'href' => 'https://uniafibro.com.br/direitos/leis'],
            ['rotulo' => 'Guias e modelos para baixar', 'href' => 'https://uniafibro.com.br/direitos'],
        ];
    }
}
