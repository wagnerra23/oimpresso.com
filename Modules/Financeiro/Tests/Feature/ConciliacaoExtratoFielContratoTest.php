<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\RecurringBilling\Services\Banking\Drivers\InterStatementDriver;
use Modules\RecurringBilling\Services\Banking\InterBankingClient;
use Modules\RecurringBilling\Services\Banking\StatementPersister;

/**
 * US-FIN-098 — a conciliação grava o que está no extrato e só liga linha a título que pode ser dela.
 *
 * Tudo pelas rotas da tela. Empresa 98 (própria) e 99 (vizinha), as duas fictícias; datas em 2031.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_*).');
    }
    Http::fake();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.conciliacao.manage'], $this->seededTenant());
    $this->actingAs($this->eu);
});

function cefConta(int $biz): int
{
    $conta = DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'CEF-'.uniqid(), 'account_number' => '1',
        'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $biz, 'account_id' => $conta, 'banco_codigo' => '001',
        'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'CEF',
        'created_at' => now(), 'updated_at' => now()]);
}

function cefTitulo(object $t, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'CEF-'.substr(uniqid(), -8),
        'tipo' => $tipo, 'status' => 'aberto', 'cliente_descricao' => 'CEF', 'valor_total' => $valor, 'valor_aberto' => $valor,
        'emissao' => '2031-04-01', 'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04', 'origem' => 'manual',
        'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param list<array{v: string, id?: string, m?: string, d?: string}> $linhas */
function cefEnviar(object $t, array $linhas, ?int $conta = null, bool $windows1252 = false): void
{
    $blocos = '';
    foreach ($linhas as $l) {
        $blocos .= '<STMTTRN><TRNTYPE>OTHER<DTPOSTED>'.($l['d'] ?? '20310410')."<TRNAMT>{$l['v']}"
            .(isset($l['id']) ? "<FITID>{$l['id']}" : '').'<MEMO>'.($l['m'] ?? 'PIX')."</STMTTRN>\n";
    }
    $conteudo = "OFXHEADER:100\n<OFX><BANKTRANLIST>\n{$blocos}</BANKTRANLIST></OFX>";
    $arquivo = UploadedFile::fake()->createWithContent('cef.ofx', $windows1252 ? mb_convert_encoding($conteudo, 'Windows-1252', 'UTF-8') : $conteudo);
    $t->post('/financeiro/conciliacao/upload', array_filter(['arquivo' => $arquivo, 'conta_bancaria_id' => $conta]))->assertRedirect();
}

function cefLinhas(object $t): Collection
{
    return DB::table('fin_bank_statement_lines')->where('business_id', $t->biz)->where('source_file', 'cef.ofx')->orderBy('id')->get();
}

function cefConfirmar(object $t, int $linha, int $titulo): void
{
    $t->post("/financeiro/conciliacao/{$linha}/match", ['titulo_id' => $titulo])->assertRedirect();
}

it('US-FIN-098 · o mesmo identificador em duas contas são duas transações', function () {
    // Conta A: +100,00. Conta B, mesmo FITID: -900,00. Entradas 100,00, saídas -900,00, líquido -800,00.
    [$a, $b] = [cefConta($this->biz), cefConta($this->biz)];
    cefEnviar($this, [['v' => '100.00', 'id' => 'CEF20310410001']], $a);
    cefEnviar($this, [['v' => '-900.00', 'id' => 'CEF20310410001']], $b);

    expect(session('success'))->toContain('1 novas')->not->toContain('ficaram de fora')
        ->and(cefLinhas($this)->pluck('conta_bancaria_id')->all())->toBe([$a, $b])
        ->and((float) cefLinhas($this)->sum('valor'))->toBe(-800.0);

    // O mesmo arquivo de novo, nas duas contas: nada entra.
    cefEnviar($this, [['v' => '100.00', 'id' => 'CEF20310410001']], $a);
    cefEnviar($this, [['v' => '-900.00', 'id' => 'CEF20310410001']], $b);
    expect(cefLinhas($this))->toHaveCount(2);
});

it('US-FIN-098 · o arquivo importado sem conta não entra de novo quando volta com a conta, nem o contrário', function () {
    $conta = cefConta($this->biz);
    cefEnviar($this, [['v' => '10.00', 'id' => 'CEF-SEM-1']]);
    cefEnviar($this, [['v' => '10.00', 'id' => 'CEF-SEM-1'], ['v' => '20.00', 'id' => 'CEF-SEM-2']], $conta);
    cefEnviar($this, [['v' => '20.00', 'id' => 'CEF-SEM-2']]);

    expect(cefLinhas($this)->map(fn ($l) => (float) $l->valor)->all())->toBe([10.0, 20.0]);
});

it('US-FIN-098 · sem conta, o identificador repetido com outro valor é avisado, não some calado', function () {
    cefEnviar($this, [['v' => '100.00', 'id' => 'CEF-REP']]);
    cefEnviar($this, [['v' => '-900.00', 'id' => 'CEF-REP']]);

    expect(session('success'))->toContain('0 novas')->toContain('1 ficaram de fora')->toContain('escolha a conta')
        ->and(cefLinhas($this))->toHaveCount(1);

    // O caminho que o aviso ensina funciona.
    cefEnviar($this, [['v' => '-900.00', 'id' => 'CEF-REP']], cefConta($this->biz));
    expect(cefLinhas($this))->toHaveCount(2);
});

it('US-FIN-098 · o banco recusa a repetição mesmo sem o código conferir, com e sem conta', function () {
    $linha = ['business_id' => $this->biz, 'fitid' => 'CEF-IDX', 'data_movimento' => '2031-04-10', 'descricao' => 'x', 'valor' => 1, 'source_file' => 'cef.ofx'];
    $conta = cefConta($this->biz);
    $gravadas = fn (array $x): int => DB::table('fin_bank_statement_lines')->insertOrIgnore($x + $linha);

    expect([$gravadas([]), $gravadas([]), $gravadas(['conta_bancaria_id' => $conta]), $gravadas(['conta_bancaria_id' => $conta]),
        $gravadas(['business_id' => $this->vizinha])])->toBe([1, 0, 1, 0, 1]);
});

it('US-FIN-098 · valor com vírgula entra inteiro', function () {
    // -1.234,56 + 1234,56 + 1234.56 + 0,10 = 1.234,66.
    cefEnviar($this, [['v' => '-1.234,56', 'id' => 'CEF-V1'], ['v' => '1234,56', 'id' => 'CEF-V2'],
        ['v' => '1234.56', 'id' => 'CEF-V3'], ['v' => '0,10', 'id' => 'CEF-V4']]);

    expect(cefLinhas($this)->map(fn ($l) => (float) $l->valor)->all())->toBe([-1234.56, 1234.56, 1234.56, 0.1])
        ->and(cefLinhas($this)->pluck('tipo')->all())->toBe(['debit', 'credit', 'credit', 'credit'])
        ->and(round((float) cefLinhas($this)->sum('valor'), 2))->toBe(1234.66);
});

it('US-FIN-098 · acento do extrato em Windows-1252 e em UTF-8 sai igual', function () {
    cefEnviar($this, [['v' => '-10.00', 'id' => 'CEF-W', 'm' => 'TRANSFERÊNCIA JOÃO']], null, true);
    cefEnviar($this, [['v' => '-10.00', 'id' => 'CEF-U', 'm' => 'TRANSFERÊNCIA JOÃO']]);

    expect(cefLinhas($this)->pluck('descricao')->all())->toBe(['TRANSFERÊNCIA JOÃO', 'TRANSFERÊNCIA JOÃO']);
});

it('US-FIN-098 · dois Pix iguais sem identificador entram os dois, e o arquivo de novo não duplica', function () {
    $pix = [['v' => '50.00'], ['v' => '50.00']];
    cefEnviar($this, $pix);
    cefEnviar($this, $pix);

    // 50,00 + 50,00 = 100,00, em duas linhas.
    expect(cefLinhas($this))->toHaveCount(2)->and((float) cefLinhas($this)->sum('valor'))->toBe(100.0);
});

it('US-FIN-098 · o outro importador de arquivo, por conta, também não perde a repetida', function () {
    $bloco = "<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20310410<TRNAMT>50.00<MEMO>PIX</STMTTRN>\n";
    $conta = cefConta($this->biz);
    $importar = fn () => app(\Modules\Financeiro\Services\Extrato\ImportarExtratoOfxService::class)
        ->importar($this->biz, $conta, "<OFX><BANKTRANLIST>\n{$bloco}{$bloco}</BANKTRANLIST></OFX>");

    expect($importar())->toMatchArray(['novas' => 2, 'creditos' => 100.0])->and($importar())->toMatchArray(['novas' => 0, 'existentes' => 2]);
});

it('US-FIN-098 · extrato do banco por API: duas entradas iguais sem identificador entram as duas, uma vez só', function () {
    $entrada = ['dataTransacao' => '2031-04-10', 'tipoOperacao' => 'C', 'valor' => '50.00', 'titulo' => 'Pix recebido', 'descricao' => 'PIX'];
    $cliente = Mockery::mock(InterBankingClient::class, fn ($m) => $m->shouldReceive('getExtrato')->andReturn([$entrada, $entrada]));
    $conta = ContaBancaria::withoutGlobalScopes()->findOrFail(cefConta($this->biz));
    $sync = fn () => app(StatementPersister::class)->gravar($conta, (new InterStatementDriver($cliente))->fetchStatement(now(), now()));

    expect($sync())->toBe(['novas' => 2, 'existentes' => 0])->and($sync())->toBe(['novas' => 0, 'existentes' => 2])
        ->and((float) DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta->id)->sum('valor'))->toBe(100.0);
});

it('US-FIN-098 · saída do banco só sugere conta a pagar; entrada, a receber', function () {
    $receber = cefTitulo($this, 'receber', 777.77);
    cefEnviar($this, [['v' => '-777.77', 'id' => 'CEF-S1']]);
    expect(cefLinhas($this)->first()->titulo_id)->toBeNull();

    $pagar = cefTitulo($this, 'pagar', 777.77);
    cefEnviar($this, [['v' => '777.77', 'id' => 'CEF-S2']]);
    expect(cefLinhas($this)->pluck('titulo_id')->all())->toBe([$pagar, $receber]);
});

it('US-FIN-098 · um título é sugerido para uma linha só, e o parcial casa pelo que falta', function () {
    $um = cefTitulo($this, 'receber', 555.55);
    $parcial = cefTitulo($this, 'receber', 1000, ['status' => 'parcial', 'valor_aberto' => 400]);
    cefEnviar($this, [['v' => '555.55', 'id' => 'CEF-U1'], ['v' => '555.55', 'id' => 'CEF-U2'], ['v' => '400.00', 'id' => 'CEF-U3'], ['v' => '1000.00', 'id' => 'CEF-U4']]);

    expect(cefLinhas($this)->pluck('titulo_id')->all())->toBe([$um, null, $parcial, null])
        ->and((float) cefLinhas($this)[2]->match_score)->toBe(1.0);
});

it('US-FIN-098 · confirmar recusa título cancelado, do lado errado e já conciliado', function () {
    $cancelado = cefTitulo($this, 'receber', 9999, ['status' => 'cancelado']);
    $pagar = cefTitulo($this, 'pagar', 30);
    $certo = cefTitulo($this, 'receber', 30, ['vencimento' => '2031-06-10']);
    cefEnviar($this, [['v' => '31.00', 'id' => 'CEF-C1'], ['v' => '30.00', 'id' => 'CEF-C2']]);
    [$l1, $l2] = cefLinhas($this)->pluck('id')->all();

    foreach ([[$cancelado, 'cancelado'], [$pagar, 'a receber']] as [$titulo, $motivo]) {
        cefConfirmar($this, $l1, $titulo);
        expect(session('error'))->toContain($motivo)->and(cefLinhas($this)->first()->status)->toBe('pendente');
    }

    // 31,00 no banco para 30,00 no título (juros): a pessoa confirmou, passa. A segunda linha não leva o mesmo.
    cefConfirmar($this, $l1, $certo);
    expect(cefLinhas($this)->first()->status)->toBe('conciliado');
    cefConfirmar($this, $l2, $certo);
    expect(session('error'))->toContain('já está conciliado')
        ->and(cefLinhas($this)->where('status', 'conciliado')->pluck('titulo_id')->all())->toBe([$certo]);
});

it('US-FIN-098 · reabrir devolve a linha, deixa registro de quem fez e não mexe no título', function () {
    $titulo = cefTitulo($this, 'receber', 44);
    cefEnviar($this, [['v' => '44.00', 'id' => 'CEF-R1']]);
    $linha = (int) cefLinhas($this)->first()->id;
    cefConfirmar($this, $linha, $titulo);

    $registros = [];
    Log::listen(function ($e) use (&$registros) {
        $registros[] = ['m' => (string) $e->message, 'c' => $e->context];
    });
    $this->post("/financeiro/conciliacao/{$linha}/reabrir")->assertRedirect();

    $l = cefLinhas($this)->first();
    $registro = collect($registros)->first(fn ($r) => str_contains($r['m'], 'conciliacao.reabrir'));
    expect([$l->status, $l->titulo_id, $l->conciliado_by])->toBe(['pendente', null, null])
        ->and($registro['c'])->toMatchArray(['line_id' => $linha, 'titulo_id' => $titulo, 'status_anterior' => 'conciliado', 'user_id' => $this->eu->id])
        ->and(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('aberto')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->count())->toBe(0);

    // Reaberta, a linha pode ser confirmada de novo com o mesmo título.
    cefConfirmar($this, $linha, $titulo);
    expect(cefLinhas($this)->first()->status)->toBe('conciliado');
});

it('US-FIN-098 · linha de outra empresa não é confirmada [T0]', function () {
    $linha = (int) DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $this->vizinha, 'fitid' => 'CEF-99', 'data_movimento' => '2031-04-10',
        'descricao' => 'x', 'valor' => 5, 'status' => 'pendente', 'source_file' => 'cef.ofx']);

    $this->post("/financeiro/conciliacao/{$linha}/match", ['titulo_id' => cefTitulo($this, 'receber', 5)])->assertNotFound();
    expect(DB::table('fin_bank_statement_lines')->where('id', $linha)->value('status'))->toBe('pendente');
});
