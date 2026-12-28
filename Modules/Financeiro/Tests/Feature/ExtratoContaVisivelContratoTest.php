<?php

declare(strict_types=1);

use App\BusinessLocation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/**
 * US-FIN-098 — Extrato: o total é do período inteiro (a lista para em 500 linhas) e a conta segue a mesma
 * regra por local da tela Contas bancárias. E a transferência entre contas próprias não vira receita.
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
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
});

/** @return array{0: int, 1: int} conta do núcleo e conta do Financeiro */
function ecvConta(int $biz): array
{
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'ECV-'.uniqid(), 'account_number' => '1',
        'created_at' => now(), 'updated_at' => now()]);

    return [$conta, (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $biz, 'account_id' => $conta, 'banco_codigo' => '001',
        'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'ECV',
        'created_at' => now(), 'updated_at' => now()])];
}

function ecvProps(object $t, string $url, string $tela, array $props): \Illuminate\Testing\TestResponse
{
    $manifesto = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Data' => implode(',', $props), 'X-Inertia-Partial-Component' => $tela])->get($url);
    $t->flushHeaders();

    return $r;
}

it('US-FIN-098 · o total do extrato soma todas as linhas do período', function () {
    $this->actingAs($this->usuarioComPermissoes(['financeiro.extrato.view', 'access_all_locations'], $this->seededTenant()));
    [, $conta] = ecvConta($this->biz);
    $linha = fn (int $i, string $dia, string $tipo, float $valor) => ['business_id' => $this->biz, 'conta_bancaria_id' => $conta, 'data' => $dia,
        'valor' => $valor, 'tipo' => $tipo, 'descricao' => 'x', 'idempotency_key' => 'ecv'.$i.uniqid(), 'raw_payload' => '{}'];
    // 620 entradas de 10,00 = 6.200,00; 3 saídas de 0,10 = 0,30; uma entrada fora do período.
    $linhas = array_map(fn (int $i) => $linha($i, '2031-03-10', 'C', 10), range(1, 620));
    array_push($linhas, ...array_map(fn (int $i) => $linha($i, '2031-03-11', 'D', 0.1), range(1, 3)), ...[$linha(0, '2031-04-01', 'C', 99)]);
    DB::table('fin_extrato_lancamentos')->insert($linhas);

    $p = ecvProps($this, "/financeiro/extrato/{$conta}?from=2031-03-01&to=2031-03-31", 'Financeiro/Extrato/Index', ['totais', 'lancamentos'])->assertOk()->json('props');
    expect($p['totais'])->toEqual(['creditos' => 6200, 'debitos' => 0.3, 'count' => 623])
        ->and($p['lancamentos'])->toHaveCount(500);
});

it('US-FIN-098 · o extrato abre as mesmas contas da lista: a do local da pessoa sim, a de outro local não', function () {
    [$nucleoVe, $ve] = ecvConta($this->biz);
    [, $naoVe] = ecvConta($this->biz);
    $local = \Tests\Support\EstoqueFixture::locationId($this->biz, '-ECV-'.uniqid());
    BusinessLocation::whereKey($local)->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => $nucleoVe]])]);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'location.'.$local, 'guard_name' => 'web']);
    $pessoa = $this->usuarioComPermissoes(['financeiro.extrato.view', 'financeiro.contas_bancarias.manage'], $this->seededTenant());
    $pessoa->givePermissionTo('location.'.$local); // o local é permissão da pessoa, não do papel (User::permitted_locations)
    $this->actingAs($pessoa->fresh());

    $lista = ecvProps($this, '/financeiro/contas-bancarias', 'Financeiro/ContasBancarias/Index', ['accounts'])->assertOk()->json('props.accounts');
    expect(collect($lista)->pluck('id')->all())->toBe([$nucleoVe]);

    $this->get("/financeiro/extrato/{$ve}")->assertOk();
    $this->get("/financeiro/extrato/{$naoVe}")->assertNotFound();
    // Os lançamentos vêm em pedido separado: a recusa vale para ele também.
    ecvProps($this, "/financeiro/extrato/{$naoVe}", 'Financeiro/Extrato/Index', ['lancamentos', 'totais'])->assertNotFound();
    $this->get('/financeiro/extrato')->assertRedirect("/financeiro/extrato/{$ve}");
});

it('US-FIN-098 · conta de outra empresa não abre no extrato [T0]', function () {
    $this->actingAs($this->usuarioComPermissoes(['financeiro.extrato.view', 'access_all_locations'], $this->seededTenant()));
    [, $alheia] = ecvConta($this->vizinha);
    ecvProps($this, "/financeiro/extrato/{$alheia}", 'Financeiro/Extrato/Index', ['lancamentos', 'totais'])->assertNotFound();
});

it('US-FIN-098 · transferência entre contas próprias move os dois saldos e não vira receita nem despesa', function () {
    DB::table('business')->where('id', $this->biz)->update(['date_format' => 'd/m/Y', 'time_format' => 24]);
    DB::table('currencies')->where('id', DB::table('business')->where('id', $this->biz)->value('currency_id'))
        ->update(['thousand_separator' => '.', 'decimal_separator' => ',']);
    $this->actingAs($this->usuarioComPermissoes(['account.access', 'access_all_locations'], $this->seededTenant()));
    [[$de], [$para]] = [ecvConta($this->biz), ecvConta($this->biz)];
    $saldo = fn (int $c) => (float) DB::table('account_transactions')->where('account_id', $c)->whereNull('deleted_at')
        ->selectRaw("COALESCE(SUM(IF(type='credit', amount, -amount)), 0) s")->value('s');
    $lancado = fn () => [DB::table('fin_titulos')->count(), DB::table('fin_titulo_baixas')->count(), DB::table('fin_caixa_movimentos')->count()];
    $antes = $lancado();

    $this->post('/account/fund-transfer', ['amount' => '1.234,56', 'from_account' => $de, 'to_account' => $para, 'operation_date' => '10/03/2031 10:00'])->assertRedirect();

    // -1.234,56 de um lado, +1.234,56 do outro: a soma é zero.
    expect([$saldo($de), $saldo($para)])->toBe([-1234.56, 1234.56])->and($lancado())->toBe($antes);
});
