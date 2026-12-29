<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use App\Contact;
use App\Events\MensagemDoSistemaResolvida;
use App\Scopes\ScopeByBusiness;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;

/**
 * Envia ao daemon uma mensagem do sistema já gravada em `queued` (US-WA-319).
 *
 * Usa o mesmo `EnvioDeTextoNoCanal` da Caixa Unificada. Só envia mensagem `queued` de saída da
 * própria empresa, e uma vez só: antes de falar com o daemon, reserva a mensagem gravando o id que vai
 * no provedor. Dois trabalhadores com o mesmo job: um reserva, o outro sai. Sem retry: o desfecho
 * (sent/failed + motivo) fica na mensagem, visível na caixa, e segue em `MensagemDoSistemaResolvida`.
 *
 * Aviso automático a cliente é conferido de novo aqui (`$contatoId`, `$origemDaTrava`): quem pediu para
 * parar depois que a mensagem entrou na fila não recebe.
 *
 * Tier 0 (ADR 0093): `$businessId` no construtor; toda leitura filtra por ele.
 */
class DespacharMensagemDoSistemaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** Cliente cuja recusa vale até a hora do envio; null = aviso sem essa trava (dono, equipe, código pedido). */
    public ?int $contatoId = null;

    /** Origem para a trava do envio automático; null = a trava não vale para este aviso. */
    public ?string $origemDaTrava = null;

    public function __construct(public int $businessId, public int $messageId, ?int $contatoId = null, ?string $origemDaTrava = null)
    {
        // Fora da promoção de propósito: job serializado antes destes campos volta com o padrão null.
        $this->contatoId = $contatoId;
        $this->origemDaTrava = $origemDaTrava;
        $this->onQueue(config('whatsapp.queue', 'whatsapp'));
    }

    public function handle(EnvioDeTextoNoCanal $envio): void
    {
        $mensagem = $this->mensagemNaFila();
        if ($mensagem === null || ! $this->reservar($mensagem)) {
            return;
        }
        // SUPERADMIN: job sem sessão; filtro explícito por business_id (ADR 0093).
        $conversa = Conversation::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->businessId)->where('id', (int) $mensagem->conversation_id)->first();
        $canal = $conversa === null ? null : Channel::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->businessId)->where('id', (int) $conversa->channel_id)->first();
        if ($conversa === null || $canal === null) {
            $this->naoSaiu($mensagem, 'sem_canal', 'Conversa ou canal não encontrado.');

            return;
        }
        $barrada = $this->barrada((string) $conversa->customer_external_id);
        if ($barrada !== null) {
            $this->naoSaiu($mensagem, $barrada[0], $barrada[1]);

            return;
        }

        $r = $envio->despachar($mensagem, $conversa, $canal, $this->textoDoEnvio($mensagem));
        event(new MensagemDoSistemaResolvida($this->businessId, $this->messageId, $r['ok'], $r['ok'] ? null : 'falha_envio'));
    }

    /** O job morreu no meio (tempo esgotado, processo derrubado): não fica "na fila" para sempre. */
    public function failed(?\Throwable $e): void
    {
        $mensagem = $this->mensagemNaFila();
        if ($mensagem !== null) {
            $this->naoSaiu($mensagem, 'falha_envio', 'O envio foi interrompido: confira na conversa se a mensagem chegou.');
        }
    }

    /** O texto que vai ao daemon: o corpo gravado. A versão sigilosa troca pelo texto real (E1). */
    protected function textoDoEnvio(Message $mensagem): string
    {
        return (string) $mensagem->body;
    }

    private function mensagemNaFila(): ?Message
    {
        // SUPERADMIN: job sem sessão; filtro explícito por business_id (ADR 0093).
        return Message::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->businessId)->where('id', $this->messageId)
            ->where('direction', Message::DIRECTION_OUTBOUND)->where('status', 'queued')->first();
    }

    /**
     * Um só trabalhador fica com a mensagem: o UPDATE só pega a linha que ainda não tem id do provedor.
     * O id é sempre o mesmo para a mesma mensagem.
     */
    private function reservar(Message $mensagem): bool
    {
        $id = strtoupper(md5("mensagem-do-sistema:{$this->businessId}:{$this->messageId}"));
        // SUPERADMIN: idem.
        $minha = Message::query()->withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $this->businessId)->where('id', $this->messageId)
            ->where('status', 'queued')->whereNull('provider_message_id')
            ->update(['provider_message_id' => $id]) === 1;
        if ($minha) {
            $mensagem->setAttribute('provider_message_id', $id)->syncOriginalAttribute('provider_message_id');
        }

        return $minha;
    }

    /** @return array{0: string, 1: string}|null código do contrato e o texto que fica na mensagem */
    private function barrada(string $numero): ?array
    {
        if ($this->contatoId !== null) {
            $contato = Contact::query()->where('business_id', $this->businessId)->where('id', $this->contatoId)->first();
            if ($contato === null) {
                return ['contato_de_outra_empresa', 'O cliente não está mais no cadastro.'];
            }
            if (! $contato->canReceiveWhatsappNotification()) {
                return ['sem_consentimento', 'O cliente pediu para não receber mensagens.'];
            }
        }
        if ($this->origemDaTrava !== null && ! app(TravaDeEnvioAoCliente::class)->permite($numero, $this->origemDaTrava, $this->businessId)) {
            return [TravaDeEnvioAoCliente::MOTIVO, 'O envio automático a clientes está pausado.'];
        }

        return null;
    }

    private function naoSaiu(Message $mensagem, string $motivo, string $texto): void
    {
        $mensagem->forceFill(['status' => 'failed', 'failed_reason' => $texto])->save();
        event(new MensagemDoSistemaResolvida($this->businessId, $this->messageId, false, $motivo));
    }
}
