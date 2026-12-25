<?php

declare(strict_types=1);

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\DadosGravados;
use Tests\Support\EstoqueFixture;

/**
 * UC-VNUM-01 e 02: vendas fechadas no mesmo instante saem com números diferentes, em sequência e sem buraco.
 *
 * São processos de verdade, cada um com a sua conexão, então os dados precisam estar gravados: sem DatabaseTransactions, e
 * o `afterEach` apaga tudo o que o teste criou.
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
    $this->numeros = fn (): array => DB::table('transactions')->where('location_id', $this->local)->orderBy('invoice_no')->pluck('invoice_no')->all();
});

afterEach(function () {
    isset($this->gravados) && $this->gravados->apagar();
});

/** Abre $caixas processos, espera todos ficarem prontos e fecha as vendas juntas. @return list<string> erro de cada um, vazio se deu certo */
function caixasAoMesmoTempo(int $caixas, Closure $fechar): array
{
    $pasta = sys_get_temp_dir().'/caixas'.uniqid();
    mkdir($pasta);
    DB::disconnect();
    $filhos = [];
    foreach (range(1, $caixas) as $n) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            $erro = '';
            try {
                DB::purge();
                DB::select('SELECT 1');
                touch("{$pasta}/pronto{$n}");
                for ($i = 0; count(glob("{$pasta}/pronto*")) < $caixas && $i < 5000; $i++) {
                    usleep(1000);
                }
                $fechar($n);
            } catch (Throwable $e) {
                $erro = $e::class.': '.$e->getMessage();
            }
            file_put_contents("{$pasta}/erro{$n}", $erro);
            posix_kill(getmypid(), SIGKILL); // sai sem rodar o encerramento do PHPUnit, que é do processo pai
        }
        $filhos[] = $pid;
    }
    foreach ($filhos as $pid) {
        pcntl_waitpid($pid, $situacao);
    }
    DB::reconnect();
    $erros = array_map(fn (int $n) => (string) file_get_contents("{$pasta}/erro{$n}"), range(1, $caixas));
    array_map('unlink', glob("{$pasta}/*"));
    rmdir($pasta);

    return array_values(array_filter($erros));
}

$sequencia = fn (int $ate): array => array_map(fn (int $n) => 'SIM'.str_pad((string) $n, 5, '0', STR_PAD_LEFT), range(1, $ate));

it('UC-VNUM-01 · seis caixas fecham três vendas cada um ao mesmo tempo: dezoito números, em sequência', function (bool $emTransacao) use ($sequencia) {
    $erros = caixasAoMesmoTempo(6, function () use ($emTransacao) {
        foreach (range(1, 3) as $venda) {
            $emTransacao ? DB::transaction(function () {
                ($this->vender)();
                usleep(5000); // o resto da venda: linhas, pagamento e estoque
            }) : ($this->vender)();
        }
    });

    expect($erros)->toBe([])->and(($this->numeros)())->toBe($sequencia(18))
        ->and((int) DB::table('invoice_schemes')->where('id', $this->scheme)->value('invoice_count'))->toBe(18);
})->with(['como no balcão, dentro da gravação da venda' => [true], 'chamada solta' => [false]]);

it('UC-VNUM-01 · venda que não fecha devolve o número, e não fica buraco', function () use ($sequencia) {
    $erros = caixasAoMesmoTempo(6, function (int $caixa) {
        DB::beginTransaction();
        ($this->vender)();
        usleep(5000);
        $caixa % 2 === 0 ? DB::rollBack() : DB::commit();
    });

    expect($erros)->toBe([])->and(($this->numeros)())->toBe($sequencia(3));
});

it('UC-VNUM-01 · quem já tinha lido o contador antes não repete o número que saiu no meio', function () use ($sequencia) {
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    DB::beginTransaction();
    expect((int) DB::table('invoice_schemes')->where('id', $this->scheme)->value('invoice_count'))->toBe(0);
    DB::connection('outra')->table('invoice_schemes')->where('id', $this->scheme)->increment('invoice_count');
    $venda = ($this->vender)();
    DB::commit();
    DB::purge('outra');

    expect($venda->invoice_no)->toBe($sequencia(2)[1]);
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
