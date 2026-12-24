<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Dois caixas ao mesmo tempo com o mesmo cupom (último uso) e com o mesmo vale-presente, em processos e conexões MySQL de
 * verdade, como em UltimaPecaDoisCaixasTest. Sem DatabaseTransactions: o que o teste cria sai no afterEach.
 *
 * Esta conexão segura a linha do cupom ou do vale; os dois processos andam até a fila; só então a linha é solta.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema da aplicação.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->configAntes = DB::table('business')->where('id', $this->biz)->first(['common_settings']);
    $this->ultima = (int) DB::table('transactions')->max('id');
    $this->ultimoRegistro = (int) DB::table('activity_log')->max('id');
    $this->loja = EstoqueFixture::locationId($this->biz, '-CORRIDA-'.uniqid());
    $this->caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'direct_sell.access'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->caixa->id, 'customer');
    $this->grade = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($this->grade, 0, $this->loja, 10);
    app(RegrasDaLoja::class)->definir($this->biz, 'cupom', true);
    app(RegrasDaLoja::class)->definir($this->biz, 'vale_presente', true);

    /** Solta os dois pedidos juntos em cima da linha presa. @return list<string> a mensagem de cada um */
    $this->juntos = function (array $corpo, string $tabela, int $id): array {
        $c = config('database.connections.'.config('database.default'));
        $trava = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $trava->beginTransaction();
        $trava->query("SELECT id FROM {$tabela} WHERE id = {$id} FOR UPDATE")->fetchAll();
        $esperando = fn (): int => (int) $trava->query("SELECT COUNT(*) FROM information_schema.innodb_trx t JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id
            WHERE t.trx_state = 'LOCK WAIT' AND p.db = DATABASE()")->fetchColumn();
        $processos = [];
        foreach ([0, 1] as $i) {
            $processos[$i] = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'),
                json_encode(['user' => (int) $this->caixa->id, 'uri' => '/pos', 'body' => $corpo], JSON_THROW_ON_ERROR)], base_path(), null, null, 120);
            $processos[$i]->start();
            for ($t = 0; $t < 300 && $esperando() <= $i && $processos[$i]->isRunning(); $t++) {
                usleep(100_000);
            }
            expect($esperando())->toBe($i + 1, "o caixa {$i} não chegou à fila: ".$processos[$i]->getOutput().$processos[$i]->getErrorOutput());
        }
        $trava->rollBack();

        return array_map(function (Process $p): string {
            $p->wait();
            preg_match('/^@@(.+)$/m', $p->getOutput(), $m);
            $status = json_decode($m[1] ?? '{}', true)['status'] ?? [];

            return ($status['success'] ?? -1) == 1 ? 'gravou' : (string) ($status['msg'] ?? $p->getOutput().$p->getErrorOutput());
        }, $processos);
    };
});

afterEach(function () {
    if (! isset($this->ultima)) {
        return;
    }
    DB::table('business')->where('id', $this->biz)->update((array) $this->configAntes);
    $feitas = DB::table('transactions')->where('id', '>', $this->ultima)->where('location_id', $this->loja)->pluck('id');
    DB::table('sell_coupon_usos')->whereIn('transaction_id', $feitas)->delete();
    if (isset($this->cupom)) {
        DB::table('sell_coupons')->where('id', $this->cupom)->delete();
    }
    foreach (DB::table('vales_presente')->where('location_id', $this->loja)->get(['id', 'transaction_payment_id']) as $v) {
        DB::table('vales_presente')->where('id', $v->id)->delete();
        DB::table('transaction_payments')->where('id', $v->transaction_payment_id)->delete();
    }
    DB::table('app_idempotencia')->where('user_id', $this->caixa->id)->delete();
    if (isset($this->vale)) {
        DB::table('vales_presente')->where('id', $this->vale)->delete();
    }
    $vendidas = DB::table('transaction_sell_lines')->whereIn('transaction_id', $feitas)->pluck('id');
    DB::table('transaction_sell_lines_purchase_lines')->whereIn('sell_line_id', $vendidas)->delete();
    foreach (['transaction_sell_lines', 'purchase_lines', 'transaction_payments'] as $tabela) {
        DB::table($tabela)->whereIn('transaction_id', $feitas)->delete();
    }
    DB::table('activity_log')->where('subject_type', 'App\\Transaction')->whereIn('subject_id', $feitas)->delete();
    // Este arquivo grava de verdade: sem isto, o histórico das regras aparece para os testes seguintes (UC-VLOJ-450 e 453).
    DB::table('activity_log')->where('id', '>', $this->ultimoRegistro)->where('business_id', $this->biz)->delete();
    DB::table('transactions')->whereIn('id', $feitas)->delete();
    foreach (['variation_location_details', 'variations', 'product_variations'] as $tabela) {
        DB::table($tabela)->where('product_id', $this->grade->productId)->delete();
    }
    DB::table('products')->where('id', $this->grade->productId)->delete();
    DB::table('contacts')->where('id', $this->cliente)->delete();
    $papeis = DB::table('model_has_roles')->where('model_id', $this->caixa->id)->where('model_type', 'App\\User')->pluck('role_id');
    DB::table('model_has_roles')->where('model_id', $this->caixa->id)->where('model_type', 'App\\User')->delete();
    DB::table('roles')->whereIn('id', $papeis)->delete();
    DB::table('activity_log')->where('causer_id', $this->caixa->id)->where('causer_type', 'App\\User')->delete();
    DB::table('business_locations')->where('id', $this->loja)->delete();
    DB::table('users')->where('id', $this->caixa->id)->delete();
});

it('UC-VLOJ-213 · dois caixas com o último uso do cupom: uma venda grava, a outra volta inteira', function () {
    $this->cupom = (int) DB::table('sell_coupons')->insertGetId(['business_id' => $this->biz, 'codigo' => 'CORRIDA'.random_int(1000, 9999), 'tipo' => 'valor', 'valor' => 5,
        'acumula_promocao' => 0, 'ativo' => 1, 'limite_usos' => 1, 'usos' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $codigo = DB::table('sell_coupons')->where('id', $this->cupom)->value('codigo');
    // Peça de 20,00 − 5,00 = 15,00.
    $venda = Lojas::venda($this->grade, 0, $this->loja, $this->cliente, 1, ['cupom_codigo' => $codigo, 'cupom_desconto' => 5, 'final_total' => 15]);
    $venda['payment'][0]['amount'] = 15;

    $deu = ($this->juntos)($venda, 'sell_coupons', $this->cupom);
    expect(array_count_values($deu)['gravou'] ?? 0)->toBe(1, implode(' | ', $deu))->and(implode(' ', $deu))->toContain('acabou de ser usado');
    expect((int) DB::table('sell_coupons')->where('id', $this->cupom)->value('usos'))->toBe(1)
        ->and(DB::table('sell_coupon_usos')->where('sell_coupon_id', $this->cupom)->count())->toBe(1)
        ->and(DB::table('transactions')->where('location_id', $this->loja)->where('type', 'sell')->count())->toBe(1)
        ->and(EstoqueFixture::currentStock($this->grade, 0, $this->loja))->toBe(9.0);
});

it('UC-VLOJ-226 · dois caixas com o mesmo vale de 20,00: só um leva a peça', function () {
    $this->vale = (int) DB::table('vales_presente')->insertGetId(['business_id' => $this->biz, 'codigo' => App\Services\Loja\ValePresente::novoCodigo(), 'valor' => 20, 'saldo' => 20,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('vale_presente_movimentos')->insert(['business_id' => $this->biz, 'vale_id' => $this->vale, 'tipo' => 'emissao', 'valor' => 20, 'created_at' => now(), 'updated_at' => now()]);
    $venda = Lojas::venda($this->grade, 0, $this->loja, $this->cliente, 1, ['payment' => [],
        'vales_presente' => [['codigo' => DB::table('vales_presente')->where('id', $this->vale)->value('codigo'), 'valor' => 20]]]);

    $deu = ($this->juntos)($venda, 'vales_presente', $this->vale);
    expect(array_count_values($deu)['gravou'] ?? 0)->toBe(1, implode(' | ', $deu))->and(implode(' ', $deu))->toContain('já foi todo usado');
    expect((float) DB::table('vales_presente')->where('id', $this->vale)->value('saldo'))->toBe(0.0)
        ->and((float) DB::table('vale_presente_movimentos')->where('vale_id', $this->vale)->sum('valor'))->toBe(0.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_no', 'VP-'.$this->vale)->sum('amount'))->toBe(20.0)
        ->and(EstoqueFixture::currentStock($this->grade, 0, $this->loja))->toBe(9.0);
});

it('UC-VLOJ-604 · seis cliques ao mesmo tempo, em seis conexões, vendem um vale só e todos recebem o mesmo código', function () {
    $pedido = json_encode(['user' => (int) $this->caixa->id, 'uri' => '/loja/vales-presente', 'body' => ['valor' => 50, 'metodo' => 'cash', 'location_id' => $this->loja],
        'server' => ['HTTP_X_CHAVE_DE_ENVIO' => uniqid('corrida-'), 'HTTP_ACCEPT' => 'application/json']], JSON_THROW_ON_ERROR);
    $processos = array_map(function () use ($pedido) {
        $p = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'), $pedido], base_path(), null, null, 120);
        $p->start();

        return $p;
    }, range(1, 6));
    $respostas = array_map(function (Process $p): array {
        $p->wait();
        preg_match('/^@@(.+)$/m', $p->getOutput(), $m);

        return json_decode($m[1] ?? '{}', true) ?: ['erro' => $p->getOutput().$p->getErrorOutput()];
    }, $processos);
    expect(array_column($respostas, 'http'))->toBe(array_fill(0, 6, 200), json_encode($respostas));
    expect(array_unique(array_map(fn (array $r) => $r['corpo']['codigo'], $respostas)))->toHaveCount(1)
        ->and(DB::table('vales_presente')->where('location_id', $this->loja)->count())->toBe(1);
});
