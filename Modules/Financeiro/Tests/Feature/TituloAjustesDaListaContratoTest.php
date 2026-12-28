<?php

declare(strict_types=1);

use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\RateioService;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — vencimento, valor, número, rateio, envio repetido, faixas de atraso e mini gráfico de saldo. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());

function talManual(object $t, string $tipo, float $valor, array $extra = []): object
{
    $descricao = 'TAL-'.uniqid();
    $t->como()->post('/financeiro/unificado', $extra + ['tipo' => $tipo, 'valor_total' => $valor, 'vencimento' => now()->toDateString(), 'cliente_descricao' => $descricao]);

    return DB::table('fin_titulos')->where('business_id', $t->biz)->where('cliente_descricao', $extra['cliente_descricao'] ?? $descricao)->orderByDesc('id')->first();
}

function talDono(object $t): void
{
    $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$t->biz, 'guard_name' => 'web'], ['business_id' => $t->biz]);
    $t->eu->assignRole($papel);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $t->eu = \App\User::findOrFail($t->eu->id);
}

it('US-FIN-096 · vencimento trocado no Financeiro fica, com registro de quem trocou, até o prazo mudar na origem', function (string $tipo) {
    $tx = $this->transacao($tipo, 100);
    $id = (int) $this->tituloDe($tx)->id;
    $novo = now()->addDays(77)->toDateString();
    $this->como()->put("/financeiro/unificado/{$id}", ['vencimento' => $novo]);
    $registro = DB::table('activity_log')->where('subject_id', $id)->where('log_name', 'financeiro.titulo')->where('event', 'updated')->orderByDesc('id')->first();
    expect((int) $registro->causer_id)->toBe((int) $this->eu->id)->and((string) $registro->properties)->toContain($novo);
    $this->pagarNaOrigem($tx, '40');
    expect($this->tituloDe($tx)->vencimento)->toBe($novo);
    $this->baixarTitulo($id, ['valor_baixa' => '10']);
    $this->pagarNaOrigem($tx, '10');
    expect($this->tituloDe($tx)->vencimento)->toBe($novo);
    Transaction::findOrFail($tx->id)->update(['pay_term_number' => 45]);
    expect($this->tituloDe($tx)->vencimento)->toBe(now()->addDays(45)->toDateString());
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · vencimento trocado numa parcela da venda dividida fica depois de um pagamento', function () {
    $v = $this->transacao('sell', 90);
    app(PlanoDeParcelasDaVenda::class)->gravar($v, array_map(fn (int $m) => ['valor' => '30.00',
        'vencimento' => now()->addDays(30 * $m)->toDateString(), 'forma_pagamento' => 'pix'], [1, 2, 3]));
    $ids = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->orderBy('id')->pluck('id');
    $novo = now()->addDays(100)->toDateString();
    foreach ([$ids[0], $ids[2]] as $id) {
        $this->como()->put("/financeiro/unificado/{$id}", ['vencimento' => $novo]);
    }
    $this->pagarNaOrigem($v, '10');
    expect(DB::table('fin_titulos')->whereIn('id', $ids)->orderBy('id')->pluck('vencimento')->all())
        ->toBe([$novo, now()->addDays(60)->toDateString(), $novo]);
});

it('US-FIN-096 · o valor de conta que veio da venda, da compra ou da despesa só muda na origem', function (string $tipo) {
    talDono($this);
    $tx = $this->transacao($tipo, 100);
    $id = (int) $this->tituloDe($tx)->id;
    $this->como()->put("/financeiro/unificado/{$id}", ['vencimento' => now()->toDateString(), 'valor_total' => 80])->assertSessionHasErrors('valor_total');
    expect((float) $this->tituloDe($tx)->valor_total)->toBe(100.0);
    // Mandar o mesmo valor, como a gaveta faz ao trocar só o vencimento, segue passando.
    $this->como()->put("/financeiro/unificado/{$id}", ['vencimento' => now()->addDay()->toDateString(), 'valor_total' => 100])->assertSessionHasNoErrors();
    expect($this->tituloDe($tx)->vencimento)->toBe(now()->addDay()->toDateString());
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · conta à mão com o valor baixado para o já pago fecha', function () {
    // 100 com 40 já baixados neste título; o dono corrige o valor para 40: aberto 0 e quitada, não "parcial".
    talDono($this);
    $t = talManual($this, 'pagar', 100);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t->id, 'valor_baixa' => 40, 'data_baixa' => now()->toDateString(),
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->eu->id]);
    DB::table('fin_titulos')->where('id', $t->id)->update(['valor_aberto' => 60, 'status' => 'parcial']);
    $this->como()->put("/financeiro/unificado/{$t->id}", ['vencimento' => now()->toDateString(), 'valor_total' => 40]);
    $d = DB::table('fin_titulos')->find($t->id);
    expect([(float) $d->valor_total, (float) $d->valor_aberto, $d->status])->toBe([40.0, 0.0, 'quitado']);
});

it('US-FIN-096 · venda depois de conta lançada à mão não repete número', function () {
    foreach ([1, 2, 3] as $i) {
        $this->transacao('sell', 10);
    }
    talManual($this, 'receber', 10);
    foreach ([1, 2, 3] as $i) {
        $this->transacao('sell', 10);
    }
    $numeros = DB::table('fin_titulos')->where('business_id', $this->biz)->where('created_by', $this->eu->id)->pluck('numero');
    expect($numeros)->toHaveCount(7)->and($numeros->duplicates()->all())->toBe([]);
});

it('US-FIN-096 · o mesmo lançamento novo enviado duas vezes cria um título; outra chave cria outro', function () {
    $corpo = ['cliente_descricao' => 'TAL aluguel '.uniqid(), 'idempotency_key' => (string) Str::uuid()];
    talManual($this, 'pagar', 250, $corpo);
    talManual($this, 'pagar', 250, $corpo);
    $quantos = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', $corpo['cliente_descricao'])->count();
    expect($quantos())->toBe(1);
    talManual($this, 'pagar', 250, ['idempotency_key' => (string) Str::uuid()] + $corpo);
    expect($quantos())->toBe(2);
});

it('US-FIN-096 · o rateio acompanha a baixa em partes e fecha por centro', function () {
    // 100,00 em 60,01 e 39,99; paga 33,33. Fatia: 20,0013 e 13,3286 → 20,00 e 13,33 (o centavo vai ao maior resto).
    $c = $this->transacao('purchase', 100);
    $centro = fn (string $n) => DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'nome' => $n.uniqid(),
        'codigo' => substr(uniqid(), -6), 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    [$a, $b] = [$centro('A'), $centro('B')];
    $titulo = Titulo::withoutGlobalScopes()->findOrFail($this->tituloDe($c)->id);
    app(RateioService::class)->salvar($titulo, $this->biz, 'valor', [['centro_custo_id' => $a, 'valor' => '60.01'], ['centro_custo_id' => $b, 'valor' => '39.99']]);
    $this->baixarTitulo((int) $titulo->id, ['valor_baixa' => '33.33']);
    $filho = (int) DB::table('fin_titulos')->where('titulo_pai_id', $titulo->id)->value('id');
    $por = fn (int $id) => DB::table('fin_titulo_rateios')->where('titulo_id', $id)->orderBy('id')->pluck('valor')->map(fn ($v) => (float) $v)->all();
    expect($por($filho))->toBe([20.0, 13.33])->and($por((int) $titulo->id))->toBe([40.01, 26.66]);
    // Segundo caminho: por centro, pai + filho é o de antes; por título, a soma é o valor dele.
    expect(round(array_sum($por($filho)), 2))->toBe(33.33)->and(round(array_sum($por((int) $titulo->id)), 2))->toBe(66.67);
});

it('US-FIN-096 · conta vencida na divisa cai numa faixa de atraso só', function (int $dias, string $faixa) {
    $props = function (string $q = '') {
        return $this->como()->get('/financeiro/unificado'.$q, ['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? ''])->json('props');
    };
    $antes = $props()['agingBreakdown'];
    $t = talManual($this, 'pagar', 10, ['vencimento' => now()->subDays($dias)->toDateString()]);
    $mudou = array_filter(array_map(fn ($k) => $props()['agingBreakdown'][$k] - $antes[$k], array_combine(array_keys($antes), array_keys($antes))));
    expect($mudou)->toBe([$faixa => 1]);
    foreach (array_keys($antes) as $chip) {
        $ids = array_column($props("?aging={$chip}&periodo=90d&data_ini=2000-01-01&data_fim=2100-01-01&per_page=500")['lancamentos'], 'id');
        if ($chip !== $faixa) {
            expect($ids)->not->toContain((int) $t->id);
        }
    }
})->with([[29, 'lt30'], [30, '30-60'], [60, '60-90'], [90, 'gt90'], [180, 'gt180']]);

it('US-FIN-096 · recebimento estornado sai do mini gráfico de saldo', function () {
    $entradas = fn () => round((float) collect($this->como()->getJson('/financeiro/unificado/saldo-sparkline')->json('points'))->sum('in'), 2);
    $antes = $entradas();
    $t = talManual($this, 'receber', 100);
    $this->baixarTitulo((int) $t->id);
    expect(round($entradas() - $antes, 2))->toBe(100.0);
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->first();
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t->id, 'valor_baixa' => -100, 'data_baixa' => $b->data_baixa,
        'meio_pagamento' => $b->meio_pagamento, 'idempotency_key' => (string) Str::uuid(), 'estorno_de_id' => $b->id, 'created_by' => $this->eu->id]);
    expect(round($entradas() - $antes, 2))->toBe(0.0);
});
