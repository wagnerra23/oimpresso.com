<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * UC-VLOJ-797: duas pessoas excluem o mesmo recebimento feito com o crédito da cliente, em processos e conexões MySQL de verdade,
 * como em CupomEValeDoisCaixasTest. Sem DatabaseTransactions: o que o teste cria sai no afterEach.
 *
 * CONTA À MÃO: a cliente usou 50,00 de crédito e ficou com 0. Excluído, volta a 50,00, e não a 100,00.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema da aplicação.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->ultimoRegistro = (int) DB::table('activity_log')->max('id');
    $this->loja = EstoqueFixture::locationId($this->biz, '-CORRIDA-'.uniqid());
    $this->pessoas = [$this->usuarioComPermissoes(['access_all_locations', 'sell.view', 'direct_sell.view', 'delete_sell_payment'], $empresa),
        $this->usuarioComPermissoes(['access_all_locations', 'sell.view', 'direct_sell.view', 'delete_sell_payment'], $empresa)];
    $this->cliente = Lojas::contato($this->biz, (int) $this->pessoas[0]->id, 'customer');
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 0]);
    $this->venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'partial', 'contact_id' => $this->cliente,
        'invoice_no' => 'CORRIDA-'.uniqid(), 'transaction_date' => now(), 'total_before_tax' => 80, 'final_total' => 80, 'created_by' => $this->pessoas[0]->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->pagamento = (int) DB::table('transaction_payments')->insertGetId(['transaction_id' => $this->venda, 'business_id' => $this->biz, 'amount' => 50, 'method' => 'advance', 'is_return' => 0, 'paid_on' => now(),
        'payment_for' => $this->cliente, 'created_by' => $this->pessoas[0]->id, 'created_at' => now(), 'updated_at' => now()]);
});

afterEach(function () {
    if (! isset($this->pagamento)) {
        return;
    }
    if (DB::getSchemaBuilder()->hasTable('fin_titulos')) {
        $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_id', $this->venda)->pluck('id');
        DB::table('fin_titulo_baixas')->whereIn('titulo_id', $titulos)->delete();
        DB::table('fin_titulos')->whereIn('id', $titulos)->delete();
    }
    DB::table('transaction_payments')->where('transaction_id', $this->venda)->delete();
    DB::table('transactions')->where('id', $this->venda)->delete();
    DB::table('contacts')->where('id', $this->cliente)->delete();
    DB::table('activity_log')->where('id', '>', $this->ultimoRegistro)->where('business_id', $this->biz)->delete();
    DB::table('users')->whereIn('id', array_map(fn ($p) => $p->id, $this->pessoas))->delete();
    DB::table('business_locations')->where('id', $this->loja)->delete();
});

it('UC-VLOJ-797 · duas pessoas excluindo o mesmo crédito: a segunda é avisada e o saldo volta uma vez só', function () {
    $c = config('database.connections.'.config('database.default'));
    $trava = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $trava->beginTransaction();
    $trava->query("SELECT id FROM transactions WHERE id = {$this->venda} FOR UPDATE")->fetchAll();
    $esperando = fn (): int => (int) $trava->query("SELECT COUNT(*) FROM information_schema.innodb_trx t JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id
        WHERE t.trx_state = 'LOCK WAIT' AND p.db = DATABASE()")->fetchColumn();
    $processos = [];
    foreach ($this->pessoas as $i => $pessoa) {
        $processos[$i] = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'), json_encode(['user' => (int) $pessoa->id, 'uri' => '/payments/'.$this->pagamento, 'metodo' => 'DELETE', 'body' => [],
            'server' => ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json']], JSON_THROW_ON_ERROR)], base_path(), null, null, 120);
        $processos[$i]->start();
        for ($t = 0; $t < 300 && $esperando() <= $i && $processos[$i]->isRunning(); $t++) {
            usleep(100_000);
        }
        expect($esperando())->toBe($i + 1, "a pessoa {$i} não chegou à fila: ".$processos[$i]->getOutput().$processos[$i]->getErrorOutput());
    }
    $trava->rollBack();
    $respostas = array_map(function (Process $p): array {
        $p->wait();
        preg_match('/^@@(.+)$/m', $p->getOutput(), $m);

        return json_decode($m[1] ?? '{}', true)['corpo'] ?? [];
    }, $processos);

    $msgs = array_column($respostas, 'msg');
    expect(array_sum(array_map(fn (array $r) => (int) ($r['success'] ?? 0), $respostas)))->toBe(1, json_encode($respostas))
        ->and($msgs)->toContain('Este recebimento já tinha sido excluído.')
        ->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(50.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', $this->venda)->count())->toBe(0);
});
