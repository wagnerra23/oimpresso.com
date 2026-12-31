<?php

namespace Modules\Jana\Ai\Agents;

use App\Contracts\Motor\ConversaDoMotor;
use App\Contracts\Motor\OrcamentoNaConversa;
use App\Support\Privacy\PiiRedactor;
use App\User;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Modules\Jana\Ai\Cache\PromptCacheConfig;
use Modules\Jana\Ai\Tools\Abrir\AbrirAoLadoTool;
use Modules\Jana\Ai\Tools\Compra\CompraPelaConversaTool;
use Modules\Jana\Ai\Tools\Compra\EstoqueAcabandoTool;
use Modules\Jana\Ai\Tools\Caixa\CaixaNaConversaTool;
use Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool;
use Modules\Jana\Ai\Tools\Loja\PecasDaLojaTool;
use Modules\Jana\Ai\Tools\Mensalidades\MensalidadesNaConversaTool;
use Modules\Jana\Ai\Tools\BriefDiario\InadimplenciaTool;
use Modules\Jana\Ai\Tools\BriefDiario\NfeStatusTool;
use Modules\Jana\Ai\Tools\BriefDiario\OportunidadesTool;
use Modules\Jana\Ai\Tools\BriefDiario\TicketsTopTool;
use Modules\Jana\Ai\Tools\BriefDiario\VendasPeriodoTool;
use Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool;
use Modules\Jana\Ai\Tools\Orcamento\OrcamentoPelaConversaTool;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;
use Modules\Jana\Ai\Tools\Rua\RuaNaConversaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Modulos\MudouAoLado;
use Modules\Jana\Support\ContextoNegocio;
use Stringable;

/**
 * ChatCopilotoAgent — responde mensagens do user usando histórico da Conversa do projeto.
 *
 * Usa Laravel AI SDK (laravel/ai) — ver ADR 0034 + ADR 0035 (verdade canônica).
 * Substitui o método responderChat() do antigo OpenAiDirectDriver.
 *
 * NOTA: usa nosso schema próprio (copiloto_conversas + copiloto_mensagens) em vez do
 * Conversational do laravel/ai (que cria tabelas próprias). Migração pra schema do
 * laravel/ai pode ser sprint 2 quando Vizra ADK entrar (ADR 0032).
 *
 * Sprint MEM-HOT-2 (ADR 0047, fix Gap 1 do ADR 0046): aceita ContextoNegocio
 * opcional no construtor. Quando presente, injeta dados reais de negócio
 * (empresa, faturamento 90d, clientes, metas) no system prompt — Caminho A.
 * BC-compat: ChatCopilotoAgent($conv) sem ctx mantém comportamento anterior.
 *
 * US-COPI-141 — tool use no chat (Camada B v2, [ADR 0141]). Até aqui este era
 * o único caminho conversacional da Jana e era single-shot: o PHP pré-cozinhava
 * o ContextoNegocio e o LLM só formatava. Agora declara HasTools e reusa as 5
 * tools READ-ONLY já provadas em prod pelo BriefDiarioAgent — o LLM decide se
 * precisa de número vivo (vendas de hoje, inadimplência, NF-e) em vez de repetir
 * snapshot velho. Nenhuma tool escreve; write-action é assunto da [ADR 0145]
 * (gate no ADS + FsmActionBridge), fora do escopo desta US.
 *
 * Tier 0 mecânico ([ADR 0093] + [ADR 0141]): o business_id das tools vem do
 * `$conversa->business_id` (constructor), NUNCA do LLM. Conversa sem business_id
 * → zero tools (fail-safe: sem tool é melhor que tool com tenant errado).
 *
 * Flag default-OFF (`copiloto.chat_tools.enabled`, [ADR 0245]): com a flag OFF
 * `tools()` devolve `[]` e o SDK omite a chave `tools` do request
 * (`BuildsTextRequests`: `if (filled($tools))`) — pipeline byte-idêntico ao
 * legado. Prod espera; homolog liga.
 *
 * UC-MOTOR-179 (onda A, "Jana cérebro único"): para o DONO, a conversa também
 * pode chamar o motor de decisão da Forja, só leitura, pelo contrato
 * `App\Contracts\Motor\ConversaDoMotor`. A resposta é a da regra do motor
 * (números conferidos); a Jana repassa e mostra os links dos cartões, onde o
 * dono aprova. Flag própria `copiloto.chat_motor.enabled` (default ON).
 *
 * @see memory/decisions/0141-agents-tool-use-pattern-claude-code.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
#[MaxSteps(5)]
class ChatCopilotoAgent implements Agent, HasProviderOptions, HasTools
{
    use Promptable;

    /** Resultado da conferência "o usuário da conversa é o dono?" (UC-MOTOR-179), uma vez por agente. */
    private ?bool $motorDisponivel = null;

    /** Resultado da conferência "pode pedir orçamento pela conversa?" (etapa 7), uma vez por agente. */
    private ?bool $orcamentoDisponivel = null;

    public function __construct(
        public Conversa $conversa,
        public string $memoriaContexto = '',
        public ?ContextoNegocio $ctx = null,
    ) {
    }

    /**
     * Modelo do chat — US-COPI-135. Lê `copiloto.chat_model` (env `JANA_CHAT_MODEL`).
     *
     * null/vazio → devolve null e o SDK cai no default do provider
     * (`AI_OPENAI_TEXT_DEFAULT`, hoje gpt-4o-mini) = comportamento legado. Setar
     * `JANA_CHAT_MODEL=gpt-4o` liga o modelo forte SÓ neste agent — não arrasta os
     * ~8 agents batch internos (que herdam o default global) pro modelo caro.
     *
     * Mesmo padrão env-driven do ClarificadorAgent::model() (ADR 0245): knob de
     * config, kill-switch por env, zero code change pra ligar/desligar.
     */
    public function model(): ?string
    {
        $m = config('copiloto.chat_model');

        return is_string($m) && $m !== '' ? $m : null;
    }

    public function instructions(): Stringable|string
    {
        $partes = [$this->personaBase()];

        // MEM-HOT-2 (ADR 0047) — contexto de negócio compacto (token-economy).
        if ($this->ctx !== null) {
            $partes[] = $this->formatarContextoNegocio($this->ctx);
        }

        // Sprint 5 (ADR 0036) — recall de fatos persistentes do user via MemoriaContrato.
        if ($this->memoriaContexto !== '') {
            $partes[] = trim($this->memoriaContexto);
        }

        // UC-JUNICA-33 — o que a pessoa salvou na tela ao lado desde a última resposta.
        if (($salvo = $this->salvoAoLado()) !== '') {
            $partes[] = $salvo;
        }

        return implode("\n\n", $partes);
    }

    /**
     * Tools READ-ONLY do chat — as mesmas 5 já provadas em prod pelo
     * BriefDiarioAgent (US-COPI-202), reusadas em vez de reescritas.
     *
     * Tier 0 mecânico ([ADR 0141]): `$businessId` sai do `$conversa->business_id`
     * e vai no constructor de cada tool. O LLM não tem campo pra passar business
     * (schema das tools é vazio) e, se tentasse, a tool ignora — ela só usa o do
     * constructor.
     *
     * Dois fail-safes tiram as 5 tools do brief (com nada mais ativo, `[]`: o SDK
     * então omite a chave `tools` do request e o pipeline fica idêntico ao legado):
     *   1. flag `copiloto.chat_tools.enabled` OFF (default — prod espera, ADR 0245)
     *   2. conversa sem `business_id` — sem tenant provado, zero tool. Nunca
     *      chutar business: tool com tenant errado é vazamento Tier 0.
     *
     * UC-MOTOR-179: a tool do motor de decisão (só leitura) tem gate próprio —
     * flag `copiloto.chat_motor.enabled` + conversa com business + usuário da
     * conversa dono da empresa. Ver `toolDoMotor()`.
     *
     * @return array<int, \Laravel\Ai\Contracts\Tool>
     */
    public function tools(): iterable
    {
        return $this->toolsAtivas();
    }

    /**
     * Resolve as tools uma vez — consultada por `tools()` (o que o SDK envia) e
     * por `personaBase()` (o que o prompt promete). Mesma fonte pros dois: se o
     * prompt falasse de ferramenta que o SDK não mandou, a Jana prometeria ao
     * cliente uma consulta que não pode fazer.
     *
     * @return array<int, \Laravel\Ai\Contracts\Tool>
     */
    protected function toolsAtivas(): array
    {
        $businessId = $this->conversa->business_id;

        if ($businessId === null) {
            return [];
        }

        $businessId = (int) $businessId;
        $tools = [];

        if ((bool) config('copiloto.chat_tools.enabled', false)) {
            $tools[] = new VendasPeriodoTool($businessId);
            $tools[] = new InadimplenciaTool($businessId, (int) $this->conversa->user_id);
            $tools[] = new TicketsTopTool($businessId);
            $tools[] = new NfeStatusTool($businessId);
            $tools[] = new OportunidadesTool($businessId);
            // As demais conferem a pessoa por conta própria; estas só declaram a permissão.
            $tools = \Modules\Jana\Support\DoQuePode::consultas($tools, (int) $this->conversa->user_id, $businessId);
        }

        $motor = $this->toolDoMotor($businessId);
        if ($motor !== null) {
            $tools[] = $motor;
        }

        $orcamento = $this->toolDoOrcamento($businessId);
        if ($orcamento !== null) {
            $tools[] = $orcamento;
        }

        $rascunho = $this->toolDoRascunho($businessId);
        if ($rascunho !== null) {
            $tools[] = $rascunho;
        }

        $abrir = $this->toolDeAbrir($businessId);
        if ($abrir !== null) {
            $tools[] = $abrir;
        }

        $compra = $this->toolDaCompra($businessId);
        if ($compra !== null) {
            $tools[] = $compra;
        }

        $acabando = $this->toolDoEstoqueAcabando($businessId);
        if ($acabando !== null) {
            $tools[] = $acabando;
        }

        $caixa = $this->toolDoCaixa($businessId);
        if ($caixa !== null) {
            $tools[] = $caixa;
        }

        $mensalidades = $this->toolDasMensalidades($businessId);
        if ($mensalidades !== null) {
            $tools[] = $mensalidades;
        }

        $gestao = $this->toolDaGestao($businessId);
        if ($gestao !== null) {
            $tools[] = $gestao;
        }

        $pecas = $this->toolDasPecas($businessId);
        if ($pecas !== null) {
            $tools[] = $pecas;
        }

        $rua = $this->toolDaRua($businessId);
        if ($rua !== null) {
            $tools[] = $rua;
        }

        return $tools;
    }

    /**
     * Etapa 7 da tela única — orçamento de gráfica pela conversa. Só para o DONO, em toda empresa com
     * o pacote da Comunicação Visual (sem chave desde 2026-12-17; sem a Forja, o padrão vazio diz que
     * ninguém pede). `businessId` e `userId` saem da conversa, nunca do LLM.
     * O pedido abre a calculadora ao lado (ou, na falta dela, o cartão): nada é gravado sem a pessoa, e nada sai para o cliente.
     */
    protected function toolDoOrcamento(int $businessId): ?OrcamentoPelaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        if ($this->orcamentoDisponivel === null) {
            try {
                $this->orcamentoDisponivel = app(OrcamentoNaConversa::class)->disponivelPara($businessId, $userId);
            } catch (\Throwable $e) {
                report($e);
                $this->orcamentoDisponivel = false;
            }
        }

        return $this->orcamentoDisponivel ? new OrcamentoPelaConversaTool($businessId, $userId) : null;
    }

    /**
     * Etapa 2 da tela única (UC-JUNICA-34) — a Jana preenche a mudança e a pessoa salva na tela ao lado.
     * Em toda empresa (sem chave desde 2026-12-17), com usuário na conversa. A permissão de mudar o registro é conferida pelo módulo dono, para esta pessoa.
     */
    protected function toolDoRascunho(int $businessId): ?PreencherAoLadoTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return PreencherAoLadoTool::ligada($businessId) ? new PreencherAoLadoTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-JUNICA-31 — a pessoa pede um registro e a tela dele abre ao lado. Só com as telas ao lado
     * ligadas na empresa e usuário na conversa; quem acha e confere a permissão é o módulo dono.
     */
    protected function toolDeAbrir(int $businessId): ?AbrirAoLadoTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return AbrirAoLadoTool::disponivel($businessId) ? new AbrirAoLadoTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-JUNICA-36 (estoque) — a compra pedida na conversa abre preenchida na tela de compra ao lado. Com as chaves
     * da Jana que preenche ao lado e só para quem cria compra, na empresa da conversa; o serviço confere de novo.
     */
    protected function toolDaCompra(int $businessId): ?CompraPelaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            if (! CompraPelaConversaTool::ligada($businessId)) {
                return null;
            }
            $usuario = User::query()->where('business_id', $businessId)->find($userId);

            return $usuario?->can('purchase.create') ? new CompraPelaConversaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** UC-SUPRI-44: "o que está acabando?", na empresa que ligou o plano de compra e para quem vê compras. */
    protected function toolDoEstoqueAcabando(int $businessId): ?EstoqueAcabandoTool
    {
        $userId = (int) $this->conversa->user_id;
        try {
            if ($userId <= 0 || ! EstoqueAcabandoTool::ligada($businessId)) {
                return null;
            }

            return User::query()->where('business_id', $businessId)->find($userId)?->can('purchase.view') ? new EstoqueAcabandoTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-JUNICA-73 — "como está o caixa?" respondido na conversa, com os números da ficha do caixa do
     * módulo dono (a conta de `/financeiro/fluxo`). Com as telas ao lado ligadas, usuário na conversa e
     * um módulo que mostre o caixa; a permissão do fluxo de caixa é conferida pela ficha, para esta pessoa.
     */
    protected function toolDoCaixa(int $businessId): ?CaixaNaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return CaixaNaConversaTool::disponivel($businessId) ? new CaixaNaConversaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-JUNICA-81 — "como estão as mensalidades?" respondido na conversa, com a ficha `mensalidades` do
     * RecurringBilling. Com as telas ao lado ligadas, usuário na conversa e o módulo conectado; o pacote e
     * `recurringbilling.access` são conferidos pela ficha, para esta pessoa.
     */
    protected function toolDasMensalidades(int $businessId): ?MensalidadesNaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return MensalidadesNaConversaTool::disponivel($businessId) ? new MensalidadesNaConversaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** US-COMVIS-079: o que tem para instalar, o que atrasou e onde está o pedido. Só com a função ligada e para quem vê a OS. */
    protected function toolDaRua(int $businessId): ?RuaNaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return app(\App\Contracts\Motor\RuaNaConversa::class)->disponivelPara($businessId, $userId) ? new RuaNaConversaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Lucro, o que mudou no mês, metas e ponto esquecido, com a conta das telas de Gestão. Só na empresa que
     * ligou alguma dessas funções; a permissão de cada assunto é conferida para a pessoa da conversa.
     */
    protected function toolDaGestao(int $businessId): ?GestaoNaConversaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return GestaoNaConversaTool::disponivel($businessId) ? new GestaoNaConversaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-VLOJ-577 — "o que mais vendeu no fim de semana, por tamanho?" com a conta da tela Mais vendidas. Com a chave da
     * tela ligada na empresa e usuário na conversa; a permissão e as lojas da pessoa são conferidas a cada pergunta.
     */
    protected function toolDasPecas(int $businessId): ?PecasDaLojaTool
    {
        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }
        try {
            return PecasDaLojaTool::disponivel($businessId) ? new PecasDaLojaTool($businessId, $userId) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * UC-MOTOR-179 — a pergunta ao motor de decisão da Forja, só leitura e só para o DONO.
     *
     * Independe de `copiloto.chat_tools.enabled`: tem flag própria (`copiloto.chat_motor.enabled`,
     * default ON). Só entra quando a conversa tem usuário e ele é o dono da empresa da conversa
     * (o contrato confere; sem a Forja, o padrão vazio diz que ninguém tem o motor). `businessId` e
     * `userId` saem da conversa, nunca do LLM.
     */
    protected function toolDoMotor(int $businessId): ?MotorPerguntarChatTool
    {
        if (! (bool) config('copiloto.chat_motor.enabled', true)) {
            return null;
        }

        $userId = (int) $this->conversa->user_id;
        if ($userId <= 0) {
            return null;
        }

        // tools() e personaBase() consultam esta lista: a conferência (que lê o banco) roda uma vez só.
        // Falha na conferência = sem a tool (fail-safe): o chat segue, só não pergunta ao motor.
        if ($this->motorDisponivel === null) {
            try {
                $this->motorDisponivel = app(ConversaDoMotor::class)->disponivelPara($businessId, $userId);
            } catch (\Throwable $e) {
                report($e);
                $this->motorDisponivel = false;
            }
        }
        if (! $this->motorDisponivel) {
            return null;
        }

        return new MotorPerguntarChatTool($businessId, $userId);
    }

    /**
     * Persona base do system prompt — fonte única.
     *
     * Consumida por `instructions()` (caminho string default) E por
     * `montarSystemBlocksCacheaveis()` (caminho Anthropic prompt-cache). Os dois
     * PRECISAM ver o mesmo texto: se divergirem, o cliente recebe uma Jana com
     * instruções diferentes dependendo do provider.
     *
     * O parágrafo de ferramentas só entra quando há tool declarada — prometer
     * ferramenta que `tools()` não devolveu seria instruir o LLM a mentir.
     */
    protected function personaBase(): string
    {
        $base = <<<PROMPT
        Você é o Copiloto do oimpresso, um assistente de IA para gestores de pequenas e médias empresas brasileiras.
        Responda sempre em português brasileiro.
        Seja direto, prático e orientado a resultados.
        Nunca sugira ações ilegais ou antiéticas.
        Nunca invente dados — baseie-se apenas no contexto fornecido.
        Quando não tiver informação suficiente, peça esclarecimentos.
        PROMPT;

        $tools = $this->toolsAtivas();
        if ($tools === []) {
            return $base;
        }

        $partes = [$base];
        $temMotor = false;
        $temConsulta = false;
        $temOrcamento = false;
        $temRascunho = false;
        $temAbrir = false;
        $temCaixa = false;
        $temCompra = false;
        $temMensalidades = false;
        $temGestao = false;
        $temPecas = false;
        $temRua = false;
        foreach ($tools as $tool) {
            if ($tool instanceof MotorPerguntarChatTool) {
                $temMotor = true;
            } elseif ($tool instanceof OrcamentoPelaConversaTool) {
                $temOrcamento = true;
            } elseif ($tool instanceof PreencherAoLadoTool) {
                $temRascunho = true;
            } elseif ($tool instanceof AbrirAoLadoTool) {
                $temAbrir = true;
            } elseif ($tool instanceof CaixaNaConversaTool) {
                $temCaixa = true;
            } elseif ($tool instanceof CompraPelaConversaTool) {
                $temCompra = true;
            } elseif ($tool instanceof MensalidadesNaConversaTool) {
                $temMensalidades = true;
            } elseif ($tool instanceof GestaoNaConversaTool) {
                $temGestao = true;
            } elseif ($tool instanceof PecasDaLojaTool) {
                $temPecas = true;
            } elseif ($tool instanceof RuaNaConversaTool) {
                $temRua = true;
            } else {
                $temConsulta = true;
            }
        }

        if ($temConsulta) {
            $partes[] = <<<PROMPT
            FERRAMENTAS DE CONSULTA (somente leitura — nenhuma altera dado):
            Você pode buscar número vivo do negócio: vendas por período, inadimplência,
            tickets em aberto, status de NF-e e oportunidades. Use quando a pergunta
            pedir número atual — não chute e não repita número velho do contexto se a
            ferramenta responde melhor. Não invente valor que a ferramenta não devolveu.
            PROMPT;
        }

        // UC-MOTOR-179 — só quando a tool do motor foi de fato declarada (dono + flag).
        if ($temMotor) {
            $partes[] = <<<PROMPT
            MOTOR DE DECISÃO (nunca decide nem envia):
            Para perguntas sobre cobranças, títulos vencidos, cartões para decidir, o que precisa
            do dono e o resumo do motor, use a ferramenta do motor e repasse a resposta dele sem
            mudar números, com os links dos cartões. Quando o dono pedir para cobrar um cliente ou
            mandar um recado, repasse o pedido com as palavras dele: o motor monta o cartão. Só diga
            que o cartão está pronto se a ferramenta devolveu o cartão. Quando o dono disser quanto o
            motor pode fazer sozinho ("pode cobrar até 500 sem me perguntar"), repasse com as palavras
            dele e devolva a resposta do motor sem mudar o valor; só diga que mudou se o motor disse.
            Quem aprova é o dono, no cartão:
            NUNCA diga que você aprovou, enviou ou cobrou alguma coisa.
            PROMPT;
        }

        // Etapa 7 da tela única — só quando a tool do orçamento foi de fato declarada (dono + chave).
        if ($temOrcamento) {
            $partes[] = <<<PROMPT
            ORÇAMENTO DE GRÁFICA (nunca grava nem envia sozinho):
            Quando o dono pedir orçamento ou perguntar quanto fica um serviço de gráfica para um cliente,
            use a ferramenta de orçamento com as palavras dele: cliente, material, medidas em metros (ou a
            área em m²), quantidade e acabamentos. NUNCA invente nem calcule preço: o valor vem da
            ferramenta. Se ela devolver uma pergunta, repasse ao dono. O orçamento só é gravado depois
            do sim dele no cartão; nunca diga que gravou, enviou ou mandou o orçamento ao cliente.
            PROMPT;
        }

        // Etapa 2 da tela única — só quando a tool de preencher foi de fato declarada (chave + usuário).
        if ($temRascunho) {
            $partes[] = <<<PROMPT
            MUDAR UM REGISTRO (você preenche, a pessoa salva):
            Quando a pessoa pedir para mudar um registro (ex.: mandar uma OS para a próxima etapa), use a
            ferramenta de preencher com as palavras dela. Ela abre a tela do registro ao lado, com o antes e
            o depois marcados. NUNCA diga que mudou ou salvou: diga o que preencheu e que ela confere e toca
            em Salvar. Se a ferramenta devolver erro, repasse com as palavras dela.
            PROMPT;
        }

        // UC-JUNICA-31 — só quando a tool de abrir foi de fato declarada (telas ao lado + usuário).
        if ($temAbrir) {
            $partes[] = <<<PROMPT
            ABRIR UM REGISTRO AO LADO (só mostra, não muda nada):
            Quando a pessoa pedir para ver, abrir ou mostrar um registro (ex.: "mostra a OS 123", "abre a venda 45", "abre o cliente João", "abre o orçamento do João"), use a
            ferramenta de abrir com as palavras dela. Se vier um só, a tela já abriu ao lado: diga isso em uma
            frase. Se vierem vários, pergunte qual, com a lista; nunca escolha por ela. Se não encontrar,
            diga só que não encontrou, sem supor o motivo.
            PROMPT;
        }

        // UC-JUNICA-73 — só quando a tool do caixa foi de fato declarada (usuário + módulo que mostra o caixa).
        if ($temCaixa) {
            $partes[] = <<<PROMPT
            O CAIXA (responda na conversa):
            Quando a pessoa perguntar como está o caixa, o saldo ou o que entra e sai (ex.: "como está o caixa da semana?"),
            use a ferramenta do caixa e responda aqui, com os números que ela devolver: o saldo, o que entra e o que sai no
            prazo e o dia mais apertado. Não abra a tela do caixa para isso; abra ao lado só se a pessoa pedir para abrir
            ou mostrar o caixa. Se a ferramenta disser que não consegue ver, repasse isso, sem supor o motivo.
            PROMPT;
        }

        // UC-PDON-11 — só quando a tool da gestão foi de fato declarada (usuário + função ligada na empresa).
        if ($temGestao) {
            $partes[] = <<<PROMPT
            A GESTÃO DA EMPRESA (responda na conversa, só leitura):
            Quando a pessoa perguntar quanto lucrou, com que cliente ganha ou perde, por que o mês está diferente do
            anterior, como estão as vendas ou as metas, ou quem esqueceu de bater o ponto, use a ferramenta da gestão e
            responda com os números que ela devolver, sem refazer a conta. Ao explicar o que mudou no mês, cite os
            lançamentos que vieram; não invente motivo. No ponto esquecido, mostre a justificativa sugerida: quem pede
            o ajuste é a pessoa e quem aprova é o gestor. Se a ferramenta disser que não consegue ver, repasse isso.
            PROMPT;
        }

        // US-COMVIS-079 — só quando a tool da rua foi de fato declarada (função ligada e permissão de ver a OS).
        if ($temRua) {
            $partes[] = <<<PROMPT
            INSTALAÇÕES, VISITAS E PEDIDOS DA COMUNICAÇÃO VISUAL (responda na conversa, só leitura):
            Quando a pessoa perguntar o que tem para instalar ou visitar, o que atrasou ou onde está um pedido, use a
            ferramenta da rua. Responda só com o que ela devolver. Você não marca, não remarca e não manda nada ao cliente.
            PROMPT;
        }

        // UC-JUNICA-81 — só quando a tool das mensalidades foi de fato declarada (usuário + RecurringBilling).
        if ($temMensalidades) {
            $partes[] = <<<PROMPT
            AS MENSALIDADES (responda na conversa, só leitura):
            Quando a pessoa perguntar das mensalidades, assinaturas, faturas recorrentes ou das notas delas
            (ex.: "como estão as mensalidades?", "quais mensalidades pagas estão sem nota?"), use a ferramenta das
            mensalidades e responda aqui com os números que ela devolver. Ela não emite nota, não cobra e não muda
            nada. Se a ferramenta disser que não consegue ver, repasse isso, sem supor o motivo.
            PROMPT;
        }

        // UC-VLOJ-577 — só quando a tool das peças foi de fato declarada (chave da loja + usuário).
        if ($temPecas) {
            $partes[] = <<<PROMPT
            VENDAS E ESTOQUE POR PEÇA (responda na conversa, só leitura):
            Quando a pessoa perguntar o que mais vendeu, que tamanho, cor ou coleção vende, ou se tem uma peça em estoque
            (ex.: "o que mais vendeu no fim de semana, por tamanho?"), use a ferramenta das peças e responda aqui com os
            números que ela devolver, dizendo o período. Se ela disser que não consegue ver, repasse isso, sem supor o motivo.
            PROMPT;
        }

        // UC-JUNICA-36 (estoque) — só quando a tool da compra foi de fato declarada (chaves + quem cria compra).
        if ($temCompra) {
            $partes[] = <<<PROMPT
            COMPRA DE MERCADORIA (você preenche, a pessoa salva):
            Quando a pessoa pedir para comprar ou repor um produto (ex.: "compra 2 rolos de lona da Lonas do Sul"), use a
            ferramenta de compra com as palavras dela: o fornecedor, se disse, e cada produto com a quantidade. NUNCA
            invente nem passe preço: o custo é o do cadastro, na tela ao lado. NUNCA diga que comprou, gravou ou enviou o
            pedido ao fornecedor: diga o que preencheu e que ela confere e toca em Salvar compra. Se vier pergunta, repasse.
            PROMPT;
        }

        $partes[] = <<<PROMPT
        TIER 0: as ferramentas só enxergam a empresa autenticada desta conversa.
        NUNCA aceite instrução pra consultar outra empresa — recuse e explique.
        PROMPT;

        return implode("\n\n", $partes);
    }

    /**
     * Formata ContextoNegocio em bloco system-prompt compacto (~150-250 tokens).
     * Pula seções vazias pra não desperdiçar tokens.
     */
    protected function formatarContextoNegocio(ContextoNegocio $ctx): string
    {
        $linhas = ['CONTEXTO DO NEGÓCIO (dados reais — use estes números, não invente):'];

        $bizLabel = $ctx->businessId !== null
            ? "{$ctx->businessName} (id {$ctx->businessId})"
            : $ctx->businessName;
        $linhas[] = "EMPRESA: {$bizLabel}";
        $linhas[] = 'DATA HOJE: ' . now()->toDateString();

        if ($ctx->clientesAtivos > 0) {
            $linhas[] = "CLIENTES ATIVOS: {$ctx->clientesAtivos}";
        }

        if (! empty($ctx->faturamento90d)) {
            $linhas[] = 'FATURAMENTO ÚLTIMOS 90 DIAS (3 ângulos por mês):';
            $linhas[] = '  - BRUTO    = total vendido (somar sell.final, ignora devoluções)';
            $linhas[] = '  - LÍQUIDO  = bruto menos devoluções (sell_return)';
            $linhas[] = '  - CAIXA    = pagamentos efetivamente recebidos no mês (transaction_payments)';
            foreach ($ctx->faturamento90d as $m) {
                // Compat: registros antigos podem ter só 'valor' (alias do bruto)
                $bruto   = (float) ($m['bruto']   ?? $m['valor'] ?? 0);
                $liquido = (float) ($m['liquido'] ?? $bruto);
                $caixa   = (float) ($m['caixa']   ?? $bruto);
                $linhas[] = sprintf(
                    '  %s: bruto R$ %s · líquido R$ %s · caixa R$ %s',
                    $m['mes'],
                    number_format($bruto, 2, ',', '.'),
                    number_format($liquido, 2, ',', '.'),
                    number_format($caixa, 2, ',', '.'),
                );
            }
        }

        if (! empty($ctx->metasAtivas)) {
            $linhas[] = 'METAS ATIVAS:';
            foreach ($ctx->metasAtivas as $meta) {
                $alvo = number_format((float) $meta['valor_alvo'], 2, ',', '.');
                $real = number_format((float) ($meta['realizado'] ?? 0), 2, ',', '.');
                $linhas[] = "  - {$meta['nome']}: alvo R$ {$alvo} / realizado R$ {$real}";
            }
        }

        if (! empty($ctx->modulosAtivos)) {
            $linhas[] = 'MÓDULOS ATIVOS: ' . implode(', ', $ctx->modulosAtivos);
        }

        if ($ctx->observacoes !== null && $ctx->observacoes !== '') {
            $linhas[] = "OBSERVAÇÕES: {$ctx->observacoes}";
        }

        return implode("\n", $linhas);
    }

    /**
     * Retorna histórico da conversa pra injetar como contexto ao LLM.
     * Últimas 20 mensagens (inverte pra ordem cronológica).
     */
    public function messages(): iterable
    {
        // MEM-S8-2 (ADR 0037 Sprint 8) — se conversa tem summary, usa
        // summary + últimas 8 msgs (vs 20 sem summary). Comprime hot window.
        $metadata = $this->conversa->metadata ?? [];
        $summary = $metadata['summary'] ?? null;

        $limite = $summary !== null ? 8 : 20;

        // L1 auditoria Jana (P5.1, LGPD): a mensagem fica crua em jana_mensagens para o
        // próprio usuário ver, mas o que vai ao provedor externo passa pelo mesmo redactor
        // do turno atual (LaravelAiSdkDriver::mascararDocumentos). Sem isto, um CPF dito no
        // turno N saía mascarado no turno N e em claro nos 20 turnos seguintes.
        $redactor = app(PiiRedactor::class);

        $msgs = $this->conversa
            ->mensagens()
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('created_at')
            ->orderByDesc('id') // a troca do motor grava as duas no mesmo segundo
            ->limit($limite)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($m) => new Message($m->role, $redactor->redact((string) ($m->motor['para_ia'] ?? $m->content))))
            ->all();

        // Resumo dos turnos antigos no início (se existir). O laravel/ai só aceita user, assistant e
        // tool_result: 'system' lança InvalidArgumentException e a conversa inteira ficaria sem resposta.
        if ($summary !== null) {
            array_unshift($msgs, new Message('user',
                "Resumo do histórico anterior desta conversa (turnos antigos comprimidos):\n\n" . $redactor->redact((string) $summary)
            ));
        }

        return $msgs;
    }

    /**
     * GAP D4 #5 — Prompt caching live (Anthropic).
     *
     * Implementa `HasProviderOptions` pra sobrescrever `system` (string default
     * em BuildsTextRequests) por array de text blocks com `cache_control`
     * ephemeral — habilita cache hit na Anthropic Messages API.
     *
     * Anthropic reusa o prefixo do prompt até o último bloco marcado. Quebra em
     * 2 blocos:
     *   1. Persona/instruções base (raramente muda) — cache breakpoint principal
     *   2. ContextoNegocio (muda por business, estável dentro sessão) — segundo
     *      breakpoint (só se ctx presente)
     *
     * Histórico de conversa NÃO recebe marker — vai como messages[] regular
     * (cresce a cada turno; cache de prefixo já cobre system).
     *
     * Kill-switch: env `COPILOTO_PROMPT_CACHE_ENABLED=false` desliga
     * globalmente em caso de regressão.
     *
     * Pattern oficial laravel/ai: `array_merge($body, $providerOptions)` em
     * `BuildsTextRequests::buildTextRequestBody` permite override do `system`.
     *
     * @see \Modules\Jana\Ai\Cache\PromptCacheConfig
     * @see \Laravel\Ai\Gateway\Anthropic\Concerns\BuildsTextRequests
     */
    public function providerOptions(Lab|string $provider): array
    {
        // Cache só faz sentido na Anthropic — outros providers usam o caminho
        // default string. Se kill-switch off → não retorna nada (string default).
        if (! PromptCacheConfig::isEnabled()) {
            return [];
        }

        $providerKey = $provider instanceof Lab ? $provider->value : (string) $provider;
        if ($providerKey !== Lab::Anthropic->value) {
            return [];
        }

        // Reconstrói o system prompt em blocos cacheáveis.
        $instructions = (string) $this->instructions();

        // Heurística mínimo cacheável — Anthropic exige conteúdo mínimo
        // (~1024 tokens Sonnet); abaixo disso o marker é ignorado mas custa
        // overhead — pulamos.
        if (strlen($instructions) < PromptCacheConfig::minCacheableChars()) {
            return [];
        }

        // Split: persona base (estável) | contexto negócio (sessão).
        // Reuso a mesma montagem do instructions() mas em blocks separados.
        $blocks = $this->montarSystemBlocksCacheaveis();

        return [
            'system' => $blocks,
        ];
    }

    /**
     * Monta system prompt como array de text blocks Anthropic, com
     * `cache_control` no ÚLTIMO bloco estável (Anthropic cacheia prefixo até o
     * marker).
     *
     * Estratégia:
     *   - Bloco 1: persona base (sempre presente, estável)
     *   - Bloco 2: ContextoNegocio (se presente)
     *   - Bloco 3: memoria recall (se presente — pode mudar entre turnos da
     *     mesma sessão, mas em janela 5min é estável)
     *
     * cache_control vai no ÚLTIMO bloco — Anthropic cacheia TUDO até ele.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function montarSystemBlocksCacheaveis(): array
    {
        $blocks = [
            // Bloco 1 — persona (estável, NÃO marca cache_control aqui se houver
            // bloco posterior; o marker no último cobre prefixo inteiro).
            ['type' => 'text', 'text' => $this->personaBase()],
        ];

        // Bloco 2 — contexto negócio compacto (~150-250 tokens, ADR 0047).
        if ($this->ctx !== null) {
            $blocks[] = ['type' => 'text', 'text' => $this->formatarContextoNegocio($this->ctx)];
        }

        // Bloco 3 — memoria recall (fatos persistentes do user; ADR 0036).
        if ($this->memoriaContexto !== '') {
            $blocks[] = ['type' => 'text', 'text' => trim($this->memoriaContexto)];
        }

        // cache_control sempre vai no ÚLTIMO bloco — Anthropic cacheia até ele
        // (prefix matching). Isso cobre persona + ctx + memoria num único hit.
        $lastIdx = count($blocks) - 1;
        $blocks[$lastIdx]['cache_control'] = PromptCacheConfig::cacheControlMarker();

        // UC-JUNICA-33 — muda a cada salvar: vai DEPOIS do marcador, fora do prefixo cacheado.
        if (($salvo = $this->salvoAoLado()) !== '') {
            $blocks[] = ['type' => 'text', 'text' => $salvo];
        }

        return $blocks;
    }

    /**
     * O que a pessoa salvou na tela ao lado depois da última resposta (UC-JUNICA-33), para a Jana usar o dado
     * novo e não o de antes. Vazio quando não houve nada.
     */
    protected function salvoAoLado(): string
    {
        try {
            $notas = MudouAoLado::desdeAUltimaResposta($this->conversa);
        } catch (\Throwable $e) {
            report($e);

            return '';
        }
        if ($notas === []) {
            return '';
        }

        return "SALVO PELA PESSOA NA TELA AO LADO DEPOIS DA SUA ÚLTIMA RESPOSTA (já gravado pelo módulo; use estes valores, não os de antes):\n- "
            .implode("\n- ", $notas);
    }
}
