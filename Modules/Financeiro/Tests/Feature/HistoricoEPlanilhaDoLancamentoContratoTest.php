<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Financeiro\Services\Jana\CaixaAoLado;

/**
 * US-FIN-098 — três caminhos que funcionavam sem teste: o histórico diz quem lançou e quem baixou, a
 * planilha traz os valores certos, e a ficha do caixa ao lado da conversa usa o mesmo saldo da projeção.
 *
 * Empresa 98 (própria) e 99 (vizinha), fictícias.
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
    $this->permissoes = ['financeiro.dashboard.view', 'financeiro.lancamentos.create', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_bancarias.manage', 'access_all_locations'];
    $this->eu = $this->usuarioComPermissoes($this->permissoes, $this->seededTenant());
    $this->actingAs($this->eu);
});

it('US-FIN-098 · o histórico do lançamento mostra quem criou e quem baixou, e o de outra empresa não abre', function () {
    $conta = DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1',
        'account_id' => DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'HPL', 'account_number' => '1']),
        'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'HPL']);
    $this->eu->forceFill(['first_name' => 'Pessoa Que Lança', 'last_name' => '', 'surname' => ''])->save();
    $this->post('/financeiro/unificado', ['tipo' => 'receber', 'valor_total' => '99.90', 'vencimento' => now()->toDateString(), 'cliente_descricao' => 'HPL historico'])->assertSessionHasNoErrors();
    $titulo = (int) DB::table('fin_titulos')->where('cliente_descricao', 'HPL historico')->value('id');

    $caixa = $this->usuarioComPermissoes($this->permissoes, $this->seededTenant());
    $caixa->forceFill(['first_name' => 'Pessoa Que Baixa', 'last_name' => '', 'surname' => ''])->save();
    $this->actingAs($caixa)->post("/financeiro/unificado/{$titulo}/baixar", ['conta_bancaria_id' => $conta])->assertSessionHasNoErrors();

    $historico = collect($this->getJson("/financeiro/unificado/{$titulo}/audit")->assertOk()->json('entries'));
    expect($historico->firstWhere('event', 'created')['who'])->toContain('Pessoa Que Lança')
        ->and($historico->firstWhere('diff.to', 'quitado')['who'])->toContain('Pessoa Que Baixa');

    $vizinha = $this->usuarioComPermissoes($this->permissoes, $this->seededSupportClientTenant());
    $this->flushSession();
    $this->actingAs($vizinha)->getJson("/financeiro/unificado/{$titulo}/audit")->assertNotFound();
});

it('US-FIN-098 · a planilha dos lançamentos escolhidos traz os valores com vírgula, e só da empresa', function () {
    $novo = fn (int $biz, string $nome, float $total, float $aberto) => (int) DB::table('fin_titulos')->insertGetId(['business_id' => $biz, 'numero' => 'HPL-'.substr(uniqid(), -8),
        'tipo' => 'receber', 'status' => $aberto < $total ? 'parcial' : 'aberto', 'cliente_descricao' => $nome, 'valor_total' => $total, 'valor_aberto' => $aberto,
        'emissao' => '2031-03-01', 'vencimento' => '2031-03-10', 'competencia_mes' => '2031-03', 'origem' => 'manual', 'created_by' => $this->eu->id]);
    $ids = [$novo($this->biz, 'Um; com ponto e vírgula', 1234.5, 1234.5), $novo($this->biz, 'Dois', 1000, 0.07)];

    $csv = $this->post('/financeiro/unificado/bulk', ['action' => 'exportar_csv', 'ids' => $ids])->streamedContent();
    $linhas = collect(explode("\n", trim($csv)))->skip(1)->map(fn (string $l) => str_getcsv($l, ';', '"', '\\'))->keyBy(3);
    expect($linhas)->toHaveCount(2)
        ->and(array_slice($linhas['Um; com ponto e vírgula'], 9, 2))->toBe(['1234,50', '1234,50'])
        ->and(array_slice($linhas['Dois'], 9, 2))->toBe(['1000,00', '0,07']);

    $alheio = $novo((int) $this->seededSupportClientTenant()->id, 'Alheio', 5, 5);
    $r = $this->post('/financeiro/unificado/bulk', ['action' => 'exportar_csv', 'ids' => [...$ids, $alheio]]);
    $corpo = $r->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : (string) $r->getContent();
    expect($corpo)->not->toContain('Alheio');
});

it('UC-FUNI-38 · na planilha, a venda sai com o número dela, e não com o interno', function () {
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => DB::table('business_locations')->where('business_id', $this->biz)->value('id'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'HPL-1001', 'transaction_date' => now(), 'final_total' => 50, 'created_by' => $this->eu->id]);
    $titulo = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $this->biz, 'numero' => 'HPL-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => "Padaria Fictícia · #V-{$venda}", 'valor_total' => 50, 'valor_aberto' => 50, 'emissao' => '2031-03-01', 'vencimento' => '2031-03-10',
        'competencia_mes' => '2031-03', 'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $this->eu->id]);

    expect($this->post('/financeiro/unificado/bulk', ['action' => 'exportar_csv', 'ids' => [$titulo]])->streamedContent())
        ->toContain('Padaria Fictícia · Venda HPL-1001')->not->toContain("#V-{$venda}");
});

it('US-FIN-098 · a ficha do caixa ao lado da conversa mostra o saldo quando só o núcleo o tem', function () {
    $valor = function (string $campo): string {
        $ficha = app(CaixaAoLado::class)->ficha($this->eu, $this->biz, 7);

        return (string) (collect($ficha->campos)->firstWhere('chave', $campo)['valor'] ?? '');
    };
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['saldo_cached' => null]);
    DB::table('account_transactions')->whereIn('account_id', DB::table('accounts')->where('business_id', $this->biz)->select('id'))->delete();
    expect($valor('saldo'))->toBe('Nenhuma conta com saldo informado');

    $this->post('/financeiro/contas-bancarias', ['name' => 'HPL caixa', 'opening_balance' => '1500'])->assertRedirect();
    expect($valor('saldo'))->toContain('1.500,00');
});
