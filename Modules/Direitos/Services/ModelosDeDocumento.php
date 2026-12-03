<?php

namespace Modules\Direitos\Services;

/**
 * Catálogo do gerador de documentos (US-DIREITOS-004). Cada modelo tem os campos com a instrução de
 * preenchimento e um exemplo CERTO × ERRADO lado a lado, a lista do que anexar, onde entregar e o texto com
 * marcadores `{campo}`. Todo texto gerado termina com o aviso educativo.
 *
 * O módulo NÃO gera petição, recurso nem laudo médico: laudo é do profissional (Medicina/ServicoSocial) e
 * peça judicial é do advogado. Os modelos oficiais do órgão, quando existem, prevalecem [a conferir: o
 * requerimento da CIPF segue o formulário da FCEE vigente].
 *
 * Prefill (pelo LinhaCuidado, do cadastro do paciente): `paciente.nome`, `paciente.cpf`, `paciente.nascimento`,
 * `paciente.municipio`, `paciente.queixa`, `paciente.tratamentos` (remédios em uso), `paciente.provas` (documentos do prontuário com data) e `plano.beneficio` (pedidos ao INSS do plano). `hoje` é "Cidade, data" com a
 * cidade do cadastro. Campo que o cadastro não tem vem vazio: a pessoa preenche.
 */
class ModelosDeDocumento
{
    public const VERSAO = '1';

    /**
     * @return array<string, array{
     *   titulo: string, para_que: string, quem_assina: string, onde_entregar: string,
     *   campos: list<array{chave: string, rotulo: string, tipo: string, obrigatorio: bool, prefill: string|null, como_preencher: string, certo: string, errado: string}>,
     *   anexos: list<string>, texto: string
     * }>
     */
    public static function todos(): array
    {
        $nome = self::campo('nome', 'Nome completo', 'texto', true, 'paciente.nome',
            'Escreva como está no documento de identidade, sem abreviar.', 'Maria Aparecida dos Santos Souza', 'Maria A. S. Souza');
        $cpf = self::campo('cpf', 'CPF', 'texto', true, 'paciente.cpf',
            'Os 11 números do seu CPF, copiados do documento, sem pular nenhum.', 'Os 11 números do CPF da própria pessoa, iguais aos do documento', 'o mesmo do meu marido');
        $limitacoes = self::campo('limitacoes', 'Limitações no dia a dia', 'textarea', true, null,
            'Descreva o que você NÃO consegue fazer ou faz com ajuda, com tempo e frequência. O diagnóstico sozinho não basta: a lei e o TJSC exigem mostrar o impedimento no caso concreto.',
            'Não consigo ficar em pé mais de 15 minutos; preciso de ajuda para lavar o cabelo 4 dias por semana; parei de dirigir há 1 ano por dor nas mãos.',
            'Tenho muita dor.');
        $cidadeData = self::campo('local_data', 'Cidade e data', 'texto', true, 'hoje',
            'Cidade onde assina e a data do dia.', 'Tubarão, 2 de dezembro de 2026', '(em branco)');

        return [
            'requerimento_avaliacao_ubs' => [
                'titulo' => 'Requerimento de avaliação biopsicossocial à UBS',
                'para_que' => 'Pedir por escrito, com protocolo, a avaliação biopsicossocial que reconhece a deficiência (Lei 15.176/2025).',
                'quem_assina' => 'A própria pessoa (ou o responsável legal).',
                'onde_entregar' => 'Na recepção da sua UBS. Peça o número do protocolo ou uma cópia carimbada.',
                'campos' => [
                    $nome, $cpf,
                    self::campo('cartao_sus', 'Cartão do SUS', 'texto', true, null, 'Os 15 números do cartão.', '898 0000 0000 0000', 'não sei'),
                    self::campo('ubs', 'UBS', 'texto', true, null, 'Nome da unidade onde você é atendida.', 'UBS Centro — Tubarão', 'o posto'),
                    $limitacoes, $cidadeData,
                ],
                'anexos' => ['Cópia do documento com foto e CPF', 'Cópia do cartão do SUS', 'Laudo médico com o diagnóstico e as limitações', 'Comprovante de residência'],
                'texto' => "À Unidade Básica de Saúde {ubs}\n\n"
                    ."Eu, {nome}, CPF {cpf}, Cartão do SUS {cartao_sus}, pessoa com diagnóstico de fibromialgia, venho requerer a realização da avaliação biopsicossocial prevista na Lei 15.176/2025 e na Lei 13.146/2015 (art. 2º, §1º), por equipe multiprofissional, para fins de reconhecimento da condição de pessoa com deficiência.\n\n"
                    ."Informo as limitações que tenho no dia a dia:\n{limitacoes}\n\n"
                    ."Peço que este requerimento seja protocolado e que eu seja informada da data da avaliação.\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'requerimento_cipf' => [
                'titulo' => 'Requerimento da Carteira da Pessoa com Fibromialgia (CIPF)',
                'para_que' => 'Pedir a carteira de identificação à FCEE (Santa Catarina), depois da avaliação biopsicossocial.',
                'quem_assina' => 'A própria pessoa (ou o responsável legal).',
                'onde_entregar' => 'FCEE, pelo canal indicado no site da Fundação. Se a FCEE tiver formulário próprio, use o dela e copie daqui as respostas.',
                'campos' => [
                    $nome, $cpf,
                    self::campo('nascimento', 'Data de nascimento', 'data', true, 'paciente.nascimento', 'Dia, mês e ano.', '15/03/1978', '1978'),
                    self::campo('municipio', 'Município onde mora', 'texto', true, 'paciente.municipio', 'O município do comprovante de residência.', 'Laguna', 'Sul de SC'),
                    self::campo('avaliacao', 'Avaliação biopsicossocial', 'textarea', true, null,
                        'Quem fez, quando e onde. Cite os profissionais da equipe.',
                        'Avaliação feita em 10/11/2026 na UBS Centro de Laguna por médica (CRM 12345/SC) e fisioterapeuta (CREFITO 6789-F).',
                        'Já fui avaliada.'),
                    $cidadeData,
                ],
                'anexos' => ['Cópia do documento com foto e CPF', 'Laudo da avaliação biopsicossocial', 'Foto 3x4 recente', 'Comprovante de residência'],
                'texto' => "À Fundação Catarinense de Educação Especial — FCEE\n\n"
                    ."Eu, {nome}, CPF {cpf}, nascida em {nascimento}, residente em {municipio}/SC, requeiro a emissão da Carteira de Identificação da Pessoa com Fibromialgia (CIPF).\n\n"
                    ."Avaliação biopsicossocial:\n{avaliacao}\n\n"
                    ."Anexo os documentos exigidos.\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'declaracao_composicao_familiar' => [
                'titulo' => 'Declaração de composição familiar e renda',
                'para_que' => 'Informar quem mora na casa e a renda de cada um, para o BPC/LOAS.',
                'quem_assina' => 'A própria pessoa, que responde pela verdade do que declara.',
                'onde_entregar' => 'Junto do pedido no Meu INSS ou no CRAS. Os dados devem bater com o CadÚnico.',
                'campos' => [
                    $nome, $cpf,
                    self::campo('membros', 'Quem mora com você', 'textarea', true, null,
                        'Uma pessoa por linha: nome, parentesco, idade e renda mensal (escreva "sem renda" quando for o caso). Inclua você.',
                        "Maria Souza, a declarante, 48 anos, sem renda\nJoão Souza, marido, 52 anos, aposentado (1 salário mínimo)",
                        'Moro com a família.'),
                    $cidadeData,
                ],
                'anexos' => ['Documento com foto e CPF de todos da casa', 'Comprovantes de renda', 'Folha resumo do CadÚnico'],
                'texto' => "DECLARAÇÃO DE COMPOSIÇÃO FAMILIAR E RENDA\n\n"
                    ."Eu, {nome}, CPF {cpf}, declaro, sob as penas da lei, que o meu grupo familiar é formado pelas pessoas abaixo, com as respectivas rendas:\n\n{membros}\n\n"
                    ."Declaro que as informações são verdadeiras e estou ciente de que a declaração falsa é crime (Código Penal, art. 299).\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'procuracao_inss' => [
                'titulo' => 'Procuração para representante no INSS',
                'para_que' => 'Autorizar uma pessoa de confiança a acompanhar e entregar documentos do seu pedido no INSS.',
                'quem_assina' => 'A própria pessoa. O INSS pode exigir também o termo de responsabilidade dele.',
                'onde_entregar' => 'Junto do pedido no Meu INSS ou na agência.',
                'campos' => [
                    $nome, $cpf,
                    self::campo('procurador', 'Nome e CPF do procurador', 'texto', true, null, 'A pessoa que vai representar você, com o CPF dela.', 'Ana Souza, filha, com os 11 números do CPF dela', 'minha filha'),
                    self::campo('finalidade', 'Para qual pedido', 'texto', true, null, 'Diga o pedido; a procuração vale só para ele.', 'Pedido de BPC à pessoa com deficiência', 'para tudo'),
                    $cidadeData,
                ],
                'anexos' => ['Documento com foto e CPF seu e do procurador'],
                'texto' => "PROCURAÇÃO\n\n"
                    ."Eu, {nome}, CPF {cpf}, nomeio como minha procuradora ou meu procurador {procurador}, para me representar perante o Instituto Nacional do Seguro Social — INSS, exclusivamente no seguinte pedido: {finalidade}, podendo requerer, entregar documentos, tomar ciência de exigências e decisões e acompanhar o processo.\n\n"
                    ."Esta procuração não dá poderes para receber valores nem para atuar em processo judicial.\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'pedido_horario_especial' => [
                'titulo' => 'Pedido de horário especial (servidor público)',
                'para_que' => 'Pedir horário especial de trabalho ao órgão, como servidor com deficiência.',
                'quem_assina' => 'O próprio servidor.',
                'onde_entregar' => 'No protocolo ou no setor de pessoal do seu órgão. Servidor federal: Lei 8.112/1990, art. 98, §2º; estadual ou municipal: o estatuto do seu órgão.',
                'campos' => [
                    $nome,
                    self::campo('orgao', 'Órgão', 'texto', true, null, 'Nome completo do órgão.', 'Secretaria Municipal de Educação de Tubarão', 'a prefeitura'),
                    self::campo('cargo_matricula', 'Cargo e matrícula', 'texto', true, null, 'Como está no contracheque.', 'Professora, matrícula 12345', 'professora'),
                    $limitacoes,
                    self::campo('pedido', 'O horário que você pede', 'textarea', true, null,
                        'Diga o que muda e por quê, ligado às limitações.',
                        'Jornada de 6 horas, das 8h às 14h, sem compensação, para evitar a piora da dor no fim do dia.',
                        'Quero trabalhar menos.'),
                    $cidadeData,
                ],
                'anexos' => ['Laudo da avaliação biopsicossocial', 'Laudo médico com as limitações'],
                'texto' => "Ao(À) {orgao}\n\n"
                    ."Eu, {nome}, {cargo_matricula}, pessoa com fibromialgia reconhecida como deficiência pela avaliação biopsicossocial (Lei 15.176/2025), requeiro horário especial de trabalho, nos termos da legislação aplicável ao meu cargo, mediante avaliação da junta médica oficial.\n\n"
                    ."Limitações:\n{limitacoes}\n\n"
                    ."Pedido:\n{pedido}\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'relatorio_segurado_pericia' => [
                'titulo' => 'Relatório do segurado à perícia',
                'para_que' => 'Entregar ao perito, por escrito, o que você pede, o resumo do quadro, as provas com data e as limitações. O perito lê antes de examinar e o relatório fica no processo.',
                'quem_assina' => 'O próprio segurado.',
                'onde_entregar' => 'Na perícia do INSS, junto dos laudos e exames originais. Leve uma cópia e peça para juntar ao processo.',
                'campos' => [
                    $nome, $cpf,
                    self::campo('beneficio', 'Benefício que recebe ou pede', 'texto', true, 'plano.beneficio',
                        'Diga o benefício e desde quando. O número (NB) está na carta do INSS.',
                        'Auxílio por incapacidade temporária desde 13/11/2025, quarto afastamento desde dez/2023',
                        'auxílio'),
                    self::campo('pedido', 'O que você pede ao perito', 'textarea', true, null,
                        'Diga a conclusão que você pede, com a lei. Se o perito entender diferente, peça a manutenção do benefício atual.',
                        'Peço que a perícia avalie se a incapacidade é total e permanente (art. 42 da Lei 8.213/1991) e, sendo o caso, indique a aposentadoria por incapacidade permanente. Se não, peço a manutenção do auxílio.',
                        'Quero me aposentar.'),
                    self::campo('quadro', 'Resumo do quadro', 'textarea', true, 'paciente.queixa',
                        'Diagnósticos com CID, desde quando e o que mudou. Use as palavras dos laudos.',
                        'Lúpus (M32) com miocardite em dez/2023 e fibrose no coração confirmada por ressonância em jan/2024; fibromialgia (M79.7); hipertensão instável.',
                        'Tenho várias doenças.'),
                    self::campo('provas', 'Provas, com data', 'textarea', true, 'paciente.provas',
                        'Um documento por linha: data, qual é e o que ele mostra. Do mais forte para o mais fraco.',
                        "jan/2024 · RM do coração · fibrose miocárdica inflamatória\nset/2026 · teste ergométrico · aptidão baixa, 7,12 METs, parou por dor",
                        'Tenho vários exames.'),
                    self::campo('tratamentos', 'Tratamentos que faz e fez', 'textarea', true, 'paciente.tratamentos',
                        'Remédios, fisioterapia, psicologia, exercício: desde quando e o resultado.',
                        'Duloxetina desde 2024, fisioterapia 2 vezes por semana desde março de 2026, com melhora pequena da dor nas pernas.',
                        'Faço tratamento.'),
                    $limitacoes, $cidadeData,
                ],
                'anexos' => ['Documento com foto', 'Laudos e exames citados, originais e cópias', 'Receitas recentes', 'Carta de concessão do benefício'],
                'texto' => "RELATÓRIO DO SEGURADO À PERÍCIA MÉDICA FEDERAL\n\n"
                    ."Segurado: {nome} · CPF {cpf}\nBenefício: {beneficio}\n\n"
                    ."1. O que peço\n{pedido}\n\n"
                    ."2. Resumo do quadro\n{quadro}\n\n"
                    ."3. Provas\n{provas}\n\n"
                    ."4. Tratamentos\n{tratamentos}\n\n"
                    ."5. Limitações no dia a dia\n{limitacoes}\n\n"
                    ."{local_data}\n\n______________________________\n{nome}",
            ],
            'roteiro_pericia' => [
                'titulo' => 'Roteiro para a perícia',
                'para_que' => 'Organizar o que contar na perícia do INSS. Não é entregue ao perito: é a sua cola, para não esquecer nada.',
                'quem_assina' => 'Ninguém: é para você.',
                'onde_entregar' => 'Leve impresso no dia da perícia, com os laudos e exames originais.',
                'campos' => [
                    $nome, $limitacoes,
                    self::campo('tratamentos', 'Tratamentos que faz e fez', 'textarea', true, 'paciente.tratamentos',
                        'Remédios, fisioterapia, psicologia, exercício: desde quando e o resultado.',
                        'Duloxetina desde 2024, fisioterapia 2 vezes por semana desde março de 2026, com melhora pequena da dor nas pernas.',
                        'Faço tratamento.'),
                    self::campo('trabalho', 'O que o trabalho exige e o que você não consegue mais', 'textarea', true, null,
                        'Diga a função e a tarefa concreta que a dor impede.',
                        'Sou costureira: preciso ficar 8 horas sentada e usar as mãos; hoje aguento 1 hora e preciso parar por dor e formigamento.',
                        'Não consigo trabalhar.'),
                ],
                'anexos' => ['Documento com foto', 'Laudos e exames originais', 'Receitas recentes', 'Carteira de trabalho'],
                'texto' => "ROTEIRO PARA A PERÍCIA — {nome}\n\n"
                    ."1. Limitações no dia a dia\n{limitacoes}\n\n"
                    ."2. Tratamentos\n{tratamentos}\n\n"
                    ."3. Trabalho\n{trabalho}\n\n"
                    ."Lembretes: chegue 30 minutos antes; leve os originais; conte como é um dia ruim, não só um dia bom; não exagere nem diminua.",
            ],
        ];
    }

    /** @return list<string> */
    public static function chaves(): array
    {
        return array_keys(self::todos());
    }

    /** @return array<string, mixed>|null */
    public static function modelo(string $chave): ?array
    {
        return self::todos()[$chave] ?? null;
    }

    /**
     * Texto final: troca cada `{campo}` pelo valor (campo vazio vira linha em branco para preencher à mão) e
     * acrescenta o aviso educativo. Texto puro; a tela não interpreta HTML.
     *
     * @param  array<string, mixed>  $valores
     */
    public static function renderizar(string $chave, array $valores): string
    {
        $modelo = self::modelo($chave);
        if ($modelo === null) {
            throw new \InvalidArgumentException("Modelo desconhecido: {$chave}.");
        }
        $troca = [];
        foreach ($modelo['campos'] as $c) {
            $v = trim((string) ($valores[$c['chave']] ?? ''));
            $troca['{'.$c['chave'].'}'] = $v === '' ? '____________' : $v;
        }

        return strtr($modelo['texto'], $troca)."\n\n---\n".(string) config('direitos.aviso_educativo');
    }

    /** @return array{chave: string, rotulo: string, tipo: string, obrigatorio: bool, prefill: string|null, como_preencher: string, certo: string, errado: string} */
    private static function campo(string $chave, string $rotulo, string $tipo, bool $obrigatorio, ?string $prefill, string $como, string $certo, string $errado): array
    {
        return [
            'chave' => $chave, 'rotulo' => $rotulo, 'tipo' => $tipo, 'obrigatorio' => $obrigatorio, 'prefill' => $prefill,
            'como_preencher' => $como, 'certo' => $certo, 'errado' => $errado,
        ];
    }
}
