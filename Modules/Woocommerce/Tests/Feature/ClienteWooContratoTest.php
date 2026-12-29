<?php

declare(strict_types=1);

use Automattic\WooCommerce\HttpClient\HttpClientException;
use Automattic\WooCommerce\HttpClient\Request;
use Automattic\WooCommerce\HttpClient\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Woocommerce\Exceptions\WooCommerceError;
use Modules\Woocommerce\Utils\ClienteWoo;
use Modules\Woocommerce\Utils\WoocommerceUtil;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Cliente da API da loja (lote 2.1 da auditoria 2026-12-22).
 *
 * O ClienteWoo é o Client da Automattic com nova tentativa. A rede não entra aqui: o `http` do
 * cliente (propriedade pública do Client) é trocado por um falso que responde, em ordem, o que
 * cada caso manda, e conta as chamadas. O sleep é trocado por um que só anota a espera.
 */

/** HttpClientException como o Client lança: código = status HTTP (0 em erro de rede). */
function wooCliErro(int $codigo, array $cabecalhos = []): HttpClientException
{
    return new HttpClientException('Error: falha [teste]', $codigo, new Request(), new Response($codigo, $cabecalhos, '{}'));
}

/**
 * Cliente com o http falso. $respostas: na ordem das chamadas, um valor devolvido ou uma exceção lançada.
 *
 * @return array{0: ClienteWoo, 1: object, 2: ArrayObject<int, int>}
 */
function wooCliFalso(array $respostas): array
{
    $cliente = new ClienteWoo('https://loja-98.example', 'ck_teste', 'cs_teste', ['wp_api' => true, 'version' => 'wc/v2']);
    $http = new class($respostas)
    {
        public int $chamadas = 0;

        public function __construct(private array $respostas) {}

        public function request($endpoint, $method, $data = [], $parameters = [])
        {
            $r = $this->respostas[$this->chamadas++] ?? throw new \LogicException('chamada a mais');
            if ($r instanceof \Throwable) {
                throw $r;
            }

            return $r;
        }
    };
    $esperas = new ArrayObject;
    $cliente->http = $http;
    $cliente->dormir = function (int $s) use ($esperas): void {
        $esperas[] = $s;
    };

    return [$cliente, $http, $esperas];
}

test('429 é repetido e a terceira tentativa responde', function () {
    [$cliente, $http, $esperas] = wooCliFalso([wooCliErro(429), wooCliErro(429), ['ok']]);

    expect($cliente->get('orders'))->toBe(['ok']);
    expect($http->chamadas)->toBe(3);
    // Espera crescente: 1 s e depois 2 s.
    expect($esperas->getArrayCopy())->toBe([1, 2]);
});

test('429 respeita o Retry-After da loja, com teto', function () {
    [$cliente, , $esperas] = wooCliFalso([wooCliErro(429, ['retry-after' => '7']), wooCliErro(429, ['Retry-After' => '600']), ['ok']]);

    $cliente->get('orders');

    expect($esperas->getArrayCopy())->toBe([7, ClienteWoo::ESPERA_MAXIMA]);
});

test('5xx e erro de rede são repetidos em GET e PUT', function (string $metodo) {
    [$cliente, $http] = wooCliFalso([wooCliErro(503), wooCliErro(0), ['ok']]);

    $resposta = $metodo === 'get' ? $cliente->get('orders') : $cliente->put('products/1', ['stock_quantity' => 1]);

    expect($resposta)->toBe(['ok']);
    expect($http->chamadas)->toBe(3);
})->with(['get', 'put']);

test('POST com 5xx não é repetido (o lote pode ter sido gravado pela metade)', function () {
    [$cliente, $http] = wooCliFalso([wooCliErro(500), ['não devia chegar aqui']]);

    expect(fn () => $cliente->post('products/batch', ['create' => []]))->toThrow(HttpClientException::class);
    expect($http->chamadas)->toBe(1);
});

test('POST com 429 é repetido (a loja recusou antes de processar)', function () {
    [$cliente, $http] = wooCliFalso([wooCliErro(429), ['ok']]);

    expect($cliente->post('products/batch', ['create' => []]))->toBe(['ok']);
    expect($http->chamadas)->toBe(2);
});

test('erro 4xx que não é 429 sobe na primeira tentativa', function () {
    [$cliente, $http, $esperas] = wooCliFalso([wooCliErro(401), ['não devia chegar aqui']]);

    expect(fn () => $cliente->get('orders'))->toThrow(HttpClientException::class);
    expect($http->chamadas)->toBe(1);
    expect($esperas->getArrayCopy())->toBe([]);
});

test('esgotadas as tentativas, o erro original sobe', function () {
    [$cliente, $http] = wooCliFalso([wooCliErro(503), wooCliErro(503), wooCliErro(503), ['não devia chegar aqui']]);

    try {
        $cliente->get('orders');
        $this->fail('devia ter lançado');
    } catch (HttpClientException $e) {
        expect($e->getCode())->toBe(503);
    }
    expect($http->chamadas)->toBe(ClienteWoo::TENTATIVAS);
});

test('o cliente do util verifica o SSL e tem tempo limite em segundos', function () {
    $b98 = (int) $this->seededTenant()->id;
    DB::table('business')->where('id', $b98)->update(['woocommerce_api_settings' => json_encode([
        'woocommerce_app_url' => 'https://loja-98.example', 'woocommerce_consumer_key' => 'ck_teste', 'woocommerce_consumer_secret' => 'cs_teste',
    ])]);

    $cliente = app(WoocommerceUtil::class)->woo_client($b98);
    $opcoes = (fn () => $this->options)->call($cliente->http);

    expect($cliente)->toBeInstanceOf(ClienteWoo::class);
    expect($opcoes->verifySsl())->toBeTrue();
    expect($opcoes->getTimeout())->toBe(WoocommerceUtil::TEMPO_LIMITE_API);
    expect(WoocommerceUtil::TEMPO_LIMITE_API)->toBeLessThanOrEqual(60);
});

test('getAllResponse lança quando a loja falha, em vez de devolver lista vazia', function () {
    $loja = new class
    {
        public function get(string $endpoint, array $params = []): array
        {
            throw wooCliErro(503);
        }
    };
    $util = Mockery::mock(WoocommerceUtil::class)->makePartial();
    $util->shouldReceive('woo_client')->andReturn($loja);

    expect(fn () => $util->getAllResponse(98, 'taxes'))->toThrow(WooCommerceError::class);
    expect(fn () => $util->getTaxRates(98))->toThrow(WooCommerceError::class);
});

test('getAllResponse junta as páginas até a loja devolver página vazia', function () {
    $loja = new class
    {
        public function get(string $endpoint, array $params = []): array
        {
            return [1 => ['a', 'b'], 2 => ['c']][$params['page']] ?? [];
        }
    };
    $util = Mockery::mock(WoocommerceUtil::class)->makePartial();
    $util->shouldReceive('woo_client')->andReturn($loja);

    expect($util->getAllResponse(98, 'taxes'))->toBe(['a', 'b', 'c']);
});
