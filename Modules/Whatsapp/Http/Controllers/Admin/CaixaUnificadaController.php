<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Http\Controllers\Admin;

use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\ChannelUserAccess;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\Tag;
use Modules\Whatsapp\Entities\WhatsappQueue;
use Modules\Whatsapp\Entities\WhatsappTemplate;
use Modules\Whatsapp\Services\Atendimento\AcessoAoCanal;
use Modules\Whatsapp\Services\Atendimento\Avisos;
use Modules\Whatsapp\Services\Atendimento\CicloDoAtendimento;
use Modules\Whatsapp\Services\Centrifugo\CanalDeTempoReal;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoTokenIssuer;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Modules\Whatsapp\Services\Midia\MidiaDaConversa;
use Modules\Whatsapp\Services\Notify\NumerosInternos;
use Modules\Whatsapp\Services\Privacidade\DadosSensiveis;

/**
 * CaixaUnificadaController — Caixa Unificada V4 (omnichannel redesign).
 *
 * Tela NOVA `/atendimento/caixa-unificada` que **coexiste** com `/atendimento/inbox`
 * durante canary 7d. Versão Cowork redesign do mesmo conceito omnichannel:
 *   - 3-col limpa (lista esquerda · thread central · contexto direita)
 *   - chips canal acima da shell (filtro horizontal por type)
 *   - banner "em homologação" pra canais preview-only (Meta Cloud, Z-API, IG, FB, Email, ML)
 *   - sidebar contexto 8 sections (Fila/SLA/Atribuído/Canal/Saldo/Histórico/Último contato/Ações)
 *
 * Reusa 80% da lógica de queries do InboxController via call indireto pra
 * Conversation/Channel/Tag — mas com payload simplificado pra UI Cowork
 * (sem multi-tab, sem aging, sem within_24h dropdown, sem unlinked toggle).
 * Esses filtros podem ser adicionados em refinement incremental.
 *
 * Princípios canônicos aplicados (Tier 0 IRREVOGÁVEL):
 *   - `business_id` global scope ADR 0093 (multi-tenant)
 *   - `Inertia::defer()` em props caras — skill `inertia-defer-default` Tier B
 *   - ACL canal=fila via `channel_user_access` (US-WA-069)
 *   - Centrifugo + polling fallback 5s (US-WA-066)
 *   - PT-BR em TODA copy (UI, logs, comentários)
 *
 * ⚠️ NÃO mexe em `InboxController` — coexiste durante canary.
 * ⚠️ Cutover (substituir Inbox legacy) só em PR seguinte após Wagner aprovar.
 *
 * @see memory/decisions/0135-omnichannel-inbox-arquitetura.md (omnichannel)
 * @see memory/decisions/0114-prototipo-ui-cowork-loop-formalizado.md (loop Cowork)
 * @see prototipo-ui/cowork/Wagner/legado/caixa-unificada/inbox-page.jsx (fonte visual canônica)
 * @see memory/requisitos/Whatsapp/CaixaUnificadaV4-visual-comparison.md (gate F3)
 */
class CaixaUnificadaController extends Controller
{
    /** Quantas conversas a lista abre ao todo. Acima disso a tela manda usar a busca ou os filtros (UC-CXU-101). */
    private const LIMITE_DA_LISTA = 2000;

    public function index(Request $request, CentrifugoTokenIssuer $tokenIssuer): Response
    {
        $businessId = (int) session('user.business_id');
        $userId = (int) (session('user.id') ?? auth()->id() ?? 0);

        // `?q[]=x` no endereço: filtro que veio como lista é ignorado, em vez de derrubar a tela.
        foreach (['tab', 'status', 'channel', 'account_id', 'queue', 'q', 'thread', 'inbound_aging', 'order_by'] as $filtro) {
            if (is_array($request->input($filtro))) {
                $request->query->remove($filtro);
            }
        }

        // Estados de UI leves — eager (custo zero)
        // Wave 2 F1: parâmetro `tab` (7 valores) substitui `status` (4 valores).
        // Mantém compat — se request envia `status=abertas`, mapeia pra `tab=all`.
        $tabFilter = $request->input('tab');
        if ($tabFilter === null) {
            $legacyStatus = $request->input('status');
            $statusToTab = [
                'abertas' => 'all',
                'pendentes' => 'unread',
                'aguardando' => 'awaiting_human',
                'resolvidas' => 'resolved',
            ];
            $tabFilter = $statusToTab[$legacyStatus] ?? 'all';
        }
        $statusFilter = $tabFilter; // legacy alias mantido pra evitar quebra props
        $channelTypeFilter = $request->input('channel'); // type=whatsapp_whatsmeow, etc
        $accountFilter = $request->has('account_id') && $request->input('account_id') !== ''
            ? (int) $request->input('account_id')
            : null;
        $queueFilter = $request->input('queue');
        $search = (string) $request->input('q', '');
        $threadId = $request->input('thread');

        // Wave 5 F1 — filtros power-user paridade Inbox legacy
        $within24h = $request->has('within24h')
            ? filter_var($request->input('within24h'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;
        $unlinked = (bool) $request->input('unlinked', false);
        $mediaInbound24h = (bool) $request->input('media_inbound_24h', false);
        $inboundAging = $request->input('inbound_aging'); // 6h/12h/24h/48h/7d
        $orderBy = (string) $request->input('order_by', 'last_message'); // last_message | inbound
        $activeTagIds = array_filter(array_map('intval', (array) $request->input('tags', [])));

        // ACL gate per-canal — se selecionou `account_id`, valida ANTES
        // (defense-in-depth — fail-loud em vez de lista vazia confusa).
        if ($accountFilter !== null) {
            $this->ensureChannelIdAccessOrAbort($accountFilter, $businessId, $userId);
        }

        // A conversa da URL: uma busca por pedido, e só quando alguma prop que depende dela foi pedida.
        $buscada = null;
        $conversa = function () use (&$buscada, $threadId, $businessId, $userId): ?Conversation {
            $buscada ??= [$threadId ? $this->conversaDaUrl($threadId, $businessId, $userId) : null];

            return $buscada[0];
        };

        // Marca de lida ANTES de montar as props: a lista, os totais e a contagem do menu do mesmo
        // pedido já saem sem ela. Só quem pediu a conversa abriu a conversa (UC-CXU-99).
        if ($this->pediu($request, 'thread', 'messages') && ($aberta = $conversa()) !== null) {
            $this->marcarLida($aberta);
        }

        return Inertia::render('Atendimento/CaixaUnificada/Index', [
            // ─── DEFER: props caras (skip quando partial reload `only:[]` não pede) ───
            'conversations' => Inertia::defer(fn () => $this->buildConversationsPayload(
                $businessId, $userId, $statusFilter, $channelTypeFilter, $accountFilter, $queueFilter, $search,
                $within24h, $unlinked, $mediaInbound24h, $inboundAging, $orderBy, $activeTagIds
            )),
            'stats' => Inertia::defer(fn () => $this->buildStatsPayload($businessId, $userId)),
            'availableChannels' => Inertia::defer(fn () => $this->buildAvailableChannelsPayload($businessId, $userId)),
            'availableAccounts' => Inertia::defer(fn () => $this->buildAvailableAccountsPayload($businessId, $userId)),
            'availableTags' => Inertia::defer(fn () => $this->buildAvailableTagsPayload($businessId)),
            'availableAssignees' => Inertia::defer(fn () => $this->buildAvailableAssigneesPayload($businessId)),
            'availableTemplates' => Inertia::defer(fn () => $this->buildAvailableTemplatesPayload($businessId)),
            // US-WA-301 (ADR 0267) — rows completas pro painel "Filas" (Sheet CRUD)
            'queuesAdmin' => Inertia::defer(fn () => $this->buildQueuesAdminPayload($businessId)),

            // ─── Eager: estados de UI leves. O que consulta o banco vai em closure: a recarga parcial
            // só roda o que o `only` pede (o polling de 5 s não refaz cliente, token nem canais) ───
            'businessId' => $businessId,
            // PR C1: empresa com dado de saúde não mostra os botões de IA (resumir, perguntar, sugerir).
            'iaLiberada' => fn () => ! \App\Support\Saude\AnaliseDeTerceiros::bloqueada((int) $businessId),
            'statusFilter' => $statusFilter,
            'channelTypeFilter' => $channelTypeFilter,
            'accountFilter' => $accountFilter,
            'queueFilter' => $queueFilter,
            'q' => $search,
            // Wave 5 F1: filtros power-user pra UI sincronizar
            'within24h' => $within24h,
            'unlinked' => $unlinked,
            'mediaInbound24h' => $mediaInbound24h,
            'inboundAging' => $inboundAging,
            // US-WA-323 — o botão "Salvar e disparar" só liga com a flag do disparo real (US-WA-322).
            'broadcastDisparoHabilitado' => (bool) config('whatsapp.broadcast.disparo_enabled', false),
            'orderBy' => $orderBy,
            'activeTagIds' => array_values($activeTagIds),
            'thread' => fn () => ($c = $conversa()) !== null ? $this->convToThreadArray($c) : null,
            'messages' => fn () => ($c = $conversa()) !== null ? $this->mensagensDaConversa($c) : null,
            // Onda 3 — contexto comercial do cliente (Saldo + Histórico); vem na abertura e
            // refresca no thread switch via only:['customerContext'].
            'customerContext' => fn () => ($c = $conversa()) !== null
                ? $this->buildCustomerContextPayload($businessId, $c->contact_id !== null ? (int) $c->contact_id : null)
                : null,
            'atendimento' => fn () => [
                'ligados' => ($recursos = app(\Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento::class))->ligados($businessId),
                'assuntos' => (array) $recursos->ajuste($businessId, 'assuntos'), 'formularios' => (object) (array) $recursos->ajuste($businessId, 'formularios'),
            ],
            'avisos' => fn () => CicloDoAtendimento::pronto() ? app(Avisos::class)->naoLidos($businessId, $userId) : [],
            'minhaPresenca' => fn () => $this->marcarPresenca($businessId, $userId),
            'digitando' => fn () => ($c = $conversa()) !== null ? ConversaAtendimentoController::outrosDigitando($businessId, (int) $c->id, $userId) : [],
            'centrifugoConfig' => fn () => $this->configDoTempoReal($tokenIssuer, $businessId, $userId),

            // US-WA-308 (incidente 2026-06-18) — canais ATIVOS com saúde != healthy,
            // já na abertura (query trivial na tabela channels) pro banner "canal caiu —
            // religar" aparecer no first-paint sem esperar o defer de
            // availableAccounts. Tier 0 ADR 0093 + ACL canal=fila (US-WA-069).
            'unhealthyChannels' => fn () => $this->buildUnhealthyChannelsPayload($businessId),

            // US-WA-301 (ADR 0267) — filas agora vêm do DB (seed lazy do config
            // na 1ª visita; fallback config se DB vazio). Shape QueueConfig compat.
            'queues' => fn () => $this->getQueuesConfig($businessId),
            'defaultQueue' => (string) config('whatsapp.default_queue', 'comercial'),
            'canManageQueues' => fn () => (bool) (auth()->user()?->can('whatsapp.settings.manage') ?? false),
            'canAssign' => fn () => (bool) (auth()->user()?->can('whatsapp.assign') ?? false),
        ]);
    }

    /** A recarga parcial pediu alguma destas props? Visita completa pede todas. */
    private function pediu(Request $request, string ...$props): bool
    {
        if ($request->header(Header::PARTIAL_COMPONENT) !== 'Atendimento/CaixaUnificada/Index') {
            return true;
        }
        $lista = fn (string $cabecalho): array => array_filter(explode(',', (string) $request->header($cabecalho)));
        $only = $lista(Header::PARTIAL_ONLY);

        return array_diff($only === [] ? $props : array_intersect($props, $only), $lista(Header::PARTIAL_EXCEPT)) !== [];
    }

    /** A conversa do `?thread=`, só da empresa e dos canais que a pessoa enxerga. */
    private function conversaDaUrl(mixed $threadId, int $businessId, int $userId): ?Conversation
    {
        $query = Conversation::query()
            ->where('business_id', $businessId)
            ->with(['channel', 'tags:id,slug,label,color', 'assignedUser:id,first_name,surname,last_name']);
        $this->applyChannelAclFilter($query, $businessId, $userId);
        $conversa = $query->find($threadId);

        // Ao abrir: conversa sem cliente tenta casar pelo telefone (DDD + 8 últimos).
        if ($conversa !== null && $conversa->contact_id === null) {
            try {
                app(\Modules\Whatsapp\Services\Contacts\ConversationContactLinker::class)->vincularPeloTelefone($conversa);
            } catch (\Throwable $e) {
                Log::warning('[atendimento.caixa.vinculo_cliente_falhou]', [
                    'conversation_id' => $conversa->id,
                    'business_id' => $businessId,
                    'erro' => $e->getMessage(),
                ]);
            }
        }

        return $conversa;
    }

    /** Zera o não lido de quem abriu a conversa e avisa o WhatsApp (ticks azuis no cliente). */
    private function marcarLida(Conversation $conversa): void
    {
        $naoLidas = (int) $conversa->unread_count;
        if ($naoLidas > 0) {
            $conversa->forceFill(['unread_count' => 0])->save();
            $this->avisarLidaNoWhatsapp($conversa, $naoLidas);
        }
    }

    /** @return \Illuminate\Support\Collection<int, array<mixed>> as 200 mais novas, na ordem da conversa */
    private function mensagensDaConversa(Conversation $conversa): \Illuminate\Support\Collection
    {
        return Message::query()
            ->where('business_id', $conversa->business_id)
            ->where('conversation_id', $conversa->id)
            ->with('senderUser:id,first_name,surname,last_name')
            // `id` desempata mensagens do mesmo segundo.
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(200)
            ->get()->reverse()->values()
            ->map(fn (Message $m) => $this->msgToUiArray($m))
            ->toBase();
    }

    /**
     * Centrifugo real-time: o token lista só os canais que o usuário enxerga (US-WA-069), e o
     * servidor inscreve a conexão neles. Sem canal liberado não há token; o polling segue.
     *
     * @return array{wsUrl: mixed, token: string}|null
     */
    private function configDoTempoReal(CentrifugoTokenIssuer $emissor, int $businessId, int $userId): ?array
    {
        $canais = $this->canaisDeTempoReal($businessId, $userId);
        $token = $canais === [] ? null : $emissor->issue($userId, $canais, (int) config('whatsapp.centrifugo.token_ttl_seconds', 3600));

        return $token !== null ? ['wsUrl' => config('whatsapp.centrifugo.ws_url'), 'token' => $token] : null;
    }

    /** A tela aberta diz que a pessoa está aqui (o painel do supervisor lê). Uma gravação por minuto basta. @return array{ausente: bool, motivo: ?string} */
    private function marcarPresenca(int $businessId, int $userId): array
    {
        if (! CicloDoAtendimento::pronto() || $userId === 0) {
            return ['ausente' => false, 'motivo' => null];
        }
        if (\Illuminate\Support\Facades\Cache::add("atendimento:visto:{$businessId}:{$userId}", 1, 60)) {
            \DB::table('whatsapp_presencas')->updateOrInsert(['business_id' => $businessId, 'user_id' => $userId], ['visto_em' => now(), 'updated_at' => now()]);
        }
        $p = \DB::table('whatsapp_presencas')->where('business_id', $businessId)->where('user_id', $userId)->first(['ausente', 'motivo']);

        return ['ausente' => (bool) ($p?->ausente ?? false), 'motivo' => $p?->motivo];
    }

    /**
     * Onda 3 — contexto comercial do cliente da conversa (Saldo + Histórico) pra
     * sidebar. Reusa o agregador canônico do painel Cliente (ContactController):
     * uma query group-by em `transactions`. Tier 0 ADR 0093 — escopado em
     * `business_id`; o `contact_id` vem da conversa (já do business atual).
     * `total_paid` não existe no schema → subquery em `transaction_payments`
     * (mesma expressão do painel Cliente). Contagem/LTV só de venda real
     * (`status` fora de `draft` e `cancelled`); saldo só de `due`/`partial`.
     *
     * UC-SEGU-41: quem é só do atendimento recebe a contagem de pedidos, sem os valores.
     *
     * @return array{linked: bool, sells_count: int, ltv: ?float, saldo_aberto: ?float}
     */
    protected function buildCustomerContextPayload(int $businessId, ?int $contactId): array
    {
        if ($contactId === null) {
            return ['linked' => false, 'sells_count' => 0, 'ltv' => 0.0, 'saldo_aberto' => 0.0];
        }

        // DB::table (não Eloquent) — agregado puro, sem hidratar Model nem global
        // scope; o filtro Tier 0 é explícito aqui.
        $row = \DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('contact_id', $contactId)
            ->where('type', 'sell')
            ->selectRaw("
                SUM(CASE WHEN status NOT IN ('draft', 'cancelled') THEN 1 ELSE 0 END) AS sells_count,
                SUM(CASE WHEN status NOT IN ('draft', 'cancelled') THEN final_total ELSE 0 END) AS ltv,
                SUM(CASE WHEN status NOT IN ('draft', 'cancelled') AND payment_status IN ('due','partial')
                    THEN (final_total - (SELECT COALESCE(SUM(tp.amount), 0) FROM transaction_payments tp WHERE tp.transaction_id = transactions.id))
                    ELSE 0 END) AS saldo_aberto
            ")
            ->first();

        if (! \App\Http\Middleware\ConfereLeitura::le(auth()->user(), 'devido')) {
            return ['linked' => true, 'sells_count' => (int) ($row?->sells_count ?? 0), 'ltv' => null, 'saldo_aberto' => null];
        }

        return [
            'linked' => true,
            'sells_count' => (int) ($row?->sells_count ?? 0),
            'ltv' => (float) ($row?->ltv ?? 0),
            // Menos o que já entrou pela tela do Financeiro, que não tem linha em `transaction_payments` (UC-SH-21).
            'saldo_aberto' => round((float) ($row?->saldo_aberto ?? 0) - app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
                ->recebidoSoNoFinanceiro($businessId, \DB::table('transactions')->where('transactions.business_id', $businessId)
                    ->where('transactions.contact_id', $contactId)->where('transactions.type', 'sell')->where('transactions.payment_status', 'partial')
                    ->whereNotIn('transactions.status', ['draft', 'cancelled']), true), 4),
        ];
    }

    /** Cache per-request do mapa slug => QueueConfig (evita reler DB nos payloads). */
    protected ?array $queuesConfigCache = null;

    /**
     * US-WA-301 (ADR 0267) — filas do business: DB com seed lazy + fallback config.
     *
     * Shape compat com `QueueConfig` do frontend (label/hue/sla/trigger_tags) —
     * `sla` humanizado de `sla_minutes`. Princípio duro 8 (ADR 0094): se a
     * leitura DB falhar/vier vazia, degrade gracioso pro config estático.
     *
     * @return array<string, array{label: string, hue: int, sla: ?string, trigger_tags: array<int, string>}>
     */
    protected function getQueuesConfig(int $businessId): array
    {
        if ($this->queuesConfigCache !== null) {
            return $this->queuesConfigCache;
        }

        try {
            $this->ensureDefaultQueues($businessId);
            $rows = WhatsappQueue::query()
                ->where('business_id', $businessId)
                ->orderBy('sort_order')
                ->orderBy('label')
                ->get();
        } catch (\Throwable) {
            $rows = collect();
        }

        if ($rows->isEmpty()) {
            // Normaliza o config pro shape completo (PHPStan + consumidores
            // acessam offsets direto sem ?? redundante).
            $fallback = [];
            foreach ((array) config('whatsapp.queues', []) as $slug => $cfg) {
                $fallback[(string) $slug] = [
                    'label' => (string) ($cfg['label'] ?? ucfirst((string) $slug)),
                    'hue' => (int) ($cfg['hue'] ?? 220),
                    'sla' => $cfg['sla'] ?? null,
                    'trigger_tags' => (array) ($cfg['trigger_tags'] ?? []),
                ];
            }

            return $this->queuesConfigCache = $fallback;
        }

        return $this->queuesConfigCache = $rows
            ->mapWithKeys(fn (WhatsappQueue $q) => [$q->slug => [
                'label' => $q->label,
                'hue' => $q->hue,
                'sla' => $q->slaHuman(),
                'trigger_tags' => (array) $q->trigger_tags,
            ]])
            ->all();
    }

    /**
     * Seed lazy idempotente das filas default a partir de `config('whatsapp.queues')`
     * (pattern ensureDefaultTags — migração sem quebra, ADR 0267).
     */
    protected function ensureDefaultQueues(int $businessId): void
    {
        $existing = WhatsappQueue::query()->where('business_id', $businessId)->count();
        if ($existing > 0) {
            return;
        }
        $sort = 10;
        foreach ((array) config('whatsapp.queues', []) as $slug => $cfg) {
            WhatsappQueue::query()->create([
                'business_id' => $businessId,
                'slug' => (string) $slug,
                'label' => (string) ($cfg['label'] ?? ucfirst((string) $slug)),
                'hue' => (int) ($cfg['hue'] ?? 220),
                'sla_minutes' => WhatsappQueue::slaToMinutes($cfg['sla'] ?? null),
                'dist' => 'manual',
                'trigger_tags' => (array) ($cfg['trigger_tags'] ?? []),
                'members' => [],
                'sort_order' => $sort,
            ]);
            $sort += 10;
        }
    }

    /**
     * US-WA-301 — rows completas pro painel "Filas" (Sheet CRUD da V4).
     *
     * @return array<int, array{id: int, slug: string, label: string, hue: int, sla_minutes: ?int, sla: ?string, dist: string, trigger_tags: array<int, string>, sort_order: int, is_default: bool}>
     */
    protected function buildQueuesAdminPayload(int $businessId): array
    {
        // INCIDENTE 2026-06-10 ("carregando canais erro 500"): payload deferred
        // SEM guard derruba o GRUPO Inertia::defer inteiro quando a tabela
        // whatsapp_queues ainda não existe (deploy com rsync feito e migrate
        // cancelado/pendente). Princípio duro 8 (ADR 0094): degrade gracioso —
        // painel Filas mostra vazio, resto da tela vive.
        try {
            $this->ensureDefaultQueues($businessId);
            $defaultSlug = (string) config('whatsapp.default_queue', 'comercial');

            return WhatsappQueue::query()
                ->where('business_id', $businessId)
                ->orderBy('sort_order')
                ->orderBy('label')
                ->get()
                ->map(fn (WhatsappQueue $q) => [
                    'id' => $q->id,
                    'slug' => $q->slug,
                    'label' => $q->label,
                    'hue' => $q->hue,
                    'sla_minutes' => $q->sla_minutes,
                    'sla' => $q->slaHuman(),
                    'dist' => $q->dist,
                    'trigger_tags' => (array) $q->trigger_tags,
                    'members' => (array) $q->members,
                    'regras' => (array) $q->regras,
                    'sort_order' => $q->sort_order,
                    'is_default' => $q->slug === $defaultSlug,
                ])
                ->all();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[caixa-unificada] queuesAdmin degrade gracioso', [
                'business_id' => $businessId,
                'error_class' => get_class($e),
            ]);

            return [];
        }
    }

    /**
     * Conversations paginadas + filtros + ACL + queue derivation.
     *
     * @return array{data: array, current_page: int, last_page: int, total: int, limite: int}
     */
    protected function buildConversationsPayload(
        int $businessId,
        int $userId,
        string $statusFilter,
        ?string $channelTypeFilter,
        ?int $accountFilter,
        ?string $queueFilter,
        string $search,
        ?bool $within24h = null,
        bool $unlinked = false,
        bool $mediaInbound24h = false,
        ?string $inboundAging = null,
        string $orderBy = 'last_message',
        array $activeTagIds = []
    ): array {
        $convQuery = Conversation::query()
            ->where('business_id', $businessId)
            ->with(['channel:id,label,type,status,channel_uuid,channel_health,display_identifier', 'tags:id,slug,label,color']);

        $this->applyChannelAclFilter($convQuery, $businessId, $userId);

        // Wave 2 F1 — 7 tabs canônicas paridade InboxController::index
        switch ($statusFilter) {
            case 'unread':
                $convQuery->where('unread_count', '>', 0);
                break;
            case 'assigned':
                $convQuery->where('assigned_user_id', $userId);
                break;
            case 'bot':
                $convQuery->where('bot_handling', true);
                break;
            case 'awaiting_human':
                $convQuery->where('status', 'awaiting_human');
                break;
            case 'resolved':
                $convQuery->where('status', 'resolved');
                break;
            case 'archived':
                $convQuery->where('status', 'archived');
                break;
            case 'all':
            default:
                $convQuery->whereNotIn('status', ['archived']);
                break;
        }

        if ($channelTypeFilter) {
            $convQuery->whereHas('channel', fn ($c) => $c->where('type', $channelTypeFilter));
        }

        if ($accountFilter !== null) {
            $convQuery->where('channel_id', $accountFilter);
        }

        if ($search !== '') {
            $convQuery->where(function ($x) use ($search) {
                $x->where('contact_name', 'LIKE', "%{$search}%")
                  ->orWhere('customer_external_id', 'LIKE', "%{$search}%")
                  ->orWhere('last_message_preview', 'LIKE', "%{$search}%")
                  // UC-CXU-54: a palavra pode estar em qualquer mensagem, não só na última.
                  ->orWhereHas('messages', fn ($m) => $m->where('body', 'LIKE', "%{$search}%"));
            });
        }

        // Wave 5 F1 — filtros power-user paridade Inbox legacy

        // within24h tri-estado: janela Meta 24h (last_inbound_at >/< now-24h)
        if ($within24h === true) {
            $convQuery->where('last_inbound_at', '>=', now()->subHours(24));
        } elseif ($within24h === false) {
            $convQuery->where(function ($q) {
                $q->whereNull('last_inbound_at')
                  ->orWhere('last_inbound_at', '<', now()->subHours(24));
            });
        }

        // unlinked: convs sem Contact CRM vinculado
        if ($unlinked) {
            $convQuery->whereNull('contact_id');
        }

        // mediaInbound24h: convs com mensagem inbound type=image/video/audio/document nas 24h.
        // Lê da relação Conversation::messages (tabela `messages` do schema novo polimórfico,
        // ADR 0135) — NÃO da tabela legacy `whatsapp_messages`, que não recebe os dados do
        // schema novo: o join cross-schema `whatsapp_messages.conversation_id = conversations.id`
        // não casava nenhuma row e o filtro voltava sempre vazio. Mesmo padrão correto do
        // InboxController::index.
        if ($mediaInbound24h) {
            $convQuery->whereHas('messages', fn ($q) => $q
                ->where('direction', 'inbound')
                ->whereIn('type', ['image', 'video', 'audio', 'document'])
                ->where('created_at', '>=', now()->subHours(24)));
        }

        // inboundAging: aguardando resposta há mais de N horas
        $agingMap = ['6h' => 6, '12h' => 12, '24h' => 24, '48h' => 48, '7d' => 168];
        if ($inboundAging && isset($agingMap[$inboundAging])) {
            $convQuery->where('last_inbound_at', '<=', now()->subHours($agingMap[$inboundAging]))
                ->where(function ($q) {
                    $q->whereNull('last_outbound_at')
                      ->orWhereColumn('last_inbound_at', '>', 'last_outbound_at');
                });
        }

        // Filtro por tags (intersecção — pelo menos 1 tag das selecionadas)
        if (! empty($activeTagIds)) {
            $convQuery->whereHas('tags', fn ($q) => $q->whereIn('whatsapp_conversation_tags.tag_id', $activeTagIds));
        }

        // Antes da página: a conta e as 50 linhas são da fila, não da caixa inteira (UC-CXU-34).
        if ($queueFilter) {
            $this->soDaFila($convQuery, $queueFilter, $businessId);
        }

        // Ordenação alternativa: por último inbound (vs default last_message_at)
        $orderColumn = $orderBy === 'inbound' ? 'last_inbound_at' : 'last_message_at';

        if ($orderBy === 'espera') {
            // Quem espera há mais tempo primeiro: o cliente escreveu por último e ninguém respondeu.
            $convQuery->whereNotIn('status', ['resolved', 'archived'])->whereNotNull('last_inbound_at')
                ->where(fn ($q) => $q->whereNull('last_outbound_at')->orWhereColumn('last_inbound_at', '>', 'last_outbound_at'))
                ->orderBy('last_inbound_at')->orderBy('id');
        } else {
            $convQuery->orderByDesc($orderColumn)->orderByDesc('id');
        }

        // `mais`: a tela pede mais 50 e recebe a lista inteira até ali, então a atualização a cada 5 s não perde o que já abriu.
        $porTela = min(self::LIMITE_DA_LISTA, 50 * max(1, (int) request()->input('mais', 1)));
        $paginated = $convQuery->paginate($porTela, ['*'], 'page', 1);

        $data = $paginated->getCollection()
            ->map(fn (Conversation $c) => $this->convToListArray($c))
            ->all();

        return [
            'data' => $data,
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'limite' => self::LIMITE_DA_LISTA,
        ];
    }

    /**
     * Stats agregadas pro header "3 contas ativas · 5 filas · 8 abertas · 1 não lidas".
     *
     * @return array{abertas: int, pendentes: int, aguardando: int, resolvidas: int, unread: int, active_accounts: int, queues_count: int}
     */
    protected function buildStatsPayload(int $businessId, int $userId): array
    {
        $base = fn () => tap(
            Conversation::query()->where('business_id', $businessId),
            fn ($q) => $this->applyChannelAclFilter($q, $businessId, $userId)
        );

        $activeAccountsQuery = Channel::query()
            ->where('business_id', $businessId)
            ->where('status', 'active');
        if (! $this->canSeeAllChannels()) {
            $activeAccountsQuery->whereIn('id', $this->allowedChannelIdsSubquery($businessId, $userId));
        }

        return [
            'abertas' => (clone $base())->where('status', '!=', 'resolved')->count(),
            'pendentes' => (clone $base())->where('unread_count', '>', 0)->count(),
            'aguardando' => (clone $base())
                ->whereNotNull('last_outbound_at')
                ->where(function ($q) {
                    $q->whereNull('last_inbound_at')
                      ->orWhereColumn('last_outbound_at', '>', 'last_inbound_at');
                })->count(),
            'resolvidas' => (clone $base())->where('status', 'resolved')->count(),
            'unread' => (clone $base())->sum('unread_count'),
            'active_accounts' => $activeAccountsQuery->count(),
            'queues_count' => count((array) config('whatsapp.queues', [])),
            // Wave 2 F1 — counts paridade Inbox legacy (7 tabs)
            'assigned' => (clone $base())->where('assigned_user_id', $userId)->count(),
            'bot' => (clone $base())->where('bot_handling', true)->count(),
            'awaiting_human' => (clone $base())->where('status', 'awaiting_human')->count(),
            'archived' => (clone $base())->where('status', 'archived')->count(),
        ];
    }

    /**
     * Catálogo de tipos de canal — para chips horizontais.
     *
     * Returna lista ENRIQUECIDA com count + status (`ativo`/`em_breve`).
     * Tipos sem nenhum Channel ATIVO viram `em_breve` (preview mode).
     *
     * @return array<int, array{id: string, label: string, short: string, hue: int, glyph: string, status: string, count: int}>
     */
    protected function buildAvailableChannelsPayload(int $businessId, int $userId): array
    {
        // Catálogo canônico dos 7 tipos suportados (Cowork visual).
        // WhatsApp scan-QR LIVE = `whatsapp_whatsmeow` (WuzAPI/whatsmeow, ADR 0204) — é o
        // type REAL de onde as conversas chegam. Baileys foi descontinuado e deletado
        // (ADR 0202); uma row `whatsapp_baileys` jamais casaria com um Channel ativo
        // (`$activeTypesCount[$row['id']]`), derrubando TODOS os chips pra 'em_breve' e
        // escondendo o canal vivo. O `id` da row também é o valor do filtro `?channel=`
        // (whereHas channel.type), então precisa bater com a constante canônica.
        $catalog = [
            ['id' => 'whatsapp_whatsmeow', 'label' => 'WhatsApp', 'short' => 'WhatsApp', 'hue' => 145, 'glyph' => 'W'],
            ['id' => 'whatsapp_meta',    'label' => 'WhatsApp Meta Cloud', 'short' => 'WA · Meta Cloud', 'hue' => 145, 'glyph' => 'W'],
            ['id' => 'whatsapp_zapi',    'label' => 'WhatsApp Z-API',      'short' => 'WA · Z-API',      'hue' => 145, 'glyph' => 'W'],
            ['id' => 'instagram',        'label' => 'Instagram DM',        'short' => 'Instagram',       'hue' => 0,   'glyph' => '◎'],
            ['id' => 'messenger',        'label' => 'Facebook Messenger',  'short' => 'Messenger',       'hue' => 250, 'glyph' => 'f'],
            ['id' => 'email_imap',       'label' => 'E-mail',              'short' => 'Email',           'hue' => 280, 'glyph' => '@'],
            ['id' => 'mercadolivre',     'label' => 'Mercado Livre',       'short' => 'Mercado Livre',   'hue' => 95,  'glyph' => 'M'],
        ];

        // Channels ATIVOS do business (com ACL aplicado)
        $activeQuery = Channel::query()
            ->where('business_id', $businessId)
            ->where('status', 'active');
        if (! $this->canSeeAllChannels()) {
            $activeQuery->whereIn('id', $this->allowedChannelIdsSubquery($businessId, $userId));
        }
        $activeTypesCount = $activeQuery
            ->selectRaw('type, COUNT(*) as cnt')
            ->groupBy('type')
            ->pluck('cnt', 'type')
            ->toArray();

        // Conversation count per channel TYPE (ACL aware)
        // Tier 0 ADR 0093: qualifica `conversations.business_id` pra evitar
        // SQLSTATE[23000] 1052 (ambiguous column) — channels TAMBEM tem
        // business_id, e o JOIN abaixo precisa de prefixo explicito.
        $convBase = Conversation::query()->where('conversations.business_id', $businessId);
        $this->applyChannelAclFilter($convBase, $businessId, $userId);
        $convCountsPerType = $convBase
            ->join('channels', 'channels.id', '=', 'conversations.channel_id')
            ->selectRaw('channels.type as channel_type, COUNT(*) as cnt')
            ->groupBy('channels.type')
            ->pluck('cnt', 'channel_type')
            ->toArray();

        return array_map(function ($row) use ($activeTypesCount, $convCountsPerType) {
            $isActive = isset($activeTypesCount[$row['id']]) && $activeTypesCount[$row['id']] > 0;
            return array_merge($row, [
                'status' => $isActive ? 'ativo' : 'em_breve',
                'count' => (int) ($convCountsPerType[$row['id']] ?? 0),
            ]);
        }, $catalog);
    }

    /**
     * Contas (instâncias) por canal — pra sub-filtro horizontal quando user
     * seleciona um TYPE específico.
     *
     * @return array<int, array{id: int, channel_type: string, label: string, handle: string, status: string, owner: ?string, channel_health: string, count: int}>
     */
    protected function buildAvailableAccountsPayload(int $businessId, int $userId): array
    {
        $query = Channel::query()
            ->where('business_id', $businessId);
        if (! $this->canSeeAllChannels()) {
            $query->whereIn('id', $this->allowedChannelIdsSubquery($businessId, $userId));
        }
        $channels = $query
            ->orderBy('type')
            ->orderBy('label')
            ->get(['id', 'label', 'type', 'status', 'display_identifier', 'channel_health']);

        // Conv count per channel_id
        $convBase = Conversation::query()->where('business_id', $businessId);
        $this->applyChannelAclFilter($convBase, $businessId, $userId);
        $convCounts = $convBase
            ->selectRaw('channel_id, COUNT(*) as cnt')
            ->groupBy('channel_id')
            ->pluck('cnt', 'channel_id')
            ->toArray();

        return $channels->map(fn ($ch) => [
            'id' => $ch->id,
            'channel_type' => $ch->type,
            'label' => $ch->label,
            'handle' => $ch->display_identifier ?? '—',
            'status' => $ch->status === 'active' ? 'ativo' : 'em_breve',
            'owner' => null, // TODO US-WA-XXX: derivar de granted_by_user_id majoritário
            'channel_health' => $ch->channel_health,
            'count' => (int) ($convCounts[$ch->id] ?? 0),
        ])->all();
    }

    /**
     * US-WA-308 (incidente 2026-06-18) — canais ATIVOS cuja sessão caiu, pro banner
     * "canal desconectado — religar" no topo da Caixa Unificada.
     *
     * Eager (custo trivial: tabela `channels`, poucas rows) pra o aviso aparecer no
     * first-paint — diferente de `availableAccounts` (deferred). Tier 0 ADR 0093
     * (escopado por `business_id`). **Business-wide** (Wagner 2026-06-18): um alerta
     * "seu WhatsApp caiu" aparece pra QUALQUER pessoa com acesso ao atendimento (a
     * página já gateia por `whatsapp.access`), não só admin view-all — ainda mais
     * porque o business pode não ter grants de canal. `degraded` entra junto.
     *
     * @return array<int, array{id: int, label: string, type: string, channel_health: string, last_health_message: ?string, last_health_check_at: ?string}>
     */
    protected function buildUnhealthyChannelsPayload(int $businessId): array
    {
        // SEM filtro ACL-de-canal de propósito (business-wide). Tier 0 preservado
        // pelo `business_id`. A página já exige permissão `whatsapp.access`.
        return Channel::query()
            ->where('business_id', $businessId)
            ->where('status', 'active')
            ->whereIn('channel_health', ['disconnected', 'banned', 'degraded'])
            ->orderBy('label')
            ->get(['id', 'label', 'type', 'channel_health', 'last_health_message', 'last_health_check_at'])
            ->map(fn (Channel $ch) => [
                'id' => $ch->id,
                'label' => $ch->label,
                'type' => $ch->type,
                'channel_health' => $ch->channel_health,
                'last_health_message' => $ch->last_health_message,
                'last_health_check_at' => optional($ch->last_health_check_at)->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Tags catálogo + seed defaults idempotente (compat ensureDefaultTags do InboxController).
     *
     * @return array<int, array{id: int, slug: string, label: string, color: string}>
     */
    protected function buildAvailableTagsPayload(int $businessId): array
    {
        $this->ensureDefaultTags($businessId);
        return Tag::query()
            ->where('business_id', $businessId)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get(['id', 'slug', 'label', 'color'])
            ->map(fn (Tag $t) => [
                'id' => $t->id,
                'slug' => $t->slug,
                'label' => $t->label,
                'color' => $t->color,
            ])->all();
    }

    /**
     * US-WA-303 — templates prontos pra envio (picker ⌘T do composer).
     *
     * Shape espelha `ReadyTemplate` do frontend legacy (TemplatePicker reusado).
     * Só status ready (`LOCAL` Z-API/Baileys + `APPROVED` Meta) — picker filtra
     * por provider do canal da thread no client. Tier 0 ADR 0093: business atual.
     *
     * @return array<int, array{id: int, name: string, language: string, category: string, provider: string, status: string, body: string}>
     */
    protected function buildAvailableTemplatesPayload(int $businessId): array
    {
        return WhatsappTemplate::query()
            ->where('business_id', $businessId)
            ->whereIn('status', ['LOCAL', 'APPROVED'])
            ->orderBy('name')
            ->get()
            ->map(fn (WhatsappTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'language' => $t->language,
                'category' => $t->category,
                'provider' => $t->provider,
                'status' => $t->status,
                // Body cru com placeholders {{1}}/{{nome}} — picker expande no preview
                'body' => $t->expandBody([]),
            ])
            ->all();
    }

    /**
     * US-WA-302 — operadores atribuíveis (assignee picker da sidebar).
     *
     * Tier 0 ADR 0093: APENAS users do business atual. Inclui users com grant
     * ativo em algum canal (`channel_user_access`) OU com permission
     * `whatsapp.access`/`whatsapp.send` (mesmo critério do
     * ChannelsController::buildCandidates). O check de permission é guarded —
     * se a infra de permissions não resolver (ex: ambiente de teste sem as
     * tabelas), degrade gracioso pro critério de grant DB-only.
     *
     * @return array<int, array{id: int, name: string}>
     */
    protected function buildAvailableAssigneesPayload(int $businessId): array
    {
        $grantedIds = ChannelUserAccess::query()
            ->where('business_id', $businessId)
            ->whereNull('revoked_at')
            ->pluck('user_id')
            ->unique();

        $users = User::where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'surname', 'last_name']);

        return $users
            ->filter(function (User $u) use ($grantedIds) {
                if ($grantedIds->contains($u->id)) {
                    return true;
                }
                try {
                    return $u->can('whatsapp.access') || $u->can('whatsapp.send');
                } catch (\Throwable) {
                    return false;
                }
            })
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => trim(implode(' ', array_filter([$u->first_name, $u->surname, $u->last_name]))) ?: "Operador #{$u->id}",
            ])
            ->values()
            ->all();
    }

    /**
     * Seed defaults idempotente (paridade com InboxController::ensureDefaultTags).
     */
    protected function ensureDefaultTags(int $businessId): void
    {
        $existing = Tag::query()->where('business_id', $businessId)->count();
        if ($existing > 0) {
            return;
        }
        $defaults = [
            ['slug' => 'vendas',     'label' => 'Vendas',     'color' => 'emerald', 'sort_order' => 10],
            ['slug' => 'suporte',    'label' => 'Suporte',    'color' => 'blue',    'sort_order' => 20],
            ['slug' => 'reclamacao', 'label' => 'Reclamação', 'color' => 'red',     'sort_order' => 30],
            ['slug' => 'repair-os',  'label' => 'Repair-OS',  'color' => 'amber',   'sort_order' => 40],
            ['slug' => 'cobranca',   'label' => 'Cobrança',   'color' => 'purple',  'sort_order' => 50],
            ['slug' => 'financeiro', 'label' => 'Financeiro', 'color' => 'cyan',    'sort_order' => 60],
        ];
        foreach ($defaults as $d) {
            Tag::query()->create(array_merge($d, ['business_id' => $businessId]));
        }
    }

    /**
     * Heurística tag → fila (paridade com InboxController::deriveQueueFromTags).
     *
     * US-WA-301 (ADR 0267): filas agora vêm de getQueuesConfig (DB com seed
     * lazy + fallback config) — shape e semântica idênticos.
     *
     * @return array{slug: string, label: string, hue: int, sla: ?string}
     */
    protected function deriveQueueFromTags(array $tagSlugs): array
    {
        $businessId = (int) session('user.business_id');
        $queues = $this->getQueuesConfig($businessId);
        $default = (string) config('whatsapp.default_queue', 'comercial');
        $matched = $default;
        foreach ($queues as $slug => $cfg) {
            // Shape garantido por getQueuesConfig (offsets sempre presentes)
            $triggers = $cfg['trigger_tags'];
            if ($triggers === []) {
                continue;
            }
            if (array_intersect($tagSlugs, $triggers) !== []) {
                $matched = $slug;
                break;
            }
        }
        $cfg = $queues[$matched] ?? ['label' => ucfirst($matched), 'hue' => 0, 'sla' => null, 'trigger_tags' => []];

        return [
            'slug' => $matched,
            'label' => (string) $cfg['label'],
            'hue' => (int) $cfg['hue'],
            'sla' => $cfg['sla'],
        ];
    }

    /**
     * A mesma regra de {@see resolveQueue}, em SQL: movida à mão vence; senão, a primeira fila cuja
     * etiqueta a conversa tem; senão, a fila padrão.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Conversation>  $q
     */
    protected function soDaFila(\Illuminate\Database\Eloquent\Builder $q, string $slug, int $businessId): void
    {
        $filas = $this->getQueuesConfig($businessId);
        $etiquetas = array_filter(array_map(fn (array $f) => array_values($f['trigger_tags']), $filas));
        $antes = [];
        foreach ($etiquetas as $fila => $tags) {
            if ((string) $fila === $slug) {
                break;
            }
            $antes = [...$antes, ...$tags];
        }
        $todas = array_merge([], ...array_values($etiquetas));
        $tem = fn (array $slugs) => fn ($t) => $t->whereIn('slug', $slugs);

        $q->where(function ($w) use ($slug, $filas, $etiquetas, $antes, $todas, $tem) {
            if (isset($filas[$slug])) {
                $w->where('queue_override', $slug);
            }
            $w->orWhere(fn ($auto) => $auto
                // fila apagada não segura ninguém: volta para a automática
                ->where(fn ($o) => $o->whereNull('queue_override')->orWhereNotIn('queue_override', array_map('strval', array_keys($filas))))
                ->where(function ($d) use ($slug, $etiquetas, $antes, $todas, $tem) {
                    $d->whereRaw('1 = 0');
                    if (isset($etiquetas[$slug])) {
                        $d->orWhere(fn ($m) => $m->whereHas('tags', $tem($etiquetas[$slug]))->whereDoesntHave('tags', $tem($antes)));
                    }
                    if ($slug === (string) config('whatsapp.default_queue', 'comercial')) {
                        $d->orWhereDoesntHave('tags', $tem($todas));
                    }
                }));
        });
    }

    /**
     * US-WA-305 — fila efetiva da conversa: `queue_override` (manual) vence a
     * heurística tag→fila quando preenchido E o slug ainda existe nas filas do
     * business (slug órfão de fila deletada cai no fallback automático).
     *
     * @return array{slug: string, label: string, hue: int, sla: ?string}
     */
    protected function resolveQueue(Conversation $c, array $tagSlugs): array
    {
        $override = $c->queue_override;
        if ($override !== null && $override !== '') {
            $businessId = (int) session('user.business_id');
            $queues = $this->getQueuesConfig($businessId);
            if (isset($queues[$override])) {
                $cfg = $queues[$override];

                // Shape garantido por getQueuesConfig — offsets sempre presentes
                return [
                    'slug' => $override,
                    'label' => (string) $cfg['label'],
                    'hue' => (int) $cfg['hue'],
                    'sla' => $cfg['sla'],
                ];
            }
        }

        return $this->deriveQueueFromTags($tagSlugs);
    }

    /**
     * Conversation pro componente lista (ConversationListV4).
     */
    protected function convToListArray(Conversation $c): array
    {
        $channel = $c->channel;
        $tagSlugs = $c->relationLoaded('tags') ? $c->tags->pluck('slug')->all() : [];

        return [
            'id' => $c->id,
            'channel_id' => $c->channel_id,
            'channel_label' => $channel?->label,
            'channel_type' => $channel?->type,
            'channel_status' => $channel?->status ?? 'em_breve',
            'channel_health' => $channel?->channel_health ?? 'never_checked',
            'customer_external_id' => $c->customer_external_id,
            'contact_name' => self::nomeDaConversa($c),
            'status' => $c->status,
            'unread_count' => (int) $c->unread_count,
            'last_message_at' => optional($c->last_message_at)->toIso8601String(),
            'last_message_preview' => DadosSensiveis::paraTela((int) $c->business_id, $c->last_message_preview),
            'last_message_direction' => $c->last_message_direction,
            'last_inbound_at' => optional($c->last_inbound_at)->toIso8601String(),
            'tags' => $c->relationLoaded('tags')
                ? $c->tags->map(fn ($t) => ['id' => $t->id, 'slug' => $t->slug, 'label' => $t->label, 'color' => $t->color])->all()
                : [],
            'queue' => $this->resolveQueue($c, $tagSlugs),
            // Preview-only — canal ainda em homologação (status != 'active')
            'preview_only' => ($channel?->status ?? 'active') !== 'active',
        ];
    }

    /**
     * Cliente ligado à conversa para o cabeçalho: nome do contato e, quando ele veio do
     * Delphi, o código do cliente no sistema antigo. Tier 0: contato do business da conversa.
     *
     * @return array{contact_id: int, nome: string, codigo_delphi: ?string}|null
     */
    protected function clienteDaConversa(Conversation $c): ?array
    {
        if ($c->contact_id === null) {
            return null;
        }

        try {
            $contato = \App\Contact::query()
                ->withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)
                ->where('business_id', $c->business_id)
                ->where('id', $c->contact_id)
                ->first(['id', 'name', 'supplier_business_name', 'officeimpresso_codigo']);
        } catch (\Throwable $e) {
            // Cabeçalho sem o cliente não pode derrubar a conversa.
            Log::warning('[atendimento.caixa.cliente_da_conversa_falhou]', ['conversation_id' => $c->id, 'erro' => $e->getMessage()]);

            return null;
        }
        if ($contato === null) {
            return null;
        }

        $codigo = $contato->officeimpresso_codigo;

        return [
            'contact_id' => (int) $contato->id,
            'nome' => (string) ($contato->name ?: $contato->supplier_business_name ?: 'Contato #'.$contato->id),
            'codigo_delphi' => $codigo !== null && $codigo !== '' ? (string) $codigo : null,
        ];
    }

    /**
     * Conversation pro componente thread (ConversationThreadV4).
     */
    protected function convToThreadArray(Conversation $c): array
    {
        $channel = $c->channel;
        $tagSlugs = $c->relationLoaded('tags') ? $c->tags->pluck('slug')->all() : [];

        return [
            'id' => $c->id,
            'channel_id' => $c->channel_id,
            'channel_label' => $channel?->label,
            'channel_type' => $channel?->type,
            'channel_status' => $channel?->status ?? 'em_breve',
            'channel_handle' => $channel?->display_identifier,
            'channel_health' => $channel?->channel_health ?? 'never_checked',
            'customer_external_id' => $c->customer_external_id,
            'phone_e164' => $c->phone_e164,
            'contact_name' => self::nomeDaConversa($c),
            'cliente' => $this->clienteDaConversa($c),
            'status' => $c->status,
            'is_blocked' => (bool) $c->is_blocked,
            // US-WA-302 — assignee picker (sidebar section 2)
            'assigned_user_id' => $c->assigned_user_id !== null ? (int) $c->assigned_user_id : null,
            'assigned_user_name' => $c->relationLoaded('assignedUser') && $c->assignedUser
                ? trim(implode(' ', array_filter([$c->assignedUser->first_name, $c->assignedUser->surname, $c->assignedUser->last_name]))) ?: "Operador #{$c->assigned_user_id}"
                : null,
            'last_inbound_at' => optional($c->last_inbound_at)->toIso8601String(),
            'last_message_at' => optional($c->last_message_at)->toIso8601String(),
            'created_at' => optional($c->created_at)->toIso8601String(),
            'tags' => $c->relationLoaded('tags')
                ? $c->tags->map(fn ($t) => ['id' => $t->id, 'slug' => $t->slug, 'label' => $t->label, 'color' => $t->color])->all()
                : [],
            'queue' => $this->resolveQueue($c, $tagSlugs),
            // US-WA-305 — sidebar mostra se a fila é override manual ou heurística
            'queue_is_override' => $c->queue_override !== null && $c->queue_override !== ''
                && isset($this->getQueuesConfig((int) session('user.business_id'))[$c->queue_override]),
            'preview_only' => ($channel?->status ?? 'active') !== 'active',
        ];
    }

    /** @return array<string, mixed> a mesma mensagem que a conversa mostra, para quem busca as antigas */
    public function mensagemParaTela(Message $m): array
    {
        return $this->msgToUiArray($m);
    }

    /**
     * Message pro componente thread (bubble individual).
     */
    protected function msgToUiArray(Message $m): array
    {
        $user = $m->senderUser;
        $senderName = $user
            ? ($user->first_name ?: $user->surname ?: $user->last_name ?: "Atendente #{$user->id}")
            : null;

        return [
            'id' => $m->id,
            'direction' => $m->direction,
            'provider' => $m->provider,
            'type' => $m->type,
            'body' => DadosSensiveis::paraTela((int) $m->business_id, $m->body),
            'subject' => DadosSensiveis::paraTela((int) $m->business_id, $m->subject),
            'status' => $m->status,
            'failed_reason' => $m->failed_reason,
            'sender_kind' => $m->sender_kind,
            'sender_user_name' => $senderName,
            'is_internal_note' => (bool) $m->is_internal_note,
            'created_at' => $m->created_at?->toIso8601String() ?? now()->toIso8601String(),
            // M6+M7 fix 2026-05-28: expor media fields via Controller-served URL.
            // M6 (PR #1846): media_url + media_thumbnail_url no UI shape.
            // M7 (este PR): rotear via route('atendimento.midia.show') porque
            // Hostinger LiteSpeed bloqueia /storage/* direct serve com 403.
            'media_url' => $m->media_url ? route('atendimento.midia.show', ['path' => $m->media_url]) : null,
            'media_thumbnail_url' => $m->media_thumbnail_url ? route('atendimento.midia.show', ['path' => $m->media_thumbnail_url]) : null,
            'media_mime' => $m->media_mime,
            'media_size_bytes' => $m->media_size_bytes ? (int) $m->media_size_bytes : null,
            'media_filename' => $m->media_filename,
            'media_transcription' => DadosSensiveis::paraTela((int) $m->business_id, $m->media_transcription),
            'media_download_status' => $m->media_download_status,
        ];
    }

    /**
     * M7 fix 2026-05-28 — serve mídia via Controller (não /storage/* direct).
     *
     * Hostinger LiteSpeed retorna 403 pra /storage/whatsapp/... mesmo com symlink
     * existente + permissões corretas (segurança contra symlink traversal).
     * Solução: rotear via Controller que:
     *   1. Valida path traversal (..)
     *   2. Tier 0 — só serve arquivos do business_id do user atual
     *   3. MidiaDaConversa::responder($path) — disco privado, com Content-Type correto
     *
     * Performance: pra mídias <16MB OK. Pra arquivos maiores usar download()
     * + range support (não implementado nesta fase).
     */
    public function serveMedia(Request $request, string $path)
    {
        // Anti path-traversal
        if (str_contains($path, '..') || str_contains($path, "\0")) {
            abort(403, 'Invalid path');
        }

        // Tier 0 ADR 0093 — path canon: whatsapp/{businessId}/YYYY-MM/<uuid>.<ext>
        $businessId = (int) (session('user.business_id') ?? auth()->user()?->business_id ?? 0);
        if ($businessId <= 0) {
            abort(403, 'No business context');
        }
        $expectedPrefix = "whatsapp/{$businessId}/";
        if (! str_starts_with($path, $expectedPrefix)) {
            abort(403, "Cross-tenant access denied (expected prefix: {$expectedPrefix})");
        }

        // Canal = fila (US-WA-069): ter o endereço não basta, precisa enxergar a conversa dona do
        // arquivo. Sem mensagem que aponte para ele (órfão), 404: não há canal a conferir.
        $donas = DB::table('conversations')
            ->where('business_id', $businessId)
            ->whereIn('id', DB::table('messages')
                ->where('business_id', $businessId)
                ->where(fn ($q) => $q->where('media_url', $path)->orWhere('media_thumbnail_url', $path))
                ->select('conversation_id'));
        abort_unless((clone $donas)->exists(), 404, 'Media not found');

        AcessoAoCanal::limitar($donas, $request->user() ?? auth()->user(), $businessId);
        abort_unless($donas->exists(), 403, 'Sem acesso ao canal desta conversa.');

        return MidiaDaConversa::responder($path);
    }

    // ===========================================================================
    // ACL helpers — paridade com InboxController (single source of truth de regra
    // ACL canal=fila ADR 0135 + US-WA-069 fica no InboxController; aqui só replica
    // a interface por enquanto. Refactor futuro: extrair pra trait/Service).
    // ===========================================================================

    /**
     * POST /atendimento/caixa-unificada/marcar-todas-lidas — zera o contador de
     * não lidas de todas as conversas que o usuário enxerga ([W] 2026-09-25).
     *
     * Só o contador interno: NÃO manda recibo de leitura ao WhatsApp. Marcar
     * milhares de mensagens antigas como lidas no celular de cada cliente de uma
     * vez é rajada que ninguém pediu (anti-ban) e diria ao cliente que lemos o
     * que ninguém leu. O recibo sai quando a conversa é aberta de fato.
     *
     * Tier 0: escopo `business_id` + ACL por canal (mesma regra da lista).
     */
    public function marcarTodasLidas(Request $request): JsonResponse
    {
        $businessId = (int) session('user.business_id');
        $userId = (int) (session('user.id') ?? auth()->id() ?? 0);

        $query = Conversation::query()
            ->where('business_id', $businessId)
            ->where('unread_count', '>', 0);
        $this->applyChannelAclFilter($query, $businessId, $userId);

        $conversas = $query->update(['unread_count' => 0]);

        return response()->json(['ok' => true, 'conversas' => $conversas]);
    }

    /**
     * Recibo de leitura ao WhatsApp das últimas mensagens recebidas da conversa.
     * Roda DEPOIS da resposta (abrir a conversa não espera o daemon) e é
     * best-effort: falha só loga. Só whatsmeow — outros drivers não têm o endpoint.
     */
    protected function avisarLidaNoWhatsapp(Conversation $conversa, int $naoLidas): void
    {
        $channel = $conversa->channel;
        $chatJid = (string) ($conversa->customer_external_id ?? '');
        if (! $channel instanceof Channel || $channel->type !== Channel::TYPE_WHATSAPP_WHATSMEOW || ! str_contains($chatJid, '@')) {
            return;
        }

        $ids = Message::query()
            ->where('business_id', $conversa->business_id)
            ->where('conversation_id', $conversa->id)
            ->where('direction', 'inbound')
            ->whereNotNull('provider_message_id')
            ->orderByDesc('id')
            ->limit(min(max($naoLidas, 1), 50))
            ->pluck('provider_message_id')
            ->all();
        if ($ids === []) {
            return;
        }

        dispatch(function () use ($channel, $chatJid, $ids, $conversa) {
            $ok = app(WhatsmeowDriver::class)->markRead($channel, $chatJid, $ids);
            if (! $ok) {
                Log::warning('whatsapp.caixa.markread_falhou', [
                    'business_id' => $conversa->business_id,
                    'conversation_id' => $conversa->id,
                    'mensagens' => count($ids),
                ]);
            }
        })->afterResponse();
    }

    protected function applyChannelAclFilter($query, int $businessId, int $userId): void
    {
        // US-FORJA-014: a conversa do celular do dono (avisos do motor) não é de cliente — fora da caixa
        // para todo mundo, admin incluído (antes do bypass abaixo).
        NumerosInternos::excluirDaConsulta($query, $businessId);
        if ($this->canSeeAllChannels()) {
            return;
        }
        $query->whereIn('channel_id', $this->allowedChannelIdsSubquery($businessId, $userId));
    }

    /** @return list<string> um canal de tempo real por canal de atendimento liberado, mais o da própria pessoa */
    protected function canaisDeTempoReal(int $businessId, int $userId): array
    {
        // A regra de quais canais a pessoa enxerga é a mesma da conexão do layout: mora num lugar só.
        $nomes = app(\Modules\Whatsapp\Services\Centrifugo\TempoRealDoLayout::class)
            ->liberados($businessId, $userId, $this->canSeeAllChannels());

        // Os avisos da equipe (atribuída, citado, prazo) chegam no canal da própria pessoa.
        return $nomes === [] ? [] : [...$nomes, CanalDeTempoReal::daPessoa($businessId, $userId)];
    }

    protected function allowedChannelIdsSubquery(int $businessId, int $userId)
    {
        return ChannelUserAccess::query()
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->select('channel_id');
    }

    protected function canSeeAllChannels(): bool
    {
        return (bool) (auth()->user()?->can('whatsapp.view-all-phones') ?? false);
    }

    protected function ensureChannelIdAccessOrAbort(int $channelId, int $businessId, int $userId): void
    {
        $channelExists = Channel::query()
            ->where('id', $channelId)
            ->where('business_id', $businessId)
            ->exists();
        if (! $channelExists) {
            abort(403, 'Canal não encontrado ou sem acesso.');
        }

        if ($this->canSeeAllChannels()) {
            return;
        }

        $hasAccess = ChannelUserAccess::query()
            ->where('business_id', $businessId)
            ->where('user_id', $userId)
            ->where('channel_id', $channelId)
            ->whereNull('revoked_at')
            ->exists();

        if (! $hasAccess) {
            abort(403, 'Sem acesso a este canal.');
        }
    }

    /** Sem nome, o telefone. O código interno do WhatsApp (…@lid) não diz nada à equipe e não vai à tela (UC-CXU-84). */
    private static function nomeDaConversa(Conversation $c): string
    {
        $id = (string) $c->customer_external_id;

        return (string) ($c->contact_name ?: $c->phone_e164 ?: (str_ends_with($id, '@lid') ? '' : preg_replace('/@.*$/', '', $id)));
    }
}
