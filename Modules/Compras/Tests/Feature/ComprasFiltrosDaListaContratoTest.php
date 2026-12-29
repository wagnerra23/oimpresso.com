<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Compras\Http\Requests\ListarComprasRequest;
use Modules\Compras\Services\ComprasService;

/**
 * UC-CMP-18: os filtros do cockpit (filial, fornecedor, etapa, pagamento, De, Até) valem na lista
 * inteira e no rodapé.
 *
 * Cada filtro é conferido por dois caminhos: a conta feita à mão sobre a fixture, e a soma das linhas
 * que a própria lista devolve. Os filtros entram como vêm da URL, pelo `ListarComprasRequest`.
 *
 * Tenant fictício 98 × 99 (ADR 0358). Toda consulta leva a busca pela referência sorteada, para não
 * contar o que outro teste deixou no tenant.
 *
 * @see memory/requisitos/Compras/SDD-tela-cockpit-compras-v1.0.md §6 CU-COM-01 item 4
 * @see resources/js/Pages/Compras/Index.casos.md — UC-CMP-18
 * @covers-uc UC-CMP-18
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Exige o schema MySQL do UltimatePOS (lane compras-pest).');
    }

    $this->biz = (int) $this->seededTenant()->id;
    $this->user = $this->usuarioComPermissoes(['compras.view', 'access_all_locations']);
    $this->actingAs($this->user);

    $datas = ['created_at' => now(), 'updated_at' => now()];
    $scheme = DB::table('invoice_schemes')->value('id')
        ?? DB::table('invoice_schemes')->insertGetId(['business_id' => $this->biz, 'name' => 'CI Scheme filtros', 'scheme_type' => 'blank'] + $datas);
    $layout = DB::table('invoice_layouts')->value('id')
        ?? DB::table('invoice_layouts')->insertGetId(['business_id' => $this->biz, 'name' => 'CI Layout filtros'] + $datas);
    $loja = fn (int $biz, string $nome) => DB::table('business_locations')->insertGetId([
        'business_id' => $biz, 'name' => $nome, 'location_id' => 'LF'.substr(uniqid(), -6),
        'country' => 'BR', 'state' => 'SC', 'city' => 'Teste', 'zip_code' => '0000000',
        'invoice_scheme_id' => $scheme, 'invoice_layout_id' => $layout, 'is_active' => 1,
    ] + $datas);
    $fornecedor = fn (int $biz, string $nome) => DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'supplier', 'name' => $nome, 'supplier_business_name' => '',
        'contact_id' => 'CF-'.Str::random(10), 'mobile' => '', 'created_by' => $this->user->id,
    ] + $datas);

    $this->centro = $loja($this->biz, 'Centro');
    $this->praia = $loja($this->biz, 'Praia');
    $this->lojaAlheia = $loja(99, 'Alheia');
    $this->malhas = $fornecedor($this->biz, 'Malhas de teste');
    $this->tintas = $fornecedor($this->biz, 'Tintas de teste');
    $this->fornecedorAlheio = $fornecedor(99, 'Alheio de teste');

    $this->ref = 'FILT'.implode('', array_map(fn () => chr(random_int(65, 90)), range(1, 12)));
    $compra = function (int $loja, int $contato, string $status, string $pagamento, float $total, string $data, float $pago = 0, bool $prazo30 = false) use ($datas): int {
        $id = DB::table('transactions')->insertGetId([
            'business_id' => $this->biz, 'location_id' => $loja, 'type' => 'purchase', 'status' => $status,
            'payment_status' => $pagamento, 'contact_id' => $contato, 'transaction_date' => $data,
            'pay_term_number' => $prazo30 ? 30 : null, 'pay_term_type' => $prazo30 ? 'days' : null,
            'ref_no' => $this->ref.'-'.$total, 'final_total' => $total, 'total_before_tax' => $total,
            'created_by' => $this->user->id, 'essentials_duration' => 0,
        ] + $datas);
        if ($pago > 0) {
            DB::table('transaction_payments')->insert([
                'business_id' => $this->biz, 'transaction_id' => $id, 'amount' => $pago, 'is_return' => 0,
                'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->user->id,
            ] + $datas);
        }

        return $id;
    };

    $hoje = now()->format('Y-m-d H:i:s');
    $this->a = $compra($this->centro, $this->malhas, 'received', 'due', 300, '2026-03-10 09:00:00', 0, true); // venceu em abril
    $this->b = $compra($this->centro, $this->tintas, 'ordered', 'partial', 200, '2026-03-20 23:30:00', 50);
    $this->c = $compra($this->praia, $this->malhas, 'received', 'paid', 500, '2026-04-05 00:00:00', 500, true);
    $this->d = $compra($this->praia, $this->malhas, 'draft', 'due', 700, $hoje, 0, true); // vence daqui a 30 dias

    // [ids da lista, total da lista, rodapé] para os filtros de uma URL.
    $this->filtrar = function (array $url): array {
        $filtros = ListarComprasRequest::create('/compras', 'GET', ['q' => $this->ref] + $url)->filtros();
        $svc = app(ComprasService::class);
        $linhas = $svc->listarCompras($this->biz, $filtros)->get();
        $rodape = $svc->calcularSummary($this->biz, $filtros);

        return [
            $linhas->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            round((float) $linhas->sum('final_total'), 2),
            array_map(fn ($v) => round((float) $v, 2), [$rodape['total'], $rodape['pago'], $rodape['a_pagar']]),
        ];
    };
});

it('UC-CMP-18 · cada filtro escolhe as mesmas compras na lista e no rodapé', function () {
    [$a, $b, $c, $d] = [$this->a, $this->b, $this->c, $this->d];
    // À mão: a 300 em aberto e vencida · b 200 com 50 pagos · c 500 paga · d 700 em aberto, a vencer.
    // Filtros da URL => [compras, total, pago, a pagar]
    $casos = [
        'sem filtro' => [[], [$a, $b, $c, $d], 1700.0, 550.0, 1150.0],
        'filial Centro' => [['location_id' => $this->centro], [$a, $b], 500.0, 50.0, 450.0],
        'filial Praia' => [['location_id' => $this->praia], [$c, $d], 1200.0, 500.0, 700.0],
        'fornecedor' => [['supplier_id' => $this->malhas], [$a, $c, $d], 1500.0, 500.0, 1000.0],
        'etapa' => [['stage' => 'received'], [$a, $c], 800.0, 500.0, 300.0],
        'pago' => [['payment_status' => 'paid'], [$c], 500.0, 500.0, 0.0],
        'em aberto' => [['payment_status' => 'due'], [$a, $d], 1000.0, 0.0, 1000.0],
        'parcial' => [['payment_status' => 'partial'], [$b], 200.0, 50.0, 150.0],
        'vencido' => [['payment_status' => 'overdue'], [$a], 300.0, 0.0, 300.0],
        'só De' => [['start_date' => '2026-03-20'], [$b, $c, $d], 1400.0, 550.0, 850.0],
        'só Até, com o dia inteiro' => [['end_date' => '2026-03-20'], [$a, $b], 500.0, 50.0, 450.0],
        'De e Até' => [['start_date' => '2026-03-20', 'end_date' => '2026-04-05'], [$b, $c], 700.0, 550.0, 150.0],
        'juntos' => [['supplier_id' => $this->malhas, 'location_id' => $this->praia, 'payment_status' => 'due'], [$d], 700.0, 0.0, 700.0],
    ];

    foreach ($casos as $nome => [$url, $compras, $total, $pago, $aPagar]) {
        [$ids, $daLista, $rodape] = ($this->filtrar)($url);
        expect([$nome, $ids, $daLista, $rodape])->toBe([$nome, $compras, $total, [$total, $pago, $aPagar]]);
    }
});

it('UC-CMP-18 · a filial escolhida não abre a loja que o usuário não pode ver', function () {
    $restrito = $this->usuarioComPermissoes(['compras.view']);
    Spatie\Permission\Models\Permission::findOrCreate('location.'.$this->centro, 'web');
    $restrito->givePermissionTo('location.'.$this->centro); // direto no usuário, como `permitted_locations()` lê
    $this->actingAs($restrito);

    // Controle: na loja dele, vê as duas compras.
    [$ids, , $rodape] = ($this->filtrar)(['location_id' => $this->centro]);
    expect($ids)->toBe([$this->a, $this->b])->and($rodape[0])->toBe(500.0);

    [$ids, , $rodape] = ($this->filtrar)(['location_id' => $this->praia]);
    expect($ids)->toBe([])->and($rodape)->toBe([0.0, 0.0, 0.0]);

    $filiais = array_column(app(ComprasService::class)->opcoesDosFiltros($this->biz)['filiais'], 'id');
    expect($filiais)->toBe([$this->centro]);
});

it('UC-CMP-18 · as opções são só as da empresa', function () {
    $opcoes = app(ComprasService::class)->opcoesDosFiltros($this->biz);
    $filiais = array_column($opcoes['filiais'], 'id');
    $fornecedores = array_column($opcoes['fornecedores'], 'id');

    expect(array_intersect([$this->centro, $this->praia, $this->lojaAlheia], $filiais))->toBe([$this->centro, $this->praia])
        ->and(array_intersect([$this->malhas, $this->tintas, $this->fornecedorAlheio], $fornecedores))->toBe([$this->malhas, $this->tintas]);
});

it('UC-CMP-18 · a validação aceita o que a tela manda e recusa o resto', function () {
    $regras = (new ListarComprasRequest)->rules();
    $passa = fn (array $url) => Validator::make($url, $regras)->passes();

    foreach (['paid', 'due', 'partial', 'overdue'] as $pagamento) {
        expect($passa(['payment_status' => $pagamento]))->toBeTrue();
    }
    expect($passa(['location_id' => '3', 'supplier_id' => '7', 'start_date' => '2026-03-20']))->toBeTrue()
        ->and($passa(['payment_status' => 'qualquer']))->toBeFalse()
        ->and($passa(['supplier_id' => 'abc']))->toBeFalse()
        ->and($passa(['end_date' => '20/03/2026']))->toBeFalse();
});
