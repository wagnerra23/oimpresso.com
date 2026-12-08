<?php

declare(strict_types=1);
// @covers-us US-ASSOC-024
// Cobre UC-AMB-75 e UC-AMB-76 (Public/Membro.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Pagar a mensalidade" na área do associado (fecha a falta da US-ASSOC-024: o link de pagamento do
 * portal). O botão não calcula valor: gera o link de pagamento do Financeiro (US-FIN-081) para a
 * mensalidade em aberto mais antiga e leva à página pública dele, que cobra o saldo do título como
 * está gravado.
 *
 * Tenant 98 × 99 (ADR 0358): o pacote fica ligado só para a 98. Nunca biz=4. Nomes fictícios.
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('np_pacientes')
        || ! Schema::hasTable('fin_titulo_links_pagamento') || ! Schema::hasTable('rb_subscriptions')
        || ! Schema::hasColumn('assoc_associacoes', 'mensalidade_valor')
        || ! app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)) {
        $this->markTestSkipped('Exige MySQL com Associacoes, NucleoPaciente, RecurringBilling e Financeiro (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->links = app(LinkDoAppDaAssociada::class);
    config(['financeiro.link_pagamento.enabled' => true]);
    // A cota do throttle é por IP e não por rota: outros testes com o mesmo limite, em paralelo, gastam a
    // mesma cota (deu 429 no CI). O limite não é o contrato aqui; o teste irmão da jornada faz o mesmo.
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
});

/** Associado com contato fictício e aceite `associada`, numa associação nova da empresa dada. */
function apmAssociada(int $biz, int $userId, array $assocAttrs = []): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Pagar '.uniqid(), 'cidade' => 'Cidade Fixture'] + $assocAttrs)->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associado Pagar '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);
    // SUPERADMIN: idem.
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => 'associada',
        'versao' => (string) config('associacoes.consentimento_versoes.associada'), 'concedido_em' => now(), 'canal' => 'cadastro',
    ]);

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

function apmMensalidade($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/associacoes/m/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();

    return (array) $r->json('props.mensalidade');
}

function apmEntrar($t, array $g): void
{
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
}

function apmTituloEmAberto(int $biz, Associada $a): object
{
    $t = app(MensalidadesDaAssociada::class)->titulosDeMensalidade($biz, [(int) $a->contact_id])
        ->filter(fn ($x) => in_array($x->status, ['aberto', 'parcial'], true))->sortBy('vencimento')->first();
    expect($t)->not->toBeNull();

    return $t;
}

it('UC-AMB-75 · com mensalidade em aberto, "Pagar a mensalidade" gera o link do Financeiro para o título dela e leva à página de Pix ou boleto', function () {
    $a = apmAssociada($this->b98, (int) $this->u98->id, ['mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    app(MensalidadesDaAssociada::class)->gerar($a);
    $titulo = apmTituloEmAberto($this->b98, $a);

    $g = $this->links->emitir($a);
    apmEntrar($this, $g);
    $m = apmMensalidade($this, $g['token']);
    expect($m['pagar_url'])->toBe('/associacoes/m/'.$g['token'].'/mensalidade/pagar');

    $r = $this->postJson($m['pagar_url'])->assertOk()->assertJsonPath('ok', true);
    $url = (string) $r->json('url');
    expect($url)->toMatch('#^/pagar/[A-Za-z0-9]{48}$#');

    // O link é do título em aberto dele, na empresa do token — e mais nenhum.
    $token = substr($url, strlen('/pagar/'));
    $linhas = DB::table('fin_titulo_links_pagamento')->where('token_hash', LinkDePagamentoDoTitulo::hash($token))->get();
    expect($linhas)->toHaveCount(1)
        ->and((int) $linhas[0]->business_id)->toBe($this->b98)
        ->and((int) $linhas[0]->titulo_id)->toBe((int) $titulo->id);

    // A página pública cobra o saldo do título como está gravado (nenhum valor calculado na área).
    $pagina = app(LinkDePagamentoDoTitulo::class)->paraCliente($token);
    expect($pagina)->not->toBeNull()
        ->and($pagina['valor_aberto'])->toBe(round((float) $titulo->valor_aberto, 2))
        ->and($pagina['situacao'])->toBe('aberto');

    // Pedir de novo fecha o link anterior: só um vale por título.
    $this->postJson($m['pagar_url'])->assertOk();
    expect(DB::table('fin_titulo_links_pagamento')->where('business_id', $this->b98)->where('titulo_id', $titulo->id)->where('expira_em', '>', now())->count())->toBe(1);
});

it('UC-AMB-76 · sem PIN, com o pagamento on-line desligado, sem nada em aberto ou de outra empresa: nenhum link é gerado', function () {
    $a = apmAssociada($this->b98, (int) $this->u98->id, ['mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    app(MensalidadesDaAssociada::class)->gerar($a);
    $titulo = apmTituloEmAberto($this->b98, $a);
    $contaLinks = fn () => DB::table('fin_titulo_links_pagamento')->where('business_id', $this->b98)->where('titulo_id', $titulo->id)->count();

    // Sem o PIN do app: 403 e nada gravado.
    $g = $this->links->emitir($a);
    $this->postJson('/associacoes/m/'.$g['token'].'/mensalidade/pagar')->assertForbidden();
    expect($contaLinks())->toBe(0);

    // Pagamento on-line desligado no Financeiro: o botão some e a rota responde 404.
    apmEntrar($this, $g);
    config(['financeiro.link_pagamento.enabled' => false]);
    expect(apmMensalidade($this, $g['token'])['pagar_url'])->toBeNull();
    $this->postJson('/associacoes/m/'.$g['token'].'/mensalidade/pagar')->assertNotFound();
    expect($contaLinks())->toBe(0);
    config(['financeiro.link_pagamento.enabled' => true]);

    // O colega sem mensalidade não tem botão nem consegue gerar link (nem o do outro).
    $colega = apmAssociada($this->b98, (int) $this->u98->id);
    $gc = $this->links->emitir($colega);
    apmEntrar($this, $gc);
    expect(apmMensalidade($this, $gc['token'])['pagar_url'])->toBeNull();
    $this->postJson('/associacoes/m/'.$gc['token'].'/mensalidade/pagar')->assertNotFound()->assertJsonPath('erro', 'nada_em_aberto');
    expect($contaLinks())->toBe(0);

    // Associado da 99 (empresa sem o pacote): o link dele não abre a área nem gera pagamento.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = apmAssociada($this->b99, (int) $u99->id);
    $antes99 = DB::table('fin_titulo_links_pagamento')->where('business_id', $this->b99)->count();
    $g99 = $this->links->emitir($a99);
    $this->postJson('/associacoes/m/'.$g99['token'].'/mensalidade/pagar')->assertNotFound();
    expect(DB::table('fin_titulo_links_pagamento')->where('business_id', $this->b99)->count())->toBe($antes99);
});
