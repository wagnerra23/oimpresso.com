<?php

namespace Modules\Woocommerce\Utils;

use Automattic\WooCommerce\Client;
use Automattic\WooCommerce\HttpClient\HttpClientException;

/**
 * Cliente da API da loja com nova tentativa (lote 2.1 da auditoria 2026-12-22).
 *
 * O Client da Automattic faz uma chamada só: um 429 (limite de requisições) ou um 5xx passageiro
 * da loja virava falha do sync. Aqui a chamada é repetida com espera crescente:
 *
 * - 429: repete em qualquer método. A loja recusou antes de processar, então repetir não duplica.
 *   Se ela mandar `Retry-After`, espera esse tempo (até o teto).
 * - 5xx e erro de rede (código 0, inclui tempo esgotado): repete só GET, PUT, DELETE e OPTIONS.
 *   POST fica de fora: um lote de criação pode ter sido gravado pela metade, e repetir criaria
 *   produto ou categoria em dobro na loja.
 *
 * Esgotadas as tentativas, a exceção original sobe. Quem chama decide o que fazer com o erro.
 */
class ClienteWoo extends Client
{
    /** Tentativas no total, contando a primeira. */
    public const TENTATIVAS = 3;

    /** Espera base em segundos; dobra a cada nova tentativa (1 s, 2 s). */
    public const ESPERA_BASE = 1;

    /** Teto da espera em segundos, mesmo que a loja peça mais no Retry-After. */
    public const ESPERA_MAXIMA = 30;

    /** @var callable(int): void Troca o sleep nos testes. */
    public $dormir;

    public function __construct($url, $consumerKey, $consumerSecret, $options = [])
    {
        parent::__construct($url, $consumerKey, $consumerSecret, $options);
        $this->dormir = static function (int $segundos): void {
            sleep($segundos);
        };
    }

    public function post($endpoint, $data)
    {
        return $this->comNovaTentativa('POST', fn () => parent::post($endpoint, $data));
    }

    public function put($endpoint, $data)
    {
        return $this->comNovaTentativa('PUT', fn () => parent::put($endpoint, $data));
    }

    public function get($endpoint, $parameters = [])
    {
        return $this->comNovaTentativa('GET', fn () => parent::get($endpoint, $parameters));
    }

    public function delete($endpoint, $parameters = [])
    {
        return $this->comNovaTentativa('DELETE', fn () => parent::delete($endpoint, $parameters));
    }

    public function options($endpoint)
    {
        return $this->comNovaTentativa('OPTIONS', fn () => parent::options($endpoint));
    }

    /**
     * @param  callable(): mixed  $chamada
     * @return mixed
     */
    private function comNovaTentativa(string $metodo, callable $chamada)
    {
        for ($tentativa = 1; ; $tentativa++) {
            try {
                return $chamada();
            } catch (HttpClientException $e) {
                $codigo = (int) $e->getCode();
                if ($tentativa >= self::TENTATIVAS || ! self::repete($metodo, $codigo)) {
                    throw $e;
                }
                ($this->dormir)(self::espera($tentativa, $codigo === 429 ? self::retryAfter($e) : null));
            }
        }
    }

    private static function repete(string $metodo, int $codigo): bool
    {
        if ($codigo === 429) {
            return true;
        }

        return $metodo !== 'POST' && ($codigo === 0 || $codigo >= 500);
    }

    private static function espera(int $tentativa, ?int $retryAfter): int
    {
        $espera = $retryAfter ?? self::ESPERA_BASE * (2 ** ($tentativa - 1));

        return max(0, min($espera, self::ESPERA_MAXIMA));
    }

    /** Segundos do cabeçalho Retry-After, em qualquer caixa. Data HTTP é ignorada (fica a espera padrão). */
    private static function retryAfter(HttpClientException $e): ?int
    {
        foreach ((array) $e->getResponse()->getHeaders() as $nome => $valor) {
            if (strcasecmp((string) $nome, 'Retry-After') === 0 && ctype_digit(trim((string) $valor))) {
                return (int) trim((string) $valor);
            }
        }

        return null;
    }
}
