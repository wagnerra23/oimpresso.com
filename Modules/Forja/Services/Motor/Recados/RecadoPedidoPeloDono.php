<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\FalhaDoEnvio;

/**
 * "Pede pro fornecedor da lona mandar a cotação" e "avisa o João da produção que a OS 123 atrasou"
 * na conversa viram um CARTÃO de mensagem para o dono aprovar (onda B parte 3).
 *
 * Regras de casa:
 * - Só cria a proposta. Nunca aprova e nunca envia: no cartão o dono vê para quem, o canal e o texto
 *   exato, edita se quiser e aprova pelo que viu.
 * - A pessoa é achada no cadastro da PRÓPRIA empresa ({@see DestinatariosDaEmpresa}), em PHP (o texto
 *   do dono não entra em SQL). Um candidato: o sistema infere e o cartão já vai com ele. Mais de um
 *   (até 6): o cartão mostra a escolha e só deixa aprovar depois. Mais de 6 ou nenhum: responde e
 *   não cria cartão.
 * - O que o dono escreveu depois do nome é o conteúdo, com as palavras dele (acento e maiúsculas
 *   como ele escreveu). A conversa monta só a saudação e o tom do tipo ({@see RedacaoDoRecado}).
 * - Idempotente: o mesmo pedido, para as mesmas pessoas, enquanto o cartão está vivo, não cria outro.
 * - Pedido do dono não entra no aprendizado do motor (`pedido_do_dono = true`).
 */
class RecadoPedidoPeloDono
{
    /** Cortesia antes do pedido ("por favor, avisa o João"). */
    private const ANTES = '(?:(?:por favor|pode|podes|poderia|consegue|quero|queria|preciso|vamos|bora|motor|jana|ok|entao|agora|oi|ola)\s+)*(?:que\s+)?(?:voce\s+)?';

    private const VERBOS_PEDIDO = '(?:pede|peca|pedir|solicita|solicite|solicitar)';

    private const VERBOS_AVISO = '(?:avisa|avise|avisar|fala|fale|falar|diz|diga|dizer|comunica|comunique|comunicar|informa|informe|informar|(?:manda|mande|mandar|envia|envie|enviar|escreve|escreva|escrever)\s+(?:uma\s+|um\s+)?(?:mensagem|recado|whats|whatsapp|zap))';

    private const VERBOS_LEMBRETE = '(?:lembra|lembre|lembrar)';

    /** Pergunta logo depois do verbo ("diz o que fazer hoje") não é recado. */
    private const PERGUNTAS = ['que', 'quem', 'qual', 'quais', 'quanto', 'quantos', 'quanta', 'quantas', 'como', 'onde', 'quando', 'porque', 'por'];

    /** Depois do verbo, sempre a quem: "pro", "pra", "para o", "ao", "o", "com o"... */
    private const A_QUEM = '(?:pro|pra|pros|pras|ao|aos|para\s+(?:o|a|os|as)|para|com\s+(?:o|a|os|as)|com|o|a|os|as)';

    /** Verbos que costumam abrir o conteúdo do recado ("... mandar a cotação"). */
    private const VERBOS_DO_CONTEUDO = [
        'mandar', 'manda', 'mande', 'enviar', 'envia', 'envie', 'passar', 'passa', 'passe', 'trazer', 'traz', 'traga',
        'ligar', 'liga', 'ligue', 'retornar', 'retorna', 'retorne', 'confirmar', 'confirma', 'confirme', 'conferir',
        'confere', 'confira', 'fazer', 'faz', 'faca', 'ver', 'veja', 'olhar', 'olha', 'olhe', 'revisar', 'revisa',
        'revise', 'entregar', 'entrega', 'entregue', 'separar', 'separa', 'separe', 'buscar', 'busca', 'busque',
        'levar', 'leva', 'leve', 'pagar', 'cotar', 'orcar', 'responder', 'responda', 'chegar', 'vir', 'venha',
        'agendar', 'agenda', 'agende', 'atualizar', 'atualiza', 'atualize', 'corrigir', 'corrige', 'corrija',
        'terminar', 'termina', 'termine', 'finalizar', 'finaliza', 'finalize', 'acabar', 'priorizar', 'prioriza',
        'priorize', 'preparar', 'prepara', 'prepare', 'imprimir', 'imprime', 'imprima', 'cortar', 'corta', 'corte',
        'montar', 'monta', 'monte', 'instalar', 'instala', 'instale', 'verificar', 'verifica', 'verifique',
        'checar', 'checa', 'cheque', 'dar', 'avisar', 'falar', 'chamar', 'chama', 'chame', 'resolver',
        'resolve', 'resolva', 'aprontar', 'embalar', 'despachar', 'faturar', 'emitir', 'cobrar', 'reservar',
    ];

    /** Verbos imperativos que, sozinhos, não indicam infinitivo. */
    private const IMPERATIVOS = ['manda', 'mande', 'envia', 'envie', 'passa', 'passe', 'traz', 'traga', 'liga', 'ligue', 'retorna', 'retorne', 'confirma', 'confirme', 'confere', 'confira', 'faz', 'faca', 'veja', 'olha', 'olhe', 'revisa', 'revise', 'entrega', 'entregue', 'separa', 'separe', 'busca', 'busque', 'leva', 'leve', 'responda', 'venha', 'agenda', 'agende', 'atualiza', 'atualize', 'corrige', 'corrija', 'termina', 'termine', 'finaliza', 'finalize', 'prioriza', 'priorize', 'prepara', 'prepare', 'imprime', 'imprima', 'corta', 'corte', 'monta', 'monte', 'instala', 'instale', 'verifica', 'verifique', 'checa', 'cheque', 'chama', 'chame', 'resolve', 'resolva'];

    /** Palavras que dizem o tipo da pessoa e não fazem parte do nome. */
    private const PALAVRAS_DE_TIPO = [
        'fornecedor' => DestinatariosDaEmpresa::FORNECEDOR, 'fornecedores' => DestinatariosDaEmpresa::FORNECEDOR,
        'fornecedora' => DestinatariosDaEmpresa::FORNECEDOR,
        'funcionario' => DestinatariosDaEmpresa::FUNCIONARIO, 'funcionarios' => DestinatariosDaEmpresa::FUNCIONARIO,
        'funcionaria' => DestinatariosDaEmpresa::FUNCIONARIO, 'colaborador' => DestinatariosDaEmpresa::FUNCIONARIO,
        'colaboradora' => DestinatariosDaEmpresa::FUNCIONARIO, 'colaboradores' => DestinatariosDaEmpresa::FUNCIONARIO,
        'equipe' => DestinatariosDaEmpresa::FUNCIONARIO,
        'parceiro' => DestinatariosDaEmpresa::PARCEIRO, 'parceira' => DestinatariosDaEmpresa::PARCEIRO,
        'parceiros' => DestinatariosDaEmpresa::PARCEIRO, 'representante' => DestinatariosDaEmpresa::PARCEIRO,
        'representantes' => DestinatariosDaEmpresa::PARCEIRO,
    ];

    /**
     * Setor da empresa ("o João da produção"): diz que é funcionário e não faz parte do nome.
     */
    private const SETORES = [
        'producao', 'expedicao', 'oficina', 'acabamento', 'impressao', 'montagem', 'instalacao', 'financeiro',
        'estoque', 'almoxarifado', 'loja', 'balcao', 'atendimento', 'escritorio', 'fabrica', 'entregas',
        'compras', 'comercial', 'criacao', 'recepcao',
    ];

    /** Palavras que não fazem parte do nome. */
    private const PALAVRAS_VAZIAS = [
        'o', 'a', 'os', 'as', 'do', 'da', 'dos', 'das', 'de', 'e', 'um', 'uma', 'ao', 'aos', 'pro', 'pra', 'para',
        'meu', 'minha', 'nosso', 'nossa', 'seu', 'sua', 'senhor', 'senhora', 'sr', 'sra', 'dona', 'por', 'favor',
        'la', 'ai', 'esse', 'essa', 'este', 'esta', 'tambem', 'hoje', 'agora', 'ja', 'logo', 'urgente', 'com', 'no', 'na',
    ];

    public function __construct(
        private readonly DestinatariosDaEmpresa $destinatarios,
        private readonly RedacaoDoRecado $redacao,
        private readonly CartaoDoRecado $cartao,
    ) {}

    /**
     * É um pedido de recado? Devolve o tipo do verbo (pedido | aviso | lembrete), ou null.
     * Só reconhece o pedido no começo da frase e com "a quem" logo depois do verbo.
     */
    public static function pedido(string $textoNormalizado): ?string
    {
        $m = self::casar($textoNormalizado);

        return $m['verbo'] ?? null;
    }

    /**
     * Cria o cartão do recado pedido na conversa, ou responde por que não criou.
     *
     * @param  string  $pergunta  o texto como o dono escreveu (com acentos)
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function pedir(int $businessId, string $pergunta, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no recado pedido pelo dono.');
        }
        [$tokens, $origem] = self::tokens($pergunta);
        $m = self::casar(implode(' ', $tokens));
        if ($m === null) {
            return [self::comoPedir(), []];
        }
        $inicio = $m['inicio'];
        $divisao = self::divisao($tokens, $inicio);
        if ($divisao === null) {
            return ['Entendi para quem, mas não o que dizer. Escreva o recado depois do nome (ex.: "avisa o João que a OS 123 atrasou").', []];
        }
        $alvo = array_slice($tokens, $inicio, $divisao['fim_alvo'] - $inicio);

        if (array_intersect(['cliente', 'clientes'], $alvo) !== []) {
            return ['Recado a cliente sai pelas ações de cobrança, com a chave do envio ao cliente (ex.: "cobra o João Silva"). Aqui eu monto mensagem para fornecedor, funcionário ou parceiro.', []];
        }

        $tipos = [];
        $palavras = [];
        $nucleo = null; // o nome antes de "da/do/de ..." ("João" em "João do caminhão")
        $setor = false;
        $depoisDoTipo = null; // índice (na frase) da primeira palavra depois de "fornecedor"
        foreach ($alvo as $i => $p) {
            if (isset(self::PALAVRAS_DE_TIPO[$p])) {
                $tipos[] = self::PALAVRAS_DE_TIPO[$p];
                $depoisDoTipo = $inicio + $i + 1;

                continue;
            }
            if (in_array($p, self::SETORES, true)) {
                $setor = true;

                continue;
            }
            if (in_array($p, ['da', 'do', 'de', 'das', 'dos'], true) && $palavras !== [] && $nucleo === null) {
                $nucleo = $palavras;
            }
            if (! in_array($p, self::PALAVRAS_VAZIAS, true) && ! in_array($p, $palavras, true)) {
                $palavras[] = $p;
            }
        }
        $tipos = match (true) {
            $tipos !== [] => array_values(array_unique($tipos)),
            $setor        => [DestinatariosDaEmpresa::FUNCIONARIO],
            default       => DestinatariosDaEmpresa::TIPOS,
        };
        if ($palavras === []) {
            return ['Diga o nome da pessoa (ex.: "avisa o João da produção que a OS 123 atrasou" ou "pede pro fornecedor da lona mandar a cotação").', []];
        }

        $achados = $this->destinatarios->procurar($businessId, $tipos, $palavras);
        if ($achados === [] && $nucleo !== null && $nucleo !== $palavras) {
            // "o João do caminhão": ninguém se chama "caminhão"; vale o nome antes do "do".
            $achados = $this->destinatarios->procurar($businessId, $tipos, $nucleo);
        }
        if ($achados === []) {
            return ['Não achei ninguém com esse nome entre os seus '.self::rotulosDosTipos($tipos).'. Escreva o nome como está no cadastro.', []];
        }
        if (count($achados) > DestinatariosDaEmpresa::LIMITE_CANDIDATOS) {
            return ['Achei '.count($achados).' pessoas com esse nome. Escreva o nome completo, como está no cadastro.', []];
        }

        $conteudo = self::textoOriginal($origem, $tokens, $divisao['inicio_conteudo']);
        if ($divisao['sobre']) {
            $conteudo = 'preciso falar com você sobre '.$conteudo;
        }
        // "o fornecedor da lona": quando a pessoa foi achada pelo produto, "da lona" vai no texto.
        $contexto = $achados[0]['por'] === 'produto' && $depoisDoTipo !== null && $depoisDoTipo < $divisao['fim_alvo']
            ? self::textoOriginal($origem, $tokens, $depoisDoTipo, $divisao['fim_alvo'])
            : null;

        $explicacao = [
            'origem'         => 'conversa',
            'pedido_do_dono' => true,
            'pedido'         => mb_substr(trim($pergunta), 0, ConversaComDono::LIMITE_CARACTERES),
            'verbo'          => $m['verbo'],
            'conteudo'       => $conteudo,
            'infinitivo'     => $divisao['infinitivo'],
            'contexto'       => $contexto,
            'destinatario'   => null,
            'candidatos'     => [],
            'corpos'         => [],
        ];
        foreach (array_values(array_unique(array_map(static fn (array $a): string => $a['tipo'], $achados))) as $tipo) {
            $corpoRegra = RedacaoDoRecado::corpo($tipo, $m['verbo'], $conteudo, $divisao['infinitivo'], $contexto);
            $explicacao['corpos'][$tipo] = $this->redacao->talvezReescrever($businessId, $tipo, $corpoRegra);
        }
        $um = count($achados) === 1;
        if ($um) {
            $explicacao['destinatario'] = ['tipo' => $achados[0]['tipo'], 'id' => $achados[0]['id'], 'nome' => $achados[0]['nome']];
        } else {
            $explicacao['candidatos'] = array_map(static fn (array $a): array => ['tipo' => $a['tipo'], 'id' => $a['id'], 'nome' => $a['nome']], $achados);
        }

        $ids = array_map(static fn (array $a): string => $a['tipo'].':'.$a['id'], $achados);
        sort($ids);
        $chave = 'recado:'.substr(sha1(implode(',', $ids).'|'.ConversaComDono::normalizar($conteudo)), 0, 24);
        $r = $this->cartao->criar($businessId, $hoje, $chave, CartaoDoRecado::titulo($achados, $conteudo), $explicacao);
        $tarefa = $r['tarefa'];
        $fontes = [['tipo' => 'tarefa', 'id' => (int) $tarefa->id]];

        if (! $r['nova']) {
            return [sprintf('Este recado já está nas suas decisões (tarefa #%d). Não criei outro.', $tarefa->id), $fontes];
        }
        $linhas = [$um
            ? sprintf('Criei a mensagem %s %s (tarefa #%d).', CartaoDoRecado::aoTipo($achados[0]['tipo']), $achados[0]['nome'], $tarefa->id)
            : sprintf('Achei %d pessoas com esse nome. Criei a mensagem (tarefa #%d): escolha no cartão para quem vai.', count($achados), $tarefa->id)];
        $linhas[] = 'No cartão você vê o texto exato, pode editar e só sai depois que você aprovar.';
        $linhas[] = 'Recado pedido por você não entra na conta do que o motor aprende.';

        return [implode("\n", $linhas), $fontes];
    }

    /**
     * O dono escolheu no cartão para quem vai o recado. A pessoa precisa estar entre os candidatos do
     * cartão e continuar no cadastro da empresa. O texto do tipo escolhido é montado agora (uma vez).
     */
    public function escolher(int $businessId, int $tarefaId, string $tipo, int $pessoaId): Tarefa
    {
        /** @var Tarefa $tarefa */
        $tarefa = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', MensagemAPessoaAcao::ACAO)
            ->whereKey($tarefaId)
            ->firstOrFail();
        if ($tarefa->status !== Tarefa::PROPOSTA) {
            throw new \DomainException('Esta mensagem já foi decidida ou expirou.');
        }
        $exp = (array) $tarefa->explicacao;
        $escolhido = null;
        foreach ($this->destinatarios->confirmar($businessId, (array) ($exp['candidatos'] ?? [])) as $c) {
            if ($c['tipo'] === $tipo && $c['id'] === $pessoaId) {
                $escolhido = $c;
                break;
            }
        }
        if ($escolhido === null) {
            throw new \InvalidArgumentException('Esta pessoa não está entre as opções do cartão.');
        }

        $exp['destinatario'] = ['tipo' => $escolhido['tipo'], 'id' => $escolhido['id'], 'nome' => $escolhido['nome']];
        $corpos = (array) ($exp['corpos'] ?? []);
        $corpos[$tipo] ??= MensagemAPessoaAcao::corpoDaTarefa($exp, $tipo);
        $exp['corpos'] = $corpos;
        $tarefa->update([
            'explicacao' => $exp,
            'titulo'     => mb_substr(CartaoDoRecado::titulo([$escolhido], (string) ($exp['conteudo'] ?? '')), 0, 255),
        ]);

        return $tarefa->refresh();
    }

    /**
     * O recado aprovado não saiu e tinha mais de uma pessoa possível: volta para a fila como cartão novo,
     * para outra pessoa, e o dono confere o texto e aprova de novo (UC-JUNICA-79). Não aprova nem envia
     * nada; a tarefa que falhou fica como está (é o registro do que aconteceu). Uma vez por tarefa.
     */
    public function outroContato(int $businessId, int $tarefaId, CarbonImmutable $hoje): Tarefa
    {
        /** @var Tarefa $falhou */
        $falhou = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', MensagemAPessoaAcao::ACAO)
            ->whereKey($tarefaId)
            ->firstOrFail();
        $falha = app(FalhaDoEnvio::class);
        $info = $falha->para($businessId, $falhou);
        if ($info === null) {
            throw new \DomainException('Esta mensagem não falhou no envio.');
        }
        if ($info['reaberta']) {
            throw new \DomainException('Esta mensagem já voltou para a sua fila com outro contato.');
        }
        $outros = $falha->outros($businessId, $falhou);
        if ($outros === []) {
            throw new \DomainException('Não há outro contato para esta mensagem. Faça o contato como sempre.');
        }

        $exp = (array) $falhou->explicacao;
        unset($exp['conta']);
        $proximo = $outros[0];
        $exp['destinatario'] = ['tipo' => $proximo['tipo'], 'id' => $proximo['id'], 'nome' => $proximo['nome']];
        $corpos = (array) ($exp['corpos'] ?? []);
        $corpos[$proximo['tipo']] ??= MensagemAPessoaAcao::corpoDaTarefa($exp, $proximo['tipo']);
        $exp['corpos'] = $corpos;
        $exp['reabre_tarefa'] = (int) $falhou->id;

        return $this->cartao->criar(
            $businessId,
            $hoje,
            FalhaDoEnvio::PREFIXO_CHAVE.$falhou->id,
            CartaoDoRecado::titulo([$proximo], (string) ($exp['conteudo'] ?? '')),
            $exp,
        )['tarefa'];
    }

    public static function comoPedir(): string
    {
        return 'Para mandar um recado, diga a quem e o quê (ex.: "avisa o João que a OS 123 atrasou" ou "pede pro fornecedor da lona mandar a cotação").';
    }

    // ---------------------------------------------------------------- leitura do pedido

    /** @return array{verbo: string, inicio: int}|null  `inicio`: índice da palavra logo depois do "a quem" */
    private static function casar(string $t): ?array
    {
        $re = '/^'.self::ANTES.'(?:('.self::VERBOS_PEDIDO.')|('.self::VERBOS_AVISO.')|('.self::VERBOS_LEMBRETE.'))\s+'.self::A_QUEM.'\s+(\S.*)$/';
        if (preg_match($re, $t, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $verbo = match (true) {
            $m[1][0] !== '' => RedacaoDoRecado::PEDIDO,
            $m[2][0] !== '' => RedacaoDoRecado::AVISO,
            default                 => RedacaoDoRecado::LEMBRETE,
        };
        if (in_array(explode(' ', $m[4][0])[0], self::PERGUNTAS, true)) {
            return null;
        }
        $antes = trim(substr($t, 0, (int) $m[4][1]));
        $inicio = $antes === '' ? 0 : count(explode(' ', $antes));

        return ['verbo' => $verbo, 'inicio' => $inicio];
    }

    /**
     * Onde acaba o "a quem" e começa o recado: em "que ...", em "sobre ..." ou no primeiro verbo
     * conhecido (com "de", "pra" ou "para" antes, que saem).
     *
     * @param  list<string>  $tokens
     * @return array{fim_alvo: int, inicio_conteudo: int, infinitivo: bool, sobre: bool}|null
     */
    private static function divisao(array $tokens, int $inicio): ?array
    {
        $n = count($tokens);
        for ($i = $inicio + 1; $i < $n; $i++) {
            $p = $tokens[$i];
            if ($p === 'que' || $p === 'sobre') {
                return $i + 1 < $n ? ['fim_alvo' => $i, 'inicio_conteudo' => $i + 1, 'infinitivo' => false, 'sobre' => $p === 'sobre'] : null;
            }
            $conector = in_array($tokens[$i - 1], ['de', 'pra', 'para', 'pro'], true);
            $conhecido = in_array($p, self::VERBOS_DO_CONTEUDO, true);
            $infinitivoPorFinal = $conector && preg_match('/^[a-z]{3,}(ar|er|ir)$/', $p) === 1;
            if ($conhecido || $infinitivoPorFinal) {
                $fim = $conector ? $i - 1 : $i;
                if ($fim <= $inicio) {
                    continue;
                }

                return ['fim_alvo' => $fim, 'inicio_conteudo' => $i, 'infinitivo' => ! in_array($p, self::IMPERATIVOS, true), 'sobre' => false];
            }
        }

        return null;
    }

    /**
     * Palavras normalizadas da frase e, para cada uma, a palavra como o dono escreveu.
     *
     * @return array{0: list<string>, 1: list<array{palavra: string, primeira: bool}>}
     */
    private static function tokens(string $pergunta): array
    {
        $tokens = [];
        $origem = [];
        foreach (preg_split('/\s+/u', trim($pergunta)) ?: [] as $palavra) {
            $partes = array_values(array_filter(explode(' ', ConversaComDono::normalizar($palavra)), static fn (string $p): bool => $p !== ''));
            foreach ($partes as $k => $p) {
                $tokens[] = $p;
                $origem[] = ['palavra' => $palavra, 'primeira' => $k === 0];
            }
        }

        return [$tokens, $origem];
    }

    /**
     * O texto original a partir do token `$de` (até `$ate`, exclusivo), com acento e pontuação.
     *
     * @param  list<array{palavra: string, primeira: bool}>  $origem
     * @param  list<string>  $tokens
     */
    private static function textoOriginal(array $origem, array $tokens, int $de, ?int $ate = null): string
    {
        $ate ??= count($tokens);
        $palavras = [];
        for ($i = $de; $i < $ate; $i++) {
            if ($origem[$i]['primeira'] || $i === $de) {
                $palavras[] = $origem[$i]['palavra'];
            }
        }

        return trim(implode(' ', $palavras), " \t\n\r\0\x0B,;:");
    }

    /** @param  list<string>  $tipos */
    private static function rotulosDosTipos(array $tipos): string
    {
        $r = array_map(static fn (string $t): string => mb_strtolower(ChaveDeEnvio::ROTULO_DAS_PESSOAS[$t] ?? $t), $tipos);

        return count($r) > 1 ? implode(', ', array_slice($r, 0, -1)).' e '.end($r) : (string) ($r[0] ?? 'contatos');
    }
}
