<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Questionarios;

use Illuminate\Container\Container;

/**
 * Catálogo dos questionários de uso livre da F1 (ADR 0437 §8; US-FISIO-011).
 *
 * ⚠️ CONTEÚDO CLÍNICO AGUARDA REVISÃO DA RESPONSÁVEL TÉCNICA (ADR 0437).
 *
 * O que está aqui e o que NÃO está:
 *  - ESTRUTURA confirmada em fonte publicada: nº de itens, faixa de cada item, regra de soma/média,
 *    direção (maior = melhor ou pior) e as referências bibliográficas.
 *  - TEXTO DOS ITENS: NÃO está. A ADR exige o texto literal da versão brasileira validada, sem
 *    alteração, e ele não pôde ser conferido contra a publicação nesta entrega (sem acesso ao texto
 *    integral). Por isso cada item sai com `texto => null` e o instrumento com
 *    `texto_pendente => true`: a tela pede para transcrever as respostas do formulário impresso da
 *    versão validada, item por item, pelo número. Inventar ou parafrasear o enunciado é proibido.
 *  - DOI marcado `null` onde não foi confirmado.
 *  - Cada clínica escolhe quais questionários usa e cola o texto da versão brasileira validada,
 *    confirmando que é o original (QuestionariosDaClinica, `fisio_settings`). Só com esse texto
 *    completo o instrumento pode ser pedido ao paciente pelo link (`pronto_para_paciente`).
 *
 * O software NÃO interpreta a pontuação (sem faixa "melhorou", sem conduta): isso é SaMD
 * (RDC 657/2022, P&R P11/P79; ADR 0437 §5). Ele só soma, como uma calculadora (P34).
 *
 * Bloqueados por licença (ADR 0437 §8): ODI, NDI, KOOS, QuickDASH/DASH e WOMAC — o enum do banco
 * já os recusa; aqui eles só aparecem em `BLOQUEADOS` para a mensagem de recusa.
 */
final class CatalogoQuestionarios
{
    public const VERSAO = 'f1-v1';

    /** Códigos fechados, iguais ao enum de `fisio_questionnaires.instrument`. */
    public const LIVRES = ['eva', 'rmdq', 'psfs', 'lefs', 'spadi', 'tc6', 'tug'];

    /** Bloqueados até haver licença comercial (ADR 0437 §8). */
    public const BLOQUEADOS = ['odi', 'ndi', 'koos', 'quickdash', 'dash', 'womac'];

    /**
     * Instrumentos de fibromialgia (etapa 07 §4.1, P-03). Estão no enum do banco, mas cada um só
     * aparece e só aceita resposta se estiver em `config('fisio.instrumentos_liberados')`: ligado em
     * local e staging para teste, desligado em produção até a licença ser confirmada (P-01). O FIQR,
     * em especial, exige licença da Mapi Research Trust para uso comercial.
     */
    public const FIBROMIALGIA = ['acr2016', 'fiqr', 'pgic', 'sentar_levantar_30s', 'tsk'];

    /**
     * Kit de avaliação de fibromialgia do Fisio (US-FISIO-080; ADR 0461), na ordem do gráfico
     * T0/T4/T12. O FIQR é instrumento comum da linha de cuidado: quando o LinhaCuidado publicar as
     * respostas (US-LC-003), o kit lê de lá pelo Model do dono; até lá, lê a resposta do FIQR que já
     * existe no Fisio — nunca um segundo FIQR.
     */
    public const KIT_FIBROMIALGIA = ['fiqr', 'tsk', 'psfs', 'eva', 'tc6', 'sentar_levantar_30s', 'tug'];

    /**
     * Áreas do ACR 2016: número => área e região (Wolfe et al. 2016, ordem da publicação original).
     * Só agrupa os itens na tela; o Fisio não soma nem conclui (ADR 0458 D7 · US-DFIB-014).
     */
    public const ACR2016_AREAS = [
        1 => ['area' => 'mandibula_esquerda', 'regiao' => 'superior_esquerda'],
        2 => ['area' => 'cintura_escapular_esquerda', 'regiao' => 'superior_esquerda'],
        3 => ['area' => 'braco_esquerdo', 'regiao' => 'superior_esquerda'],
        4 => ['area' => 'antebraco_esquerdo', 'regiao' => 'superior_esquerda'],
        5 => ['area' => 'mandibula_direita', 'regiao' => 'superior_direita'],
        6 => ['area' => 'cintura_escapular_direita', 'regiao' => 'superior_direita'],
        7 => ['area' => 'braco_direito', 'regiao' => 'superior_direita'],
        8 => ['area' => 'antebraco_direito', 'regiao' => 'superior_direita'],
        9 => ['area' => 'quadril_esquerdo', 'regiao' => 'inferior_esquerda'],
        10 => ['area' => 'coxa_esquerda', 'regiao' => 'inferior_esquerda'],
        11 => ['area' => 'perna_esquerda', 'regiao' => 'inferior_esquerda'],
        12 => ['area' => 'quadril_direito', 'regiao' => 'inferior_direita'],
        13 => ['area' => 'coxa_direita', 'regiao' => 'inferior_direita'],
        14 => ['area' => 'perna_direita', 'regiao' => 'inferior_direita'],
        15 => ['area' => 'pescoco', 'regiao' => 'axial'],
        16 => ['area' => 'parte_superior_das_costas', 'regiao' => 'axial'],
        17 => ['area' => 'parte_inferior_das_costas', 'regiao' => 'axial'],
        18 => ['area' => 'torax', 'regiao' => 'axial'],
        19 => ['area' => 'abdome', 'regiao' => 'axial'],
    ];

    /** @return list<string> instrumentos de fibromialgia liberados nesta instalação */
    public static function fibromialgiaLiberados(): array
    {
        $lista = self::config('fisio.instrumentos_liberados', []);

        return array_values(array_intersect(self::FIBROMIALGIA, is_array($lista) ? $lista : []));
    }

    /**
     * Pode aparecer na ficha e receber resposta: de uso livre, ou de fibromialgia liberado, e
     * escolhido pela clínica.
     *
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica  QuestionariosDaClinica::doBusiness()
     */
    public static function disponivel(string $codigo, array $clinica = []): bool
    {
        $doProduto = in_array($codigo, self::LIVRES, true) || in_array($codigo, self::fibromialgiaLiberados(), true);
        // A clínica escolhe quais usa (null = todos os do produto).
        $ativos = $clinica['ativos'] ?? null;

        return $doProduto && ($ativos === null || in_array($codigo, $ativos, true));
    }

    /**
     * Catálogo que a ficha recebe: os de uso livre e os de fibromialgia liberados. Desligado, o
     * instrumento não aparece (P-03); nem o que a clínica não escolheu.
     *
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica  QuestionariosDaClinica::doBusiness()
     * @return array<string, array<string, mixed>>
     */
    public static function disponiveis(array $clinica = []): array
    {
        return array_filter(self::todos($clinica), fn (array $d) => (bool) $d['ativo']);
    }

    /**
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica  QuestionariosDaClinica::doBusiness()
     * @return array<string, array<string, mixed>>
     */
    public static function todos(array $clinica = []): array
    {
        return self::comTextos(self::base(), $clinica);
    }

    /**
     * Catálogo do produto, sem o texto da clínica.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function base(): array
    {
        return ([
            'eva' => [
                'codigo' => 'eva',
                'nome' => 'EVA/END — intensidade da dor',
                'tipo' => 'escala',
                'regiao' => 'geral',
                'itens' => [self::item(1)],
                'faixa_item' => [0, 10],
                'pontuacao' => 'valor marcado (0 a 10)',
                'faixa_escore' => [0, 10],
                'direcao' => 'maior = pior',
                'texto_pendente' => true,
                'referencias' => [
                    // Domínio público (etapas/05 §3.4). Versão BR do enunciado e das âncoras: a confirmar.
                    ['tipo' => 'brasileira', 'citacao' => 'Versão brasileira do enunciado e das âncoras: pendente de confirmação pela responsável técnica.', 'doi' => null],
                ],
            ],
            'rmdq' => [
                'codigo' => 'rmdq',
                'nome' => 'Roland-Morris (RMDQ) — incapacidade por dor lombar',
                'tipo' => 'sim_nao',
                'regiao' => 'lombar',
                'itens' => self::itens(24),
                'faixa_item' => [0, 1],
                'pontuacao' => 'soma dos itens marcados "sim" (0 a 24)',
                'faixa_escore' => [0, 24],
                'direcao' => 'maior = pior',
                'texto_pendente' => true,
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Roland M, Morris R. Spine, 1983 (volume e páginas a conferir).', 'doi' => null],
                    ['tipo' => 'brasileira', 'citacao' => 'Nusbaum L, Natour J, Ferraz MB, Goldenberg J. Translation, adaptation and validation of the Roland-Morris questionnaire — Brazil Roland-Morris. Braz J Med Biol Res. 2001;34(2):203-10.', 'doi' => null],
                ],
            ],
            'psfs' => [
                'codigo' => 'psfs',
                'nome' => 'PSFS — Escala Funcional Específica do Paciente',
                'tipo' => 'atividades',
                'regiao' => 'qualquer',
                // Itens = atividades escritas pelo PRÓPRIO paciente (1 a 5), cada uma de 0 a 10.
                'itens' => [],
                'max_atividades' => 5,
                'faixa_item' => [0, 10],
                'pontuacao' => 'soma das notas das atividades ÷ nº de atividades',
                'faixa_escore' => [0, 10],
                'direcao' => 'maior = melhor',
                'texto_pendente' => true,
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Stratford P, Gill C, Westaway M, Binkley J. Assessing disability and change on individual patients: a report of a patient specific measure. Physiother Can. 1995;47:258-63.', 'doi' => null],
                    // Fonte BR ainda não confirmada: Costa et al. 2008 (Spine 33(22):2459-63) — não confirmado que inclui a PSFS;
                    // Balbi et al. 2019 (Acta Fisiátrica 26(2):66-70, PSFS-Br, membro superior). Decisão da responsável técnica.
                    ['tipo' => 'brasileira', 'citacao' => 'Versão brasileira validada: pendente de confirmação pela responsável técnica.', 'doi' => null],
                ],
            ],
            'lefs' => [
                'codigo' => 'lefs',
                'nome' => 'LEFS — Escala Funcional de Membros Inferiores',
                'tipo' => 'likert',
                'regiao' => 'membro inferior',
                'itens' => self::itens(20),
                'faixa_item' => [0, 4],
                'pontuacao' => 'soma dos 20 itens (0 a 80)',
                'faixa_escore' => [0, 80],
                'direcao' => 'maior = melhor',
                'texto_pendente' => true,
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Binkley JM, Stratford PW, Lott SA, Riddle DL. The Lower Extremity Functional Scale (LEFS). Phys Ther. 1999;79(4):371-83.', 'doi' => '10.1093/ptj/79.4.371'],
                    ['tipo' => 'brasileira', 'citacao' => 'Pereira LM, Dias JM, Mazuquin BF, Castanhas LG, Menacho MO, Cardoso JR. Translation, cross-cultural adaptation and analysis of the psychometric properties of the Lower Extremity Functional Scale (LEFS): LEFS-BRAZIL. Braz J Phys Ther. 2013;17(3):272-80.', 'doi' => '10.1590/S1413-35552012005000091'],
                ],
            ],
            'spadi' => [
                'codigo' => 'spadi',
                'nome' => 'SPADI — Índice de Dor e Incapacidade do Ombro',
                'tipo' => 'numerica',
                'regiao' => 'ombro',
                'itens' => self::itens(13),
                'subescalas' => ['dor' => [1, 5], 'incapacidade' => [6, 13]],
                'faixa_item' => [0, 10],
                'pontuacao' => 'dor = soma 1–5 ÷ 50 × 100; incapacidade = soma 6–13 ÷ 80 × 100; total = soma 1–13 ÷ 130 × 100',
                'faixa_escore' => [0, 100],
                'direcao' => 'maior = pior',
                'texto_pendente' => true,
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Roach KE, Budiman-Mak E, Songsiridej N, Lertratanakul Y. Development of a shoulder pain and disability index. Arthritis Care Res. 1991;4(4):143-9.', 'doi' => null],
                    ['tipo' => 'brasileira', 'citacao' => 'Martins J, Napoles BV, Hoffman CB, Oliveira AS. Versão brasileira do Shoulder Pain and Disability Index: tradução, adaptação cultural e confiabilidade. Rev Bras Fisioter. 2010;14(6):527-36.', 'doi' => '10.1590/S1413-35552010000600012'],
                ],
            ],
        ] + self::desempenho() + self::fibromialgia());
    }

    /**
     * Instrumentos da etapa 07 (pesquisa em fibromialgia, P-03). Mesma regra dos de cima: texto dos
     * itens pendente (`texto => null`); o profissional transcreve do formulário impresso da versão
     * validada, pelo número. `versao` vai gravada junto da resposta, para o estudo não misturar versões.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function fibromialgia(): array
    {
        $acrItens = [];
        foreach (self::ACR2016_AREAS as $n => $a) {
            $acrItens[] = ['numero' => $n, 'texto' => null, 'bloco' => 'wpi', 'area' => $a['area'], 'regiao' => $a['regiao'], 'faixa' => [0, 1]];
        }
        foreach ([20 => 'fadiga', 21 => 'sono_nao_reparador', 22 => 'sintomas_cognitivos'] as $n => $s) {
            $acrItens[] = ['numero' => $n, 'texto' => null, 'bloco' => 'sss_gravidade', 'sintoma' => $s, 'faixa' => [0, 3]];
        }
        foreach ([23 => 'cefaleia', 24 => 'dor_ou_colica_abdominal_baixa', 25 => 'depressao'] as $n => $s) {
            $acrItens[] = ['numero' => $n, 'texto' => null, 'bloco' => 'sss_ultimos_6_meses', 'sintoma' => $s, 'faixa' => [0, 1]];
        }
        $acrItens[] = ['numero' => 26, 'texto' => null, 'bloco' => 'duracao', 'sintoma' => 'sintomas_ha_3_meses_ou_mais', 'faixa' => [0, 1]];

        return [
            'acr2016' => [
                'codigo' => 'acr2016',
                'nome' => 'ACR 2016 — áreas com dor e sintomas (registro das respostas)',
                'tipo' => 'acr2016',
                'regiao' => 'geral',
                'origem' => 'paciente',
                'versao' => 'acr2016-fsq-brasil-2020',
                'itens' => $acrItens,
                'faixa_item' => [0, 3],
                'pontuacao' => 'nenhuma no Fisio: só o registro das respostas, sem soma, sem limiar e sem conclusão. A verificação do critério é do módulo de apoio ao diagnóstico de fibromialgia, quando ligado na empresa (ADR 0458 D7)',
                'faixa_escore' => null,
                'direcao' => null,
                'texto_pendente' => true,
                'licenca' => 'a conferir (P-01): uso em software',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Wolfe F, Clauw DJ, Fitzcharles MA, et al. 2016 Revisions to the 2010/2011 fibromyalgia diagnostic criteria. Semin Arthritis Rheum. 2016;46(3):319-29.', 'doi' => '10.1016/j.semarthrit.2016.08.012'],
                    ['tipo' => 'brasileira', 'citacao' => 'FSQ-Brasil: validação brasileira do Fibromyalgia Survey Questionnaire. Adv Rheumatol. 2020 (autores, volume e páginas a conferir).', 'doi' => '10.1186/s42358-020-00139-3'],
                ],
            ],
            'fiqr' => [
                'codigo' => 'fiqr',
                'nome' => 'FIQR — Questionário de Impacto da Fibromialgia Revisado',
                'tipo' => 'numerica',
                'regiao' => 'geral',
                'origem' => 'paciente',
                'versao' => 'fiqr-br-lupi-2017',
                'itens' => self::itens(21),
                'subescalas' => ['funcao' => [1, 9], 'impacto' => [10, 11], 'sintomas' => [12, 21]],
                'faixa_item' => [0, 10],
                'pontuacao' => 'função = soma 1–9 ÷ 3 (0 a 30); impacto geral = soma 10–11 (0 a 20); sintomas = soma 12–21 ÷ 2 (0 a 50); total = soma dos três (0 a 100)',
                'faixa_escore' => [0, 100],
                'direcao' => 'maior = pior',
                'texto_pendente' => true,
                'licenca' => 'uso comercial exige licença da Mapi Research Trust; desligado em produção até confirmar',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Bennett RM, Friend R, Jones KD, Ward R, Han BK, Ross RL. The Revised Fibromyalgia Impact Questionnaire (FIQR): validation and psychometric properties. Arthritis Res Ther. 2009;11(4):R120.', 'doi' => '10.1186/ar2783'],
                    ['tipo' => 'brasileira', 'citacao' => 'Lupi JB et al. FIQR-Br: versão brasileira do Revised Fibromyalgia Impact Questionnaire. Disabil Rehabil. 2017 (volume e páginas a conferir).', 'doi' => '10.1080/09638288.2016.1207106'],
                ],
            ],
            'pgic' => [
                'codigo' => 'pgic',
                'nome' => 'PGIC — Impressão Global de Mudança do Paciente',
                'tipo' => 'escala',
                'regiao' => 'geral',
                'origem' => 'paciente',
                'versao' => 'pgic-7-categorias',
                'itens' => [self::item(1)],
                'faixa_item' => [1, 7],
                'inteiro' => true,
                'pontuacao' => 'categoria marcada (1 a 7)',
                'faixa_escore' => [1, 7],
                // A direção depende da versão adotada (numa, 1 = muito melhor; noutra, 1 = sem
                // mudança). A definir com a universidade (P-01); o software só guarda a categoria.
                'direcao' => null,
                'texto_pendente' => true,
                'licenca' => 'a conferir (P-01)',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Guy W. ECDEU Assessment Manual for Psychopharmacology. Rockville: US Department of Health, Education, and Welfare; 1976. Versão do paciente e âncoras: a definir com a universidade.', 'doi' => null],
                    ['tipo' => 'brasileira', 'citacao' => 'Versão brasileira validada: pendente de confirmação (P-01).', 'doi' => null],
                ],
            ],
            'sentar_levantar_30s' => [
                'codigo' => 'sentar_levantar_30s',
                'nome' => 'Sentar e levantar em 30 segundos',
                'tipo' => 'escala',
                'regiao' => 'membro inferior',
                'origem' => 'profissional',
                'versao' => 'jones-rikli-beam-1999',
                'itens' => [self::item(1)],
                'faixa_item' => [0, 60],
                'inteiro' => true,
                'pontuacao' => 'nº de vezes que a pessoa levantou por completo em 30 s, contado pelo profissional',
                'faixa_escore' => [0, 60],
                'direcao' => 'maior = melhor',
                // Teste de desempenho: não há texto de questionário a transcrever.
                'texto_pendente' => false,
                'licenca' => 'teste de desempenho publicado; sem questionário',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Jones CJ, Rikli RE, Beam WC. A 30-s chair-stand test as a measure of lower body strength in community-residing older adults. Res Q Exerc Sport. 1999;70(2):113-9.', 'doi' => '10.1080/02701367.1999.10608028'],
                ],
            ],
            'tsk' => [
                'codigo' => 'tsk',
                'nome' => 'TSK — Escala Tampa de Cinesiofobia',
                'tipo' => 'likert',
                'regiao' => 'geral',
                'origem' => 'paciente',
                'versao' => 'tsk-17-br-siqueira-2007',
                'itens' => self::itens(17),
                // Itens de pontuação invertida (5 − resposta), na numeração da TSK-17.
                'invertidos' => [4, 8, 12, 16],
                'faixa_item' => [1, 4],
                'pontuacao' => 'soma dos 17 itens de 1 a 4, com os itens 4, 8, 12 e 16 invertidos (17 a 68)',
                'faixa_escore' => [17, 68],
                'direcao' => 'maior = pior',
                'texto_pendente' => true,
                // US-FISIO-080: licença não confirmada. O motor de pontuação está pronto; o texto dos
                // itens fica atrás de `fisio.instrumentos_liberados` + texto conferido pela clínica.
                'licenca' => 'a conferir: uso em software comercial da TSK-17 e da versão brasileira',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Kori SH, Miller RP, Todd DD. Kinesiophobia: a new view of chronic pain behavior. Pain Management. 1990;3:35-43.', 'doi' => null],
                    ['tipo' => 'brasileira', 'citacao' => 'Siqueira FB, Teixeira-Salmela LF, Magalhães LC. Análise das propriedades psicométricas da versão brasileira da escala tampa de cinesiofobia. Acta Ortop Bras. 2007;15(1):19-24.', 'doi' => null],
                ],
            ],
        ];
    }

    /**
     * Testes de desempenho do kit de fibromialgia (US-FISIO-080): medidos pelo profissional, sem
     * texto de questionário a transcrever — por isso não dependem de licença.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function desempenho(): array
    {
        return [
            'tc6' => [
                'codigo' => 'tc6',
                'nome' => 'TC6 — teste de caminhada de 6 minutos',
                'tipo' => 'escala',
                'regiao' => 'geral',
                'origem' => 'profissional',
                'versao' => 'ats-2002',
                'itens' => [self::item(1)],
                'faixa_item' => [0, 1200],
                'inteiro' => true,
                'pontuacao' => 'distância percorrida em 6 minutos, em metros, medida pelo profissional',
                'faixa_escore' => [0, 1200],
                'unidade' => 'm',
                'direcao' => 'maior = melhor',
                'texto_pendente' => false,
                'licenca' => 'teste de desempenho publicado; sem questionário',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'ATS Committee on Proficiency Standards for Clinical Pulmonary Function Laboratories. ATS statement: guidelines for the six-minute walk test. Am J Respir Crit Care Med. 2002;166(1):111-7.', 'doi' => '10.1164/ajrccm.166.1.at1102'],
                ],
            ],
            'tug' => [
                'codigo' => 'tug',
                'nome' => 'TUG — Timed Up and Go',
                'tipo' => 'escala',
                'regiao' => 'geral',
                'origem' => 'profissional',
                'versao' => 'podsiadlo-richardson-1991',
                'itens' => [self::item(1)],
                'faixa_item' => [0, 300],
                'pontuacao' => 'tempo em segundos para levantar, andar 3 m, voltar e sentar, medido pelo profissional',
                'faixa_escore' => [0, 300],
                'unidade' => 's',
                'direcao' => 'maior = pior',
                'texto_pendente' => false,
                'licenca' => 'teste de desempenho publicado; sem questionário',
                'referencias' => [
                    ['tipo' => 'original', 'citacao' => 'Podsiadlo D, Richardson S. The timed "Up & Go": a test of basic functional mobility for frail elderly persons. J Am Geriatr Soc. 1991;39(2):142-8.', 'doi' => '10.1111/j.1532-5415.1991.tb01616.x'],
                ],
            ],
        ];
    }

    /** Tipos que o portal do paciente sabe mostrar uma pergunta por vez (PacienteQuestionario). */
    public const TIPOS_DO_PORTAL = ['escala', 'sim_nao', 'likert', 'numerica', 'atividades'];

    /**
     * Pode ser pedido ao paciente pelo link: disponível na clínica, respondido pelo próprio paciente,
     * num tipo que o portal mostra e com o texto da versão brasileira confirmado pela clínica.
     *
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica  QuestionariosDaClinica::doBusiness()
     */
    public static function prontoParaPaciente(string $codigo, array $clinica = []): bool
    {
        $def = self::definicao($codigo, $clinica);

        return $def !== null && (bool) ($def['pronto_para_paciente'] ?? false);
    }

    /**
     * O que falta no texto que a clínica colou para o instrumento valer pelo link, ou null se está
     * completo: todas as frases; PSFS com o enunciado; LEFS com o rótulo de cada valor da faixa.
     * Texto incompleto não entra pela metade.
     *
     * @param  array<string, mixed>  $texto
     */
    public static function faltaNoTexto(string $codigo, array $texto): ?string
    {
        $def = self::base()[$codigo] ?? null;
        if ($def === null) {
            return 'Questionário desconhecido.';
        }
        $itens = is_array($texto['itens'] ?? null) ? $texto['itens'] : [];
        $faltando = [];
        foreach ($def['itens'] as $it) {
            if (trim((string) ($itens[$it['numero']] ?? '')) === '') {
                $faltando[] = $it['numero'];
            }
        }
        if ($faltando !== []) {
            $total = count($def['itens']);

            return 'Faltam '.count($faltando)." de {$total} frases (".implode(', ', array_slice($faltando, 0, 6)).(count($faltando) > 6 ? '…' : '').').';
        }
        if ($def['itens'] === [] && trim((string) ($texto['instrucao'] ?? '')) === '') {
            return 'Falta o enunciado.';
        }
        if ($def['tipo'] === 'likert') {
            [$min, $max] = $def['faixa_item'];
            $opcoes = is_array($texto['opcoes'] ?? null) ? $texto['opcoes'] : [];
            foreach (range($min, $max) as $v) {
                if (trim((string) ($opcoes[$v] ?? '')) === '') {
                    return "Falta o rótulo das respostas de {$min} a {$max}.";
                }
            }
        }

        return null;
    }

    /**
     * Junta o texto que a clínica confirmou (se houver) em cada instrumento e decide
     * `texto_pendente`, `ativo` e `pronto_para_paciente`.
     *
     * @param  array<string, array<string, mixed>>  $catalogo
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica
     * @return array<string, array<string, mixed>>
     */
    private static function comTextos(array $catalogo, array $clinica): array
    {
        foreach ($catalogo as $codigo => $def) {
            $texto = $clinica['textos'][$codigo] ?? null;
            if (is_array($texto) && trim((string) ($texto['conferido_por'] ?? '')) !== '' && self::faltaNoTexto($codigo, $texto) === null) {
                $porNumero = (array) $texto['itens'];
                $def['itens'] = array_map(fn (array $it) => ['texto' => trim((string) $porNumero[$it['numero']])] + $it, $def['itens']);
                $def['instrucao'] = trim((string) ($texto['instrucao'] ?? '')) ?: null;
                $def['opcoes'] = isset($texto['opcoes']) && is_array($texto['opcoes']) ? array_map('strval', $texto['opcoes']) : null;
                $def['ancoras'] = isset($texto['ancoras']) && is_array($texto['ancoras']) ? array_values(array_map('strval', $texto['ancoras'])) : null;
                $def['conferido'] = ['por' => (string) $texto['conferido_por'], 'em' => isset($texto['conferido_em']) ? (string) $texto['conferido_em'] : null];
                $def['texto_pendente'] = false;
            }
            $def['ativo'] = self::disponivel($codigo, $clinica);
            $def['pronto_para_paciente'] = $def['texto_pendente'] === false
                && $def['ativo']
                && ($def['origem'] ?? 'paciente') !== 'profissional'
                && in_array($def['tipo'], self::TIPOS_DO_PORTAL, true);
            $catalogo[$codigo] = $def;
        }

        return $catalogo;
    }

    /**
     * Leitura de config que tolera o serviço puro: sem o app (teste de unidade) não há config e vale
     * o padrão — nada liberado e nada conferido, o lado seguro.
     */
    private static function config(string $chave, mixed $padrao): mixed
    {
        return Container::getInstance()->bound('config') ? config($chave, $padrao) : $padrao;
    }

    /**
     * @param  array{textos?: array<string, array<string, mixed>>, ativos?: list<string>|null}  $clinica  QuestionariosDaClinica::doBusiness()
     * @return array<string, mixed>|null
     */
    public static function definicao(string $codigo, array $clinica = []): ?array
    {
        return self::todos($clinica)[$codigo] ?? null;
    }

    /** @return array{numero: int, texto: null} */
    private static function item(int $numero): array
    {
        // Texto literal da versão brasileira validada: pendente (ver docblock). Não preencher sem a fonte.
        return ['numero' => $numero, 'texto' => null];
    }

    /** @return list<array{numero: int, texto: null}> */
    private static function itens(int $quantos): array
    {
        return array_map(fn (int $n) => self::item($n), range(1, $quantos));
    }
}
