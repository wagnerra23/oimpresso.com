<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Webhook;

use App\Scopes\ScopeByBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\WebhookSegredo;

/**
 * Como o app reconhece uma entrega do daemon (US-WA-338).
 *
 * O daemon (WuzAPI, conferido no fonte da v1.1.3) assina o corpo inteiro com HMAC-SHA256 no cabeçalho
 * `x-hmac-signature` quando o USUÁRIO dele tem chave própria (`POST /session/hmac/config`). A env
 * `WUZAPI_GLOBAL_HMAC_KEY` só vale para o webhook global, que não usamos.
 *
 * Ordem que não emudece o canal (incidentes de 2026-06-16, 2026-09-02 e 2026-12-10):
 *   1. a chave nova é aceita aqui ANTES de ir para o daemon;
 *   2. a URL só perde o `?wh=` depois que uma entrega real chegou assinada (`confirmado_em`);
 *   3. a chave e a URL anteriores valem por mais uma janela, para o que o daemon já tinha na fila.
 *
 * Leitura no webhook não derruba o recebimento: sem a tabela (entre o deploy e a migration) vale a regra
 * anterior, só com o `?wh=`.
 */
class SegredoDoWebhook
{
    /** O daemon tenta 5 vezes, dobrando a espera a partir de 30 s: a última sai cerca de 10 min depois. */
    public const JANELA_MINIMA = 15;

    /** A assinatura é de uma chave ainda aceita desta empresa? A primeira entrega real confirma a chave. */
    public function assinaturaConfere(int $businessId, string $corpo, string $assinatura, string $instancia = ''): bool
    {
        $assinatura = str_starts_with($assinatura, 'sha256=') ? substr($assinatura, 7) : $assinatura;
        if ($assinatura === '') {
            return false;
        }

        try {
            foreach ($this->aceitas($businessId)->get() as $chave) {
                if (! hash_equals(hash_hmac('sha256', $corpo, $chave->segredo), $assinatura)) {
                    continue;
                }
                $this->confirmar($chave, $instancia);

                return true;
            }
        } catch (\Throwable $e) {
            $this->avisar('assinatura', $businessId, $e);
        }

        return false;
    }

    /** O `?wh=` ainda vale para a empresa? Deixa de valer quando todo canal dela trocou de URL e a janela passou. */
    public function urlAindaVale(int $businessId): bool
    {
        try {
            $trocadas = $this->semEscopo()->where('business_id', $businessId)
                ->whereNull('aceito_ate')->whereNotNull('url_antiga_ate')
                ->pluck('url_antiga_ate', 'channel_id');
            if ($trocadas->isEmpty()) {
                return true;
            }
            $faltaCanal = self::canais()->where('business_id', $businessId)
                ->whereNotIn('status', ['inactive', 'banned'])->whereNotIn('id', $trocadas->keys())->get()
                ->contains(fn (Channel $canal) => ! empty($canal->config_json['whatsmeow_user_token'] ?? null));

            return $faltaCanal || $trocadas->contains(fn ($ate) => Carbon::parse($ate)->isFuture());
        } catch (\Throwable $e) {
            $this->avisar('url', $businessId, $e);

            return true;
        }
    }

    /** Já chegou alguma entrega real assinada? Há um daemon só: a prova de um canal serve para todos. */
    public function daemonAssina(): bool
    {
        try {
            return $this->semEscopo()->whereNotNull('confirmado_em')->exists();
        } catch (\Throwable $e) {
            $this->avisar('daemon', 0, $e);

            return false;
        }
    }

    /** A URL deste canal pode ir para o daemon sem segredo? */
    public function dispensaUrl(Channel $canal): bool
    {
        return $this->daemonAssina() && $this->semEscopo()->where('business_id', (int) $canal->business_id)
            ->where('channel_id', $canal->id)->whereNull('aceito_ate')->whereNotNull('no_daemon_em')->exists();
    }

    /** Chave atual do canal, já gravada no daemon ou não. */
    public function atual(Channel $canal): ?WebhookSegredo
    {
        return $this->semEscopo()->where('business_id', (int) $canal->business_id)
            ->where('channel_id', $canal->id)->whereNull('aceito_ate')->orderByDesc('id')->first();
    }

    /** Uma chave que o daemon já usa, para o canário assinar como ele. */
    public function chaveParaAssinar(int $businessId): ?string
    {
        try {
            return $this->semEscopo()->where('business_id', $businessId)->whereNull('aceito_ate')
                ->whereNotNull('no_daemon_em')->orderByDesc('id')->first()?->segredo;
        } catch (\Throwable $e) {
            $this->avisar('canario', $businessId, $e);

            return null;
        }
    }

    /** Cria a chave nova. Ela já é aceita; a anterior só ganha prazo em `gravadaNoDaemon()`. */
    public function criar(Channel $canal): WebhookSegredo
    {
        return WebhookSegredo::create([
            'business_id' => (int) $canal->business_id,
            'channel_id' => $canal->id,
            'segredo' => bin2hex(random_bytes(32)),
        ]);
    }

    public function gravadaNoDaemon(WebhookSegredo $chave, int $janela): void
    {
        $anteriores = $this->semEscopo()->where('business_id', $chave->business_id)
            ->where('channel_id', $chave->channel_id)->where('id', '<', $chave->id)->whereNull('aceito_ate');
        DB::transaction(function () use ($chave, $anteriores, $janela) {
            $chave->update([
                'no_daemon_em' => now(),
                // Canal que já tinha trocado de URL continua trocado.
                'url_antiga_ate' => $chave->url_antiga_ate ?? (clone $anteriores)->max('url_antiga_ate'),
            ]);
            $anteriores->update(['aceito_ate' => now()->addMinutes(self::janela($janela))]);
        });
    }

    public function urlTrocada(WebhookSegredo $chave, int $janela): void
    {
        $chave->update(['url_antiga_ate' => $chave->url_antiga_ate ?? now()->addMinutes(self::janela($janela))]);
    }

    /** Há chave ou URL anterior ainda dentro da janela? */
    public function emJanela(WebhookSegredo $chave): bool
    {
        return $chave->url_antiga_ate?->isFuture()
            || $this->semEscopo()->where('business_id', $chave->business_id)
                ->where('channel_id', $chave->channel_id)->where('aceito_ate', '>', now())->exists();
    }

    public static function janela(int $minutos): int
    {
        return max(self::JANELA_MINIMA, $minutos);
    }

    /** @return Builder<Channel> */
    public static function canais(): Builder
    {
        return Channel::query()
            ->withoutGlobalScope(ScopeByBusiness::class) // SUPERADMIN: webhook e comando sem sessão; quem chama filtra por business_id
            ->where('type', Channel::TYPE_WHATSAPP_WHATSMEOW);
    }

    /** Só o próprio daemon confirma: o canário assina com a mesma chave, mas com outro nome de instância. */
    private function confirmar(WebhookSegredo $chave, string $instancia): void
    {
        if ($chave->confirmado_em !== null || $instancia === '') {
            return;
        }
        try {
            $canal = self::canais()->where('business_id', $chave->business_id)->find($chave->channel_id);
            if ($canal?->whatsmeowUserName() === $instancia) {
                $chave->update(['confirmado_em' => now()]);
            }
        } catch (\Throwable $e) {
            // A assinatura já conferiu: não anotar não pode recusar a mensagem. A próxima entrega anota.
            $this->avisar('confirmar', (int) $chave->business_id, $e);
        }
    }

    /** @return Builder<WebhookSegredo> */
    private function aceitas(int $businessId): Builder
    {
        return $this->semEscopo()->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereNull('aceito_ate')->orWhere('aceito_ate', '>', now()))
            ->orderByDesc('id');
    }

    /** @return Builder<WebhookSegredo> */
    private function semEscopo(): Builder
    {
        return WebhookSegredo::query()
            ->withoutGlobalScope(ScopeByBusiness::class); // SUPERADMIN: webhook pré-login e comando de operação; cada consulta filtra por business_id (só `daemonAssina` olha todas, e devolve sim ou não)
    }

    private function avisar(string $onde, int $businessId, \Throwable $e): void
    {
        // Só a classe do erro: a mensagem do banco pode trazer o conteúdo da linha.
        Log::warning('whatsmeow.segredo.leitura_falhou', ['onde' => $onde, 'business_id' => $businessId, 'erro' => $e::class]);
    }
}
