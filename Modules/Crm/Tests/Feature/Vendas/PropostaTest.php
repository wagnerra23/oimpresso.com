<?php
// @covers-us US-CRM-104
// @covers-us US-CRM-105
// @covers-us US-CRM-106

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

use Modules\Crm\Services\Vendas\OfertaService;

it('UC-VDPRO-01 · proposta com mensalidade, implantação e desconto: a conta é do servidor, em centavos', function () {
    vdLigar('proposta_com_itens');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $d = vdProposta(desconto: 10);
    $d['opcoes'][0]['itens'][0]['total'] = 1; // o que a tela mandar de total não vale
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", $d)->assertSessionHasNoErrors()->assertRedirect("/crm/negocios/{$n}");
    $o = DB::table('crm_ofertas')->where('deal_id', $n)->first();
    $op = json_decode($o->opcoes, true)[0];
    // 33,33 × 3 = 99,99; menos 10% = 89,991 → 89,99
    expect($op['mensal'])->toBe('89.99')->and($op['unico'])->toBe('1000.00')->and($op['desconto'])->toBe('10.00')->and($op['valor_do_negocio'])->toBe('1089.99');
    expect(round((float) DB::table('crm_oferta_itens')->where('oferta_id', $o->id)->sum('total'), 2))->toBe(1089.99);
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(['opcoes' => [['itens' => [['descricao' => 'x', 'tipo' => 'mensal', 'quantidade' => -1, 'preco' => 1]]]]]))->assertSessionHasErrors();
    $this->actingAs(vdPessoa('sem', ['crm.funil.ver']))->post("/crm/negocios/{$n}/proposta", vdProposta())->assertForbidden();
});

it('UC-VDPRO-02 · o cliente aceita pelo link com nome e data, e fica guardado o que ele viu; aceitar de novo não grava outro', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$id, $t] = vdPropostaEnviada($u, $n);
    expect(DB::table('crm_ofertas')->where('id', $id)->value('token_hash'))->toBe(hash('sha256', $t));
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Jo', 'li' => true])->assertSessionHasErrors('nome');
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Joana Lima'])->assertSessionHasErrors('li');
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Joana Lima', 'cargo' => 'Dona', 'li' => true])->assertRedirect("/proposta/{$t}")->assertSessionHasNoErrors();
    $a = DB::table('crm_ofertas')->where('id', $id)->first();
    expect($a->situacao)->toBe('aceita')->and($a->decidida_por)->toBe('Joana Lima')->and($a->decidida_em)->not->toBeNull()->and($a->retrato_hash)->toBe(hash('sha256', $a->retrato))->and(json_decode($a->retrato, true)['proposta']['opcoes'][0]['mensal'])->toEqual(99.99);
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Outra Pessoa', 'li' => true]);
    $this->post("/proposta/{$t}/recusar", ['motivo' => 'Mudei de ideia']);
    $b = DB::table('crm_ofertas')->where('id', $id)->first();
    expect($b->decidida_por)->toBe('Joana Lima')->and($b->retrato)->toBe($a->retrato)->and($b->situacao)->toBe('aceita');
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('texto', 'like', '%aceita por%')->count())->toBe(1)->and((float) vdD($n)->valor_estimado)->toBe(1099.99);
});

it('UC-VDPRO-03 · depois da validade o cliente não aceita mais', function () {
    $u = vdPessoa('ana');
    [$id, $t] = vdPropostaEnviada($u, vdNegocio($u));
    DB::table('crm_ofertas')->where('id', $id)->update(['valida_ate' => today()->toDateString()]);
    $this->travelTo(today()->endOfDay()->subMinute(), fn () => expect(app(OfertaService::class)->paraCliente($t)['situacao'])->toBe('aberta'));
    DB::table('crm_ofertas')->where('id', $id)->update(['valida_ate' => today()->subDay()->toDateString()]);
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Joana Lima', 'li' => true])->assertSessionHasErrors('geral');
    expect(DB::table('crm_ofertas')->where('id', $id)->value('situacao'))->toBe('enviada');
});

it('UC-VDPRO-04 · mudar depois de enviada cria versão nova, e o link antigo deixa de valer', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$id, $t] = vdPropostaEnviada($u, $n);
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta/{$id}", vdProposta(['titulo' => 'Mais barata', 'edicao' => 1], 5))->assertSessionHasNoErrors();
    $v = DB::table('crm_ofertas')->where('deal_id', $n)->orderBy('versao')->get();
    expect($v)->toHaveCount(2)->and($v[0]->situacao)->toBe('substituida')->and($v[1]->numero)->toBe($v[0]->numero)->and((int) $v[1]->versao)->toBe(2)->and($v[0]->titulo)->toBe('Proposta do sistema');
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Joana Lima', 'li' => true])->assertSessionHasErrors(['geral' => OfertaService::AVISO['substituida']]);
    // rascunho corrige na mesma versão
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta/{$v[1]->id}", vdProposta(['titulo' => 'Corrigida', 'edicao' => 0]));
    expect(DB::table('crm_ofertas')->where('deal_id', $n)->count())->toBe(2);
});

it('UC-VDPRO-05 · o cliente recusa e diz o motivo', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$id, $t] = vdPropostaEnviada($u, $n);
    $this->post("/proposta/{$t}/recusar", ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post("/proposta/{$t}/recusar", ['motivo' => 'Ficou acima do que posso'])->assertSessionHasNoErrors();
    $o = DB::table('crm_ofertas')->where('id', $id)->first();
    expect($o->situacao)->toBe('recusada')->and($o->motivo)->toBe('Ficou acima do que posso');
});

it('UC-VDPRO-06 · página e PDF do cliente abrem sem login, sem dado interno; token errado é 404', function () {
    $u = vdPessoa('ana');
    [$id, $t] = vdPropostaEnviada($u, vdNegocio($u));
    auth()->logout();
    $r = $this->get("/proposta/{$t}")->assertOk();
    expect($r->headers->get('X-Robots-Tag'))->toContain('noindex')->and($r->headers->get('Referrer-Policy'))->toBe('no-referrer');
    $p = app(OfertaService::class)->paraCliente($t);
    expect(array_intersect(array_keys($p), ['niveis_exigidos', 'desconto_pct', 'created_by', 'business_id', 'deal_id']))->toBe([]);
    expect(substr((string) $this->get("/proposta/{$t}/pdf")->assertOk()->getContent(), 0, 4))->toBe('%PDF');
    $this->get('/proposta/'.str_repeat('a', 48))->assertNotFound();
    $this->get("/proposta/{$id}")->assertNotFound();
});

it('UC-VDPRO-07 · mostra se o cliente abriu e quando; a equipe abrindo não conta', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$id, $t] = vdPropostaEnviada($u, $n);
    $this->actingAs($u)->get("/proposta/{$t}")->assertOk();
    expect((int) DB::table('crm_ofertas')->where('id', $id)->value('aberturas'))->toBe(0);
    auth()->logout();
    $this->get("/proposta/{$t}")->assertOk();
    $this->get("/proposta/{$t}")->assertOk();
    $o = app(OfertaService::class)->doNegocio(98, $n)[0];
    expect($o['aberturas'])->toBe(2)->and($o['aberta_em'])->not->toBeNull();
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('texto', 'O cliente abriu a proposta')->count())->toBe(1);
});

it('UC-VDPRO-08 · desconto acima do limite espera o gerente; quem fez não aprova; mudar pede aprovação de novo', function () {
    vdLigar(['proposta_com_itens', 'aprovar_desconto', 'negocio_completo']);
    vdAjuste('desconto', ['limite' => 10, 'limite_2' => 20]);
    $u = vdPessoa('ana', ['crm.funil.ver', 'crm.funil.editar', 'crm.vendas.gerir']);
    $n = vdNegocio($u);
    // o item caro sem desconto não esconde os 15% do outro
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(desconto: 15))->assertSessionHas('success', 'Proposta salva. O desconto espera aprovação.');
    $id = (int) DB::table('crm_ofertas')->where('deal_id', $n)->value('id');
    $this->actingAs($u)->postJson("/crm/ofertas/{$id}/link")->assertStatus(422);
    $this->actingAs($u)->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertSessionHasErrors('geral');
    $this->actingAs(vdPessoa('beto'))->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertForbidden();
    $this->actingAs(vdGerente())->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertSessionHasNoErrors();
    $this->actingAs($u)->postJson("/crm/ofertas/{$id}/link")->assertOk();
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(desconto: 10));
    expect(DB::table('crm_ofertas')->where('deal_id', $n)->orderByDesc('id')->value('situacao'))->toBe('rascunho');
});

it('UC-VDPRO-09 · desconto muito alto pede dois níveis, de pessoas diferentes', function () {
    vdLigar(['proposta_com_itens', 'aprovar_desconto']);
    $dono = vdPessoa('dono', ['crm.funil.ver', 'crm.vendas.gerir']);
    vdAjuste('desconto', ['limite' => 10, 'limite_2' => 20, 'aprovadores_2' => [$dono->id]]);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $id = app(OfertaService::class)->salvar(98, $n, null, vdProposta(desconto: 30), $u->id);
    $aprova = fn ($q) => $this->actingAs($q)->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true]);
    $aprova(vdGerente())->assertSessionHasNoErrors();
    expect(DB::table('crm_ofertas')->where('id', $id)->value('situacao'))->toBe('aprovacao');
    $aprova(vdGerente())->assertSessionHasErrors('geral');
    $aprova($dono)->assertSessionHasNoErrors();
    expect(DB::table('crm_ofertas')->where('id', $id)->value('situacao'))->toBe('liberada');
});

it('UC-VDPRO-10 · com a tabela ligada o vendedor não inventa valor; o preço vem dela e só o desconto muda', function () {
    vdLigar(['proposta_com_itens', 'tabela_de_precos']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs(vdGerente())->post('/crm/vendas/ajustes/precos', ['nome' => 'Plano fictício', 'tipo' => 'mensal', 'preco' => 150])->assertSessionHasNoErrors();
    $t = (int) DB::table('crm_tabela_precos')->where('business_id', 98)->value('id');
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta())->assertSessionHasErrors('geral');
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(['opcoes' => [['itens' => [['tabela_id' => $t, 'quantidade' => 2, 'preco' => 1]]]]]))->assertSessionHasNoErrors();
    expect(json_decode(DB::table('crm_ofertas')->where('deal_id', $n)->value('opcoes'), true)[0]['mensal'])->toBe('300.00');
    $alheia = (int) DB::table('crm_tabela_precos')->insertGetId(['business_id' => 99, 'nome' => 'x', 'tipo' => 'mensal', 'preco' => 1]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(['opcoes' => [['itens' => [['tabela_id' => $alheia, 'quantidade' => 1]]]]]))->assertSessionHasErrors('geral');
});

it('UC-VDPRO-11 · duas opções na mesma proposta e preço por loja da rede: vale a que o cliente escolhe', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $item = fn (float $p, ?string $l = null) => ['descricao' => 'Plano', 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => $p, 'loja' => $l];
    [$id, $t] = vdPropostaEnviada($u, $n, vdProposta(['opcoes' => [['nome' => 'Básica', 'itens' => [$item(100)]], ['nome' => 'Rede', 'itens' => [$item(90, 'Centro'), $item(80, 'Praia')]]]]));
    expect(array_column(app(OfertaService::class)->paraCliente($t)['opcoes'][1]['itens'], 'loja'))->toBe(['Centro', 'Praia']);
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 3, 'nome' => 'Joana Lima', 'li' => true])->assertSessionHasErrors('geral');
    $this->post("/proposta/{$t}/aceitar", ['opcao' => 2, 'nome' => 'Joana Lima', 'li' => true])->assertSessionHasNoErrors();
    expect((float) vdD($n)->valor_estimado)->toBe(170.0)->and((int) DB::table('crm_ofertas')->where('id', $id)->value('opcao_aceita'))->toBe(2);
});

it('UC-VDPRO-12 · proposta vencendo ou nunca aberta aparece para retorno', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    [$vence] = vdPropostaEnviada($u, vdNegocio($u), vdProposta(['valida_ate' => today()->addDay()->toDateString()]));
    [$fria] = vdPropostaEnviada($u, vdNegocio($u));
    [$boa] = vdPropostaEnviada($u, vdNegocio($u));
    DB::table('crm_ofertas')->where('id', $vence)->update(['aberta_em' => now()]);
    DB::table('crm_ofertas')->where('id', $fria)->update(['enviada_em' => now()->subDays(3)]);
    $l = collect(vdProp($u, '/crm/vendas', 'Crm/Vendas/Index', 'hoje')['propostas'])->pluck('motivo', 'id')->all();
    expect($l)->toBe([$vence => 'Vence em 1 dia(s)', $fria => 'O cliente ainda não abriu'])->and($l)->not->toHaveKey($boa);
});

it('UC-VDPRO-13 · proposta de migração mostra ao cliente o que muda no preço e no uso', function () {
    $u = vdPessoa('ana');
    [, $t] = vdPropostaEnviada($u, vdNegocio($u), vdProposta(['comparativo' => [['item' => 'Acesso', 'hoje' => 'Só no computador da loja', 'depois' => 'De qualquer lugar']]]));
    expect(app(OfertaService::class)->paraCliente($t)['comparativo'][0]['depois'])->toBe('De qualquer lugar');
});

it('UC-VDPRO-14 · o texto pronto traz o primeiro nome, a validade e o link, e nada é enviado', function () {
    vdLigar('proposta_com_itens');
    \Illuminate\Support\Facades\Notification::fake();
    \Illuminate\Support\Facades\Mail::fake();
    \Illuminate\Support\Facades\Http::fake();
    $u = vdPessoa('ana');
    $n = vdNegocio($u, ['contact_id' => vdContato(['name' => 'Joana Lima'])]);
    $id = app(OfertaService::class)->salvar(98, $n, null, vdProposta(), $u->id);
    $r = $this->actingAs($u)->postJson("/crm/ofertas/{$id}/link")->assertOk()->json();
    expect($r['texto'])->toContain('Oi, Joana!')->toContain(today()->addDays(10)->format('d/m/Y'))->toContain($r['url']);
    \Illuminate\Support\Facades\Notification::assertNothingSent();
    \Illuminate\Support\Facades\Mail::assertNothingSent();
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('UC-VDPRO-15 · proposta de outra empresa: abrir, mudar, mandar, aprovar e PDF dão 404 [T0]', function () {
    vdLigar(['proposta_com_itens'], 99);
    $e = vdPessoa('eva', biz: 99);
    $n = vdNegocio($e, [], 99);
    $id = app(OfertaService::class)->salvar(99, $n, null, vdProposta(), $e->id);
    vdLigar('proposta_com_itens');
    $g = vdGerente();
    $this->actingAs($g)->get("/crm/negocios/{$n}/proposta/{$id}")->assertNotFound();
    $this->actingAs($g)->post("/crm/negocios/{$n}/proposta/{$id}", vdProposta(['edicao' => 0]))->assertNotFound();
    $this->actingAs($g)->postJson("/crm/ofertas/{$id}/link")->assertNotFound();
    $this->actingAs($g)->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertNotFound();
    $this->actingAs($g)->get("/crm/ofertas/{$id}/pdf")->assertNotFound();
    $this->actingAs($g)->post('/crm/negocios/'.vdNegocio($g)."/proposta/{$id}", vdProposta(['edicao' => 0]))->assertNotFound();
});

it('UC-VDPRO-16 · repete uma proposta já feita noutro negócio; a de colega que não vejo e a da vizinha não aparecem nem abrem [T0]', function () {
    vdLigar(['negocio_completo', 'visao_por_vendedor']);
    [$ana, $rui] = [vdPessoa('ana'), vdPessoa('rui')];
    $n1 = vdNegocio($ana);
    [$o] = vdPropostaEnviada($ana, $n1);
    $n2 = vdNegocio($ana);
    $p = vdPagina($ana, "/crm/negocios/{$n2}/proposta?de={$o}");
    expect($p['proposta'])->toBeNull()->and($p['modelo']['opcoes'][0]['itens'])->toHaveCount(2)->and($p['modelo']['texto'])->toBe('Tudo o que combinamos.')->and(array_column($p['anteriores'], 'value'))->toContain((string) $o);
    $r = vdPagina($rui, '/crm/negocios/'.vdNegocio($rui)."/proposta?de={$o}");
    expect($r['modelo'])->toBeNull()->and($r['anteriores'])->toBe([]);
});
