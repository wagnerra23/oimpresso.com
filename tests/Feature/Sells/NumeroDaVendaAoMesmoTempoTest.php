<?php

declare(strict_types=1);

use App\Exceptions\VendaMudou;
use App\Support\GravacaoSimultanea;
use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\CorridaDeCaixas;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;
use Tests\Support\TelasJuntas;

/**
 * UC-VNUM-01 a 04: vendas fechadas no mesmo instante saem com números diferentes, em sequência e sem buraco, e nenhuma se perde.
 *
 * São processos de verdade, cada um com a sua conexão, então os dados precisam estar gravados: sem DatabaseTransactions, e
 * o `afterEach` apaga tudo o que o teste criou.
 *
 * @covers-us US-SELL-089
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane sells-pest).');
    }
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Precisa da extensão pcntl para abrir as telas ao mesmo tempo.');
    }
    $this->gravados = new DadosGravados();
    $this->biz = (int) $this->seededTenant()->id;
    $this->scheme = (int) DB::table('invoice_schemes')->insertGetId(['business_id' => $this->biz, 'name' => 'Simultâneas', 'scheme_type' => 'blank', 'number_type' => 'sequential',
        'prefix' => 'SIM', 'start_number' => 1, 'invoice_count' => 0, 'total_digits' => 5, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->local = EstoqueFixture::locationId($this->biz, '-NUM-'.uniqid());
    DB::table('business_locations')->where('id', $this->local)->update(['invoice_scheme_id' => $this->scheme]);
    $this->cliente = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Simultâneo', 'mobile' => '48900000000',
        'contact_id' => 'NUM'.uniqid(), 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->autor = (int) DB::table('business')->where('id', $this->biz)->value('owner_id');
    $this->vender = fn (): Transaction => app(TransactionUtil::class)->createSellTransaction($this->biz, ['location_id' => $this->local, 'status' => 'final',
        'contact_id' => $this->cliente, 'transaction_date' => now(), 'final_total' => 10, 'discount_amount' => 0], ['total_before_tax' => 10, 'tax' => 0], $this->autor, false);
    /** Como as telas: os contadores são lidos antes de abrir a gravação e são a primeira trava dela. */
    $this->naGravacao = function (callable $venda) {
        $util = app(TransactionUtil::class);
        $contadores = $util->contadoresDaVenda($this->biz, $this->local, 'final');
        DB::beginTransaction();
        $util->travarContadores($contadores);

        return $venda();
    };
    $this->numeros = fn (): array => DB::table('transactions')->where('location_id', $this->local)->where('type', 'sell')->orderBy('invoice_no')->pluck('invoice_no')->all();
});

afterEach(function () {
    isset($this->gravados) && $this->gravados->apagar();
});

// O MariaDB de produção (11.6.2 em diante) liga esta proteção sozinho; o MySQL 8 não a tem.
$protegido = fn (): bool => (DB::select("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")[0]->Value ?? 'OFF') === 'ON';

$sequencia = fn (int $ate): array => array_map(fn (int $n) => 'SIM'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), range(1, $ate));

it('UC-VNUM-01 · seis caixas fecham três vendas cada um ao mesmo tempo: dezoito números, em sequência', function (bool $emTransacao) use ($sequencia) {
    $erros = TelasJuntas::abrir(6, function () use ($emTransacao) {
        foreach (range(1, 3) as $venda) {
            if (! $emTransacao) {
                ($this->vender)();

                continue;
            }
            ($this->naGravacao)($this->vender);
            usleep(5000); // o resto da venda: linhas, pagamento e estoque
            DB::commit();
        }
    });

    expect($erros)->toBe([])->and(($this->numeros)())->toBe($sequencia(18))
        ->and((int) DB::table('invoice_schemes')->where('id', $this->scheme)->value('invoice_count'))->toBe(18);
})->with(['como no balcão, dentro da gravação da venda' => [true], 'chamada solta' => [false]]);

it('UC-VNUM-01 · venda que não fecha devolve o número, e não fica buraco', function () use ($sequencia) {
    $erros = TelasJuntas::abrir(6, function (int $caixa) {
        ($this->naGravacao)($this->vender);
        usleep(5000);
        $caixa % 2 === 0 ? DB::rollBack() : DB::commit();
    });

    expect($erros)->toBe([])->and(($this->numeros)())->toBe($sequencia(3));
});

it('UC-VNUM-01 · quem já tinha lido o contador antes não repete o número que saiu no meio', function () use ($sequencia, $protegido) {
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    DB::beginTransaction();
    expect((int) DB::table('invoice_schemes')->where('id', $this->scheme)->value('invoice_count'))->toBe(0);
    DB::connection('outra')->table('invoice_schemes')->where('id', $this->scheme)->increment('invoice_count');
    try {
        $numero = ($this->vender)()->invoice_no;
        DB::commit();
    } catch (QueryException $e) { // MariaDB 11.6.2 em diante: em vez de deixar passar, o banco recusa a leitura velha
        DB::rollBack();
        $numero = GravacaoSimultanea::mensagemDe($e);
    }
    DB::purge('outra');

    expect($numero)->toBe($protegido() ? GravacaoSimultanea::MENSAGEM : $sequencia(2)[1])
        ->and(($this->numeros)())->toBe($protegido() ? [] : [$sequencia(2)[1]]);
});

it('UC-VNUM-03 · três caixas gravam pela tela no mesmo instante: as três vendas entram, com número, estoque e pagamento certos', function () use ($sequencia) {
    $empresa = $this->seededTenant();
    $caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'direct_sell.access'], $empresa);
    $peca = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($peca, 0, $this->local, 10);
    $corrida = new CorridaDeCaixas();

    $deu = $corrida->juntos((int) $caixa->id, array_fill(0, 3, ['/pos', Lojas::venda($peca, 0, $this->local, $this->cliente)]),
        "SELECT id FROM invoice_schemes WHERE id = {$this->scheme}", emOrdem: true);

    expect(array_map(fn (array $r) => (int) ($r['status']['success'] ?? -1), $deu))->toBe([1, 1, 1], implode(' | ', $corrida->respostas));
    $vendas = DB::table('transactions')->where('location_id', $this->local)->where('type', 'sell')->pluck('id');
    expect(($this->numeros)())->toBe($sequencia(3))
        ->and(EstoqueFixture::currentStock($peca, 0, $this->local))->toBe(7.0, '10 − 3 vendidas')
        ->and((float) DB::table('transaction_payments')->whereIn('transaction_id', $vendas)->where('is_return', 0)->sum('amount'))->toBe(60.0, '3 × 20')
        ->and(DB::table('transaction_payments')->whereIn('transaction_id', $vendas)->where('is_return', 0)->distinct()->count('payment_ref_no'))->toBe(3);
});

it('UC-VNUM-04 · o mesmo orçamento convertido por duas pessoas juntas vira uma venda só', function (string $segunda) use ($sequencia) {
    $empresa = $this->seededTenant();
    $caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'sell.update', 'direct_sell.access'], $empresa);
    $peca = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($peca, 0, $this->local, 10);
    Lojas::entrar($this, $caixa);
    $this->post('/pos', Lojas::venda($peca, 0, $this->local, $this->cliente, 3, ['status' => 'quotation', 'payment' => []]));
    $orcamento = DB::table('transactions')->where('location_id', $this->local)->where('type', 'sell')->first(['id', 'status']);
    expect($orcamento?->status)->toBe('draft')->and(EstoqueFixture::currentStock($peca, 0, $this->local))->toBe(10.0);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $orcamento->id)->value('id');
    $converter = ["/sells/convert-to-draft/{$orcamento->id}", [], [], [], 'GET'];
    $editar = Lojas::venda($peca, 0, $this->local, $this->cliente, 3);
    $editar['products'][0]['transaction_sell_lines_id'] = $linha;
    $corrida = new CorridaDeCaixas();

    // As duas já leram o orçamento em aberto quando a venda é solta; a segunda espera a primeira.
    $deu = $corrida->juntos((int) $caixa->id, [$converter, $segunda === 'converter' ? $converter : ["/pos/{$orcamento->id}", $editar, [], [], 'PUT']],
        "SELECT id FROM transactions WHERE id = {$orcamento->id}", emOrdem: true);

    $vendido = (float) DB::table('transaction_sell_lines')->where('transaction_id', $orcamento->id)->sum('quantity');
    expect((int) ($deu[0]['status']['success'] ?? -1))->toBe(1, implode(' | ', $corrida->respostas))
        ->and($vendido)->toBe(3.0)
        ->and(EstoqueFixture::currentStock($peca, 0, $this->local))->toBe(7.0, '10 − 3, uma vez só: '.implode(' | ', $corrida->respostas))
        ->and((float) DB::table('purchase_lines')->where('variation_id', $peca->variations[0]['variation_id'])->sum('quantity_sold'))->toBe(3.0, 'pelos lotes')
        ->and(($this->numeros)())->toBe($sequencia(1))
        ->and((int) DB::table('invoice_schemes')->where('id', $this->scheme)->value('invoice_count'))->toBe(1);
    $segunda === 'converter' ? expect($deu[1]['http'])->toBe(409, $corrida->respostas[1])
        : expect((int) ($deu[1]['status']['success'] ?? -1))->toBe(0, $corrida->respostas[1])->and($deu[1]['status']['msg'])->toBe((new VendaMudou())->getMessage());
})->with(['as duas pelo botão Converter' => ['converter'], 'uma pelo botão, outra fechando pela edição' => ['editar']]);

it('UC-VNUM-03 · quem trava na ordem inversa causa impasse: a venda ainda não gravou nada, tenta de novo e entra', function () use ($sequencia) {
    $peca = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($peca, 0, $this->local, 10);
    $util = app(TransactionUtil::class);
    $contadores = $util->contadoresDaVenda($this->biz, $this->local, 'final');
    $saldos = (new ProductUtil())->saldosDoPedido([(int) $peca->variations[0]['variation_id']], [$this->local]);
    expect($saldos)->toHaveCount(1);
    $aviso = sys_get_temp_dir().'/impasse-'.uniqid();

    $erros = TelasJuntas::abrir(2, function (int $tela) use ($util, $contadores, $saldos, $aviso) {
        $espera = function (string $sinal) use ($aviso): void {
            for ($t = 0; $t < 200 && ! file_exists($aviso.$sinal); $t++) {
                usleep(50_000);
            }
            file_exists($aviso.$sinal) || throw new RuntimeException("a outra tela não chegou em {$sinal}");
        };
        if ($tela === 1) { // o recebimento: já gravou bastante, segura o saldo e só depois pede o contador
            DB::beginTransaction();
            foreach (range(1, 40) as $n) {
                DB::table('contacts')->insert(['business_id' => $this->biz, 'type' => 'customer', 'name' => "Impasse {$n}", 'mobile' => '0', 'contact_id' => 'IMP'.uniqid('', true), 'created_by' => $this->autor, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('variation_location_details')->where('id', $saldos[0])->lockForUpdate()->value('id');
            touch($aviso.'saldo');
            $espera('contador');
            usleep(300_000); // a venda já está esperando o saldo
            DB::table('invoice_schemes')->where('id', $this->scheme)->lockForUpdate()->value('id');
            DB::rollBack();

            return;
        }
        $espera('saldo');
        $vezes = 0;
        GravacaoSimultanea::abrir(function () use ($util, $contadores, $saldos, $aviso, &$vezes) {
            $vezes++;
            $util->travarContadores($contadores);
            touch($aviso.'contador');
            (new ProductUtil())->travarSaldosLidos($saldos);
        });
        ($this->vender)();
        DB::commit();
        $vezes === 2 || throw new RuntimeException("esperava duas tentativas, foram {$vezes}");
    });
    array_map('unlink', glob($aviso.'*') ?: []);

    expect($erros)->toBe([])->and(($this->numeros)())->toBe($sequencia(1));
});

it('UC-VNUM-03 · outro erro nas travas não repete e não deixa gravação aberta; dentro de outra gravação também não repete', function () {
    $impasse = fn () => new QueryException('mysql', 'select 1', [], new PDOException('SQLSTATE[40001]: Deadlock found when trying to get lock'));
    $tentar = function (Throwable $erro): int {
        $vezes = 0;
        try {
            GravacaoSimultanea::abrir(function () use (&$vezes, $erro) {
                $vezes++;
                throw $erro;
            });
        } catch (Throwable $e) {
            expect($e)->toBe($erro);
        }

        return $vezes;
    };

    expect($tentar(new RuntimeException('outro')))->toBe(1)->and(DB::transactionLevel())->toBe(0)
        ->and($tentar($impasse()))->toBe(3)->and(DB::transactionLevel())->toBe(0);
    DB::beginTransaction();
    expect($tentar($impasse()))->toBe(1);
    DB::rollBack(0);
});

it('UC-VNUM-03 · quem perde a vez no banco lê o que aconteceu e o que fazer; outro erro segue como era', function () {
    $erro = fn (string $m) => new QueryException('mysql', 'select 1', [], new PDOException($m));

    expect(GravacaoSimultanea::mensagemDe($erro("SQLSTATE[HY000]: General error: 1020 Record has changed since last read in table 'invoice_schemes'")))->toBe(GravacaoSimultanea::MENSAGEM)
        ->and(GravacaoSimultanea::mensagemDe(new RuntimeException('por fora', 0, $erro('SQLSTATE[40001]: Deadlock found when trying to get lock'))))->toBe(GravacaoSimultanea::MENSAGEM)
        ->and(GravacaoSimultanea::mensagemDe($erro("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'x'")))->toBeNull();
});

it('UC-VNUM-02 · o comando conta as repetidas por empresa, separa as que nasceram juntas e não grava nada', function () {
    $venda = fn (string $numero, string $quando, string $status = 'final', ?int $biz = null): int => (int) DB::table('transactions')->insertGetId(['business_id' => $biz ?? $this->biz, 'location_id' => $this->local,
        'type' => 'sell', 'status' => $status, 'contact_id' => $this->cliente, 'invoice_no' => $numero, 'transaction_date' => $quando, 'created_by' => $this->autor, 'created_at' => $quando, 'updated_at' => $quando]);
    $a = [$venda('REP1', '2026-12-01 10:00:00'), $venda('REP1', '2026-12-01 10:00:01')];
    $b = [$venda('REP2', '2026-12-01 10:00:00'), $venda('REP2', '2026-12-20 09:00:00'), $venda('REP2', '2026-12-20 09:00:02')];
    $c = [$venda('REP3', '2026-11-01 10:00:00'), $venda('REP3', '2026-11-05 10:00:00')];
    $venda('SO1', '2026-12-01 10:00:00');
    $venda('REP4', '2026-12-01 10:00:00');
    $venda('REP4', '2026-12-01 10:00:00', 'draft');
    $antes = DB::table('transactions')->orderBy('id')->get()->toJson();

    Artisan::call('sells:numeros-repetidos', ['--business' => [$this->biz], '--exemplos' => 2, '--json' => true]);
    $saida = json_decode(Artisan::output(), true);

    expect($saida['empresas'])->toHaveCount(1)->and($saida['empresas'][0])->toBe(['empresa' => $this->biz, 'numeros' => 3, 'vendas' => 7, 'juntas' => 2, 'ultima' => '2026-12-20 09:00:02',
        'exemplos' => [['numero' => 'REP3', 'vendas' => $c], ['numero' => 'REP2', 'vendas' => $b]]])
        ->and(DB::table('transactions')->orderBy('id')->get()->toJson())->toBe($antes);

    Artisan::call('sells:numeros-repetidos', ['--business' => [$this->biz], '--exemplos' => 5]);
    expect(Artisan::output())->toContain('REP1 ('.implode(', ', $a).')')->not->toContain('Cliente Simultâneo');
    Artisan::call('sells:numeros-repetidos', ['--business' => [99999999]]);
    expect(Artisan::output())->toContain('Nenhuma venda com número repetido');
});
