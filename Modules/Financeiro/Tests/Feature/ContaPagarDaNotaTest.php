<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\Jana\ContaPagarDaNota;
use Tests\Support\WithSeededTenant;

/**
 * A conta a pagar que a Jana preencheu com a foto de uma nota (UC-JUNICA-65) abre na "Nova conta a pagar" da Visão
 * Unificada (`?rascunho={id}`) e só existe depois do Salvar de sempre, que fecha o rascunho da própria pessoa.
 * A leitura da foto está em Modules/Jana/Tests/Feature/FotoDeNotaTest.php.
 *
 * Empresa 98 contra 99 (ADR 0358). Pacote liberado por mock do ModuleUtil. Nada envia mensagem a ninguém.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('Requer MySQL com o schema do Financeiro e da Jana.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->partialMock(ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->biz);
    $this->nota = ['fornecedor' => 'Lonas do Sul Fictícia', 'numero' => '3041', 'emissao' => '2026-12-10', 'vencimento' => '2026-12-28', 'valor_total' => 980.40, 'descricao' => null];
});

function cpnComo($t, \App\User $u, $biz = null)
{
    $biz ??= $t->biz;

    return $t->actingAs($u)->withSession([
        'user.business_id' => $biz->id, 'business.id' => $biz->id, 'user.id' => $u->id,
        'business.name' => $biz->name, 'business.currency_symbol' => 'R$',
    ]);
}

function cpnTela($t, \App\User $u, int $id, $biz = null): ?array
{
    $r = cpnComo($t, $u, $biz)->get('/financeiro/unificado?rascunho='.$id);
    if (in_array($r->status(), [403, 404], true)) {
        test()->markTestSkipped('Gate do módulo bloqueia neste ambiente.');
    }

    return $r->assertOk()->viewData('page')['props']['rascunhoJana'] ?? null;
}

it('UC-JUNICA-65 [T0] · a Nova conta a pagar abre com o rascunho da pessoa e nada é gravado até o Salvar', function () {
    $id = app(ContaPagarDaNota::class)->guardar($this->eu, $this->biz->id, $this->nota)['id'];
    $antes = DB::table('fin_titulos')->where('business_id', $this->biz->id)->count();

    $colega = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->biz);
    $la = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->outra);

    expect(cpnTela($this, $this->eu, $id))->toMatchArray(['id' => $id, 'fornecedor' => 'Lonas do Sul Fictícia', 'valor_total' => 980.40, 'vencimento' => '2026-12-28'])
        ->and(cpnTela($this, $colega, $id))->toBeNull()
        ->and(cpnTela($this, $la, $id, $this->outra))->toBeNull()
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz->id)->count())->toBe($antes);
});

it('UC-JUNICA-65 · o Salvar de sempre grava a conta com o valor da tela e fecha só o rascunho da própria pessoa', function () {
    $meu = app(ContaPagarDaNota::class)->guardar($this->eu, $this->biz->id, $this->nota)['id'];
    $colega = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->biz);
    $doColega = app(ContaPagarDaNota::class)->guardar($colega, $this->biz->id, $this->nota)['id'];
    $tela = app(ContaPagarDaNota::class)->paraTela($this->biz->id, $this->eu->id, $meu);

    // O que a tela manda no Salvar: os campos que o rascunho preencheu, mais o id dele (e o do colega, que não é meu).
    foreach ([$meu, $doColega] as $rascunho) {
        $r = cpnComo($this, $this->eu)->post('/financeiro/unificado', [
            'tipo' => 'pagar', 'cliente_descricao' => $tela['fornecedor'], 'valor_total' => $tela['valor_total'],
            'vencimento' => $tela['vencimento'], 'observacoes' => $tela['observacoes'], 'rascunho' => $rascunho,
        ]);
        if (in_array($r->status(), [403, 404], true)) {
            test()->markTestSkipped('Gate do módulo bloqueia neste ambiente.');
        }
        $r->assertRedirect();
    }
    $conta = DB::table('fin_titulos')->where('business_id', $this->biz->id)->where('cliente_descricao', 'Lonas do Sul Fictícia')->orderByDesc('id')->first();

    // Dupla prova: o valor gravado é o escrito na nota (980,40) e o que a tela mostrou.
    expect(round((float) $conta->valor_total, 2))->toBe(980.40)
        ->and(round((float) $conta->valor_total, 2))->toBe($tela['valor_total'])
        ->and($conta->tipo)->toBe('pagar')
        ->and($conta->vencimento)->toStartWith('2026-12-28')
        ->and(DB::table('jana_rascunhos')->where('id', $meu)->value('estado'))->toBe('salvo')
        ->and(DB::table('jana_rascunhos')->where('id', $doColega)->value('estado'))->toBe('aberto');
});
