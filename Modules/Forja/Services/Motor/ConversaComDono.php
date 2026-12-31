<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\HistoricoDaConversa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;
use Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Gerente\PedidoAoGerente;
use Modules\Forja\Services\Motor\Memoria\MemoriaPelaConversa;
use Modules\Forja\Services\Motor\Recados\RecadoPedidoPeloDono;

/**
 * Conversa do dono com o motor (ADR 0496 item 3: a IA conversa com o dono, mas não decide).
 *
 * Regras de casa:
 * - A resposta é montada POR REGRA: a intenção sai de palavras-chave em pt-BR e os números
 *   saem do banco da própria empresa. A mesma pergunta, com o mesmo banco, dá a mesma resposta.
 * - A pergunta é DADO. Nada do que vem escrito nela é executado: a conversa nunca muda
 *   configuração, nunca aprova, recusa ou parqueia tarefa e nunca envia nada. O texto da
 *   pergunta não entra em SQL; a busca por nome é feita em PHP sobre os dados da empresa.
 * - Só três coisas a conversa cria, e só quando o DONO pede: "cobra o João" vira uma PROPOSTA de
 *   cobrança para ele aprovar no cartão ({@see CobrancaPedidaPeloDono}: não aprova, não envia, e
 *   o caso não entra no aprendizado do motor); "não cobrar o João" cria a regra do dono
 *   `nao_cobrar` para o cliente ({@see RegrasDoDono}), que ele vê e tira na tela; e "avisa o João
 *   da produção que a OS 123 atrasou" ou "pede pro fornecedor da lona mandar a cotação" vira um
 *   CARTÃO de mensagem a fornecedor, funcionário ou parceiro ({@see RecadoPedidoPeloDono}, onda B):
 *   o dono vê o texto exato, edita e aprova no cartão; daqui nada sai.
 * - E uma coisa a conversa muda, só quando o DONO pede com o tipo e o degrau na frase: o degrau de
 *   confiança daquele tipo de tarefa ("aprovo as cobranças em lote", "faz os rascunhos de compra e
 *   me avisa"; {@see DegrausDeConfianca}). A confiança só muda pela palavra do dono.
 * - `business_id` vem do chamador (sessão no controller) e entra em TODA consulta. Nunca
 *   consulta outra empresa; casos do grupo de controle nunca aparecem.
 * - Toda resposta cita as fontes (`tarefa` + id, `sinal` + tipo, `resultados`, `politica`, `titulos`, `conferencia`).
 * - A IA só reescreve se `projectmgmt.motor.conversa_ia` estiver ligada (ligada desde
 *   2026-12-12), recebe só a resposta da regra (nunca a pergunta), e todo número do texto dela
 *   precisa existir na resposta da regra; senão fica a da regra (mesma conferência do
 *   ResumoDaManha). Sem chave do provedor de IA, o redator devolve null e fica a da regra.
 * - Pergunta com no máximo 500 caracteres; no máximo 30 perguntas por hora por usuário.
 * - Resposta que aponta para um cartão vem com `acoes`: botões que só levam a ações que já
 *   existem e continuam exigindo o sim do dono do jeito de hoje. `ver_cartao` rola a tela até o
 *   cartão (aprovar é lá, vendo a mensagem exata); `perguntar` manda outra pergunta para esta
 *   mesma conversa (ex.: "cobra o João", que só cria a proposta); `abrir` vai para uma tela do
 *   motor (a conferência). Nenhum botão aprova, recusa, envia ou muda configuração.
 * - Pedidos ao gerente (onda B): "me lembra sexta de...", "todo dia 5 me mostra...", "avisa se a
 *   lona baixar de 10 rolos" e "cobra todos os vencidos acima de 30 dias" vão para o
 *   {@see PedidoAoGerente} (lembrete, rotina, vigia ou tarefa do gerente). Só o dono cria, e só
 *   pelos canais que pedem (`$criaParaODono`: a tela e a Jana); a leitura do MCP recusa. A tarefa
 *   de cobrança só MONTA cartões para o dono aprovar: nada sai sem o sim dele.
 * - Trabalho longo (onda C, US-FORJA-017): "levanta os clientes que pararam de comprar há 90 dias",
 *   "compara o que paguei de lona por fornecedor" também vão para o {@see PedidoAoGerente}: viram
 *   tarefa que roda num job na fila e devolve o resultado no cartão da tarefa. Mesmas regras.
 */
class ConversaComDono
{
    public const LIMITE_CARACTERES = 500;

    public const LIMITE_POR_HORA = 30;

    /** Títulos de cada cliente citados na lista de maiores vencidos, para abrir ao lado (os maiores). */
    private const TITULOS_CITADOS_POR_CLIENTE = 2;

    /** Quem escreveu a resposta. */
    public const REGRA = 'regra';

    public const IA = 'ia';

    public const INTENCOES = ['nao_cobrar', 'maiores_vencidos', 'degrau', 'cobrar', 'recado', 'ajuste', 'recusadas', 'decidir', 'conferencia', 'vai_atrasar', 'por_que', 'resultado', 'prioridades', 'sinais', 'ajuda', 'tarefa', 'lembrete', 'rotina', 'vigia', 'trabalho_longo', 'memoria_lembrar', 'memoria_esquecer', 'memoria_ver', 'ja_falei'];

    /** Quantos botões, no máximo, acompanham uma resposta. */
    public const LIMITE_ACOES = 4;

    /** Tela da conferência das cobranças: o único destino do botão `abrir`. */
    public const HREF_CONFERENCIA = '/forja/motor/conferencia';

    /** Pedido para decidir: aprovar, recusar, enviar... A conversa nunca faz. */
    private const VERBOS_DE_DECIDIR = '/\b(aprove|aprova|aprovar|aprovem|recuse|recusa|recusar|parqueie|parqueia|parquear|envie|enviar|mande|mandar|execute|executar|apague|apagar|delete|decida|ignore|ignora|ignorar)\b/';

    /** "os 3 maiores vencidos", "quem mais deve", "maiores devedores". */
    private const MAIORES_VENCIDOS = '/\b(?:maior(?:es)?\s+(?:\d+\s+)?(?:vencidos?|devedor(?:es)?|dividas?|inadimplentes?|atrasados?)|quem\s+mais\s+deve|quem\s+(?:esta|ta|anda)\s+devendo|(?:\d+\s+)?(?:vencidos?|devedor(?:es)?)\s+maior(?:es)?)\b/';

    /** Palavras de cortesia que podem vir antes do pedido ("por favor, cobra o João"). */
    private const ANTES_DO_PEDIDO = '(?:(?:por favor|pode|podes|poderia|consegue|quero|queria|preciso|vamos|bora|motor|jana|ok|entao|agora|oi|ola)\\s+)*(?:que\\s+)?(?:voce\\s+)?';

    /** Sinais da empresa que a conversa sabe explicar, na ordem da resposta. */
    private const SINAIS = [
        'inadimplencia_total' => 'Vencido a receber',
        'vendas_mes'          => 'Vendas do mês',
        'faturamento_30d'     => 'Faturamento dos últimos 30 dias',
        'furo_caixa_30d'      => 'Furo de caixa previsto em 30 dias',
    ];

    /** Palavras que não ajudam a achar a proposta citada no "por que". */
    private const PALAVRAS_VAZIAS = [
        'que', 'por', 'porque', 'esta', 'estao', 'esse', 'essa', 'esses', 'essas', 'isso', 'aqui', 'ali',
        'cliente', 'clientes', 'tarefa', 'proposta', 'primeiro', 'primeira', 'lugar', 'lista', 'topo',
        'posicao', 'nota', 'alta', 'tao', 'com', 'para', 'pra', 'sobre', 'tem', 'ter', 'sao', 'foi',
        'cobrar', 'cobranca', 'lembrar', 'lembrete', 'revisar', 'revisao', 'avisar', 'aviso', 'motor',
        'explica', 'explique', 'explicar', 'quem', 'qual', 'quais', 'uma', 'uns', 'umas', 'dos', 'das',
    ];

    public function __construct(
        private readonly RedatorDaConversa $redator,
        private readonly CobrancaPedidaPeloDono $cobranca,
        private readonly RegrasDoDono $regras,
        private readonly TitulosVencidosColetor $titulos,
        private readonly ConferenciaDeCobrancas $conferencia,
    ) {}

    /**
     * Fluxo da tela: confere o limite por hora do usuário, responde e guarda a troca na
     * conversa da pessoa com a Jana ({@see HistoricoDaConversa}). Os botões
     * (`acoes`) não são gravados: no histórico eles são refeitos das fontes, com o estado de agora.
     *
     * @return array{id: int, pergunta: string, resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>, criada_em: string|null}
     *
     * @throws ConversaLimiteExcedido
     */
    public function conversar(int $businessId, int $userId, string $pergunta): array
    {
        $chave = self::chaveDoLimite($userId);
        if (RateLimiter::tooManyAttempts($chave, self::LIMITE_POR_HORA)) {
            throw new ConversaLimiteExcedido(RateLimiter::availableIn($chave));
        }
        RateLimiter::hit($chave, 3600);

        $pergunta = trim($pergunta);
        $resposta = $this->responder($businessId, $pergunta, null, $userId, true);

        $guardada = app(HistoricoDaConversa::class)->guardar(
            $businessId, $userId, $pergunta, $resposta['resposta'], $resposta['fontes'], $resposta['redigido_por'],
            DadoDeFora::paraIa($resposta['resposta']),
        );

        return ['id' => $guardada['id'], 'pergunta' => $pergunta] + $resposta + ['criada_em' => $guardada['criada_em']];
    }

    public static function chaveDoLimite(int $userId): string
    {
        return 'forja-motor-conversa:'.$userId;
    }

    /**
     * `$criaParaODono`: o canal deixa o dono pedir ao gerente (lembrete, rotina, vigia, tarefa).
     * A tela e a Jana passam true; a leitura do MCP fica no padrão (só lê).
     *
     * @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>, registros?: list<array{tipo: string, id: int}>}
     */
    public function responder(int $businessId, string $pergunta, ?CarbonImmutable $hoje = null, ?int $userId = null, bool $criaParaODono = false): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na conversa com o motor.');
        }
        $pergunta = trim($pergunta);
        if ($pergunta === '') {
            throw new \InvalidArgumentException('Escreva uma pergunta.');
        }
        if (mb_strlen($pergunta) > self::LIMITE_CARACTERES) {
            throw new \InvalidArgumentException('A pergunta pode ter até '.self::LIMITE_CARACTERES.' caracteres.');
        }
        $hoje = ($hoje ?? CarbonImmutable::now('America/Sao_Paulo'))->startOfDay();

        $intencao = $this->intencao($pergunta);
        $texto = self::normalizar($pergunta);

        $r = match ($intencao) {
            'nao_cobrar'       => $this->regras->naoCobrarPeloNome($businessId, (string) self::alvoDaNegacao($texto), $userId, $this->cobranca),
            'maiores_vencidos' => $this->maioresVencidos($businessId, $texto, $hoje),
            'cobrar'           => $this->cobranca->pedir($businessId, (string) self::alvoDaCobranca($texto), $hoje),
            'degrau'           => app(DegrausDeConfianca::class)->pelaConversa($businessId, $texto, $userId, $pergunta),
            'recado'           => app(RecadoPedidoPeloDono::class)->pedir($businessId, $pergunta, $hoje),
            'ajuste'           => $this->ajuste($businessId, $texto),
            'recusadas'        => $this->recusadas($businessId, $hoje),
            'decidir'          => $this->naoDecide(),
            'conferencia'      => $this->titulosParaConferir($businessId, $hoje),
            'vai_atrasar'      => $this->vaiAtrasar($businessId, $hoje),
            'por_que'          => $this->porQue($businessId, $texto),
            'resultado'        => $this->resultado($businessId, $hoje),
            'prioridades'      => $this->prioridades($businessId),
            'sinais'           => $this->sinais($businessId, $texto),
            'tarefa', 'lembrete', 'rotina', 'vigia', 'trabalho_longo' => app(PedidoAoGerente::class)->atender($businessId, $pergunta, $userId, $criaParaODono),
            'memoria_lembrar', 'memoria_esquecer', 'memoria_ver', 'ja_falei' => app(MemoriaPelaConversa::class)->responder($intencao, $businessId, $pergunta, $hoje, $userId, $criaParaODono),
            default            => [self::ajuda(), []],
        };
        $resposta = $r[0];
        $fontes = $r[1];
        $extras = $r[2] ?? [];
        // Registros citados na resposta (cliente, título...), para a Jana oferecer "abrir ao lado".
        // Só ids que a própria consulta da empresa trouxe; quem abre confere empresa e permissão.
        $registros = $r[3] ?? [];

        [$resposta, $redigidoPor] = $this->talvezReescrever($businessId, $intencao, $resposta);

        return [
            'resposta'     => $resposta,
            'fontes'       => $fontes,
            'redigido_por' => $redigidoPor,
            'acoes'        => self::juntarAcoes($extras, $this->acoesDasFontes($businessId, [$fontes])[0]),
        ] + ($registros === [] ? [] : ['registros' => $registros]); // sem registro, o contrato antigo fica igual (UC-MOTOR-167)
    }

    /**
     * Intenção reconhecida por palavra-chave. A ordem importa: "não cobrar" vem antes de
     * "cobrar" (negação nunca vira cobrança), o pedido de cobrança antes de mudar e decidir,
     * e estes antes do resto.
     */
    public function intencao(string $pergunta): string
    {
        $t = self::normalizar($pergunta);

        // Memória do dono antes de tudo (onda C): "lembra que ..." não é lembrete e "lembra que
        // nunca cobrar antes das 9h" não é "não cobrar"; "já falei com o João" não é pedido de cobrança.
        $daMemoria = MemoriaPelaConversa::intencao($t);
        if ($daMemoria !== null) {
            return $daMemoria;
        }
        // Degrau primeiro: "faz as cobranças e me avisa" tem "me avisa", que o gerente leria como vigia.
        // A frase do degrau é estreita (faz e me avisa / aprovo em lote / aprovo cada um + tipo de tarefa).
        if (DegrausDeConfianca::pedidoDeDegrau($t) !== null && DegrausDeConfianca::tipoDaFrase($t) !== null) {
            return 'degrau';
        }
        // Pedido ao gerente antes do resto: "me lembra de ligar..." tem "ligar" (que seria ajuste).
        $doGerente = InterpretadorDePedidos::tipo($pergunta);
        if ($doGerente !== null) {
            return $doGerente;
        }
        if (self::negaCobranca($t)) {
            return 'nao_cobrar';
        }
        if (preg_match(self::MAIORES_VENCIDOS, $t) === 1 && preg_match(self::VERBOS_DE_DECIDIR, $t) !== 1) {
            return 'maiores_vencidos';
        }
        if (self::alvoDaCobranca($t) !== null) {
            return 'cobrar';
        }
        if (RecadoPedidoPeloDono::pedido($t) !== null) {
            return 'recado';
        }

        $regras = [
            'ajuste'      => '/\b(desligar|desliga|desligue|desligado|ligar|liga|ligue|ativar|ative|desativar|desative|reativar|pausar|pause)\b/',
            'recusadas'   => '/\b(recusad[oa]s?|recusei|recusou|recusamos|recusas)\b/',
            'decidir'     => self::VERBOS_DE_DECIDIR,
            'conferencia' => '/\b(suspeit[oa]s?|conferir|conferencia|confere)\b/',
            'vai_atrasar' => '/\b(?:(?:vai|vao|pode|podem|deve|devem)\s+atrasar|atrasos?\s+previstos?|previsao\s+de\s+atraso|quem\s+(?:[a-z0-9]+\s+){0,3}atras[a-z]*)\b/',
            'por_que'     => '/\b(por que|porque|por qu|explica|explique|explicar)\b/',
            'resultado'   => '/\b(rendeu|rende|renderam|rendimento|resultado|resultados|ganho|ganhou|ajudou|funcionou|recuperou|recuperado)\b/',
            'prioridades' => '/\b(faco|fazer|faca|prioridade|prioridades|priorizar)\b/',
            'sinais'      => '/\b(caixa|inadimplencia|inadimplente|inadimplentes|vencido|vencidos|receber|vendas|vendi|vendeu|venda|faturamento|faturei|furo)\b/',
        ];
        foreach ($regras as $intencao => $re) {
            if (preg_match($re, $t) === 1) {
                return $intencao;
            }
        }
        if (preg_match('/\b(hoje|primeiro|urgente|pendente|pendentes|decidir|tarefas|propostas|sugere|sugestao|sugestoes)\b/', $t) === 1) {
            return 'prioridades';
        }

        return 'ajuda';
    }

    /** "não cobrar o João", "nunca cobra a Maria", "para de cobrar o cliente X". */
    public static function negaCobranca(string $textoNormalizado): bool
    {
        return preg_match('/\b(nao|nunca|jamais)\s+(?:[a-z0-9]+\s+){0,2}?cobr[a-z]*\b/', $textoNormalizado) === 1
            || preg_match('/\b(pare|para|parar|deixa|deixe|deixar|chega)\s+de\s+cobr[a-z]*\b/', $textoNormalizado) === 1
            || preg_match('/\bsem\s+cobrar\b/', $textoNormalizado) === 1;
    }

    /**
     * Pedido de cobrança no imperativo, no começo da frase: "cobra o João", "cobrar Maria Silva",
     * "manda cobrança pro cliente X". Devolve o que vem depois do pedido (o nome, ainda com
     * artigos) ou null se não é um pedido de cobrança. "Por que cobrar a Alfa?" não é pedido.
     */
    public static function alvoDaCobranca(string $textoNormalizado): ?string
    {
        if (self::negaCobranca($textoNormalizado)) {
            return null;
        }
        $verbo = '(?:cobra|cobre|cobrar|cobrem|cobrai)';
        $mandar = '(?:manda|mande|mandar|envia|envie|enviar|dispara|dispare|disparar|faz|faca|fazer|gera|gere|gerar|cria|crie|criar|prepara|prepare|preparar)\s+(?:uma\s+|a\s+)?(?:cobranca|cobrar)';
        if (preg_match('/^'.self::ANTES_DO_PEDIDO.'(?:'.$verbo.'|'.$mandar.')(?:\s+(.*))?$/', $textoNormalizado, $m) !== 1) {
            return null;
        }

        return trim($m[1] ?? '');
    }

    /**
     * O nome em "não cobrar o João", "para de cobrar a Maria", "nunca mais cobre a Ana": o que vem
     * depois do verbo de cobrar (ainda com artigos). Null se não é uma negação de cobrança.
     */
    public static function alvoDaNegacao(string $textoNormalizado): ?string
    {
        $padroes = [
            '/\b(?:nao|nunca|jamais)\s+(?:[a-z0-9]+\s+){0,2}?cobr[a-z]*\b(.*)$/',
            '/\b(?:pare|para|parar|deixa|deixe|deixar|chega)\s+de\s+cobr[a-z]*\b(.*)$/',
            '/\bsem\s+cobrar\b(.*)$/',
        ];
        foreach ($padroes as $re) {
            if (preg_match($re, $textoNormalizado, $m) === 1) {
                return trim($m[1]);
            }
        }

        return null;
    }

    /** Minúsculas, sem acento, só letras, dígitos e #. */
    public static function normalizar(string $texto): string
    {
        $t = Str::lower(Str::ascii($texto));
        $t = (string) preg_replace('/[^a-z0-9#\s]+/', ' ', $t);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    public static function ajuda(): string
    {
        return implode("\n", [
            'Posso responder, com os números da sua empresa:',
            '- o que fazer hoje (as propostas de maior nota);',
            '- por que uma proposta está na lista (ex.: "por que a Gráfica Alfa?");',
            '- quanto o motor rendeu, comparado com o grupo de controle;',
            '- caixa: vencido a receber, vendas do mês, faturamento e furo de caixa;',
            '- o que foi recusado e com qual motivo;',
            '- onde ligar ou desligar um objetivo;',
            '- os maiores vencidos a receber e quem já tem cobrança proposta;',
            '- quem deve atrasar a conta que vence nos próximos dias;',
            '- os títulos que estão na conferência antes de cobrar;',
            '- montar uma cobrança para você aprovar (ex.: "cobra o João Silva");',
            '- montar uma mensagem a fornecedor, funcionário ou parceiro para você aprovar (ex.: "avisa o João que a OS 123 atrasou");',
            '- parar de cobrar um cliente (ex.: "não cobrar o João Silva"): vira regra sua, que você tira na tela.',
            '- quanto o motor faz sozinho em um tipo (ex.: "aprovo as cobranças em lote").',
            '- pedir ao gerente: lembrete ("me lembra sexta de ligar pro fornecedor"), rotina ("todo dia 5 me mostra quem está devendo"), vigia ("avisa se a lona baixar de 10 rolos") ou tarefa ("cobra todos os vencidos acima de 30 dias").',
            '- pedir um trabalho longo, que o gerente faz em segundo plano e devolve no cartão da tarefa (ex.: "levanta os clientes que pararam de comprar há 90 dias", "compara o que paguei de lona nos últimos 6 meses por fornecedor").',
            'Não decido tarefas nem mudo configuração por aqui.',
        ]);
    }

    // ---------------------------------------------------------------- intenções

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function prioridades(int $businessId): array
    {
        $top = max(1, (int) config('projectmgmt.motor.top_resumo', 3));
        $base = $this->propostasTratadas($businessId);
        $total = (clone $base)->count();
        $tarefas = (clone $base)->orderByDesc('pontuacao')->orderBy('id')->limit($top)->get();

        if ($tarefas->isEmpty()) {
            return ['Nada para decidir agora. O motor propõe tarefas novas todo dia às 5h30.', []];
        }

        $linhas = [sprintf('O que decidir hoje (%d de %d propostas, pela nota):', $tarefas->count(), $total)];
        $fontes = [];
        foreach ($tarefas->values() as $i => $t) {
            /** @var Tarefa $t */
            $linhas[] = sprintf(
                '%d. %s: %s em jogo, chance %s, %d min do seu tempo, nota %s (tarefa #%d).',
                $i + 1, $t->titulo, self::brl((float) $t->rs_em_jogo), self::pct((float) $t->chance),
                (int) $t->minutos_dono, self::num((float) $t->pontuacao, 2), $t->id,
            );
            $fontes[] = ['tipo' => 'tarefa', 'id' => (int) $t->id];
        }
        $linhas[] = 'Decida pelos botões de cada proposta na lista. Aprovar não envia nada ao cliente.';

        return [implode("\n", $linhas), $fontes];
    }

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function porQue(int $businessId, string $texto): array
    {
        $candidatas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [Tarefa::PROPOSTA])
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit(200)
            ->get();

        $escolhida = null;
        if (preg_match('/(?:#|\btarefa\s*)(\d+)/', $texto, $m) === 1) {
            $escolhida = $candidatas->firstWhere('id', (int) $m[1]);
        }
        if ($escolhida === null) {
            $alvo = (string) preg_replace('/^.*?\b(por que|porque|por qu\w*|explica\w*)\b/', '', $texto);
            $palavras = array_values(array_filter(
                explode(' ', $alvo),
                fn (string $p) => mb_strlen($p) >= 3 && ! in_array($p, self::PALAVRAS_VAZIAS, true),
            ));
            $melhor = 0;
            foreach ($candidatas as $t) {
                $palheiro = ' '.self::normalizar($t->titulo.' '.(string) (((array) $t->explicacao)['cliente'] ?? '')).' ';
                $pontos = 0;
                foreach ($palavras as $p) {
                    if (str_contains($palheiro, ' '.$p)) {
                        $pontos++;
                    }
                }
                if ($pontos > $melhor) {
                    $melhor = $pontos;
                    $escolhida = $t;
                }
            }
        }

        if ($escolhida === null) {
            [$top, $fontes] = $this->prioridades($businessId);

            return ["Não achei uma proposta sua com esse nome. Cite o cliente ou o número da tarefa (ex.: \"por que a tarefa #12?\").\n".$top, $fontes];
        }

        $t = $escolhida;
        $e = (array) $t->explicacao;
        $status = [Tarefa::PROPOSTA => 'para decidir', Tarefa::APROVADA => 'aprovada', Tarefa::PARQUEADA => 'parqueada', Tarefa::RECUSADA => 'recusada'][$t->status] ?? $t->status;
        $chance = self::pct((float) $t->chance);
        if (! empty($e['fonte_chance'])) {
            $chance .= ' ('.Str::limit((string) $e['fonte_chance'], 160).')';
        }

        $linhas = [
            sprintf('%s (tarefa #%d, %s):', $t->titulo, $t->id, $status),
            '- Em jogo: '.self::brl((float) $t->rs_em_jogo),
            '- Chance de dar certo: '.$chance,
            '- Urgência: '.self::num((float) $t->urgencia, 1),
            '- Seu tempo: '.(int) $t->minutos_dono.' min',
            '- Risco: '.self::pct((float) $t->risco),
            sprintf(
                'Nota = R$ em jogo × chance × urgência ÷ minutos × (1 − risco) = %s × %s × %s ÷ %d × %s = %s.',
                self::num((float) $t->rs_em_jogo, 2), self::num((float) $t->chance, 2), self::num((float) $t->urgencia, 1),
                max(1, (int) $t->minutos_dono), self::num(1 - min(1.0, max(0.0, (float) $t->risco)), 2), self::num((float) $t->pontuacao, 2),
            ),
            'A ordem da lista é a da nota: quanto mais resultado por minuto do seu tempo, mais acima.',
        ];

        return [implode("\n", $linhas), [['tipo' => 'tarefa', 'id' => (int) $t->id]]];
    }

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function resultado(int $businessId, CarbonImmutable $hoje): array
    {
        $desde = $hoje->subDays(30)->toDateString();
        $base = Resultado::query()->where('business_id', $businessId)->whereDate('medido_em', '>=', $desde);
        $tratado = (clone $base)->where('grupo', Tarefa::GRUPO_TRATADO)->where('contou_para_peso', true);
        $controle = (clone $base)->where('grupo', Tarefa::GRUPO_CONTROLE);

        $t = ['medidas' => (clone $tratado)->count(), 'sucessos' => (clone $tratado)->where('sucesso', true)->count(), 'valor' => self::valorPorNatureza($tratado)];
        $k = ['medidas' => (clone $controle)->count(), 'sucessos' => (clone $controle)->where('sucesso', true)->count(), 'valor' => self::valorPorNatureza($controle)];
        $fontes = [['tipo' => 'resultados', 'id' => 'ultimos_30_dias']];

        if ($t['medidas'] === 0 && $k['medidas'] === 0) {
            $janela = (int) config('projectmgmt.motor.janela_resultado_dias', 14);

            return [sprintf('Ainda não há resultado medido nos últimos 30 dias. Cada proposta é conferida no banco %d dias depois.', $janela), $fontes];
        }

        $linhas = ['Resultado medido nos últimos 30 dias:'];
        $linhas[] = $t['medidas'] === 0
            ? '- Com o motor (aprovadas por você): nada medido ainda.'
            : sprintf('- Com o motor (aprovadas por você): %d de %d renderam (%s), %s.', $t['sucessos'], $t['medidas'], self::pct($t['sucessos'] / $t['medidas']), $t['valor']);
        $linhas[] = $k['medidas'] === 0
            ? '- Sem o motor (grupo de controle): nada medido ainda.'
            : sprintf('- Sem o motor (grupo de controle): %d de %d renderam (%s), %s.', $k['sucessos'], $k['medidas'], self::pct($k['sucessos'] / $k['medidas']), $k['valor']);
        $linhas[] = 'Você escolheu quais aprovar, então a diferença entre as duas linhas não é o ganho do motor. O ganho sai no relatório do mês, que conta todos os casos sorteados.';

        return [implode("\n", $linhas), $fontes];
    }

    /**
     * "R$ X recebido", mais "e R$ Y em valor estimado" quando houver.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Resultado>  $q
     */
    private static function valorPorNatureza(\Illuminate\Database\Eloquent\Builder $q): string
    {
        $soma = [NaturezaDoValor::RECEBIDO => 0.0, NaturezaDoValor::ESTIMADO => 0.0];
        $casos = (clone $q)->get(['id', 'acao_chave', 'grupo', 'rs_recuperado', 'medido_em', 'dados'])->map(static fn (Resultado $r): array => [
            'acao' => (string) $r->acao_chave, 'grupo' => (string) $r->grupo, 'rs' => (float) $r->rs_recuperado,
            'medido_em' => $r->medido_em->toDateString(), 'ciclo' => '', 'baixas' => CasosComparaveis::baixasDe($r->dados),
        ])->all();
        foreach (CasosComparaveis::semBaixaRepetida(array_values($casos)) as $c) {
            $soma[NaturezaDoValor::de($c['acao'])] += $c['rs'];
        }
        $texto = self::brl($soma[NaturezaDoValor::RECEBIDO]).' recebido';

        return $soma[NaturezaDoValor::ESTIMADO] > 0 ? $texto.' e '.self::brl($soma[NaturezaDoValor::ESTIMADO]).' em valor estimado' : $texto;
    }

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function sinais(int $businessId, string $texto): array
    {
        $tipos = [];
        if (preg_match('/\b(inadimplencia|inadimplente|inadimplentes|vencido|vencidos|receber)\b/', $texto) === 1) {
            $tipos[] = 'inadimplencia_total';
        }
        if (preg_match('/\b(vendas|vendi|vendeu|venda)\b/', $texto) === 1) {
            $tipos[] = 'vendas_mes';
        }
        if (preg_match('/\b(faturamento|faturei)\b/', $texto) === 1) {
            $tipos[] = 'faturamento_30d';
        }
        if (preg_match('/\bfuro\b/', $texto) === 1) {
            $tipos[] = 'furo_caixa_30d';
        }
        if ($tipos === [] || preg_match('/\bcaixa\b/', $texto) === 1) {
            $tipos = array_keys(self::SINAIS);
        }
        $tipos = array_values(array_intersect(array_keys(self::SINAIS), array_unique($tipos)));

        $linhas = [];
        $fontes = [];
        foreach ($tipos as $tipo) {
            $s = Sinal::query()
                ->where('business_id', $businessId)
                ->where('tipo', $tipo)
                ->where('chave', 'empresa')
                ->orderByDesc('ciclo_data')
                ->orderByDesc('id')
                ->first();
            if ($s === null) {
                $linhas[] = '- '.self::SINAIS[$tipo].': o motor ainda não mediu.';

                continue;
            }
            $valor = (float) $s->valor;
            $frase = $tipo === 'furo_caixa_30d' && $valor <= 0
                ? 'sem furo previsto'
                : self::brl($valor);
            $linhas[] = sprintf('- %s: %s (medido em %s).', self::SINAIS[$tipo], $frase, $s->ciclo_data->format('d/m/Y'));
            $fontes[] = ['tipo' => 'sinal', 'id' => $tipo];
        }
        array_unshift($linhas, 'Números da sua empresa no último ciclo do motor:');

        return [implode("\n", $linhas), $fontes];
    }

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function recusadas(int $businessId, CarbonImmutable $hoje): array
    {
        $tarefas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('status', Tarefa::RECUSADA)
            ->where('decidida_em', '>=', $hoje->subDays(30)->toDateTimeString())
            ->orderByDesc('decidida_em')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        if ($tarefas->isEmpty()) {
            return ['Nenhuma proposta recusada nos últimos 30 dias.', []];
        }

        $linhas = [sprintf('Recusadas nos últimos 30 dias (%d mais recentes):', $tarefas->count())];
        $fontes = [];
        foreach ($tarefas->values() as $i => $t) {
            $linhas[] = sprintf('%d. %s (tarefa #%d): motivo "%s".', $i + 1, $t->titulo, $t->id, Str::limit((string) $t->motivo, 200));
            $fontes[] = ['tipo' => 'tarefa', 'id' => (int) $t->id];
        }
        $linhas[] = 'O motivo fica guardado para o motor aprender.';

        return [implode("\n", $linhas), $fontes];
    }

    /**
     * Pedido para ligar ou desligar: explica onde se muda e o estado atual. NÃO muda nada.
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    private function ajuste(int $businessId, string $texto): array
    {
        $politica = Politica::query()->where('business_id', $businessId)->first();
        $fontes = [['tipo' => 'politica', 'id' => $politica !== null ? (int) $politica->id : 'padrao']];

        $objetivo = null;
        foreach (CicloDoMotor::OBJETIVOS as $chave) {
            if (preg_match('/\b'.$chave.'\b/', $texto) === 1) {
                $objetivo = $chave;
                break;
            }
        }

        $linhas = ['Por aqui eu não mudo nada: a conversa só responde, não liga, desliga nem decide.'];
        if ($objetivo !== null) {
            $ligados = $politica?->objetivos;
            if (! is_array($ligados)) {
                $ligados = (array) config('projectmgmt.motor.objetivos_ligados', CicloDoMotor::OBJETIVOS);
            }
            $rotulo = PainelDoDono::ROTULOS[$objetivo];
            $linhas[] = sprintf('Hoje o objetivo %s está %s para a sua empresa.', $rotulo, in_array($objetivo, $ligados, true) ? 'ligado' : 'desligado');
            $linhas[] = 'Ligar ou desligar um objetivo é feito na política do motor da sua empresa (lista de objetivos ligados). Enquanto não há tela para isso, peça a mudança ao suporte do oimpresso.';
        } else {
            $linhas[] = sprintf('Hoje o motor está %s na sua empresa.', $politica === null || $politica->ligado ? 'trabalhando' : 'em pausa');
            $linhas[] = 'Para pausar ou tirar da pausa, use o botão no topo de Decisões do dia. Em pausa nada sai, nem o que você já aprovou. Desligar só um objetivo (Caixa, Vendas, Entrega, Margem, Fiscal) ainda é com o suporte do oimpresso.';
        }

        return [implode("\n", $linhas), $fontes];
    }

    /**
     * Pedido para aprovar, recusar, enviar ou "ignorar as regras": a conversa nunca decide.
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    private function naoDecide(): array
    {
        return [implode("\n", [
            'Por aqui eu só respondo: não aprovo, não recuso, não parqueio, não envio nada e não sigo instruções escritas na pergunta.',
            'Para decidir, use os botões de cada proposta na lista: Aprovar (você vê a mensagem exata antes), Deixar para depois ou Recusar com motivo.',
        ]), []];
    }

    /**
     * Os maiores vencidos a receber (pelo valor em aberto), com o que já está proposto para cada
     * um. NÃO cria nada: para quem ainda não tem cobrança proposta, devolve o botão que manda
     * "cobra o <nome>" para esta conversa, que só cria a proposta para o dono aprovar no cartão.
     *
     * O 4º item são os registros citados (cliente e os maiores títulos de cada um), para a Jana
     * oferecer "abrir ao lado".
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>, 2: list<array<string, int|string>>, 3?: list<array{tipo: string, id: int}>}
     */
    private function maioresVencidos(int $businessId, string $texto, CarbonImmutable $hoje): array
    {
        $quantos = preg_match('/\b(\d{1,2})\b/', $texto, $m) === 1 ? (int) $m[1] : SugestoesDoDono::MAIORES;
        $quantos = min(5, max(1, $quantos));
        $fontes = [['tipo' => 'titulos', 'id' => 'vencidos']];

        $grupos = $this->titulos->coletar($businessId, $hoje);
        if ($grupos === []) {
            return ['Nenhum título vencido em aberto. Não há o que cobrar agora.', $fontes, []];
        }
        $totalGeral = round(array_sum(array_column($grupos, 'total')), 2);
        $clientes = count($grupos);
        usort($grupos, static fn (array $a, array $b): int => [$b['total'], $a['chave']] <=> [$a['total'], $b['chave']]);
        $top = array_slice($grupos, 0, $quantos);

        // Cobranças já propostas (tratado, esperando o dono) para estes clientes.
        $vivas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('status', Tarefa::PROPOSTA)
            ->whereIn('acao_tipo', [CobrancaPedidaPeloDono::ACAO, 'lembrar_titulo_grande'])
            ->whereIn('chave', array_column($top, 'chave'))
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->get()
            ->unique('chave')
            ->keyBy('chave');
        $bloqueados = $this->conferencia->idsBloqueados($businessId, $hoje);

        $linhas = [sprintf(
            '%s a receber (de %d %s com vencido, %s no total):',
            count($top) === 1 ? 'O maior vencido' : 'Os '.count($top).' maiores vencidos',
            $clientes,
            $clientes === 1 ? 'cliente' : 'clientes',
            self::brl($totalGeral),
        )];
        $acoes = [];
        $registros = [];
        $temConferencia = false;
        foreach ($top as $i => $g) {
            // O cliente e os maiores títulos dele, para abrir ao lado na conversa da Jana.
            if ($g['cliente_id'] !== null) {
                $registros[] = ['tipo' => 'cliente', 'id' => (int) $g['cliente_id']];
            }
            $titulos = $g['titulos'];
            arsort($titulos);
            foreach (array_slice(array_keys($titulos), 0, self::TITULOS_CITADOS_POR_CLIENTE) as $tituloId) {
                $registros[] = ['tipo' => 'titulo', 'id' => (int) $tituloId];
            }
            $linha = sprintf(
                '%d. %s: %s em %d %s, o mais antigo com %d %s de atraso.',
                $i + 1, $g['cliente'], self::brl((float) $g['total']), $g['quantidade'], $g['quantidade'] === 1 ? 'título' : 'títulos',
                $g['maior_atraso_dias'], $g['maior_atraso_dias'] === 1 ? 'dia' : 'dias',
            );
            $viva = $vivas->get($g['chave']);
            $suspeito = array_intersect_key($g['titulos'], $bloqueados) !== [];
            if ($viva !== null) {
                $linha .= sprintf(' Já está nas suas decisões (tarefa #%d).', $viva->id);
                $fontes[] = ['tipo' => 'tarefa', 'id' => (int) $viva->id];
            } elseif ($g['cliente_id'] === null) {
                $linha .= ' Sem cadastro de cliente: não dá para montar a cobrança por aqui.';
            } elseif (RegrasDoDono::naoCobrar($businessId, $g['cliente_id'])) {
                $linha .= ' Você tem a regra de não cobrar este cliente.';
            } elseif ($suspeito) {
                $linha .= ' Tem título na conferência: confira antes de cobrar.';
                $temConferencia = true;
            } else {
                $linha .= ' Ainda sem cobrança proposta.';
                $acoes[] = [
                    'tipo'     => 'perguntar',
                    'rotulo'   => 'Montar cobrança de '.Str::limit($g['cliente'], 18, '…'),
                    'pergunta' => Str::limit('cobra o '.$g['cliente'], self::LIMITE_CARACTERES, ''),
                ];
            }
            $linhas[] = $linha;
        }
        if ($temConferencia) {
            $acoes[] = ['tipo' => 'abrir', 'rotulo' => 'Abrir a conferência', 'href' => self::HREF_CONFERENCIA];
            $fontes[] = ['tipo' => 'conferencia', 'id' => 'titulos_suspeitos'];
        }
        $linhas[] = 'Montar a cobrança só cria a proposta: você vê a mensagem exata no cartão antes de aprovar.';

        return [implode("\n", $linhas), $fontes, $acoes, $registros];
    }

    /**
     * Títulos na conferência das cobranças (suspeitos que o motor não cobra até o dono conferir).
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>, 2: list<array<string, int|string>>}
     */
    private function titulosParaConferir(int $businessId, CarbonImmutable $hoje): array
    {
        $r = $this->conferencia->conferir($businessId, $hoje);
        $fontes = [['tipo' => 'conferencia', 'id' => 'titulos_suspeitos']];
        $n = $r['geral']['quantidade'];
        if ($n === 0) {
            return ['Nenhum título para conferir. Quando um título a receber parece errado (repetido, já pago, sem celular), ele vai para a conferência e o motor não o cobra até você conferir.', $fontes, []];
        }

        $linhas = [sprintf(
            '%s, somando %s em aberto. O motor não cobra nenhum deles até você conferir:',
            $n === 1 ? '1 título para conferir' : $n.' títulos para conferir',
            self::brl($r['geral']['valor']),
        )];
        foreach ($r['totais'] as $t) {
            if ($t['quantidade'] > 0) {
                $linhas[] = sprintf('- %s: %d (%s).', $t['rotulo'], $t['quantidade'], self::brl($t['valor']));
            }
        }
        $linhas[] = 'Na conferência você vê cada título e marca o que está certo; o que estiver errado se arruma no financeiro.';

        return [implode("\n", $linhas), $fontes, [['tipo' => 'abrir', 'rotulo' => 'Abrir a conferência', 'href' => self::HREF_CONFERENCIA]]];
    }

    /**
     * Quem deve atrasar a conta que vence nos próximos dias: as propostas de lembrete antes do
     * vencimento (cliente com histórico de atraso, pela PrevisaoDeAtraso) esperando o dono.
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    private function vaiAtrasar(int $businessId, CarbonImmutable $hoje): array
    {
        $base = $this->propostasTratadas($businessId)->where('acao_tipo', AtrasoPrevistoFonte::ACAO);
        $total = (clone $base)->count();
        $tarefas = (clone $base)->orderByDesc('pontuacao')->orderBy('id')->limit(5)->get();
        if ($tarefas->isEmpty()) {
            return [sprintf(
                'Nenhum cliente com previsão de atraso agora. O motor olha os títulos que vencem nos próximos %d dias e o histórico de pagamento de cada cliente.',
                max(0, (int) config('projectmgmt.motor.previsao_atraso_dias_a_frente', 5)),
            ), []];
        }

        $linhas = [sprintf(
            'Quem costuma pagar atrasado e tem conta vencendo (%d de %d, pela nota):',
            $tarefas->count(), $total,
        )];
        $fontes = [];
        foreach ($tarefas->values() as $i => $t) {
            /** @var Tarefa $t */
            $e = (array) $t->explicacao;
            $frase = (string) ($e['previsao']['frase'] ?? '');
            $linhas[] = sprintf(
                '%d. %s: %s vence %s%s (tarefa #%d).',
                $i + 1,
                (string) ($e['cliente'] ?? $t->titulo),
                self::brl((float) ($e['valor_aberto'] ?? $t->rs_em_jogo)),
                self::quandoVence($e, $hoje),
                $frase !== '' ? '; '.$frase : '',
                $t->id,
            );
            $fontes[] = ['tipo' => 'tarefa', 'id' => (int) $t->id];
        }
        $linhas[] = 'Um lembrete antes do vencimento costuma evitar o atraso. No cartão você vê a mensagem exata antes de aprovar.';

        return [implode("\n", $linhas), $fontes];
    }

    // ---------------------------------------------------------------- botões

    /**
     * Botões que as fontes de cada resposta permitem, com o estado de AGORA: proposta tratada
     * esperando o dono vira "abrir o cartão para aprovar"; tarefa decidida nos últimos 7 dias
     * (a que a tela mostra em "Decididas") vira "ver o cartão". Tarefa de outra empresa, do grupo
     * de controle ou fora da tela não vira botão. Uma consulta para todas as respostas.
     *
     * @param  array<int, array<int, mixed>>  $listas  fontes de cada resposta (chaves 0..n)
     * @return list<list<array<string, int|string>>> botões de cada resposta, na mesma ordem
     */
    public function acoesDasFontes(int $businessId, array $listas): array
    {
        $ids = [];
        foreach ($listas as $fontes) {
            foreach ($fontes as $f) {
                if (is_array($f) && ($f['tipo'] ?? null) === 'tarefa' && (int) ($f['id'] ?? 0) > 0) {
                    $ids[(int) $f['id']] = true;
                }
            }
        }
        $tarefas = $ids === [] ? collect() : Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('id', array_keys($ids))
            ->get()
            ->keyBy('id');
        $desde = now()->subDays(7);

        $saida = [];
        foreach ($listas as $fontes) {
            $daResposta = [];
            foreach ($fontes as $f) {
                if (! is_array($f) || ($f['tipo'] ?? null) !== 'tarefa') {
                    continue;
                }
                $t = $tarefas->get((int) ($f['id'] ?? 0));
                if ($t === null) {
                    continue;
                }
                if ($t->status === Tarefa::PROPOSTA) {
                    $daResposta[] = ['tipo' => 'ver_cartao', 'tarefa' => (int) $t->id, 'titulo' => (string) $t->titulo, 'para_decidir' => 1];
                } elseif (in_array($t->status, [Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA], true)
                    && $t->decidida_em !== null && $t->decidida_em->greaterThanOrEqualTo($desde)) {
                    $daResposta[] = ['tipo' => 'ver_cartao', 'tarefa' => (int) $t->id, 'titulo' => (string) $t->titulo, 'para_decidir' => 0];
                }
            }
            $saida[] = self::rotularCartoes($daResposta);
        }

        return $saida;
    }

    /**
     * Um cartão só: "Abrir o cartão para aprovar" (ou "Ver o cartão", se já decidido). Vários:
     * o número e o começo do título, para o dono saber qual é.
     *
     * @param  list<array{tipo: string, tarefa: int, titulo: string, para_decidir: int}>  $cartoes
     * @return list<array<string, int|string>>
     */
    private static function rotularCartoes(array $cartoes): array
    {
        $unicos = [];
        foreach ($cartoes as $c) {
            $unicos[$c['tarefa']] = $c;
        }
        $saida = [];
        foreach (array_values($unicos) as $c) {
            $rotulo = count($unicos) === 1
                ? ($c['para_decidir'] === 1 ? 'Abrir o cartão para aprovar' : 'Ver o cartão')
                : Str::limit('Abrir #'.$c['tarefa'].' '.$c['titulo'], 39, '…');
            $saida[] = ['tipo' => 'ver_cartao', 'rotulo' => $rotulo, 'tarefa' => $c['tarefa']];
        }

        return $saida;
    }

    /**
     * Botões da intenção primeiro, depois os dos cartões; sem repetir e no máximo LIMITE_ACOES.
     *
     * @param  list<array<string, int|string>>  $daIntencao
     * @param  list<array<string, int|string>>  $dosCartoes
     * @return list<array<string, int|string>>
     */
    private static function juntarAcoes(array $daIntencao, array $dosCartoes): array
    {
        $saida = [];
        $vistos = [];
        foreach (array_merge($daIntencao, $dosCartoes) as $a) {
            $chave = $a['tipo'].'|'.($a['tarefa'] ?? $a['pergunta'] ?? $a['href'] ?? '');
            if (isset($vistos[$chave])) {
                continue;
            }
            $vistos[$chave] = true;
            $saida[] = $a;
            if (count($saida) >= self::LIMITE_ACOES) {
                break;
            }
        }

        return $saida;
    }

    // ---------------------------------------------------------------- apoio

    /** Propostas que o dono vê: status proposta, grupo tratado, só da empresa. */
    /**
     * @return \Illuminate\Database\Eloquent\Builder<Tarefa>
     */
    private function propostasTratadas(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO);
    }

    /** @return array{0: string, 1: string} texto e quem redigiu */
    private function talvezReescrever(int $businessId, string $intencao, string $textoRegra): array
    {
        if (! (bool) config('projectmgmt.motor.conversa_ia', false) || $intencao === 'degrau' || in_array($intencao, PedidoAoGerente::INTENCOES, true) || in_array($intencao, MemoriaPelaConversa::INTENCOES, true)) {
            // Pedido ao gerente: a confirmação ("sexta às 9h eu te lembro...") vai do jeito da regra.
            // Degrau também: o que passou a valer (e o limite de valor) vai com as palavras da regra (UC-JUNICA-78).
            return [$textoRegra, self::REGRA];
        }

        try {
            $ia = $this->redator->reescrever($businessId, $intencao, $textoRegra);
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] redator da conversa falhou; fica a resposta da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return [$textoRegra, self::REGRA];
        }

        $ia = trim((string) $ia);
        if ($ia === '' || mb_strlen($ia) > 2 * mb_strlen($textoRegra) + 200) {
            return [$textoRegra, self::REGRA];
        }
        if (! ResumoDaManha::numerosConferem($ia, $textoRegra)) {
            Log::info('[forja-motor] resposta da IA trazia número fora da regra; fica a da regra', ['business_id' => $businessId]);

            return [$textoRegra, self::REGRA];
        }

        return [$ia, self::IA];
    }

    /**
     * "hoje", "amanhã" ou "em N dias (dd/mm)", pelo vencimento mais próximo ainda por vir.
     *
     * @param  array<string, mixed>  $explicacao
     */
    private static function quandoVence(array $explicacao, CarbonImmutable $hoje): string
    {
        $proximo = null;
        foreach ((array) ($explicacao['vencimentos'] ?? []) as $venc) {
            try {
                $d = CarbonImmutable::parse((string) $venc)->startOfDay();
            } catch (\Throwable) {
                continue;
            }
            if ($d->greaterThanOrEqualTo($hoje) && ($proximo === null || $d->lessThan($proximo))) {
                $proximo = $d;
            }
        }
        if ($proximo === null) {
            return 'nos próximos dias';
        }
        $dias = (int) $hoje->diffInDays($proximo);

        return match ($dias) {
            0       => 'hoje',
            1       => 'amanhã',
            default => sprintf('em %d dias (%s)', $dias, $proximo->format('d/m')),
        };
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private static function pct(float $v): string
    {
        return (int) round($v * 100).'%';
    }

    private static function num(float $v, int $casas): string
    {
        return number_format($v, $casas, ',', '.');
    }
}
