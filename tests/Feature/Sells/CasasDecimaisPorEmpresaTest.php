<?php

declare(strict_types=1);
// Cobre UC-V425 (Sells/CreateV3.casos.md).

use App\Business;
use App\Http\Controllers\SellsV3Controller;
use App\Support\BR\CasasDecimais;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\ProdutoFiscalContext;
use Modules\NfeBrasil\Services\Tributacao\TributoCalculado;

/**
 * UC-V425 · Casas decimais por empresa: quantidade (`quantity_precision`, 0 a 4) e preço unitário
 * (`unit_price_precision`, 2 a 10, novo). O banco guarda até 4 e 10 casas (UC-V424); o ajuste decide
 * o que se digita, o que se mostra e o que sai na nota. Totais seguem com 2 casas.
 *
 * Leiaute NF-e 4.00 (tiposBasico_v4.00.xsd): qCom TDec_1104v (0–4), vUnCom TDec_1110v (0–10),
 * vProd/vNF TDec_1302 (2). Rejeição 629 (NT 2011.004): round(qCom × vUnCom, 2) = vProd ± 0,01 —
 * por isso a nota nunca corta casas que o valor gravado tem.
 *
 * Prova por dois caminhos: este Pest e o vitest `tests/js/casas-decimais-empresa.test.ts`.
 * Tenant de teste 98 (ADR 0358).
 */
uses(DatabaseTransactions::class);

function casasMotorFake(): MotorTributarioService
{
    return new class extends MotorTributarioService {
        public function __construct() {}

        public function calcular(ProdutoFiscalContext $produto, int $businessId, string $ufOrigem, string $ufDestino): TributoCalculado
        {
            return new TributoCalculado(
                cfop: '5102', csosn: null, cst: '00',
                aliquota_icms: 0.18, aliquota_pis: 0.0165, aliquota_cofins: 0.076, aliquota_ipi: 0.0,
                valor_icms: round($produto->valor * 0.18, 2),
                valor_pis: round($produto->valor * 0.0165, 2),
                valor_cofins: round($produto->valor * 0.076, 2),
                valor_ipi: 0.0,
                nivel_usado: 2,
                regra_id: null,
            );
        }
    };
}

function casasItensDaNota(float $qtd, float $vun, ?int $casasUnitario, ?int $casasQuantidade): array
{
    $vprod = round($qtd * $vun, 2);

    return app(NfeService::class)->montarItensNfe(
        linhas: [[
            'sell_line_id' => 1, 'product_id' => 9001, 'cprod' => 'SKU1', 'xprod' => 'Produto 1',
            'ncm' => '49111090', 'unidade' => 'UN', 'quantidade' => $qtd, 'valor_unitario' => $vun,
        ]],
        valorNota: $vprod, frete: 0, ncmDefault: '49111090', motor: casasMotorFake(),
        businessId: 98, ufOrigem: 'SC', ufDestino: 'SC',
        casasUnitario: $casasUnitario, casasQuantidade: $casasQuantidade,
    )['dets'][0];
}

test('UC-V425 o ajuste do unitário vazio fica null (como antes) e fora de 2..10 vai para a borda', function () {
    expect(CasasDecimais::ajusteDoUnitario(null))->toBeNull();
    expect(CasasDecimais::ajusteDoUnitario(''))->toBeNull();
    expect(CasasDecimais::ajusteDoUnitario('abc'))->toBeNull();
    expect(CasasDecimais::ajusteDoUnitario('6'))->toBe(6);
    expect(CasasDecimais::ajusteDoUnitario(1))->toBe(2);
    expect(CasasDecimais::ajusteDoUnitario(15))->toBe(10);
});

test('UC-V425 casas usadas não contam zeros à direita nem ruído de float', function () {
    expect(CasasDecimais::casasUsadas(5, 10))->toBe(0);
    expect(CasasDecimais::casasUsadas('12.3456789012', 10))->toBe(10);
    expect(CasasDecimais::casasUsadas('12.3400000000', 10))->toBe(2);
    expect(CasasDecimais::casasUsadas(0.1 + 0.2, 10))->toBe(1);
    expect(CasasDecimais::casasUsadas(1.123456, 4))->toBe(4);
});

test('UC-V425 na nota: sem ajuste é como antes (unitário 10, quantidade 4)', function () {
    expect(CasasDecimais::doUnitarioNaNota(null, 12.5))->toBe(10);
    expect(CasasDecimais::daQuantidadeNaNota(null, 2))->toBe(4);

    $det = casasItensDaNota(2, 12.5, null, null);
    expect($det['dec_vun'])->toBe(10);
    expect($det['dec_q'])->toBe(4);
});

test('UC-V425 na nota: com ajuste sai nas casas dele e o total do item segue com 2', function () {
    $det = casasItensDaNota(2, 12.5, 4, 2);
    expect($det['dec_vun'])->toBe(4);
    expect($det['dec_q'])->toBe(2);
    expect($det['vprod'])->toBe(25.0);
});

test('UC-V425 na nota: o ajuste nunca corta casas que o valor gravado tem (rejeição 629)', function () {
    // 1000 × 1,23456 = 1234,56. Com o unitário cortado em 2 (1,23) a SEFAZ calcularia 1230,00 e recusaria.
    $det = casasItensDaNota(1000, 1.23456, 2, 0);
    expect($det['dec_vun'])->toBe(5);
    expect($det['dec_q'])->toBe(0);
    expect(round($det['qcom'] * round($det['vuncom'], $det['dec_vun']), 2))->toBe($det['vprod']);

    // Quantidade de m² com 3 casas numa empresa de 2: a nota leva as 3.
    $det = casasItensDaNota(1.125, 10, 2, 2);
    expect($det['dec_q'])->toBe(3);
    // Unitário de importação com 10 casas numa empresa de 4: a nota leva as 10.
    $det = casasItensDaNota(1, 12.3456789012, 4, 2);
    expect($det['dec_vun'])->toBe(10);
});

test('UC-V425 a venda V3 recebe as casas da empresa; unitário sem ajuste = 2, como sempre', function () {
    $semAjuste = SellsV3Controller::configDaVenda(new Business(['pos_settings' => '{}', 'quantity_precision' => 2]));
    expect($semAjuste['casas'])->toBe(['quantidade' => 2, 'unitario' => 2]);

    $comAjuste = SellsV3Controller::configDaVenda(new Business(['pos_settings' => '{}', 'quantity_precision' => 3, 'unit_price_precision' => 10]));
    expect($comAjuste['casas'])->toBe(['quantidade' => 3, 'unitario' => 10]);
});

test('UC-V425 UC-EMP-19 Configurações > Empresa mostra e grava o ajuste; vazio volta a null', function () {
    if (! Schema::hasTable('business') || ! Schema::hasColumn('business', 'unit_price_precision')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $business = $this->seededTenant();
    $user = $this->usuarioComPermissoes(['business_settings.access'], $business);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->actingAs($user);
    session(['user.business_id' => $business->id, 'user.id' => $user->id, 'business.id' => $business->id,
        'business.date_format' => 'd/m/Y', 'business.enabled_modules' => []]);
    session(['currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    config(['feature-flags.forced_on' => 'useV2ConfiguracoesEmpresa']);
    DB::table('business')->where('id', $business->id)->update(['unit_price_precision' => null, 'date_format' => 'd/m/Y']);

    $corpo = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/business/settings')->json('props.corpo');
    expect($corpo)->toHaveKey('unit_price_precision');
    expect($corpo['unit_price_precision'])->toBeNull();

    // O que o objectToFormData do Inertia manda: escalar em texto, null vira "", vazio some.
    $formData = function (array $v) use (&$formData): array {
        $saida = [];
        foreach ($v as $k => $x) {
            if (is_array($x)) {
                $x = $formData($x);
                if ($x === []) {
                    continue;
                }
            } else {
                $x = is_bool($x) ? ($x ? '1' : '0') : ($x === null ? '' : (string) $x);
            }
            $saida[$k] = $x;
        }

        return $saida;
    };

    $corpo['unit_price_precision'] = '10';
    $this->post('/business/update', $formData($corpo))->assertSessionHas('status.success', 1);
    expect((int) DB::table('business')->where('id', $business->id)->value('unit_price_precision'))->toBe(10);

    $corpo['unit_price_precision'] = null;
    $this->post('/business/update', $formData($corpo))->assertSessionHas('status.success', 1);
    expect(DB::table('business')->where('id', $business->id)->value('unit_price_precision'))->toBeNull();
});
