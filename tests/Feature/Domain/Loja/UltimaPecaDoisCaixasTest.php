<?php

declare(strict_types=1);

use App\Business;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Dois caixas ao mesmo tempo, em processos e conexões MySQL de verdade.
 *
 * Sem DatabaseTransactions: os outros processos só enxergam o que foi confirmado. Tudo o que o teste cria é numa
 * loja e em produtos próprios, e sai no afterEach.
 *
 * Como a corrida é forçada: esta conexão segura a linha de saldo; os dois processos andam até esbarrar nela, cada
 * um já com a sua leitura antiga do banco; só então a linha é solta.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema da aplicação.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->configAntes = DB::table('business')->where('id', $this->biz)->first(['pos_settings', 'common_settings']);
    $this->ultima = (int) DB::table('transactions')->max('id');
    $this->loja = EstoqueFixture::locationId($this->biz, '-CORRIDA-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-CORRIDA2-'.uniqid());
    $this->caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'direct_sell.access', 'purchase.create', 'purchase.view'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->caixa->id, 'customer');
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);

    $this->vendeSemEstoque = function (bool $sim): void {
        $config = (array) json_decode((string) $this->configAntes->pos_settings, true);
        $config['allow_overselling'] = $sim ? 1 : 0;
        DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode($config)]);
    };

    /**
     * Solta os pedidos juntos em cima das linhas de saldo da loja `$presa`.
     *
     * @param list<array{0: string, 1: array<string, mixed>}> $pedidos
     * @return list<int> `success` de cada um
     */
    $this->juntos = function (array $pedidos, int $presa): array {
        $c = config('database.connections.'.config('database.default'));
        $trava = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['database']}", $c['username'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $trava->beginTransaction();
        $trava->query("SELECT id FROM variation_location_details WHERE id IN (SELECT id FROM (SELECT id FROM variation_location_details WHERE product_id = {$this->grade->productId} AND location_id = {$presa}) x) FOR UPDATE")->fetchAll();
        $esperando = fn (): int => (int) $trava->query("SELECT COUNT(*) FROM information_schema.innodb_trx t JOIN information_schema.processlist p ON p.id = t.trx_mysql_thread_id
            WHERE t.trx_state = 'LOCK WAIT' AND p.db = DATABASE()")->fetchColumn();

        $processos = [];
        foreach ($pedidos as $i => [$uri, $corpo]) {
            $processos[$i] = new Process([PHP_BINARY, base_path('tests/Support/pedido_em_outro_processo.php'),
                json_encode(['user' => (int) $this->caixa->id, 'uri' => $uri, 'body' => $corpo], JSON_THROW_ON_ERROR)], base_path(), null, null, 120);
            $processos[$i]->start();
            // Um de cada vez até a fila, na ordem pedida.
            for ($t = 0; $t < 300 && $esperando() <= $i && $processos[$i]->isRunning(); $t++) {
                usleep(100_000);
            }
            expect($esperando())->toBe($i + 1, "o pedido {$i} não chegou à linha de saldo: ".$processos[$i]->getOutput().$processos[$i]->getErrorOutput());
        }
        $trava->rollBack();

        return array_map(function (Process $p): int {
            $p->wait();
            preg_match('/^@@(.+)$/m', $p->getOutput(), $m);
            $this->respostas[] = $m[1] ?? $p->getOutput().$p->getErrorOutput();

            return (int) (json_decode($m[1] ?? '{}', true)['status']['success'] ?? -1);
        }, $processos);
    };
    $this->saldo = fn (int $v, int $loja): float => EstoqueFixture::currentStock($this->grade, $v, $loja);
    /** Segundo caminho: o que sobra nos lotes da loja. */
    $this->lotes = fn (int $v, int $loja): float => (float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('t.location_id', $loja)->where('t.status', 'received')->where('l.variation_id', $this->grade->variations[$v]['variation_id'])
        ->selectRaw('COALESCE(SUM(l.quantity - l.quantity_sold), 0) as livre')->value('livre');
});

afterEach(function () {
    if (! isset($this->ultima)) {
        return;
    }
    DB::table('business')->where('id', $this->biz)->update((array) $this->configAntes);
    $feitas = DB::table('transactions')->where('id', '>', $this->ultima)->whereIn('location_id', [$this->loja, $this->outra])->pluck('id');
    $vendidas = DB::table('transaction_sell_lines')->whereIn('transaction_id', $feitas)->pluck('id');
    DB::table('transaction_sell_lines_purchase_lines')->whereIn('sell_line_id', $vendidas)->delete();
    foreach (['transaction_sell_lines', 'purchase_lines', 'transaction_payments'] as $tabela) {
        DB::table($tabela)->whereIn('transaction_id', $feitas)->delete();
    }
    DB::table('activity_log')->where('subject_type', 'App\\Transaction')->whereIn('subject_id', $feitas)->delete();
    DB::table('transactions')->whereIn('id', $feitas)->whereNotNull('transfer_parent_id')->delete();
    DB::table('transactions')->whereIn('id', $feitas)->delete();
    DB::table('variation_location_details')->where('product_id', $this->grade->productId)->delete();
    DB::table('variations')->where('product_id', $this->grade->productId)->delete();
    DB::table('product_variations')->where('product_id', $this->grade->productId)->delete();
    DB::table('products')->where('id', $this->grade->productId)->delete();
    DB::table('contacts')->where('id', $this->cliente)->delete();
    $papeis = DB::table('model_has_roles')->where('model_id', $this->caixa->id)->where('model_type', 'App\\User')->pluck('role_id');
    DB::table('model_has_roles')->where('model_id', $this->caixa->id)->where('model_type', 'App\\User')->delete();
    DB::table('roles')->whereIn('id', $papeis)->delete();
    DB::table('activity_log')->where('causer_id', $this->caixa->id)->where('causer_type', 'App\\User')->delete();
    DB::table('business_locations')->whereIn('id', [$this->loja, $this->outra])->delete();
    DB::table('users')->where('id', $this->caixa->id)->delete();
});

it('UC-VLOJ-25 · dois caixas vendem a última peça ao mesmo tempo: a segunda venda é recusada', function () {
    ($this->vendeSemEstoque)(false);
    Lojas::abastecer($this->grade, 0, $this->loja, 1);
    $venda = ['/pos', Lojas::venda($this->grade, 0, $this->loja, $this->cliente)];

    $deu = ($this->juntos)([$venda, $venda], $this->loja);

    sort($deu);
    expect($deu)->toBe([0, 1], implode(' | ', $this->respostas));
    expect(($this->saldo)(0, $this->loja))->toBe(0.0)->and(($this->lotes)(0, $this->loja))->toBe(0.0)
        ->and(DB::table('transactions')->where('location_id', $this->loja)->where('type', 'sell')->count())->toBe(1);
});

it('UC-VLOJ-25 · com venda sem estoque permitida, as duas gravam, como antes, e o lote não perde baixa', function () {
    ($this->vendeSemEstoque)(true);
    Lojas::abastecer($this->grade, 0, $this->loja, 1);
    $venda = ['/pos', Lojas::venda($this->grade, 0, $this->loja, $this->cliente)];

    expect(($this->juntos)([$venda, $venda], $this->loja))->toBe([1, 1], implode(' | ', $this->respostas ?? []));
    // Saldo −1; o lote de 1 saiu uma vez só, e a outra venda ficou sem lote, à espera da próxima entrada.
    expect(($this->saldo)(0, $this->loja))->toBe(-1.0)->and(($this->lotes)(0, $this->loja))->toBe(0.0);
    $semLote = DB::table('transaction_sell_lines_purchase_lines as r')->join('transaction_sell_lines as l', 'l.id', '=', 'r.sell_line_id')
        ->where('l.product_id', $this->grade->productId)->where('r.purchase_line_id', 0)->sum('r.quantity');
    expect((float) $semLote)->toBe(1.0);
});

it('UC-VLOJ-25 · venda de P e M e transferência de M e P ao mesmo tempo: as duas passam, sem uma derrubar a outra', function () {
    ($this->vendeSemEstoque)(false);
    Lojas::abastecer($this->grade, 0, $this->loja, 10);
    Lojas::abastecer($this->grade, 1, $this->loja, 10);
    $venda = Lojas::venda($this->grade, 0, $this->loja, $this->cliente);
    $venda['products'][] = Lojas::venda($this->grade, 1, $this->loja, $this->cliente)['products'][0];
    $venda['final_total'] = $venda['payment'][0]['amount'] = 40;

    $deu = ($this->juntos)([
        ['/pos', $venda],
        ['/stock-transfers', Lojas::transferencia($this->grade, [1 => 2, 0 => 2], $this->loja, $this->outra, 'completed')],
    ], $this->loja);

    expect($deu)->toBe([1, 1], implode(' | ', $this->respostas));
    foreach ([0, 1] as $v) {   // 10 − 1 vendida − 2 transferidas
        expect(($this->saldo)($v, $this->loja))->toBe(7.0)->and(($this->lotes)($v, $this->loja))->toBe(7.0)->and(($this->saldo)($v, $this->outra))->toBe(2.0);
    }
});

it('UC-VLOJ-25 · a loja vende enquanto recebe a transferência: a entrada não apaga a venda', function () {
    ($this->vendeSemEstoque)(false);
    Lojas::abastecer($this->grade, 0, $this->loja, 10);
    Lojas::abastecer($this->grade, 0, $this->outra, 10);

    $deu = ($this->juntos)([
        ['/pos', Lojas::venda($this->grade, 0, $this->outra, $this->cliente)],
        ['/stock-transfers', Lojas::transferencia($this->grade, [0 => 4], $this->loja, $this->outra, 'completed')],
    ], $this->outra);

    expect($deu)->toBe([1, 1], implode(' | ', $this->respostas));
    expect(($this->saldo)(0, $this->loja))->toBe(6.0)->and(($this->saldo)(0, $this->outra))->toBe(13.0, '10 − 1 vendida + 4 recebidas')
        ->and(($this->lotes)(0, $this->outra))->toBe(13.0);
});
