<?php

declare(strict_types=1);

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\TituloAutoService;

/**
 * Contrato do `empresa:dados-ficticios`: só entra em empresa liberada, sai inteiro e não toca o que não criou.
 * Empresa fictícia 98 no papel da que recebe os dados; 99 no papel da que não pode mudar.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Roda na lane MySQL (domain-pest).');
    }
    $this->e = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->user = (int) DB::table('users')->where('business_id', $this->e)->value('id');
    DB::table('users')->where('id', $this->user)->update(['user_type' => 'user', 'status' => 'active', 'deleted_at' => null]);
    // Tabela temporária: cobre a do empresa:migrar, exista ela ou não, sem fechar a transação do teste.
    DB::statement('CREATE TEMPORARY TABLE empresa_migracoes (id INT AUTO_INCREMENT PRIMARY KEY, origem_id INT, destino_id INT, situacao VARCHAR(20), created_at TIMESTAMP NULL)');
    config(['app.test_business_id' => $this->e]);
    dfSemEnvio($this->e);
});

afterEach(fn () => DB::getDriverName() === 'mysql' && DB::statement('DROP TEMPORARY TABLE IF EXISTS empresa_migracoes'));

/** O banco do teste pode ter resto de outra suíte: deixa a empresa sem nada que envie de verdade. */
function dfSemEnvio(int $empresa): void
{
    DB::table('business')->where('id', $empresa)->update(['ambiente' => 2, 'common_settings' => null]);
    DB::table('nfe_business_configs')->where('business_id', $empresa)->update(['auto_emission_enabled' => 0]);
    DB::table('nfse_provider_configs')->where('business_id', $empresa)->update(['ambiente' => 'homologacao']);
    DB::table('payment_gateway_credentials')->where('business_id', $empresa)->update(['ativo' => 0]);
    DB::table('channels')->where('business_id', $empresa)->update(['status' => 'inactive']);
}

function dfRodar(array $opcoes = []): \Illuminate\Testing\PendingCommand
{
    return test()->artisan('empresa:dados-ficticios', ['empresa' => test()->e] + $opcoes);
}

function dfGravar(array $mais = []): \Illuminate\Testing\PendingCommand
{
    return dfRodar($mais + ['--gravar' => (string) test()->e]);
}

/** @return array<string, int> */
function dfFoto(int $empresa): array
{
    $foto = [];
    foreach (['contacts', 'products', 'transactions', 'repair_job_sheets', 'fin_titulos', 'fin_titulo_baixas', 'fin_contas_bancarias', 'accounts'] as $t) {
        $foto[$t] = DB::table($t)->where('business_id', $empresa)->count();
    }

    return $foto;
}

function dfFicticios(): int
{
    return DB::table('contacts')->where('business_id', test()->e)->where('contact_id', 'like', 'DADO-TESTE-%')->count();
}

it('[T0] recusa empresa com dado real enquanto a mudança não foi gravada, e de novo se ela for desfeita', function () {
    config(['app.test_business_id' => 0]);
    dfGravar()->expectsOutputToContain('ainda não foram levados')->assertExitCode(1);
    expect(dfFicticios())->toBe(0);

    $quando = now()->addMinute(); // tudo o que já existe na empresa fica "antes da mudança"
    DB::table('empresa_migracoes')->insert(['origem_id' => $this->e, 'destino_id' => $this->outra, 'situacao' => 'desfeita', 'created_at' => $quando]);
    dfGravar()->expectsOutputToContain('ainda não foram levados')->assertExitCode(1);

    // Mudança para esta empresa, e não a partir dela, também não libera.
    DB::table('empresa_migracoes')->insert(['origem_id' => $this->outra, 'destino_id' => $this->e, 'situacao' => 'feita', 'created_at' => $quando]);
    dfGravar()->expectsOutputToContain('ainda não foram levados')->assertExitCode(1);
    expect(dfFicticios())->toBe(0);
});

it('[T0] empresa protegida é recusada mesmo configurada como a de teste', function () {
    config(['app.protected_business_ids' => [$this->e]]);
    dfGravar()->expectsOutputToContain('ainda não foram levados')->assertExitCode(1);
    expect(dfFicticios())->toBe(0);
});

it('[T0] mudança gravada libera, mas não se sobrou dado de antes dela', function () {
    config(['app.test_business_id' => 0]);
    DB::table('empresa_migracoes')->insert(['origem_id' => $this->e, 'destino_id' => $this->outra, 'situacao' => 'feita', 'created_at' => '2001-01-01 00:00:00']);
    foreach (['transactions', 'fin_titulos', 'contacts'] as $t) {
        DB::table($t)->where('business_id', $this->e)->update(['created_at' => '2002-01-01 00:00:00']);
    }
    $sobra = DB::table('contacts')->insertGetId(['business_id' => $this->e, 'type' => 'customer', 'name' => 'DF sobra', 'mobile' => '0',
        'created_by' => $this->user, 'created_at' => '2000-01-01 00:00:00']);
    dfGravar()->expectsOutputToContain('de antes da mudança')->assertExitCode(1);
    expect(dfFicticios())->toBe(0);

    DB::table('contacts')->where('id', $sobra)->delete();
    dfGravar()->assertExitCode(0);
    expect(dfFicticios())->toBe(15);
});

it('sem --gravar só mostra, e --gravar exige repetir a empresa', function () {
    $antes = dfFoto($this->e);
    dfRodar()->expectsOutputToContain('nada foi alterado')->assertExitCode(0);
    dfRodar(['--gravar' => (string) $this->outra])->assertExitCode(2);
    expect(dfFoto($this->e))->toBe($antes);
});

it('recusa enquanto algo da empresa puder sair de verdade', function (Closure $ligar, string $aviso) {
    $ligar($this->e);
    dfGravar()->expectsOutputToContain($aviso)->assertExitCode(1);
    expect(dfFicticios())->toBe(0);
})->with([
    'NF-e em produção' => [fn (int $e) => DB::table('business')->where('id', $e)->update(['ambiente' => 1]), 'NF-e está em produção'],
    'régua ligada' => [fn (int $e) => DB::table('business')->where('id', $e)->update(['common_settings' => '{"financeiro_regua_cobranca":{"ativo":true}}']), 'régua de cobrança'],
    'banco ativo' => [fn (int $e) => DB::table('payment_gateway_credentials')->insert(['business_id' => $e, 'gateway_key' => 'inter', 'ambiente' => 'production', 'ativo' => 1]), 'credencial de banco'],
    'canal ativo' => [fn (int $e) => DB::table('channels')->insert(['business_id' => $e, 'channel_uuid' => (string) \Illuminate\Support\Str::uuid(), 'label' => 'DF', 'type' => 'whatsapp_meta', 'status' => 'active']), 'canal de atendimento'],
]);

it('cria tudo marcado, sem documento nem e-mail, e não toca outra empresa', function () {
    $outra = dfFoto($this->outra);
    dfGravar()->assertExitCode(0);

    $contatos = DB::table('contacts')->where('business_id', $this->e)->where('contact_id', 'like', 'DADO-TESTE-%')->get();
    expect($contatos)->toHaveCount(15)
        ->and($contatos->whereNotNull('email')->count() + $contatos->whereNotNull('cpf_cnpj')->count() + $contatos->whereNotNull('tax_number')->count())->toBe(0)
        ->and($contatos->pluck('mobile')->unique()->all())->toBe(['(00) 00000-0000'])
        ->and(DB::table('repair_job_sheets')->where('business_id', $this->e)->where('job_sheet_no', 'like', 'DADO-TESTE-%')->count())->toBe(6)
        ->and(dfFoto($this->outra))->toBe($outra);

    dfGravar()->expectsOutputToContain('já estão nesta empresa')->assertExitCode(1);
});

it('o total da venda bate com os itens e com o que foi pago ou ficou a receber', function () {
    dfGravar()->assertExitCode(0);
    $vendas = DB::table('transactions')->where('business_id', $this->e)->where('invoice_no', 'like', 'DADO-TESTE-%')->get();
    expect($vendas)->toHaveCount(30)->and($vendas->where('payment_status', 'due')->count())->toBe(10);

    foreach ($vendas as $v) {
        $itens = DB::table('transaction_sell_lines')->where('transaction_id', $v->id)->selectRaw('SUM(quantity * unit_price_inc_tax) as t')->value('t');
        $pago = DB::table('transaction_payments')->where('transaction_id', $v->id)->sum('amount');
        $aberto = DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v->id)->sum('valor_aberto');
        expect(round((float) $itens, 2))->toBe(round((float) $v->final_total, 2))
            ->and(round((float) $pago + (float) $aberto, 2))->toBe(round((float) $v->final_total, 2));
    }
    // Uma venda refeita à mão: a nº 1 leva 2 adesivos A3 (15,90) e 1 camiseta (49,90) = 81,70.
    expect((float) $vendas->firstWhere('invoice_no', 'DADO-TESTE-V001')->final_total)->toBe(81.7);
});

it('o título da venda é o mesmo que o Financeiro geraria', function () {
    dfGravar()->assertExitCode(0);
    $campos = ['id', 'numero', 'tipo', 'status', 'cliente_id', 'cliente_descricao', 'valor_total', 'valor_aberto', 'emissao', 'vencimento', 'competencia_mes'];
    $titulos = fn () => DB::table('fin_titulos')->where('business_id', $this->e)->where('origem', 'venda')
        ->whereIn('origem_id', DB::table('transactions')->where('business_id', $this->e)->where('invoice_no', 'like', 'DADO-TESTE-%')->select('id'))
        ->orderBy('id')->get($campos)->map(fn ($t) => (array) $t)->all();
    $antes = $titulos();
    foreach (Transaction::where('business_id', $this->e)->where('invoice_no', 'like', 'DADO-TESTE-%')->where('payment_status', 'due')->get() as $venda) {
        app(TituloAutoService::class)->sincronizarDeTransacao($venda);
    }
    expect($antes)->toHaveCount(10)->and($titulos())->toBe($antes);
});

it('o estoque é o que entrou menos o que saiu, pelas duas contas', function () {
    dfGravar()->assertExitCode(0);
    $produtos = DB::table('products')->where('business_id', $this->e)->where('sku', 'like', 'DADO-TESTE-%')->where('enable_stock', 1)->pluck('id');
    expect($produtos)->toHaveCount(8);
    foreach ($produtos as $p) {
        $saldo = (float) DB::table('variation_location_details')->where('product_id', $p)->sum('qty_available');
        $vendido = (float) DB::table('transaction_sell_lines')->where('product_id', $p)->sum('quantity');
        $entrada = DB::table('purchase_lines')->where('product_id', $p)->first();
        $ligado = (float) DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $entrada->id)->sum('quantity');
        expect($saldo)->toBe((float) $entrada->quantity - $vendido)->and((float) $entrada->quantity_sold)->toBe($vendido)
            ->and($ligado)->toBe($vendido)->and($saldo)->toBeGreaterThan(0.0);
    }
});

it('[T0] limpar tira só o que a carga criou', function () {
    $cliente = DB::table('contacts')->insertGetId(['business_id' => $this->e, 'type' => 'customer', 'name' => 'DF fica', 'mobile' => '0', 'created_by' => $this->user]);
    DB::table('contacts')->insert(['business_id' => $this->outra, 'type' => 'customer', 'name' => 'DF outra', 'contact_id' => 'DADO-TESTE-C001', 'mobile' => '0', 'created_by' => $this->user]);
    $itens = DB::table('transaction_sell_lines')->count();
    dfGravar()->assertExitCode(0);
    $depois = dfFoto($this->e);

    dfRodar(['--limpar' => true])->expectsOutputToContain('nada foi alterado')->assertExitCode(0);
    expect(dfFoto($this->e))->toBe($depois);

    dfGravar(['--limpar' => true])->assertExitCode(0);
    expect(dfFicticios())->toBe(0)
        ->and(DB::table('products')->where('business_id', $this->e)->where('sku', 'like', 'DADO-TESTE-%')->count())->toBe(0)
        ->and(DB::table('transactions')->where('business_id', $this->e)->where('invoice_no', 'like', 'DADO-TESTE-%')->count())->toBe(0)
        ->and(DB::table('transaction_sell_lines')->count())->toBe($itens)
        ->and(DB::table('contacts')->where('id', $cliente)->exists())->toBeTrue()
        ->and(DB::table('contacts')->where('business_id', $this->outra)->where('contact_id', 'DADO-TESTE-C001')->exists())->toBeTrue();

    dfGravar()->assertExitCode(0); // dá para carregar de novo
});

it('limpar para, sem apagar nada, quando uma venda feita à mão usa um cliente fictício', function () {
    dfGravar()->assertExitCode(0);
    $cliente = DB::table('contacts')->where('business_id', $this->e)->where('contact_id', 'DADO-TESTE-C001')->value('id');
    $venda = DB::table('transactions')->insertGetId(['business_id' => $this->e, 'type' => 'sell', 'status' => 'final', 'contact_id' => $cliente,
        'invoice_no' => 'DF-MAO', 'transaction_date' => now(), 'essentials_duration' => 0, 'created_by' => $this->user]);
    $antes = dfFoto($this->e);

    dfGravar(['--limpar' => true])->expectsOutputToContain('transactions: 1 registros sem a marca')->assertExitCode(1);
    expect(dfFoto($this->e))->toBe($antes);

    DB::table('transactions')->where('id', $venda)->delete();
    dfGravar(['--limpar' => true])->assertExitCode(0);
});
