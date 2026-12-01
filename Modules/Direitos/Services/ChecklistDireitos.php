<?php

namespace Modules\Direitos\Services;

/**
 * Checklist gratuito de direitos (US-DIREITOS-002). Perguntas de sim/não, sem dado pessoal: as respostas
 * ficam no navegador e não são enviadas nem guardadas. As regras são explícitas e versionadas (`VERSAO`): a
 * tela aplica as MESMAS regras (resources/js/Pages/Direitos/_components/checklist.ts), e o teste de contrato
 * prova a semântica aqui. O ServicoSocial (US-SS-004, encaminhamentos) lê este catálogo; não tem o seu.
 *
 * Regra: `sim` = todas essas respostas têm de ser "sim"; `nao` = todas essas têm de ser "não". Pergunta sem
 * resposta não satisfaz a regra. O resultado diz "pode se aplicar", nunca "você tem direito".
 */
class ChecklistDireitos
{
    public const VERSAO = '2026-12-01';

    /** @return list<array{chave: string, texto: string, ajuda: string|null}> */
    public static function perguntas(): array
    {
        return [
            ['chave' => 'laudo', 'texto' => 'Você tem diagnóstico de fibromialgia em laudo médico?', 'ajuda' => null],
            ['chave' => 'avaliacao', 'texto' => 'Você já passou pela avaliação biopsicossocial (equipe com médico e pelo menos outro profissional)?', 'ajuda' => 'É a avaliação que reconhece a deficiência pela Lei 15.176/2025.'],
            ['chave' => 'limitacao', 'texto' => 'A dor ou o cansaço limitam suas atividades do dia a dia há 2 anos ou mais?', 'ajuda' => null],
            ['chave' => 'contribui', 'texto' => 'Você contribui ou já contribuiu para o INSS (carteira assinada, autônoma, MEI)?', 'ajuda' => null],
            ['chave' => 'afastada', 'texto' => 'Hoje você não consegue trabalhar por causa da fibromialgia?', 'ajuda' => null],
            ['chave' => 'renda', 'texto' => 'A renda da família, dividida por pessoa, é de até 1/4 do salário mínimo?', 'ajuda' => 'Some a renda de quem mora com você e divida pelo número de pessoas.'],
            ['chave' => 'servidor', 'texto' => 'Você é servidora ou servidor público?', 'ajuda' => null],
            ['chave' => 'veiculo', 'texto' => 'Você pretende comprar um carro (para dirigir ou para ser levada)?', 'ajuda' => null],
            ['chave' => 'transporte', 'texto' => 'Você usa ônibus intermunicipal ou interestadual?', 'ajuda' => null],
            ['chave' => 'sc', 'texto' => 'Você mora em Santa Catarina?', 'ajuda' => null],
        ];
    }

    /**
     * @return list<array{chave: string, titulo: string, sim: list<string>, nao: list<string>, por_que: string, proximo_passo: string, documentos: list<string>, guia: string, modelo: string|null}>
     */
    public static function direitos(): array
    {
        $identidade = 'Documento com foto e CPF';
        $laudo = 'Laudo médico que descreva as limitações (não só o CID)';
        $avaliacao = 'Laudo da avaliação biopsicossocial';
        $residencia = 'Comprovante de residência';

        return [
            [
                'chave' => 'pedir_avaliacao', 'titulo' => 'Pedir a avaliação biopsicossocial',
                'sim' => ['laudo'], 'nao' => ['avaliacao'],
                'por_que' => 'Você tem o diagnóstico, mas ainda não a avaliação. É ela que abre os direitos da pessoa com deficiência.',
                'proximo_passo' => 'Protocole o requerimento na sua UBS e guarde o número do protocolo.',
                'documentos' => [$identidade, 'Cartão do SUS', $laudo, $residencia],
                'guia' => 'avaliacao', 'modelo' => 'requerimento_avaliacao_ubs',
            ],
            [
                'chave' => 'cipf', 'titulo' => 'Carteira da pessoa com fibromialgia (CIPF)',
                'sim' => ['sc', 'avaliacao'], 'nao' => [],
                'por_que' => 'Em Santa Catarina, com a avaliação feita, a carteira é pedida à FCEE.',
                'proximo_passo' => 'Preencha o requerimento e entregue com o laudo da avaliação.',
                'documentos' => [$identidade, $avaliacao, 'Foto 3x4 recente', $residencia],
                'guia' => 'identificacao', 'modelo' => 'requerimento_cipf',
            ],
            [
                'chave' => 'prioridade', 'titulo' => 'Prioridade, vaga reservada e cotas',
                'sim' => ['avaliacao'], 'nao' => [],
                'por_que' => 'Com a deficiência reconhecida, valem a prioridade de atendimento, a vaga reservada e as cotas.',
                'proximo_passo' => 'Leve a carteira ou o laudo da avaliação quando pedir o atendimento prioritário.',
                'documentos' => [$avaliacao],
                'guia' => 'prioridade', 'modelo' => null,
            ],
            [
                'chave' => 'beneficio_incapacidade', 'titulo' => 'Benefício por incapacidade (INSS)',
                'sim' => ['contribui', 'afastada'], 'nao' => [],
                'por_que' => 'Você contribui para o INSS e hoje não consegue trabalhar.',
                'proximo_passo' => 'Peça pelo Meu INSS ou pelo 135 e prepare o roteiro para a perícia.',
                'documentos' => [$identidade, 'Carteira de trabalho ou comprovantes de contribuição', $laudo, 'Exames e receitas recentes'],
                'guia' => 'inss', 'modelo' => 'roteiro_pericia',
            ],
            [
                'chave' => 'aposentadoria_pcd', 'titulo' => 'Aposentadoria da pessoa com deficiência (LC 142)',
                'sim' => ['contribui', 'avaliacao', 'limitacao'], 'nao' => [],
                'por_que' => 'Você contribui, tem a avaliação e a limitação é de longo prazo: o tempo exigido pode ser menor.',
                'proximo_passo' => 'Baixe o extrato do CNIS no Meu INSS e confira o tempo no simulador do dossiê.',
                'documentos' => [$identidade, 'Extrato do CNIS', $avaliacao, $laudo],
                'guia' => 'inss', 'modelo' => 'roteiro_pericia',
            ],
            [
                'chave' => 'bpc', 'titulo' => 'BPC/LOAS',
                'sim' => ['limitacao', 'renda'], 'nao' => [],
                'por_que' => 'A limitação é de longo prazo e a renda por pessoa da família está dentro do limite.',
                'proximo_passo' => 'Atualize o CadÚnico no CRAS e faça o pedido pelo Meu INSS.',
                'documentos' => [$identidade . ' de todos da família', 'CadÚnico atualizado', 'Declaração de composição familiar e renda', $laudo, $residencia],
                'guia' => 'inss', 'modelo' => 'declaracao_composicao_familiar',
            ],
            [
                'chave' => 'isencao_veiculo', 'titulo' => 'Isenções na compra do veículo',
                'sim' => ['veiculo', 'avaliacao'], 'nao' => [],
                'por_que' => 'Com a deficiência reconhecida, há isenções de tributos na compra do carro, com laudo próprio.',
                'proximo_passo' => 'Confira a regra vigente na Receita Federal e na Secretaria da Fazenda do seu estado antes de comprar.',
                'documentos' => [$identidade, 'Laudo no modelo da Receita Federal', 'CNH (se for dirigir)', $residencia],
                'guia' => 'isencoes', 'modelo' => null,
            ],
            [
                'chave' => 'horario_especial', 'titulo' => 'Horário especial no serviço público',
                'sim' => ['servidor', 'avaliacao'], 'nao' => [],
                'por_que' => 'Servidor com deficiência pode pedir horário especial, comprovado por junta médica.',
                'proximo_passo' => 'Protocole o pedido no seu órgão e peça a junta médica oficial.',
                'documentos' => [$identidade, $avaliacao, $laudo],
                'guia' => 'prioridade', 'modelo' => 'pedido_horario_especial',
            ],
            [
                'chave' => 'passe_livre', 'titulo' => 'Passe livre',
                'sim' => ['transporte', 'avaliacao', 'renda'], 'nao' => [],
                'por_que' => 'O passe livre interestadual é da pessoa com deficiência de baixa renda; o intermunicipal segue a regra do estado.',
                'proximo_passo' => 'Peça o passe livre interestadual no site do Ministério dos Transportes; o intermunicipal, no órgão do estado.',
                'documentos' => [$identidade, $avaliacao, 'Comprovante de renda da família'],
                'guia' => 'prioridade', 'modelo' => null,
            ],
        ];
    }

    /**
     * Direitos que podem se aplicar às respostas dadas. Resposta é `true` (sim) ou `false` (não); qualquer
     * outra coisa, ou chave desconhecida, conta como não respondida.
     *
     * @param  array<string, mixed>  $respostas
     * @return list<string>  chaves dos direitos, na ordem do catálogo
     */
    public static function avaliar(array $respostas): array
    {
        $validas = array_column(self::perguntas(), 'chave');
        $r = [];
        foreach ($validas as $chave) {
            if (array_key_exists($chave, $respostas) && is_bool($respostas[$chave])) {
                $r[$chave] = $respostas[$chave];
            }
        }

        $aplicaveis = [];
        foreach (self::direitos() as $d) {
            $okSim = array_reduce($d['sim'], static fn (bool $ok, string $k) => $ok && ($r[$k] ?? null) === true, true);
            $okNao = array_reduce($d['nao'], static fn (bool $ok, string $k) => $ok && ($r[$k] ?? null) === false, true);
            if ($okSim && $okNao) {
                $aplicaveis[] = $d['chave'];
            }
        }

        return $aplicaveis;
    }
}
