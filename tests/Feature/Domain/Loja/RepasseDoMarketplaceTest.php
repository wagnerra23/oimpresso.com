<?php

declare(strict_types=1);
// Cobre UC-VLOJ-562 a 565 (caso M36: conferir o repasse do marketplace pelo extrato).

use App\Services\Loja\LerTabela;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO. Combinado: 12% + R$ 6,00 por pedido, prazo de 30 dias. Seis pedidos no canal:
 *   A 160,00  extrato 160,00 − 25,20 − 10,00 = 124,80        12% de 160 = 19,20 + 6 = 25,20    pago certo
 *   B 100,00  extrato 100,00 − 21,00 −  0,00 =  79,00        12% = 12 + 6 = 18,00              cobraram 3,00 a mais
 *   C  80,00  sem linha, vendido há 45 dias                                                    não pago
 *   D  50,00  sem linha, vendido há 5 dias                                                     no prazo
 *   E  90,00  linha de 90,00 e estorno de −90,00: soma 0,00                                    devolvido
 *   F 120,00  extrato 100,00 (faltaram 20,00)                                                  valor diferente
 *   Z          no extrato, sem pedido aqui                                                     sem venda
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'repasse_do_marketplace', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-REP-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-REP-O-'.uniqid());
    $this->dona = Lojas::daLoja($this->usuarioComPermissoes(['purchase_n_sell_report.view'], $this->empresa), [$this->loja]);
    $this->ml = (int) DB::table('mkt_marketplaces')->where('slug', 'mercado_livre')->value('id');
    $this->conta = fn (int $biz, int $loja) => (int) DB::table('mkt_account_credentials')->insertGetId(['business_id' => $biz, 'marketplace_id' => $this->ml, 'seller_id_external' => 'S'.random_int(1000, 999999), 'location_id' => $loja, 'created_at' => now(), 'updated_at' => now()]);
    $this->id = fn (string $x) => "2000{$this->biz}00{$x}";
    $this->pedido = fn (int $biz, int $conta, string $n, float $total, int $dias) => DB::table('mkt_orders')->insert(['business_id' => $biz, 'account_id' => $conta, 'marketplace_id' => $this->ml, 'order_id_external' => $n,
        'status_external' => 'paid', 'total_amount' => $total, 'date_created_external' => now()->subDays($dias), 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->conta)($this->biz, $this->loja);
    foreach (['A' => [160, 40], 'B' => [100, 40], 'C' => [80, 45], 'D' => [50, 5], 'E' => [90, 40], 'F' => [120, 40]] as $n => [$v, $d]) {
        ($this->pedido)($this->biz, $c, ($this->id)($n), $v, $d);
    }
    $hoje = now()->format('d/m/Y');
    $l = fn (string $n, string $b, string $com, string $f, string $liq) => ($this->id)($n).";{$b};{$com};{$f};{$liq};{$hoje}";
    $this->csv = implode("\n", ['Relatório de repasses;;;;;', 'Período: último mês;;;;;', 'Nº do pedido;Valor da venda;Tarifa cobrada;Frete;Valor líquido;Data', $l('A', 'R$ 160,00', '-25,20', '-10,00', '124,80'),
        $l('B', '100,00', '21,00', '0', '79,00'), $l('E', '90,00', '-16,80', '0', '73,20'), $l('E', '-90,00', '16,80', '0', '-73,20'), $l('F', '100,00', '-18,00', '0', '82,00'), $l('Z', '1.234,50', '-154,14', '0', '1.080,36'), ';2.000,00;;;1.500,00;']);
    $this->arquivo = fn (?string $t = null) => UploadedFile::fake()->createWithContent('extrato.csv', $t ?? $this->csv);
    $this->colunas = ['pedido' => 'Nº do pedido', 'bruto' => 'Valor da venda', 'comissao' => 'Tarifa cobrada', 'frete' => 'Frete', 'liquido' => 'Valor líquido', 'data' => 'Data'];
    $this->mandar = fn (string $rota, array $mais = []) => $this->post("/loja/repasses/{$rota}", $mais + ['canal' => 'mercado_livre', 'arquivo' => ($this->arquivo)()], ['Accept' => 'application/json']);
    $this->ver = function (string $q = ''): array {
        $props = [];
        $this->get('/loja/repasses?canal=mercado_livre&de='.now()->subDays(60)->toDateString().$q)->assertOk()->assertInertia(function ($p) use (&$props) {
            $props = $p->component('Loja/Repasses/Index')->toArray()['props'];
        });

        return $props;
    };
    Lojas::entrar($this, $this->dona);
});

it('UC-VLOJ-562 · lê o extrato pelas colunas que a pessoa aponta, guarda a escolha e não repete a mesma linha', function () {
    $lido = ($this->mandar)('ler')->assertOk();
    // Título na 3ª linha; "Tarifa cobrada" não tem nome conhecido: a pessoa aponta.
    expect($lido->json('linha'))->toBe(3)->and($lido->json('colunas'))->toEqual(array_diff_key($this->colunas, ['comissao' => 1]));
    expect($lido->json('exemplos.0'))->toHaveCount(6)->and($lido->json('exemplos.0.1'))->toBe('R$ 160,00');
    ($this->mandar)('importar', ['linha' => 3, 'colunas' => ['pedido' => 'Nº do pedido']])->assertStatus(422);
    $r = ($this->mandar)('importar', ['linha' => 3, 'colunas' => $this->colunas])->assertOk();
    expect([$r->json('novas'), $r->json('repetidas')])->toBe([6, 0])->and($r->json('recusadas.0.linha'))->toBe(10); // a linha do total
    $r = ($this->mandar)('importar', ['linha' => 3, 'colunas' => $this->colunas])->assertOk();
    expect([$r->json('novas'), $r->json('repetidas')])->toBe([0, 6])->and(DB::table('loja_repasses')->where('business_id', $this->biz)->count())->toBe(6);
    expect(($this->mandar)('ler')->json('colunas.comissao'))->toBe('Tarifa cobrada'); // guardada
    // Arquivo que não é planilha não vira erro de servidor.
    ($this->mandar)('ler', ['arquivo' => UploadedFile::fake()->createWithContent('x.xlsx', 'nada')])->assertStatus(422);
});

it('UC-VLOJ-563 · mostra pago, não pago, comissão diferente, valor diferente, devolvido e o que não tem venda, sem lançar dinheiro', function () {
    $dinheiro = fn () => [DB::table('transactions')->count(), DB::table('transaction_payments')->count(), DB::table('fin_titulos')->count()];
    $antes = $dinheiro();
    $this->postJson('/loja/repasses/combinado', ['canal' => 'mercado_livre', 'comissao_pct' => 12, 'comissao_fixa' => 6, 'prazo_dias' => 30])->assertOk();
    ($this->mandar)('importar', ['linha' => 3, 'colunas' => $this->colunas])->assertOk();
    $p = ($this->ver)();
    $por = array_column($p['linhas'], null, 'pedido');
    $s = fn (string $n) => $por[($this->id)($n)]['situacao'];
    expect(array_map($s, ['A', 'B', 'C', 'D', 'E', 'F']))->toBe(['pago', 'comissao', 'nao_pago', 'no_prazo', 'devolvido', 'valor'])
        ->and((float) $por[($this->id)('B')]['comissao_dif'])->toBe(3.0)->and((float) $por[($this->id)('F')]['diferenca'])->toBe(20.0)
        ->and((float) $por[($this->id)('E')]['liquido'])->toBe(0.0)->and(array_column($p['sem_venda'], 'pedido'))->toBe([($this->id)('Z')])
        // 124,80 + 79,00 + 0,00 + 82,00 = 285,80; comissão 25,20 + 21,00 + 0,00 + 18,00 = 64,20.
        ->and([(float) $p['totais']['liquido'], (float) $p['totais']['comissao'], (float) $p['totais']['vendido']])->toBe([285.8, 64.2, 600.0])
        // Segundo caminho: a soma do que está gravado, menos o pedido sem venda.
        ->and(round((float) DB::table('loja_repasses')->where('business_id', $this->biz)->where('pedido', '<>', ($this->id)('Z'))->sum('liquido'), 2))->toBe(285.8)
        ->and($dinheiro())->toBe($antes);
    expect(array_column(($this->ver)('&situacao=nao_pago')['linhas'], 'pedido'))->toBe([($this->id)('C')]);
});

it('UC-VLOJ-564 · coluna errada se desfaz: o extrato sai inteiro da conferência', function () {
    $id = (int) ($this->mandar)('importar', ['linha' => 3, 'colunas' => ['liquido' => 'Valor da venda', 'bruto' => 'Valor líquido'] + $this->colunas])->assertOk()->json('importacao');
    $this->postJson("/loja/repasses/importacoes/{$id}/desfazer")->assertOk();
    expect(DB::table('loja_repasses')->where('business_id', $this->biz)->count())->toBe(0)->and(($this->ver)()['importacoes'])->toBe([]);
    ($this->mandar)('importar', ['linha' => 3, 'colunas' => $this->colunas])->assertOk()->assertJsonPath('novas', 6);
});

it('UC-VLOJ-565 · [T0] pedido de outra loja não aparece, a vizinha não vê nem desfaz, e a chave desligada responde 404', function () {
    ($this->pedido)($this->biz, ($this->conta)($this->biz, $this->outra), ($this->id)('OUTRA'), 70, 40);
    $id = (int) ($this->mandar)('importar', ['linha' => 3, 'colunas' => $this->colunas])->json('importacao');
    expect(array_column(($this->ver)()['linhas'], 'pedido'))->not->toContain(($this->id)('OUTRA'))->toHaveCount(6);
    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'repasse_do_marketplace', true);
    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $vizinha));
    $p = ($this->ver)();
    expect([$p['linhas'], $p['sem_venda'], $p['importacoes']])->toBe([[], [], []]);
    $this->postJson("/loja/repasses/importacoes/{$id}/desfazer")->assertNotFound();
    Lojas::entrar($this, $this->dona);
    app(RegrasDaLoja::class)->definir($this->biz, 'repasse_do_marketplace', false);
    $this->get('/loja/repasses')->assertNotFound();
    ($this->mandar)('ler')->assertNotFound();
});

it('UC-VLOJ-562 · número e data como cada extrato escreve', function () {
    expect(array_map(LerTabela::numero(...), ['R$ 1.234,56', '1,234.56', '-12,5', '(12,50)', '1.234', '89.90', 7, 'abc', '', '12-3']))->toBe([1234.56, 1234.56, -12.5, -12.5, 1234.0, 89.9, 7.0, null, null, null])
        ->and(array_map(LerTabela::data(...), ['24/12/2026', '2026-12-24T10:05:00', 46380, '31/02/2026', 'x']))->toBe(['2026-12-24 00:00', '2026-12-24 10:05', '2026-12-24 00:00', null, null]);
});
