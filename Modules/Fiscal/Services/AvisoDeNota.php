<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\Connector\Services\WebhookSaida\UrlDestinoRecusada;
use Modules\Connector\Services\WebhookSaida\ValidadorUrlDestino;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NFSe\Models\NfseEmissao;
use Throwable;

/**
 * Avisa o sistema da empresa quando uma nota é autorizada, recusada ou cancelada. O envio, a assinatura, a trava de
 * endereço interno e a nova tentativa são do webhook de saída do Connector; aqui só se diz o que mudou. O aviso não leva
 * nome, documento nem valor: quem recebe busca a nota pela API, com o próprio token.
 */
final class AvisoDeNota
{
    private const SITUACOES = ['autorizada' => 'autorizada', 'emitida' => 'autorizada', 'cancelada' => 'cancelada', 'rejeitada' => 'recusada', 'denegada' => 'recusada', 'erro' => 'recusada'];

    public static function ligar(): void
    {
        NfeEmissao::saved(fn (NfeEmissao $n) => self::mudou($n, (string) $n->modelo === '65' ? 'nfce' : 'nfe'));
        if (class_exists(NfseEmissao::class)) {
            NfseEmissao::saved(fn (NfseEmissao $n) => self::mudou($n, 'nfse'));
        }
    }

    /** Nunca derruba a emissão: qualquer falha daqui vai para o log. */
    private static function mudou(Model $nota, string $tipo): void
    {
        $situacao = self::SITUACOES[(string) $nota->getAttribute('status')] ?? null;
        $negocio = (int) $nota->getAttribute('business_id');
        if ($situacao === null || ! ($nota->wasRecentlyCreated || $nota->wasChanged('status')) || ! empty(((array) $nota->getAttribute('metadata'))['teste'])) {
            return;
        }
        try {
            if (! class_exists(DisparadorWebhookSaida::class) || ! FuncoesDoFiscal::ligada($negocio, 'aviso_nota')) {
                return;
            }
            app(DisparadorWebhookSaida::class)->disparar($negocio, ($tipo === 'nfse' ? 'nfse.' : 'nota.') . $situacao, (int) $nota->getKey(), [
                'nota_id' => (int) $nota->getKey(), 'tipo' => $tipo, 'serie' => (string) $nota->getAttribute('serie'), 'numero' => (string) $nota->getAttribute('numero'),
                'situacao' => $situacao, 'venda_id' => $nota->getAttribute('transaction_id') === null ? null : (int) $nota->getAttribute('transaction_id'),
            ], umaVezPorRecurso: $situacao !== 'recusada');
        } catch (Throwable $e) {
            Log::warning('aviso de nota: não entrou na fila', ['business_id' => $negocio, 'nota_id' => (int) $nota->getKey(), 'erro' => class_basename($e)]);
        }
    }

    /** @return array{url:string,segredo:string} */
    public static function destino(int $businessId): array
    {
        $d = self::doFiscal($businessId);

        return ['url' => (string) ($d->url ?? ''), 'segredo' => (string) ($d->segredo ?? '')];
    }

    /** Grava para onde vai o aviso. Só mexe no destino do Fiscal: os outros da empresa ficam como estão. */
    public static function apontar(int $businessId, bool $ligado, string $url, int $quem): void
    {
        $atual = self::doFiscal($businessId);
        $url = trim($url);
        if (! $ligado) {
            $atual?->update(['ativo' => false]);

            return;
        }
        if ($url === '') {
            throw new InvalidArgumentException('Informe o endereço que recebe o aviso.');
        }
        if (! self::disponivel()) {
            throw new InvalidArgumentException('O aviso a outro sistema não está instalado aqui.');
        }
        if ($atual === null || $atual->url !== $url) {
            try {
                app(ValidadorUrlDestino::class)->validar($url);
            } catch (UrlDestinoRecusada $e) {
                throw new InvalidArgumentException($e->getMessage());
            }
        }
        if ($atual !== null) {
            $atual->update(['url' => $url, 'ativo' => true]);

            return;
        }
        WebhookDestino::create(['business_id' => $businessId, 'url' => $url, 'segredo' => Str::random(48), 'eventos' => DisparadorWebhookSaida::NOTAS, 'ativo' => true, 'created_by' => $quem]);
    }

    private static function doFiscal(int $businessId): ?WebhookDestino
    {
        return self::disponivel() ? WebhookDestino::where('business_id', $businessId)->orderBy('id')->get()->first(fn (WebhookDestino $d) => (array) $d->eventos === DisparadorWebhookSaida::NOTAS) : null;
    }

    private static function disponivel(): bool
    {
        return class_exists(WebhookDestino::class) && Schema::hasTable('connector_webhook_destinos');
    }
}
