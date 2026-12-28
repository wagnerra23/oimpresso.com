<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Macros;

use App\User;
use App\Util\OtelHelper;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Macro;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\Tag;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;

/**
 * MacroExecutor — aplica uma Macro a uma conversa (US-WA-048).
 *
 * Fluxo:
 *   1. Valida que macro + conversation pertencem ao mesmo business (Tier 0).
 *   2. Persiste Message outbound em status=queued (defesa em profundidade).
 *   3. Envia o texto pelo canal da conversa ({@see EnvioDeTextoNoCanal}).
 *   4. Se saiu, aplica cada ação em `actions_json` em ordem (add_tag, set_status,
 *      assign_user). Não saiu: nada muda na conversa e quem atende é avisado.
 *      Ações desconhecidas são silently skipped.
 *   5. Incrementa `used_count` da macro (analytics top-N futuro).
 *
 * **Não usa Service Container fancy** — mantém footprint baixo. Inboxes
 * trust boundary já validou ACL canal antes de chamar.
 *
 * @see memory/requisitos/Whatsapp/COMPARATIVO-MERCADO-2026-05-12.md gap P1 #6+#12
 */
class MacroExecutor
{
    public function __construct(
        protected ?MacroVariantPicker $variantPicker = null,
    ) {
        // Container resolve quando null — mantém retrocompat (testes que instanciam new MacroExecutor()).
        $this->variantPicker = $variantPicker ?? app(MacroVariantPicker::class);
    }

    /**
     * Executa macro em conversa. Retorna info pro Controller flash.
     *
     * US-WA-049 (gap P2 #18): se a macro tem MacroVariants ativas, sorteia
     * uma via weighted random e usa o body da variante (override sem
     * refactor — comportamento default segue inalterado quando 0 variantes).
     *
     * @return array{message_id: ?int, actions_applied: array<int, string>, send_failed: bool, macro_variant_id: ?int}
     */
    public function execute(int $businessId, int $macroId, int $conversationId, int $userId): array
    {
        return OtelHelper::spanBiz('whatsapp.macro.execute', function () use ($businessId, $macroId, $conversationId, $userId) {
            return $this->doExecute($businessId, $macroId, $conversationId, $userId);
        }, [
            'macro_id' => $macroId,
            'conversation_id' => $conversationId,
            'user_id' => $userId,
        ]);
    }

    /**
     * @internal Implementação real do execute — wrapped por OTel span em execute().
     *
     * @return array{message_id: ?int, actions_applied: array<int, string>, send_failed: bool, macro_variant_id: ?int}
     */
    protected function doExecute(int $businessId, int $macroId, int $conversationId, int $userId): array
    {
        $macro = Macro::query()
            ->where('business_id', $businessId)
            ->findOrFail($macroId);

        $conversation = Conversation::query()
            ->where('business_id', $businessId)
            ->with('channel')
            ->findOrFail($conversationId);

        $channel = $conversation->channel;

        // US-WA-049: sorteia variante ativa (null se nenhuma cadastrada).
        $variant = $this->variantPicker->pickFor($macro);
        $bodyToSend = $this->preencher((string) ($variant?->body ?? $macro->body), $conversation, $userId);

        // 1+2. Persiste Message outbound — mesmo se driver falhar, audit fica.
        $message = Message::query()->create([
            'business_id' => $businessId,
            'conversation_id' => $conversation->id,
            'direction' => Message::DIRECTION_OUTBOUND,
            'provider' => $channel?->type ?? 'unknown',
            'type' => 'text',
            'body' => $bodyToSend,
            'status' => Message::STATUS_QUEUED,
            'sender_user_id' => $userId ?: null,
            'sender_kind' => 'human',
            'is_internal_note' => false,
            'macro_variant_id' => $variant?->id,
        ]);

        // US-WA-049: incrementa sent_count atomicamente (após persist da msg).
        if ($variant) {
            DB::table('macro_variants')
                ->where('id', $variant->id)
                ->where('business_id', $businessId)
                ->increment('sent_count');
        }

        // 3. Sai pelo mesmo caminho da mensagem escrita à mão, em qualquer canal que envia texto.
        $envio = ! $channel instanceof \Modules\Whatsapp\Entities\Channel
            ? ['ok' => false, 'erro' => 'Canal não associado à conversa.']
            : app(EnvioDeTextoNoCanal::class)->despachar($message, $conversation, $channel, $message->body);
        if ($channel === null) {
            $message->forceFill(['status' => Message::STATUS_FAILED, 'failed_reason' => $envio['erro']])->save();
        }

        // 4. As ações só valem se o cliente recebeu: conversa não fecha com a resposta presa (UC-CXU-35).
        $actionsApplied = [];
        if ($envio['ok']) {
            $conversation->forceFill(['last_message_at' => now()])->save();
            $actionsApplied = $this->applyActions($macro, $conversation, $businessId, $userId);
        }

        // 5. Increment used_count atomically.
        DB::table('macros')
            ->where('id', $macro->id)
            ->where('business_id', $businessId)
            ->increment('used_count');

        return [
            'message_id' => $message->id,
            'actions_applied' => $actionsApplied,
            'send_failed' => ! $envio['ok'],
            'macro_variant_id' => $variant?->id,
        ];
    }

    /** O texto pronto, sem mandar nem aplicar as ações: vai para o supervisor aprovar. */
    public function texto(int $businessId, int $macroId, Conversation $conversa, int $userId): string
    {
        return $this->preencher((string) Macro::query()->where('business_id', $businessId)->findOrFail($macroId)->body, $conversa, $userId);
    }

    /** Troca {{nome}}, {{primeiro_nome}}, {{atendente}} e {{empresa}}. Campo sem valor some, nunca vai "{{nome}}" ao cliente. */
    private function preencher(string $texto, Conversation $c, int $userId): string
    {
        if (! str_contains($texto, '{{')) {
            return $texto;
        }
        $nome = trim((string) $c->contact_name);
        $nome = preg_match('/\p{L}{2,}/u', $nome) === 1 && ! str_contains($nome, '@') ? $nome : ''; // número ou id não é nome
        $valores = [
            'nome' => $nome, 'primeiro_nome' => explode(' ', $nome)[0],
            'atendente' => (string) DB::table('users')->where('business_id', $c->business_id)->where('id', $userId)->value('first_name'),
            'empresa' => (string) DB::table('business')->where('id', $c->business_id)->value('name'),
        ];
        $pronto = (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', fn (array $m) => $valores[mb_strtolower($m[1])] ?? '', $texto);

        return trim((string) preg_replace(['/ +([,.!?;:])/', '/ {2,}/'], ['$1', ' '], $pronto));
    }

    /**
     * Aplica array de ações em ordem. Tipo desconhecido = silently skipped.
     * Retorna lista de descritores PT-BR pra flash UI.
     *
     * @return array<int, string>
     */
    protected function applyActions(Macro $macro, Conversation $conversation, int $businessId, int $userId): array
    {
        $applied = [];
        $actions = $macro->actions_json ?? [];
        if (! is_array($actions)) {
            return $applied;
        }

        foreach ($actions as $action) {
            if (! is_array($action) || ! isset($action['type'])) {
                continue;
            }
            $type = (string) $action['type'];

            switch ($type) {
                case Macro::ACTION_ADD_TAG:
                    $tagId = (int) ($action['tag_id'] ?? 0);
                    if ($tagId <= 0) {
                        break;
                    }
                    // Tier 0: tag deve pertencer ao mesmo business
                    $tagOk = Tag::query()
                        ->where('business_id', $businessId)
                        ->where('id', $tagId)
                        ->exists();
                    if (! $tagOk) {
                        break;
                    }
                    $conversation->tags()->syncWithoutDetaching([
                        $tagId => ['created_by_user_id' => $userId ?: null],
                    ]);
                    $applied[] = "tag #{$tagId}";
                    break;

                case Macro::ACTION_SET_STATUS:
                    $status = (string) ($action['status'] ?? '');
                    if (! in_array($status, Conversation::STATUSES, true)) {
                        break;
                    }
                    $conversation->forceFill(['status' => $status])->save();
                    $applied[] = "status={$status}";
                    break;

                case Macro::ACTION_ASSIGN_USER:
                    $assignTo = $action['user_id'] ?? null;
                    if ($assignTo === 'self') {
                        $assignTo = $userId;
                    }
                    $assignTo = $assignTo !== null ? (int) $assignTo : null;
                    if ($assignTo !== null && $assignTo <= 0) {
                        break;
                    }
                    // Tier 0: atendente deve pertencer ao mesmo business (paridade com InboxController::assign)
                    if ($assignTo !== null && ! User::query()
                        ->where('business_id', $businessId)
                        ->whereNull('deleted_at')
                        ->where('id', $assignTo)
                        ->exists()) {
                        break;
                    }
                    $conversation->forceFill(['assigned_user_id' => $assignTo])->save();
                    $applied[] = $assignTo ? "assign=#{$assignTo}" : 'assign=null';
                    break;

                default:
                    // Forward-compat: tipo desconhecido = skip silenciosamente
                    break;
            }
        }

        return $applied;
    }
}
