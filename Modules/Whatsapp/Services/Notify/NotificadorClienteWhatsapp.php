<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use App\Contact;
use App\Scopes\ScopeByBusiness;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Jobs\DespacharMensagemDoSistemaJob;
use Modules\Whatsapp\Jobs\DespacharMensagemSigilosaJob;

/**
 * Aviso automático ao cliente por WhatsApp, pela API, sem clique humano (US-WA-319).
 *
 * Um ponto só para todo módulo que precisa avisar o cliente de um evento — venda, pagamento,
 * cobrança, OS — com texto e anexos (boleto, DANFE, Pix). Antes, o núcleo
 * (`NotificationUtil::autoSendNotification`) só gerava um link para alguém clicar.
 *
 * Envia pelo schema omnichannel (`channels`/`conversations`/`messages`), o mesmo da Caixa
 * Unificada: medido em 2026-10-26, produção tem 0 linhas em `whatsapp_business_phones` e os
 * canais vivos são `channels` whatsmeow — um aviso resolvido pela tabela antiga nunca sairia.
 *
 * Travas, na ordem:
 * 1. **Canal:** canal WhatsApp ativo da empresa. `billing` prefere o marcado para cobrança
 *    (`handles_billing`) e `repair_status` o marcado para OS (`handles_repair_status`), com
 *    fallback no de saída padrão; `outbound_default` usa o de saída padrão
 *    (`handles_outbound_default`). Canal com saúde `disconnected`/`banned` não serve.
 * 2. **Cliente:** sempre o da MESMA empresa (Tier 0, ADR 0093).
 * 3. **LGPD:** `Contact::canReceiveWhatsappNotification()` — opt-out explícito bloqueia, null permite.
 * 4. **Celular** preenchido.
 * 5. **Trava do envio automático** (`TravaDeEnvioAoCliente`), quando ligada.
 *
 * A conversa do cliente no canal é reaproveitada (por cliente ou número) ou criada; a mensagem
 * nasce `queued`, `sender_kind=system`, e o envio ao daemon vai para a fila
 * (`DespacharMensagemDoSistemaJob`). Os canais vivos só enviam texto, então os anexos viram
 * links no fim da mensagem (a URL é de quem chamou, assinada/temporária). Nunca lança por falta
 * de pré-condição — devolve o motivo e loga sem PII.
 */
class NotificadorClienteWhatsapp
{
    public const EVENTOS = ['billing', 'repair_status', 'outbound_default'];

    /** Marca do canal que atende cada evento; sem canal marcado, vale o de saída padrão. */
    private const MARCA_DO_EVENTO = ['billing' => 'handles_billing', 'repair_status' => 'handles_repair_status'];

    public const TIPOS_ANEXO = ['document', 'image'];

    /** Saúde em que o canal não entrega. */
    private const CAIDO = ['disconnected', 'banned'];

    private const TIPOS_CANAL = [Channel::TYPE_WHATSAPP_WHATSMEOW, Channel::TYPE_WHATSAPP_BAILEYS];

    /** Id da mensagem enfileirada pela última chamada; null quando nada entrou na fila. */
    public ?int $ultimaMensagemId = null;

    /**
     * @param  list<array{url: string, type?: string, caption?: string|null}>  $anexos
     * @param  \DateTimeInterface|null  $quando  envio agendado (régua/anti-ban); null = assim que a fila pegar
     */
    public function notificar(int $businessId, int $contactId, string $evento, string $texto, array $anexos = [], ?\DateTimeInterface $quando = null): ResultadoNotificacao
    {
        return $this->enfileirar($businessId, $contactId, $evento, $texto, $anexos, $quando, null);
    }

    /**
     * Igual ao {@see notificar()}, mas o texto leva um segredo (PIN): `messages.body` guarda `$gravado`
     * (mascarado) e o texto real vai só no job cifrado ({@see DespacharMensagemSigilosaJob}). E1 · ADR 0478.
     */
    public function notificarSigiloso(int $businessId, int $contactId, string $evento, string $texto, string $gravado): ResultadoNotificacao
    {
        return $this->enfileirar($businessId, $contactId, $evento, $texto, [], null, $gravado);
    }

    /** @param  list<array{url: string, type?: string, caption?: string|null}>  $anexos */
    private function enfileirar(int $businessId, int $contactId, string $evento, string $texto, array $anexos, ?\DateTimeInterface $quando, ?string $gravado): ResultadoNotificacao
    {
        if (! in_array($evento, self::EVENTOS, true)) {
            throw new \InvalidArgumentException("Evento '{$evento}' inválido. Use: ".implode('|', self::EVENTOS).'.');
        }
        $this->ultimaMensagemId = null;
        $anexos = array_map(fn ($a) => $this->validarAnexo($a), $anexos);
        $ctx = ['business_id' => $businessId, 'contact_id' => $contactId, 'evento' => $evento];

        $canal = $this->resolverCanal($businessId, $evento);
        if ($canal === null) {
            Log::info('[whatsapp.notificador] sem canal ativo para o evento — skip', $ctx);

            return ResultadoNotificacao::SemNumeroConfigurado;
        }

        $contato = Contact::query()->where('business_id', $businessId)->where('id', $contactId)->first();
        if ($contato === null) {
            Log::info('[whatsapp.notificador] contato não é desta empresa — skip', $ctx);

            return ResultadoNotificacao::ContatoNaoEncontrado;
        }
        if (! $contato->canReceiveWhatsappNotification()) {
            Log::info('[whatsapp.notificador] cliente recusou WhatsApp (LGPD) — skip', $ctx);

            return ResultadoNotificacao::RecusouWhatsapp;
        }
        $numero = self::numeroE164((string) ($contato->mobile ?? ''));
        if ($numero === null) {
            Log::info('[whatsapp.notificador] cliente sem celular válido — skip', $ctx);

            return ResultadoNotificacao::SemCelular;
        }
        // Trava do envio automático ([W] 2026-12-23). Aviso sigiloso (`$gravado`) é código de acesso que a
        // própria pessoa pediu: não passa por ela.
        if ($gravado === null && ! app(TravaDeEnvioAoCliente::class)->permite($numero, 'whatsapp.notificador.'.$evento, $businessId)) {
            return ResultadoNotificacao::BarradoPelaTrava;
        }

        $conversa = $this->conversaDoCliente($businessId, $canal, $contato, $numero);
        $corpo = $this->comAnexos($gravado ?? $texto, $anexos);
        $mensagem = Message::query()->create([
            'business_id' => $businessId,
            'conversation_id' => $conversa->id,
            'direction' => Message::DIRECTION_OUTBOUND,
            'provider' => $canal->type,
            'type' => 'text',
            'body' => $corpo,
            'status' => 'queued',
            'sender_kind' => 'system',
            'is_internal_note' => false,
        ]);
        $conversa->forceFill(['last_outbound_at' => now(), 'last_message_at' => now()])->save();

        $this->ultimaMensagemId = (int) $mensagem->id;

        // O job confere recusa e trava de novo antes de enviar: entre a fila e o envio o cliente pode ter
        // pedido para parar. O sigiloso não: é o código que a própria pessoa acabou de pedir.
        $job = $gravado === null
            ? DespacharMensagemDoSistemaJob::dispatch($businessId, (int) $mensagem->id, $contactId, app(TravaDeEnvioAoCliente::class)->suspensa() ? null : 'whatsapp.fila.'.$evento)
            : DespacharMensagemSigilosaJob::dispatch($businessId, (int) $mensagem->id, $this->comAnexos($texto, $anexos));
        // Quem chamou pode estar numa transação: a fila só vê a mensagem depois que ela existe, e nada sai
        // se a transação for desfeita.
        $job->afterCommit();
        if ($quando !== null) {
            $job->delay($quando);
        }

        return ResultadoNotificacao::Enviado;
    }

    /**
     * Aviso para um NÚMERO sem contato na empresa (ADR 0474 D2 · convite do paciente ao profissional).
     * Mesmas travas de canal e celular; sem a de contato (não há) e sem a de opt-out (o número não é
     * cliente; quem o deu foi o paciente). A conversa fica sem `contact_id`, pelo número.
     *
     * `$rotulo`: nome da conversa nova quando quem chama sabe quem é o número (US-FORJA-014, o aviso
     * ao dono). Sem ele, com segredo, vale o rótulo neutro de cadastro pendente (E1).
     */
    public function notificarNumero(int $businessId, string $celular, string $nome, string $texto, ?string $gravado = null, ?string $rotulo = null): ResultadoNotificacao
    {
        $this->ultimaMensagemId = null;
        $ctx = ['business_id' => $businessId, 'evento' => 'convite'];
        $canal = $this->resolverCanal($businessId, 'outbound_default');
        if ($canal === null) {
            Log::info('[whatsapp.notificador] sem canal ativo para o convite — skip', $ctx);

            return ResultadoNotificacao::SemNumeroConfigurado;
        }
        $numero = self::numeroE164($celular);
        if ($numero === null) {
            Log::info('[whatsapp.notificador] convite sem celular válido — skip', $ctx);

            return ResultadoNotificacao::SemCelular;
        }

        // SUPERADMIN: idem — conversa da empresa e do canal resolvidos acima, pelo número.
        $conversa = Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('channel_id', $canal->id)
            ->where('customer_external_id', $numero)->first()
            ?? Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'channel_id' => $canal->id,
                'contact_id' => null,
                'customer_external_id' => $numero,
                // Com segredo (cadastro pelo link, E1): quem pediu ainda não provou ser a dona do número —
                // a conversa não leva o nome digitado nem o número em claro no rótulo até a confirmação.
                'contact_name' => mb_substr($rotulo ?? ($gravado !== null ? self::rotuloPendente($numero) : ($nome !== '' ? $nome : $numero)), 0, 120),
                'status' => 'open',
                'last_message_at' => now(),
            ]);
        $mensagem = Message::query()->create([
            'business_id' => $businessId,
            'conversation_id' => $conversa->id,
            'direction' => Message::DIRECTION_OUTBOUND,
            'provider' => $canal->type,
            'type' => 'text',
            'body' => $gravado ?? $texto,
            'status' => 'queued',
            'sender_kind' => 'system',
            'is_internal_note' => false,
        ]);
        $conversa->forceFill(['last_outbound_at' => now(), 'last_message_at' => now()])->save();
        // Com segredo (PIN): a mensagem gravada é a mascarada; o texto real só no job cifrado (E1).
        $this->ultimaMensagemId = (int) $mensagem->id;
        $job = $gravado === null
            ? DespacharMensagemDoSistemaJob::dispatch($businessId, (int) $mensagem->id)
            : DespacharMensagemSigilosaJob::dispatch($businessId, (int) $mensagem->id, $texto);
        $job->afterCommit();

        return ResultadoNotificacao::Enviado;
    }

    /** Rótulo neutro da conversa de um número que ainda não confirmou (só os 4 últimos dígitos). */
    public static function rotuloPendente(string $numero): string
    {
        return 'Cadastro pendente · ••••'.substr($numero, -4);
    }

    /** Celular brasileiro sem DDI ganha 55; o resultado é o `customer_external_id` canônico ("+55…"). */
    public static function numeroE164(string $celular): ?string
    {
        $digitos = preg_replace('/\D+/', '', $celular) ?? '';
        if (strlen($digitos) < 10) {
            return null;
        }
        if (strlen($digitos) <= 11) {
            $digitos = '55'.$digitos;
        }

        return '+'.$digitos;
    }

    /** Canal de saída padrão da empresa (o do aviso a número sem contato), ou null. */
    public function canalDeSaida(int $businessId): ?Channel
    {
        return $this->resolverCanal($businessId, 'outbound_default');
    }

    private function resolverCanal(int $businessId, string $evento): ?Channel
    {
        // SUPERADMIN: chamado de job/listener sem sessão; filtro explícito por business_id (ADR 0093).
        $base = Channel::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->whereIn('type', self::TIPOS_CANAL)
            ->where('status', 'active')
            ->whereNotIn('channel_health', self::CAIDO)
            ->orderBy('id');

        $marca = self::MARCA_DO_EVENTO[$evento] ?? null;
        $especifico = $marca !== null ? (clone $base)->where($marca, true)->first() : null;

        return $especifico ?? (clone $base)->where('handles_outbound_default', true)->first();
    }

    private function conversaDoCliente(int $businessId, Channel $canal, Contact $contato, string $numero): Conversation
    {
        // SUPERADMIN: idem — conversa da empresa e do canal resolvidos acima.
        $q = Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->where('channel_id', $canal->id);

        $conversa = (clone $q)->where('contact_id', $contato->id)->orderByDesc('last_message_at')->first()
            ?? (clone $q)->where('customer_external_id', $numero)->first();
        if ($conversa !== null) {
            if ($conversa->contact_id === null) {
                $conversa->forceFill(['contact_id' => $contato->id])->save();
            }

            return $conversa;
        }

        return Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)->create([
            'business_id' => $businessId,
            'channel_id' => $canal->id,
            'contact_id' => $contato->id,
            'customer_external_id' => $numero,
            'contact_name' => (string) ($contato->name ?: $numero),
            'status' => 'open',
            'last_message_at' => now(),
        ]);
    }

    /** @param list<array{url: string, type: string, caption: string|null}> $anexos */
    private function comAnexos(string $texto, array $anexos): string
    {
        $linhas = array_map(fn ($a) => ($a['caption'] ? $a['caption'].': ' : '').$a['url'], $anexos);

        return $linhas === [] ? $texto : trim($texto)."\n\n".implode("\n", $linhas);
    }

    /**
     * @param  array<string, mixed>  $anexo
     * @return array{url: string, type: string, caption: string|null}
     */
    private function validarAnexo(array $anexo): array
    {
        $url = (string) ($anexo['url'] ?? '');
        if (! preg_match('#^https?://#i', $url)) {
            throw new \InvalidArgumentException('Anexo precisa de URL absoluta (http/https).');
        }
        $tipo = (string) ($anexo['type'] ?? 'document');
        if (! in_array($tipo, self::TIPOS_ANEXO, true)) {
            throw new \InvalidArgumentException("Tipo de anexo '{$tipo}' inválido. Use: ".implode('|', self::TIPOS_ANEXO).'.');
        }

        return ['url' => $url, 'type' => $tipo, 'caption' => isset($anexo['caption']) ? (string) $anexo['caption'] : null];
    }
}
