<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Notifications\ConferenciaDoDinheiroNotification;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Tests\Support\EstoqueFixture;

/**
 * Conferência do dinheiro (baixas × títulos × vendas × caixa), só leitura.
 *
 * Contrato: (1) num dia correto, feito pelos caminhos reais, ela não acusa nada; (2) para cada
 * checagem, uma diferença plantada no banco é acusada, com o registro e os dois valores; (3) ela não
 * grava em nenhuma tabela de dinheiro e não mistura empresas; (4) o aviso é interno: só a equipe da plataforma recebe.
 *
 * Compara sempre o ANTES com o DEPOIS: a base da lane é compartilhada, e só o que o teste criou conta.
 * Tenant 98 e adversário 99 (ADR 0358), transação desfeita.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Financeiro usa schema MySQL (fin_titulos ausente).');
    }
    $this->bizId = (int) $this->seededTenant()->id;
    $this->local = EstoqueFixture::locationId($this->bizId, '-CDD-'.uniqid());
    $this->userId = EstoqueFixture::userId($this->bizId);
    $this->antes = cddTudo($this->bizId);
});

/** @return array<string, list<string>> checagem => "tipo id" de tudo o que diverge agora */
function cddTudo(int $biz): array
{
    return array_map(
        fn (array $d) => array_map(fn (array $e) => $e['tipo'].' '.$e['id'], $d['exemplos']),
        app(ConferenciaDoDinheiro::class)->divergencias($biz, null, PHP_INT_MAX)
    );
}

/** @return array<string, list<string>> só o que apareceu depois do beforeEach */
function cddNovas(int $biz, array $antes): array
{
    $novas = [];
    foreach (cddTudo($biz) as $chave => $itens) {
        $novas[$chave] = array_values(array_diff($itens, $antes[$chave] ?? []));
    }

    return array_filter($novas);
}

function cddVenda(int $biz, int $local, int $user, float $total): Transaction
{
    return Transaction::create([
        'business_id' => $biz, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'pay_term_number' => 30, 'pay_term_type' => 'days', 'contact_id' => null,
        'invoice_no' => 'CDD-'.Str::random(8), 'transaction_date' => now()->toDateTimeString(),
        'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $user,
    ]);
}

/** Os dois passos do TransactionPaymentController@store. */
function cddReceber(Transaction $tx, int $user, float $valor): TransactionPayment
{
    $tp = TransactionPayment::create([
        'transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => $valor,
        'method' => 'bank_transfer', 'paid_on' => now()->toDateTimeString(), 'created_by' => $user,
    ]);
    app(TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);

    return $tp;
}

function cddTituloId(Transaction $tx): int
{
    return (int) DB::table('fin_titulos')->where('business_id', $tx->business_id)->where('origem', 'venda')
        ->where('origem_id', $tx->id)->whereNull('parcela_numero')->value('id');
}

test('num dia correto, pelos caminhos reais, não acusa nada', function () {
    // a receber; parcial; quitada em duas vezes; pagamento apagado depois (estorno); centavos quebrados.
    cddVenda($this->bizId, $this->local, $this->userId, 100.00);
    cddReceber(cddVenda($this->bizId, $this->local, $this->userId, 300.00), $this->userId, 120.45);
    $quitada = cddVenda($this->bizId, $this->local, $this->userId, 99.99);
    cddReceber($quitada, $this->userId, 33.33);
    cddReceber($quitada->fresh(), $this->userId, 66.66);
    $desfeita = cddVenda($this->bizId, $this->local, $this->userId, 50.00);
    cddReceber($desfeita, $this->userId, 20.00)->delete();
    app(TransactionUtil::class)->updatePaymentStatus($desfeita->id, $desfeita->final_total);

    // Anti-vácuo: os títulos e as baixas existem mesmo.
    expect(cddTituloId($quitada))->toBeGreaterThan(0)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', cddTituloId($quitada))->count())->toBe(2)
        ->and(cddNovas($this->bizId, $this->antes))->toBe([]);
});

test('acusa cada diferença plantada, na checagem certa', function (string $checagem, Closure $plantar) {
    $tx = cddVenda($this->bizId, $this->local, $this->userId, 300.00);
    $tp = cddReceber($tx, $this->userId, 120.00);
    $titulo = cddTituloId($tx);
    expect(cddNovas($this->bizId, $this->antes))->toBe([]); // antes de plantar, confere

    $esperado = $plantar($this->bizId, $tx, $tp, $titulo, $this->userId);

    $novas = cddNovas($this->bizId, $this->antes);
    expect($novas)->toHaveKey($checagem)
        ->and($novas[$checagem])->toContain($esperado);
})->with([
    'valor em aberto mexido' => ['aberto_do_titulo', function (int $b, $tx, $tp, int $t) {
        DB::table('fin_titulos')->where('id', $t)->update(['valor_aberto' => 180.01]);

        return "titulo {$t}";
    }],
    'baixa maior que o lançamento' => ['baixa_acima_do_titulo', function (int $b, $tx, $tp, int $t) {
        DB::table('fin_titulo_baixas')->where('transaction_payment_id', $tp->id)->update(['valor_baixa' => 300.01]);

        return "titulo {$t}";
    }],
    'recebeu e a venda continua a receber' => ['situacao_da_venda', function (int $b, $tx) {
        DB::table('transactions')->where('id', $tx->id)->update(['payment_status' => 'due']);

        return "venda {$tx->id}";
    }],
    'venda paga sem ter recebido tudo' => ['situacao_da_venda', function (int $b, $tx) {
        DB::table('transactions')->where('id', $tx->id)->update(['payment_status' => 'paid']);

        return "venda {$tx->id}";
    }],
    'total da venda mudou e o lançamento não' => ['titulo_diferente_da_venda', function (int $b, $tx) {
        DB::table('transactions')->where('id', $tx->id)->update(['final_total' => 350.00]);

        return "venda {$tx->id}";
    }],
    'orçamento com conta a receber' => ['cobranca_de_venda_sem_valor', function (int $b, $tx, $tp, int $t) {
        DB::table('transactions')->where('id', $tx->id)->update(['status' => 'draft']);

        return "titulo {$t}";
    }],
    'pagamento sem baixa' => ['pagamento_sem_baixa', function (int $b, $tx, $tp) {
        DB::table('fin_titulo_baixas')->where('transaction_payment_id', $tp->id)->delete();

        return "pagamento {$tp->id}";
    }],
    'baixa sem movimento de caixa' => ['baixa_sem_caixa', function (int $b, $tx, $tp) {
        $baixa = (int) DB::table('fin_titulo_baixas')->where('transaction_payment_id', $tp->id)->value('id');
        DB::table('fin_caixa_movimentos')->where('origem_tipo', 'titulo_baixa')->where('origem_id', $baixa)->delete();

        return "baixa {$baixa}";
    }],
    'caixa do balcão com dinheiro a mais' => ['caixa_do_balcao', function (int $b, $tx, $tp, int $t, int $user) {
        $caixa = DB::table('cash_registers')->insertGetId(['business_id' => $b, 'user_id' => $user, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => 120.01, 'pay_method' => 'cash',
            'type' => 'credit', 'transaction_type' => 'sell', 'transaction_id' => $tx->id, 'created_at' => now(), 'updated_at' => now()]);

        return "venda {$tx->id}";
    }],
    'cobrança paga que não virou dinheiro' => ['cobranca_paga_sem_baixa', function (int $b, $tx, $tp, int $t) {
        $id = DB::table('cobrancas')->insertGetId(['business_id' => $b, 'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 18000,
            'valor_pago_centavos' => 18000, 'vencimento' => now()->toDateString(), 'descricao' => 'CDD', 'idempotency_key' => (string) Str::uuid(),
            'origem_type' => 'fin_titulo', 'origem_id' => $t, 'created_at' => now(), 'updated_at' => now()]);

        return "cobranca {$id}";
    }],
    'mesma cobrança lançada duas vezes na venda' => ['recebido_duas_vezes', function (int $b, $tx) {
        $linha = ['transaction_id' => $tx->id, 'business_id' => $b, 'amount' => 10, 'method' => 'cash', 'paid_on' => now(),
            'transaction_no' => 'PG-COB-999000'.$tx->id, 'created_at' => now(), 'updated_at' => now()];
        DB::table('transaction_payments')->insert($linha);

        return 'pagamento '.DB::table('transaction_payments')->insertGetId($linha);
    }],
    'pagamento de venda de outra empresa' => ['empresa_trocada', function (int $b, $tx) {
        $outra = DB::table('business')->where('id', '<>', $b)->orderByDesc('id')->value('id');
        DB::table('transactions')->where('id', $tx->id)->update(['business_id' => $outra]);

        return 'pagamento '.DB::table('transaction_payments')->where('transaction_id', $tx->id)->value('id');
    }],
]);

test('só olha a empresa pedida e só o que mudou na janela', function () {
    $tx = cddVenda($this->bizId, $this->local, $this->userId, 80.00);
    DB::table('fin_titulos')->where('id', cddTituloId($tx))->update(['valor_aberto' => 1.00, 'updated_at' => now()->subDays(10)]);
    $servico = app(ConferenciaDoDinheiro::class);
    $id = 'titulo '.cddTituloId($tx);
    $lista = fn (int $biz, ?string $desde) => array_map(fn ($e) => $e['tipo'].' '.$e['id'],
        $servico->divergencias($biz, $desde, PHP_INT_MAX)['aberto_do_titulo']['exemplos'] ?? []);

    expect($lista($this->bizId, null))->toContain($id)
        ->and($lista($this->bizId, now()->subDays(2)->toDateTimeString()))->not->toContain($id)
        ->and($lista(99, null))->not->toContain($id)
        ->and($servico->divergencias(0))->toBe([]);
});

test('não grava nada: nem dinheiro, nem aviso sem --avisar', function () {
    $tx = cddVenda($this->bizId, $this->local, $this->userId, 80.00);
    DB::table('fin_titulos')->where('id', cddTituloId($tx))->update(['valor_aberto' => 1.00]);

    $escritas = [];
    DB::listen(function ($q) use (&$escritas): void {
        if (! preg_match('/^\s*(select|show)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });
    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId, '--tudo' => true])->assertExitCode(0);

    expect($escritas)->toBe([]);
});

test('--avisar grava um aviso interno por empresa e por dia, sem empresa dona e sem valor em reais', function () {
    if (! Schema::hasTable('mcp_alertas_eventos')) {
        $this->markTestSkipped('Schema sem mcp_alertas_eventos.');
    }
    $tx = cddVenda($this->bizId, $this->local, $this->userId, 7777.77);
    DB::table('fin_titulos')->where('id', cddTituloId($tx))->update(['valor_aberto' => 1.00]);
    $chave = "conferencia_dinheiro:{$this->bizId}:".now()->format('Y-m-d');
    DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->delete();

    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId, '--avisar' => true])->assertExitCode(0);
    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId, '--avisar' => true])->assertExitCode(0);

    $avisos = DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->get();
    expect($avisos)->toHaveCount(1)
        ->and($avisos[0]->business_id)->toBeNull()
        ->and($avisos[0]->descricao.$avisos[0]->metadata)->not->toContain('7776')->not->toContain('7777')
        ->and(json_decode((string) $avisos[0]->metadata, true)['empresa'])->toBe($this->bizId);
});

test('--avisar põe um resumo por dia no sino só de quem administra a plataforma, nunca de cliente', function () {
    $novo = function (int $biz, string $nome): \App\User {
        $modelo = (array) DB::table('users')->where('business_id', $biz)->first();
        unset($modelo['id']);
        $id = DB::table('users')->insertGetId(['username' => $nome, 'email' => $nome.'@teste.local', 'status' => 'active'] + $modelo);

        return \App\User::findOrFail($id);
    };
    $sufixo = uniqid();
    EstoqueFixture::userId(99);
    $equipe = $novo($this->bizId, "equipe{$sufixo}");
    $colega = $novo($this->bizId, "colega{$sufixo}");
    $cliente = $novo(99, "cliente{$sufixo}");
    config([
        'constants.operator_business_id' => $this->bizId,
        'constants.administrator_usernames' => "equipe{$sufixo},cliente{$sufixo}",
    ]);
    $avisos = fn (\App\User $u) => $u->notifications()->where('type', ConferenciaDoDinheiroNotification::class)->get();

    $tx = cddVenda($this->bizId, $this->local, $this->userId, 7777.77);
    DB::table('fin_titulos')->where('id', cddTituloId($tx))->update(['valor_aberto' => 1.00]);
    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId])->assertExitCode(0);
    expect($avisos($equipe))->toHaveCount(0);

    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId, '--avisar' => true])->assertExitCode(0);
    $this->artisan('financeiro:conferir-dinheiro', ['--business' => $this->bizId, '--avisar' => true])->assertExitCode(0);

    expect($avisos($equipe))->toHaveCount(1)
        ->and($avisos($colega))->toHaveCount(0)
        ->and($avisos($cliente))->toHaveCount(0);
    // O sino só traduz aviso de módulo instalado (`system.financeiro_version`), como em produção.
    if (empty(\App\System::getProperty('financeiro_version'))) {
        DB::table('system')->insert(['key' => 'financeiro_version', 'value' => 'teste']);
    }
    $sino = app(\App\Utils\Util::class)->parseNotifications($avisos($equipe));
    expect($sino)->toHaveCount(1)
        ->and($sino[0]['msg'])->toContain("mpresa {$this->bizId} (")->not->toContain('7776')->not->toContain('7777');
});

test('o agendamento nasce ligado, às 5h40, e desliga pela chave', function () {
    $evento = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'financeiro:conferir-dinheiro'));

    expect($evento)->not->toBeNull('a conferência não está agendada')
        ->and($evento->expression)->toBe('40 5 * * *')
        ->and((bool) config('financeiro.conferencia_diaria.enabled'))->toBeTrue()
        ->and($evento->filtersPass(app()))->toBeTrue();
    config(['financeiro.conferencia_diaria.enabled' => false]);
    expect($evento->filtersPass(app()))->toBeFalse();
});
