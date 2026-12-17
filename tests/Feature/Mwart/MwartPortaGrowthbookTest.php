<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\Support\Mwart;
use Illuminate\Http\Request;

/**
 * Porta GrowthBook por empresa no `App\Support\Mwart` ([W] 2026-12-17, "pode ligar as telas
 * do React"): liga a lista de Pedido de venda por empresa com `flag:set`, sem editar o `.env`
 * de produção. A porta antiga (env + allowlist `_BIZ`) segue intacta; `?classico=1` abre o
 * Blade enquanto a tela está em canary.
 *
 * Sem banco: o FeatureFlagService é um dublê que responde por business_id.
 * Tenants fictícios 98 (dono) e 99 (adversário) — ADR 0358.
 */
uses(Tests\TestCase::class);

function mwartFlagsSoPara(string $flag, array $bizIds): object
{
    $dubleh = new class($flag, $bizIds) extends FeatureFlagService {
        public array $perguntas = [];

        public function __construct(private string $flagAlvo, private array $bizIds) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            $this->perguntas[] = [$flag, $attrs['business_id'] ?? null];

            return $flag === $this->flagAlvo && in_array($attrs['business_id'] ?? null, $this->bizIds, true);
        }
    };
    app()->instance(FeatureFlagService::class, $dubleh);

    return $dubleh;
}

function mwartGet(string $url, array $headers = []): void
{
    $request = Request::create($url, 'GET');
    foreach ($headers as $nome => $valor) {
        $request->headers->set($nome, $valor);
    }
    app()->instance('request', $request);
}

beforeEach(function () {
    config(['mwart.vendas_sales_order_index' => ['enabled' => false, 'business_ids' => []]]);
});

it('porta antiga: env ligada com allowlist liga só a empresa listada, sem perguntar ao GrowthBook', function () {
    config(['mwart.vendas_sales_order_index' => ['enabled' => true, 'business_ids' => [98]]]);
    $flags = mwartFlagsSoPara('nenhuma', []);

    expect(Mwart::ativo('vendas_sales_order_index', 98))->toBeTrue();
    expect($flags->perguntas)->toBe([]);
});

it('porta nova: a regra GrowthBook por empresa liga só a empresa da regra', function () {
    $flags = mwartFlagsSoPara('useV2VendasPedidoVenda', [98]);

    expect(Mwart::ativo('vendas_sales_order_index', 98))->toBeTrue();
    expect(Mwart::ativo('vendas_sales_order_index', 99))->toBeFalse();
    expect($flags->perguntas)->toBe([
        ['useV2VendasPedidoVenda', 98],
        ['useV2VendasPedidoVenda', 99],
    ]);
});

it('tela sem flag mapeada e business_id inválido não consultam o GrowthBook', function () {
    $flags = mwartFlagsSoPara('useV2VendasPedidoVenda', [0, 98]);

    expect(Mwart::ativo('vendas_discount_index', 98))->toBeFalse();
    expect(Mwart::ativo('vendas_sales_order_index', 0))->toBeFalse();
    expect($flags->perguntas)->toBe([]);
    expect(Mwart::flagDaTela('vendas_discount_index'))->toBeNull();
});

it('GET comum: ligada pela porta nova abre o React; com ?classico=1 abre o Blade', function () {
    mwartFlagsSoPara('useV2VendasPedidoVenda', [98]);

    mwartGet('/sales-order');
    expect(Mwart::telaReact('vendas_sales_order_index', 98))->toBeTrue();
    expect(Mwart::telaReact('vendas_sales_order_index', 99))->toBeFalse();

    mwartGet('/sales-order?classico=1');
    expect(Mwart::telaReact('vendas_sales_order_index', 98))->toBeFalse();
});

it('?classico=1 não muda telas de Vendas sem a porta nova, e X-Inertia segue React', function () {
    config(['mwart.vendas_discount_index' => ['enabled' => true, 'business_ids' => []]]);
    mwartFlagsSoPara('nenhuma', []);

    mwartGet('/discount?classico=1');
    expect(Mwart::telaReact('vendas_discount_index', 98))->toBeTrue();

    mwartGet('/sales-order?classico=1', ['X-Inertia' => 'true']);
    expect(Mwart::telaReact('vendas_sales_order_index', 98))->toBeTrue();
});
