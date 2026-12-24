<?php
// @covers-us US-CRM-107

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

use Modules\Crm\Services\Vendas\FechamentoService;

/** Negócio com proposta aceita e as funções de fechar ligadas. */
function vdAceito(\App\User $u, array $x = [], ?array $proposta = null): int
{
    vdLigar(['negocio_completo', 'fechamento']);
    $n = vdNegocio($u, $x);
    [, $t] = vdPropostaEnviada($u, $n, $proposta);
    app(\Modules\Crm\Services\Vendas\OfertaService::class)->decidir($t, true, ['opcao' => 1, 'nome' => 'Joana Lima'], '10.0.0.1', 'teste');

    return $n;
}

it('UC-VDFEC-01 · só ganha com cliente e com proposta aceita ou valor confirmado', function () {
    vdLigar(['negocio_completo', 'fechamento']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/funil/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasErrors('etapa');
    $semCliente = vdNegocio($u, ['valor_confirmado' => 1]);
    DB::table('crm_deals')->where('id', $semCliente)->update(['contact_id' => null]);
    $this->actingAs($u)->post("/crm/negocios/{$semCliente}/etapa", ['etapa' => 'ganho'])->assertSessionHasErrors('geral');
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_confirmado' => true]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    expect(vdD($n)->stage)->toBe('ganho')->and(vdD($semCliente)->stage)->toBe('lead');
});

it('UC-VDFEC-02 · ganho vira contrato com itens, valor, quem aceitou e o prometido, e a implantação nasce com as tarefas', function () {
    $u = vdGerente();
    $n = vdAceito($u, ['qualificacao' => json_encode(['ramo' => 'grafica'])]);
    vdLigar('implantacao');
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho', 'prometido' => 'Treinar no sábado'])->assertSessionHasNoErrors();
    $c = app(FechamentoService::class)->contrato(98, $n);
    expect($c['valor_mensal'])->toBe(99.99)->and($c['valor_unico'])->toBe(1000.0)->and($c['itens'])->toHaveCount(2)->and($c['aceito_por'])->toBe('Joana Lima')->and($c['prometido'])->toBe('Treinar no sábado')->and($c['assinatura_id'])->toBeNull();
    $i = DB::table('crm_implantacoes')->where('deal_id', $n)->first();
    expect($i->ramo)->toBe('grafica')->and($i->prometido)->toBe('Treinar no sábado')->and((int) $i->horas_vendidas)->toBe(10)->and((float) $i->valor_vendido)->toBe(1000.0);
    expect(DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i->id)->whereNotNull('prazo')->count())->toBeGreaterThan(8);
    expect(substr((string) $this->actingAs($u)->get("/crm/negocios/{$n}/contrato/pdf")->assertOk()->getContent(), 0, 4))->toBe('%PDF');
});

it('UC-VDFEC-03 · a mensalidade nasce só quando pedem, com o valor aceito, e não cobra antes do dia escolhido', function () {
    $u = vdGerente();
    $n = vdAceito($u);
    vdLigar('mensalidade_do_contrato');
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho']);
    $contato = (int) vdD($n)->contact_id;
    $conta = fn () => DB::table('rb_subscriptions')->where('contact_id', $contato)->count();
    expect($conta())->toBe(0);
    $dia = today()->addDays(40)->toDateString();
    $this->actingAs(vdPessoa('beto'))->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => $dia])->assertForbidden();
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => today()->subDay()->toDateString()])->assertSessionHasErrors('geral');
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => $dia])->assertSessionHasNoErrors();
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => $dia])->assertSessionHasErrors('geral');
    expect($conta())->toBe(1);
    $s = DB::table('rb_subscriptions')->where('contact_id', $contato)->first();
    expect(substr((string) $s->next_due_date, 0, 10))->toBe($dia)->and(json_decode($s->metadata, true)['valor'])->toBe('99.99');
    $gera = app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class);
    $gera->run(98, today()->addDays(39)->toDateString(), somenteSubscriptions: [(int) $s->id]);
    expect(DB::table('rb_invoices')->where('subscription_id', $s->id)->count())->toBe(0);
    $gera->run(98, $dia, somenteSubscriptions: [(int) $s->id]);
    expect(DB::table('rb_invoices')->where('subscription_id', $s->id)->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([99.99]);
});

it('UC-VDFEC-04 · aditivo soma no contrato que já existe e só muda a mensalidade quando alguém confirma', function () {
    $u = vdGerente();
    $n = vdAceito($u);
    vdLigar(['mensalidade_do_contrato', 'funis_proprios']);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho']);
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => today()->addDays(5)->toDateString()])->assertSessionHasNoErrors();
    $f = app(\Modules\Crm\Services\Vendas\FunilDaEmpresa::class)->salvar(98, null, 'Clientes', 'cliente', [['rotulo' => 'Ideia', 'chance' => 50]]);
    $m = vdAceito($u, ['contact_id' => vdD($n)->contact_id, 'funil_id' => $f, 'stage' => 'ideia'], vdProposta(['opcoes' => [['itens' => [['descricao' => 'Usuário a mais', 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => 20]]]]]));
    $this->actingAs($u)->post("/crm/negocios/{$m}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $c = app(FechamentoService::class)->contrato(98, $m);
    expect($c['aditivo'])->toBeTrue()->and($c['mensal_com_aditivos'])->toBe(119.99)->and($c['cobra_hoje'])->toBe(99.99)->and($c['mensalidade_diferente'])->toBeTrue();
    $this->actingAs($u)->patch("/crm/negocios/{$m}/mensalidade", ['valor_visto' => 1])->assertSessionHasErrors('geral');
    $this->actingAs($u)->patch("/crm/negocios/{$m}/mensalidade", ['valor_visto' => 119.99])->assertSessionHasNoErrors();
    expect(app(FechamentoService::class)->contrato(98, $n)['cobra_hoje'])->toBe(119.99)->and(DB::table('rb_subscriptions')->where('contact_id', vdD($n)->contact_id)->count())->toBe(1);
});

it('UC-VDFEC-05 · reabrir o ganho desfaz contrato e implantação que ninguém tocou, e recusa se já há mensalidade ou tarefa feita', function () {
    $u = vdGerente();
    vdLigar('implantacao');
    $n = vdAceito($u);
    $ganha = fn () => $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $reabre = fn () => $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'negociacao', 'motivo' => 'Marquei errado']);
    $ganha();
    $reabre()->assertSessionHasNoErrors();
    expect(DB::table('crm_fechamentos')->where('deal_id', $n)->count())->toBe(0)->and(DB::table('crm_implantacoes')->where('deal_id', $n)->count())->toBe(0);
    $ganha();
    DB::table('crm_implantacao_tarefas')->whereIn('implantacao_id', DB::table('crm_implantacoes')->where('deal_id', $n)->pluck('id'))->limit(1)->update(['feita_em' => now()]);
    $reabre()->assertSessionHasErrors('geral');
    expect(vdD($n)->stage)->toBe('ganho');
});

it('UC-VDFEC-06 · contrato e mensalidade de outra empresa dão 404 [T0]', function () {
    vdLigar(['negocio_completo', 'fechamento', 'mensalidade_do_contrato'], 99);
    $e = vdGerente(99);
    $n = vdNegocio($e, ['valor_confirmado' => 1], 99);
    app(\Modules\Crm\Services\Vendas\NegocioService::class)->mover(99, $n, 'ganho', [], $e->id);
    vdLigar(['negocio_completo', 'fechamento', 'mensalidade_do_contrato']);
    $g = vdGerente();
    $this->actingAs($g)->get("/crm/negocios/{$n}/contrato/pdf")->assertNotFound();
    $this->actingAs($g)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => today()->addDay()->toDateString()])->assertNotFound();
});
