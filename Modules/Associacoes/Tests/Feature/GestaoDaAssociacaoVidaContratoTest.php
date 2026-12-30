<?php

declare(strict_types=1);
// @covers-us US-ASSOC-060
// Gestão da associação (UC-ASSOCV-01..34): entrada e saída de associado, categoria, acordo, assembleia, votação,
// eventos, contas, doações, voluntários, histórico e escala. Cada função nasce desligada. Tudo fictício.

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Http\Controllers\MensalidadesController;
use Modules\Associacoes\Jobs\GerarMensalidadesEmLote;
use Modules\Associacoes\Services\AssembleiasDaAssociacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CadastroPeloLink;
use Modules\Associacoes\Services\CarteirinhaConferivel;
use Modules\Associacoes\Services\ContasDaAssociacao;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\PerfisDaAssociacao;
use Modules\Associacoes\Services\VotacaoDaAssociacao;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_votacoes') || ! Schema::hasTable('empresa_funcoes') || ! Schema::hasTable('rb_subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations das associações (ADR 0358).');
    }
    Http::fake();
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-03-08 09:00:00'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b = (int) $this->t98->id;
    $f = Mockery::mock(ModuleUtil::class)->makePartial();
    $f->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $p) => in_array($p, [AssociacoesAcesso::PACOTE, 'captacao_module'], true));
    app()->instance(ModuleUtil::class, $f);
    // SUPERADMIN: fixture gravada direto na empresa do teste.
    $this->nova = fn (string $nome, int $biz) => Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    Associacao::withoutGlobalScopes()->where('business_id', $this->b)->update(['situacao' => 'desligada']); // SUPERADMIN: só a associação do teste fica ativa.
    $this->a = ($this->nova)('Associação Fixture', $this->b);
    $this->perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->u = $this->usuarioComPermissoes($this->perms, $this->t98);
    $this->entrar = function (User $u) {
        $this->actingAs($u);
        session(['user.business_id' => (int) $u->business_id, 'user.id' => (int) $u->id]);
    };
    ($this->entrar)($this->u);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b, 'name' => 'Conta Fixture', 'account_number' => '1', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->b, 'account_id' => $conta, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->contato = fn (string $nome = 'Associada Fixture', array $o = []) => (int) DB::table('contacts')->insertGetId($o + ['business_id' => $this->b, 'type' => 'customer', 'name' => $nome.' '.uniqid(), 'mobile' => '4890'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    // SUPERADMIN: fixture gravada direto na empresa do teste.
    $this->assoc = fn (array $o = [], array $c = []) => Associada::unguarded(fn () => Associada::withoutGlobalScopes()->create($o + ['business_id' => $this->b, 'associacao_id' => $this->a->id, 'contact_id' => ($this->contato)($c['name'] ?? 'Associada Fixture', array_diff_key($c, ['name' => 1])), 'entrou_em' => now()->subMonths(8)->toDateString(), 'situacao' => 'ativa']));
    $this->ligar = fn (string $f, array $a = []) => app(FuncoesDaEmpresa::class)->definir($this->b, 'associacoes', $f, true, $a, (int) $this->u->id);
    $this->acao = function (string $url, array $d = []) {
        $r = $this->from('/associacoes/gestao')->post('/associacoes/gestao/'.$url, $d);
        // 404 e 403 só quando o teste espera: aqui já se vê o que derrubou a rota.
        $this->ultima = $r->status().' '.$r->exception?->getMessage();
        expect($r->status())->toBeLessThan(500, $this->ultima);

        return $r;
    };
    $this->m = app(MensalidadesDaAssociada::class);
    $this->titulos = fn (Associada $x) => DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $x->contact_id)->whereNull('deleted_at')->orderBy('vencimento')->orderBy('id')->get();
    $this->tela = function (string $url) {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
        $this->flushHeaders();

        return $r;
    };
    $this->bloco = fn (string $url, string $id) => collect(($this->tela)($url)['blocos'])->firstWhere('id', $id);
    /** Meses de mensalidade já lançados e vencidos. */
    $this->atrasar = function (Associada $x, int $meses) {
        $hoje = now()->copy();
        $this->travelTo($hoje->copy()->subMonthsNoOverflow($meses)->startOfMonth());
        $this->m->gerar($x);
        foreach (range(1, $meses) as $i) {
            app(InvoiceGeneratorService::class)->run($this->b, now()->copy()->addMonthsNoOverflow($i)->toDateString());
        }
        $this->travelTo($hoje);
        $this->m->gerar($x);
    };
    $this->assembleia = fn (array $o = []) => Assembleia::withoutGlobalScopes()->create($o + ['business_id' => $this->b, 'associacao_id' => $this->a->id, 'tipo' => 'ordinaria', 'data' => now()->subDay(), 'local' => 'Sede', 'pauta' => '1. Contas', 'situacao' => 'convocada', 'created_by' => $this->u->id]); // SUPERADMIN: fixture.
});

it('UC-ASSOCV-01 · tudo nasce desligado e função desligada responde 404', function () {
    expect(collect(app(FuncoesDaEmpresa::class)->lista($this->b, 'associacoes'))->where('ligada', true))->toBeEmpty();
    $x = ($this->assoc)();
    foreach (['eventos', 'doacoes', 'voluntarios'] as $t) {
        $this->get('/associacoes/gestao/'.$t)->assertNotFound();
    }
    foreach (['categorias', "associados/{$x->id}/acordo", "associados/{$x->id}/exclusao", 'votacoes', 'contribuicoes', 'transparencia', 'pareceres', 'perfis', 'mandato'] as $p) {
        ($this->acao)($p)->assertNotFound();
    }
    foreach (['', '/associados', '/contas', '/assembleias', '/historico', '/funcoes'] as $t) {
        ($this->tela)('/associacoes/gestao'.$t);
    }
});

it('UC-ASSOCV-02 · quem só lê não grava, não baixa planilha e não vê histórico; a vizinha não alcança nada', function () {
    $x = ($this->assoc)();
    ($this->entrar)($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98));
    ($this->acao)("associados/{$x->id}/interesses", ['interesses' => 'dança'])->assertForbidden();
    $this->get('/associacoes/gestao/associados.csv')->assertForbidden();
    $this->get('/associacoes/gestao/historico')->assertForbidden();
    ($this->nova)('Vizinha Fixture', (int) $this->t99->id);
    ($this->entrar)($this->usuarioComPermissoes($this->perms, $this->t99));
    ($this->acao)("associados/{$x->id}/interesses", ['interesses' => 'dança'])->assertNotFound();
    expect(json_encode(($this->tela)('/associacoes/gestao/associados')))->not->toContain('Associada Fixture');
});

it('UC-ASSOCV-03 · cadastro pelo link espera a diretoria quando a aprovação está ligada', function () {
    ($this->ligar)('aprovar_cadastro');
    $criar = new ReflectionMethod(CadastroPeloLink::class, 'criarAssociada');
    $x = $criar->invoke(app(CadastroPeloLink::class), $this->a, ($this->contato)('Pessoa Do Link'), []);
    $y = $criar->invoke(app(CadastroPeloLink::class), $this->a, ($this->contato)('Outra Do Link'), []);
    expect($x->situacao)->toBe('aguardando');
    ($this->acao)("associados/{$x->id}/aprovar")->assertSessionHasNoErrors();
    ($this->acao)("associados/{$y->id}/recusar", ['motivo' => ''])->assertSessionHasErrors();
    ($this->acao)("associados/{$y->id}/recusar", ['motivo' => 'mora fora da área'])->assertSessionHasNoErrors();
    expect($x->fresh()->situacao)->toBe('ativa')->and($y->fresh()->situacao)->toBe('desligada');
    ($this->acao)("associados/{$x->id}/aprovar")->assertSessionHasErrors();
});

it('UC-ASSOCV-04 · desligar para a cobrança dos meses seguintes', function () {
    ($this->ligar)('sair_sem_cobranca');
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $this->post("/associacoes/associadas/{$x->id}/desligar", ['desligada_em' => now()->toDateString()])->assertSessionHasNoErrors();
    $antes = DB::table('rb_invoices')->where('contact_id', $x->contact_id)->count();
    foreach ([1, 2, 3] as $i) {
        app(InvoiceGeneratorService::class)->run($this->b, now()->copy()->addMonths($i)->toDateString());
    }
    expect(DB::table('rb_invoices')->where('contact_id', $x->contact_id)->count())->toBe($antes);
});

it('UC-ASSOCV-05 · quem saiu volta no mesmo cadastro, sem pagar os meses fora', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $this->post("/associacoes/associadas/{$x->id}/desligar", ['desligada_em' => now()->toDateString()])->assertSessionHasNoErrors();
    $this->travel(5)->months();
    $this->post('/associacoes/associadas', ['associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(), 'contact_id' => $x->contact_id, 'consentimentos' => ['associada' => true]])->assertSessionHasNoErrors();
    expect($x->fresh()->situacao)->toBe('ativa')->and(Associada::query()->where('contact_id', $x->contact_id)->count())->toBe(1);
    $this->m->gerar($x->fresh());
    // Meses fora (abril a julho) sem cobrança; o que devia antes de sair continua devido.
    $v = ($this->titulos)($x)->map(fn ($t) => substr((string) $t->vencimento, 0, 7));
    expect($v->intersect(['2027-04', '2027-05', '2027-06', '2027-07']))->toBeEmpty()->and($v->last())->toBe('2027-08');
});

it('UC-ASSOCV-06 · suspensa volta a cobrar quando a diretoria retoma', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'suspender', 'associadas' => [$x->id]])->assertSessionHasNoErrors();
    expect($this->m->suspensa($x))->toBeTrue();
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'retomar', 'associadas' => [$x->id]])->assertSessionHasNoErrors();
    expect($this->m->suspensa($x))->toBeFalse()->and(DB::table('rb_subscriptions')->where('contact_id', $x->contact_id)->where('status', 'active')->count())->toBe(1);
});

it('UC-ASSOCV-07 · marcar como pago quita só o que é devido, e o segundo clique não baixa o mês que vem', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $this->travelTo(Carbon::parse('2027-03-25 09:00:00'));
    $this->m->gerar($x);
    $fim = now()->endOfMonth()->toDateString();
    $futuro = ($this->titulos)($x)->filter(fn ($t) => substr((string) $t->vencimento, 0, 10) > $fim)->values();
    expect($futuro)->not->toBeEmpty();
    $pagar = fn (array $mais = []) => $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$x->id]] + $mais);
    $confere = function (int $adiantados) use ($x, $fim) {
        $t = ($this->titulos)($x);
        expect($t->filter(fn ($l) => substr((string) $l->vencimento, 0, 10) <= $fim)->pluck('status')->unique()->all())->toBe(['quitado'])
            ->and($t->filter(fn ($l) => substr((string) $l->vencimento, 0, 10) > $fim)->where('status', 'quitado')->count())->toBe($adiantados);
    };
    $pagar(['meio' => 'dinheiro'])->assertSessionHasNoErrors()->assertSessionHas('success');
    $confere(0);
    expect(DB::table('fin_titulo_baixas')->whereIn('titulo_id', ($this->titulos)($x)->pluck('id'))->pluck('meio_pagamento')->unique()->all())->toBe(['dinheiro']);
    $pagar()->assertSessionHasNoErrors()->assertSessionHas('warning');
    $confere(0);
    // Adiantar é escolha dita, com o título exato: repetir o pedido não anda para o seguinte.
    $p = $this->m->adiantavel($this->m->titulosDeMensalidade((int) $x->business_id, [(int) $x->contact_id]));
    expect($p['id'])->toBe((int) $futuro[0]->id);
    $pagar(['adiantar' => [$p['id']]])->assertSessionHas('success');
    $pagar(['adiantar' => [$p['id']]])->assertSessionHasNoErrors();
    $confere(1);
    $pagar(['meio' => 'inventado'])->assertSessionHasErrors('meio');
});

it('UC-ASSOCV-08 · categoria isenta não recebe cobrança e desconto conta certo no centavo', function () {
    ($this->ligar)('categorias');
    ($this->acao)('categorias', ['nome' => 'Honorária', 'isenta' => true, 'vota' => false])->assertSessionHasNoErrors();
    ($this->acao)('categorias', ['nome' => 'Contribuinte', 'valor' => 33.33, 'vota' => true])->assertSessionHasNoErrors();
    ($this->acao)('categorias', ['nome' => 'Contribuinte'])->assertSessionHasErrors();
    $c = DB::table('assoc_categorias')->where('associacao_id', $this->a->id)->pluck('id', 'nome');
    [$i, $d] = [($this->assoc)(), ($this->assoc)()];
    ($this->acao)("associados/{$i->id}/categoria", ['categoria_id' => $c['Honorária']])->assertSessionHasNoErrors();
    ($this->acao)("associados/{$d->id}/categoria", ['categoria_id' => $c['Contribuinte'], 'desconto' => 50])->assertSessionHasErrors();
    ($this->acao)("associados/{$d->id}/categoria", ['categoria_id' => $c['Contribuinte'], 'desconto' => 50, 'motivo' => 'renda', 'ate' => '2027-12-31'])->assertSessionHasNoErrors();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    expect(($this->titulos)($i))->toBeEmpty()->and((float) ($this->titulos)($d)->first()->valor_total)->toBe(16.66);
});

it('UC-ASSOCV-09 · mudar o valor vale para o próximo mês e não mexe no que já foi lançado', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $antes = ($this->titulos)($x)->pluck('valor_total', 'id')->all();
    $this->a->forceFill(['mensalidade_valor' => 45])->save();
    $this->m->ajustar($x);
    expect(($this->titulos)($x)->whereIn('id', array_keys($antes))->pluck('valor_total', 'id')->all())->toBe($antes);
    app(InvoiceGeneratorService::class)->run($this->b, now()->copy()->addMonthsNoOverflow(1)->toDateString());
    $this->travel(1)->months();
    $this->m->gerar($x);
    expect((float) ($this->titulos)($x)->last()->valor_total)->toBe(45.0);
});

it('UC-ASSOCV-09 · o valor novo alcança quem já era associado e quem entrou depois, para cima e para baixo, e não a outra associação', function () {
    [$antigo, $novo] = [($this->assoc)(), ($this->assoc)()];
    foreach ([$antigo, $novo] as $x) { $this->m->gerar($x); }
    DB::table('rb_subscriptions')->where('contact_id', $antigo->contact_id)->update(['preco_proprio' => null]); // contrato de antes: cobra pelo plano
    $deOutro = DB::table('rb_subscriptions')->where('business_id', '!=', $this->b)->orderBy('id')->pluck('metadata', 'id')->all();
    foreach ([45, 20] as $n => $valor) {
        $this->a->forceFill(['mensalidade_valor' => $valor])->save();
        $this->travel(1)->months();
        foreach ([$antigo, $novo] as $x) {
            $this->m->gerar($x);
            expect((float) ($this->titulos)($x)->last()->valor_total)->toBe((float) $valor)
                ->and((float) DB::table('rb_invoices')->where('contact_id', $x->contact_id)->orderByDesc('vencimento')->value('valor'))->toBe((float) $valor);
        }
    }
    expect(DB::table('rb_subscriptions')->where('business_id', '!=', $this->b)->orderBy('id')->pluck('metadata', 'id')->all())->toBe($deOutro);
});

it('UC-ASSOCV-10 · desconto que acabou volta ao valor cheio sozinho, só em quem ligou a função', function () {
    ($this->ligar)('categorias');
    $x = ($this->assoc)();
    ($this->acao)("associados/{$x->id}/categoria", ['desconto' => 50, 'motivo' => 'renda', 'ate' => '2027-04-01'])->assertSessionHasNoErrors();
    $this->m->gerar($x->fresh());
    expect((float) ($this->titulos)($x)->first()->valor_total)->toBe(15.0);
    $this->travelTo(Carbon::parse('2027-04-02 01:40:00'));
    $this->artisan('associacoes:acertar', ['--empresa' => $this->b])->assertSuccessful();
    $plano = DB::table('rb_subscriptions as s')->join('rb_plans as p', 'p.id', '=', 's.plan_id')->where('s.contact_id', $x->contact_id)->where('s.status', 'active')->value('p.valor');
    expect((float) $plano)->toBe(30.0)->and((float) ($this->titulos)($x)->first()->valor_total)->toBe(15.0);
});

it('UC-ASSOCV-11 · quem já saiu com cobrança ativa aparece no comando, e só encerra com --gravar', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    Associada::query()->whereKey($x->id)->update(['situacao' => 'desligada', 'desligada_em' => now()->toDateString()]);
    $ativas = fn () => DB::table('rb_subscriptions')->where('contact_id', $x->contact_id)->where('status', '!=', 'canceled')->count();
    $this->artisan('associacoes:acertar', ['--empresa' => $this->b, '--desligadas' => true])->assertSuccessful();
    expect($ativas())->toBe(1);
    $this->artisan('associacoes:acertar', ['--empresa' => $this->b, '--desligadas' => true, '--gravar' => true])->assertSuccessful();
    expect($ativas())->toBe(0);
});

it('UC-ASSOCV-12 · acordo de atrasados: as parcelas somam a dívida, e desfazer devolve só o que falta', function () {
    ($this->ligar)('acordos');
    $x = ($this->assoc)();
    $this->a->forceFill(['mensalidade_valor' => 33.35])->save();
    ($this->atrasar)($x, 2);
    $vencidos = ($this->titulos)($x)->where('status', 'aberto')->filter(fn ($t) => $t->vencimento < now()->toDateString());
    $total = round((float) $vencidos->sum('valor_aberto'), 2);
    expect($vencidos->count())->toBeGreaterThanOrEqual(2);
    ($this->acao)("associados/{$x->id}/acordo", ['parcelas' => 3, 'primeira' => '2027-03-20'])->assertSessionHasNoErrors();
    ($this->acao)("associados/{$x->id}/acordo", ['parcelas' => 3, 'primeira' => '2027-03-20'])->assertSessionHasErrors();
    $p = ($this->titulos)($x)->filter(fn ($t) => str_starts_with((string) $t->origem_chave, 'assoc_acordo:'));
    expect($p)->toHaveCount(3)->and(round((float) $p->sum('valor_total'), 2))->toBe($total)->and($this->m->situacao($x)['meses'])->toBe(0);
    $id = (int) DB::table('assoc_acordos')->where('associada_id', $x->id)->value('id');
    app(Modules\Financeiro\Contracts\RecebeTituloDaOrigem::class)->receberDaOrigem($this->b, 'assoc_acordo', $id, null, 'pix', (int) $this->u->id, 'p1', 1);
    $pago = (float) $p->first()->valor_total;
    ($this->acao)("acordos/{$id}/desfazer")->assertSessionHasNoErrors();
    $volta = ($this->titulos)($x)->filter(fn ($t) => str_starts_with((string) $t->origem_chave, 'recurring:') && $t->vencimento < now()->toDateString() && $t->status !== 'cancelado');
    expect(round((float) $volta->sum('valor_aberto'), 2))->toBe(round($total - $pago, 2));
});

it('UC-ASSOCV-13 · carteirinha deixa de valer com atraso acima da regra e volta quando paga', function () {
    $x = ($this->assoc)();
    ($this->atrasar)($x, 2);
    $c = app(CarteirinhaConferivel::class);
    expect($c->vencidaPorAtraso($x))->toBeFalse();
    ($this->ligar)('carteirinha_em_dia', ['meses' => 2]);
    expect($c->vencidaPorAtraso($x))->toBeTrue();
    foreach (range(1, 3) as $i) {
        try {
            $this->m->pagar($x, (int) $this->u->id);
        } catch (DomainException) {
        }
    }
    expect($c->vencidaPorAtraso($x))->toBeFalse();
});

it('UC-ASSOCV-14 · exclusão segue motivo, defesa, decisão e recurso; só o fim desliga', function () {
    ($this->ligar)('exclusao');
    $x = ($this->assoc)();
    $this->m->gerar($x);
    ($this->acao)("associados/{$x->id}/exclusao", ['motivo' => 'curto'])->assertSessionHasErrors();
    ($this->acao)("associados/{$x->id}/exclusao", ['motivo' => 'Descumpriu o artigo 9 do estatuto'])->assertSessionHasNoErrors();
    $id = (int) DB::table('assoc_exclusoes')->where('associada_id', $x->id)->value('id');
    expect(DB::table('assoc_exclusoes')->where('id', $id)->value('motivo'))->not->toContain('artigo 9');
    ($this->acao)("exclusoes/{$id}/decidir", ['decisao' => 'excluir', 'texto' => 'Decidido em reunião'])->assertSessionHasErrors();
    ($this->acao)("exclusoes/{$id}/defesa", ['texto' => 'Apresentou documentos'])->assertSessionHasNoErrors();
    ($this->acao)("exclusoes/{$id}/decidir", ['decisao' => 'excluir', 'texto' => 'Decidido em reunião'])->assertSessionHasNoErrors();
    ($this->acao)("exclusoes/{$id}/concluir")->assertSessionHasErrors();
    ($this->acao)("exclusoes/{$id}/recurso", ['texto' => 'Pede nova análise'])->assertSessionHasNoErrors();
    ($this->acao)("exclusoes/{$id}/concluir")->assertSessionHasErrors();
    expect($x->fresh()->situacao)->toBe('ativa');
    ($this->acao)("exclusoes/{$id}/concluir", ['recurso' => 'manter'])->assertSessionHasNoErrors();
    expect($x->fresh()->situacao)->toBe('desligada')->and(DB::table('rb_subscriptions')->where('contact_id', $x->contact_id)->where('status', 'active')->count())->toBe(0);
});

it('UC-ASSOCV-15 · dependente fica no titular e sai sem apagar', function () {
    $x = ($this->assoc)();
    $d = ['nome' => 'Dependente Fixture', 'parentesco' => 'filho', 'nascimento' => '2015-01-01'];
    ($this->acao)("associados/{$x->id}/dependente", $d)->assertSessionHasNoErrors();
    ($this->acao)("associados/{$x->id}/dependente", $d)->assertSessionHasErrors();
    $id = (int) DB::table('assoc_dependentes')->where('associada_id', $x->id)->value('id');
    expect(($this->bloco)('/associacoes/gestao/associados', 'dependentes')['linhas'])->toHaveCount(1);
    ($this->acao)("dependentes/{$id}/encerrar")->assertSessionHasNoErrors();
    expect(DB::table('assoc_dependentes')->where('id', $id)->value('encerrado_em'))->not->toBeNull();
});

it('UC-ASSOCV-16 · separar por cidade e interesse, com página e planilha que não vira fórmula', function () {
    foreach (range(1, 60) as $i) {
        ($this->assoc)([], ['name' => 'Lista '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'city' => $i <= 3 ? 'Laguna' : 'Tubarão']);
    }
    $x = ($this->assoc)([], ['name' => '=1+1', 'city' => 'Laguna']);
    ($this->acao)("associados/{$x->id}/interesses", ['interesses' => 'Dança, Artesanato, dança'])->assertSessionHasNoErrors();
    $b = ($this->bloco)('/associacoes/gestao/associados', 'associados');
    expect($b['linhas'])->toHaveCount(50)->and($b['paginacao'])->toMatchArray(['paginas' => 2, 'total' => 61]);
    expect(($this->bloco)('/associacoes/gestao/associados?cidade=Laguna', 'associados')['paginacao']['total'])->toBe(4)
        ->and(($this->bloco)('/associacoes/gestao/associados?interesse=dança', 'associados')['paginacao']['total'])->toBe(1);
    $csv = $this->get('/associacoes/gestao/associados.csv?cidade=Laguna')->assertOk()->streamedContent();
    expect(substr_count(trim($csv), "\n"))->toBe(4)->and($csv)->toContain("'=1+1");
});

it('UC-ASSOCV-17 · transferir encerra a cobrança de uma e segue na outra da mesma rede', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $outra = ($this->nova)('Outra Fixture', $this->b);
    $vizinha = ($this->nova)('Vizinha Fixture', (int) $this->t99->id);
    // Rede com mais de uma ficha: só quem representa as duas pontas transfere.
    ($this->acao)("associados/{$x->id}/transferir", ['associacao_id' => $outra->id])->assertNotFound();
    foreach ([$this->a, $outra] as $f) {
        DB::table('assoc_representantes')->insert(['business_id' => $this->b, 'associacao_id' => $f->id, 'user_id' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    ($this->acao)("associados/{$x->id}/transferir", ['associacao_id' => $vizinha->id])->assertNotFound();
    ($this->acao)("associados/{$x->id}/transferir", ['associacao_id' => $outra->id])->assertSessionHasNoErrors()->assertRedirect();
    
    expect((int) $x->fresh()->associacao_id)->toBe((int) $outra->id)->and(DB::table('rb_subscriptions')->where('contact_id', $x->contact_id)->where('status', 'active')->count())->toBe(0);
});

it('UC-ASSOCV-18 · convocação respeita o prazo do estatuto e a lista traz só quem pode votar', function () {
    ($this->ligar)('convocacao', ['dias' => 15, 'segunda_minutos' => 30, 'quorum' => 50, 'segunda_quorum' => 1]);
    ($this->ligar)('categorias');
    $s = app(AssembleiasDaAssociacao::class);
    $d = ['tipo' => 'ordinaria', 'local' => 'Sede', 'pauta' => '1. Contas'];
    expect(fn () => $s->convocar($this->a, $d + ['data' => '2027-03-15 19:00'], (int) $this->u->id))->toThrow(Illuminate\Validation\ValidationException::class);
    $as = $s->convocar($this->a, $d + ['data' => '2027-03-23 19:00'], (int) $this->u->id);
    expect(Carbon::parse($as->fresh()->segunda_em)->format('H:i'))->toBe('19:30');
    ($this->acao)('categorias', ['nome' => 'Sem voto', 'vota' => false]);
    ($this->assoc)([], ['name' => 'Vota']);
    ($this->assoc)(['categoria_id' => DB::table('assoc_categorias')->where('nome', 'Sem voto')->where('associacao_id', $this->a->id)->value('id')], ['name' => 'Nao Vota']);
    ($this->assoc)(['entrou_em' => '2027-04-01'], ['name' => 'Entrou Depois']);
    $csv = $this->get("/associacoes/gestao/assembleias/{$as->id}/aptos.csv")->assertOk()->streamedContent();
    expect($csv)->toContain('Vota ')->not->toContain('Nao Vota')->not->toContain('Entrou Depois');
});

it('UC-ASSOCV-19 · primeira convocação pede o quórum, a segunda abre com menos', function () {
    ($this->ligar)('convocacao', ['dias' => 0, 'segunda_minutos' => 30, 'quorum' => 50, 'segunda_quorum' => 2]);
    $l = collect(range(1, 6))->map(fn () => ($this->assoc)());
    $as = ($this->assembleia)(['data' => now()->subMinutes(5), 'segunda_em' => now()->addMinutes(25)]);
    app(AssembleiasDaAssociacao::class)->marcarPresencas($as, $l->take(2)->pluck('contact_id')->all());
    ($this->acao)("assembleias/{$as->id}/instalar")->assertSessionHasErrors();
    $this->travel(30)->minutes();
    ($this->acao)("assembleias/{$as->id}/instalar")->assertSessionHasNoErrors();
    expect((int) $as->fresh()->convocacao)->toBe(2);
});

it('UC-ASSOCV-20 · quórum da assembleia realizada não muda quando alguém sai depois', function () {
    $l = collect(range(1, 4))->map(fn () => ($this->assoc)());
    $s = app(AssembleiasDaAssociacao::class);
    $as = ($this->assembleia)();
    $s->marcarPresencas($as, [$l[0]->contact_id, $l[1]->contact_id]);
    $s->realizar($as);
    $antes = $s->quorum($as->fresh());
    DB::table('assoc_associadas')->where('id', $l[3]->id)->update(['situacao' => 'desligada', 'desligada_em' => now()->subYear()->toDateString()]);
    expect($s->quorum($as->fresh()))->toBe($antes)->and($antes['ativas'])->toBe(4);
});

it('UC-ASSOCV-21 · deliberação não aceita mais votos que pessoas presentes', function () {
    $x = ($this->assoc)();
    $as = ($this->assembleia)();
    app(AssembleiasDaAssociacao::class)->marcarPresencas($as, [$x->contact_id]);
    $d = [['item' => 'Contas', 'favor' => 50, 'contra' => 0, 'abstencao' => 0, 'resultado' => 'aprovado']];
    $this->post("/associacoes/assembleias/{$as->id}/deliberacoes", ['deliberacoes' => $d, 'itens' => $d]);
    expect($as->fresh()->deliberacoes[0]['favor'] ?? 0)->toBeLessThanOrEqual(1);
});

it('UC-ASSOCV-22 · eleição pelo link: um voto por pessoa, secreto, e a apuração bate com o recibo', function () {
    ($this->ligar)('votacao');
    $l = collect(range(1, 3))->map(fn () => ($this->assoc)());
    $as = ($this->assembleia)(['data' => now()->addHour()]);
    ($this->acao)('votacoes', ['titulo' => 'Eleição da diretoria', 'tipo' => 'eleicao', 'opcoes' => "Chapa Um: Ana, Bia\nChapa Dois: Caio", 'secreta' => false, 'abre_em' => now()->toDateTimeString(), 'fecha_em' => now()->addDay()->toDateTimeString(), 'assembleia_id' => $as->id])->assertSessionHasNoErrors();
    $id = (int) DB::table('assoc_votacoes')->where('associacao_id', $this->a->id)->value('id');
    $s = app(VotacaoDaAssociacao::class);
    $links = array_column($s->links($this->b, $id), 'link');
    expect($links)->toHaveCount(3);
    $r = $this->get($links[0])->assertOk()->assertSee('Chapa Dois')->assertSee('Ana, Bia')->assertHeader('Referrer-Policy', 'no-referrer');
    $recibo = null;
    foreach ([[0, 'o1'], [1, 'o1'], [2, 'o2']] as [$i, $o]) {
        $h = $this->post($links[$i], ['opcao' => $o])->assertOk()->getContent();
        preg_match('/recibo é ([A-Z0-9]{12})/', $h, $m);
        $recibo ??= $m[1];
    }
    $this->post($links[0], ['opcao' => 'o2'])->assertStatus(409);
    $votos = DB::table('assoc_votos')->where('votacao_id', $id)->get();
    expect($votos)->toHaveCount(3)->and($votos->pluck('associada_id')->filter())->toBeEmpty()
        ->and(DB::table('assoc_votacao_eleitores')->where('votacao_id', $id)->whereNotNull('token_hash')->count())->toBe(0);
    ($this->acao)("votacoes/{$id}/apurar")->assertSessionHasNoErrors();
    $res = json_decode((string) DB::table('assoc_votacoes')->where('id', $id)->value('resultado'), true);
    expect($res['votos'])->toMatchArray(['o1' => 2, 'o2' => 1])->and($res['vencedora'])->toBe('o1')
        ->and(collect($s->recibos($this->b, $id))->firstWhere('recibo', $recibo)['opcao'])->toBe('Chapa Um')
        ->and($as->fresh()->deliberacoes[0]['favor'])->toBe(2)->and(app(AssembleiasDaAssociacao::class)->quorum($as->fresh())['presentes'])->toBe(3);
});

it('UC-ASSOCV-23 · voto fora do prazo e cédula adulterada não passam', function () {
    ($this->ligar)('votacao');
    ($this->assoc)();
    $s = app(VotacaoDaAssociacao::class);
    $id = $s->abrir($this->a, (int) $this->u->id, ['titulo' => 'Compra da sede', 'tipo' => 'item', 'opcoes' => ['Sim', 'Não'], 'secreta' => true, 'abre_em' => now()->addHour(), 'fecha_em' => now()->addHours(2)]);
    $link = $s->links($this->b, $id)[0]['link'];
    $this->post($link, ['opcao' => 'o1'])->assertStatus(409);
    $this->travel(3)->hours();
    $this->post($link, ['opcao' => 'o1'])->assertStatus(409);
    DB::table('assoc_votos')->insert(['id' => (string) Illuminate\Support\Str::uuid(), 'business_id' => $this->b, 'votacao_id' => $id, 'opcao' => 'o1', 'recibo' => 'FALSO0000000']);
    ($this->acao)("votacoes/{$id}/apurar")->assertSessionHasErrors();
});

it('UC-ASSOCV-24 · evento com vaga limitada: o próximo da espera entra quando alguém cancela', function () {
    ($this->ligar)('eventos');
    ($this->acao)('eventos', ['titulo' => 'Passeio', 'inicio' => now()->addWeek()->toDateTimeString(), 'vagas' => 1, 'so_associados' => false])->assertSessionHasNoErrors();
    $e = DB::table('assoc_eventos')->where('associacao_id', $this->a->id)->first();
    $u = route('associacoes.evento', $e->codigo);
    $this->get($u)->assertOk()->assertSee('Fazer a inscrição');
    $this->post($u, ['nome' => 'Primeira Fixture', 'celular' => '(48) 99000-0001'])->assertSee('Inscrição feita');
    $this->post($u, ['nome' => 'Primeira Fixture', 'celular' => '48 99000 0001']);
    $this->post($u, ['nome' => 'Segunda Fixture', 'celular' => '(48) 99000-0002'])->assertSee('Você está na espera');
    $i = DB::table('assoc_evento_inscricoes')->where('evento_id', $e->id)->orderBy('id')->get();
    expect($i)->toHaveCount(2)->and($i[0]->celular)->not->toContain('99000');
    ($this->acao)("inscricoes/{$i[0]->id}/cancelar")->assertSessionHasNoErrors();
    expect(DB::table('assoc_evento_inscricoes')->where('id', $i[1]->id)->value('situacao'))->toBe('inscrita');
});

it('UC-ASSOCV-25 · evento só de associados não revela quem é da associação', function () {
    ($this->ligar)('eventos');
    ($this->assoc)([], ['mobile' => '48991112222']);
    ($this->acao)('eventos', ['titulo' => 'Assembleia festiva', 'inicio' => now()->addWeek()->toDateTimeString(), 'so_associados' => true])->assertSessionHasNoErrors();
    $u = route('associacoes.evento', DB::table('assoc_eventos')->where('associacao_id', $this->a->id)->value('codigo'));
    $this->post($u, ['nome' => 'De Fora', 'celular' => '48993334444'])->assertOk()->assertDontSee('não é associad');
    $this->post($u, ['nome' => 'De Dentro', 'celular' => '48991112222'])->assertOk();
    expect(DB::table('assoc_evento_inscricoes')->where('business_id', $this->b)->pluck('nome')->all())->toBe(['De Dentro']);
});

it('UC-ASSOCV-26 · contas do período batem com as baixas, estorno sai e o texto não traz nome', function () {
    [$x, $y] = [($this->assoc)([], ['name' => 'Pagadora']), ($this->assoc)()];
    foreach ([$x, $y] as $a) {
        $this->m->gerar($a);
        $this->m->pagar($a, (int) $this->u->id);
    }
    $s = app(ContasDaAssociacao::class);
    $b = $s->balancete($this->b, now()->copy()->startOfMonth(), now()->copy());
    $banco = (float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $this->b)->where('t.tipo', 'receber')->whereBetween('b.data_baixa', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('b.valor_baixa');
    expect($b['entradas'])->toBe($banco)->and(round($b['saldo_anterior'] + $b['entradas'] - $b['saidas'], 2))->toBe($b['saldo_final'])
        ->and($s->textoParaAssociados($this->a->nome, now()->copy()->startOfMonth(), now()->copy(), $b))->not->toContain('Pagadora');
    ($this->tela)('/associacoes/gestao/contas');
});

it('UC-ASSOCV-27 · previsão, inadimplência e mensagem pronta para quem está em atraso', function () {
    $x = ($this->assoc)([], ['name' => 'Devedora Fixture']);
    ($this->atrasar)($x, 2);
    $s = app(ContasDaAssociacao::class);
    $l = $s->atrasados($this->b, $this->a->nome);
    expect($l)->toHaveCount(1)->and($l[0]['meses'])->toBeGreaterThanOrEqual(2)->and($l[0]['mensagem'])->toContain('Devedora')->toContain(number_format($l[0]['valor'], 2, ',', '.'));
    $p = $s->previsao($this->b);
    expect($p['proximos'][0]['previsto'])->toBeGreaterThanOrEqual(30.0);
    ($this->acao)('atrasados/mensagens')->assertSessionHasNoErrors();
    expect(session('associacoes_textos.0.texto'))->toContain('Devedora');
    Http::assertNothingSent();
});

it('UC-ASSOCV-28 · parecer do conselho: cada um com a própria conta, e não fecha se as contas mudaram', function () {
    ($this->ligar)('conselho', ['minimo' => 2]);
    ($this->acao)('pareceres', ['de' => '2027-02-01', 'ate' => '2027-02-28', 'conclusao' => 'aprovar'])->assertSessionHasNoErrors();
    $id = (int) DB::table('assoc_pareceres')->where('associacao_id', $this->a->id)->value('id');
    ($this->acao)("pareceres/{$id}/concordar")->assertSessionHasNoErrors();
    ($this->acao)("pareceres/{$id}/concordar")->assertSessionHasErrors();
    expect(DB::table('assoc_pareceres')->where('id', $id)->value('concluido_em'))->toBeNull();
    ($this->entrar)($this->usuarioComPermissoes($this->perms, $this->t98));
    ($this->acao)("pareceres/{$id}/concordar")->assertSessionHasNoErrors();
    expect(DB::table('assoc_pareceres')->where('id', $id)->value('concluido_em'))->not->toBeNull();
});

it('UC-ASSOCV-29 · doação mensal com falha avisada, recibo numerado e recibo do ano', function () {
    ($this->ligar)('doacoes');
    $c = ($this->contato)('Doadora Fixture');
    ($this->acao)('doadores', ['contact_id' => $c, 'valor' => 50, 'mensal' => true, 'dia' => 5])->assertSessionHasNoErrors();
    ($this->acao)('doadores', ['contact_id' => ($this->contato)('Avulsa Fixture'), 'valor' => 20])->assertSessionHasNoErrors();
    expect(DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->count())->toBe(0);
    $b = ($this->bloco)('/associacoes/gestao/doacoes', 'previstas');
    expect(collect($b['linhas'])->firstWhere('aviso.texto', 'Não chegou'))->not->toBeNull();
    foreach (DB::table('assoc_doacoes')->where('business_id', $this->b)->orderBy('id')->pluck('id') as $id) {
        ($this->acao)("doacoes/{$id}/receber", ['meio' => 'pix'])->assertSessionHasNoErrors();
        ($this->acao)("doacoes/{$id}/receber", ['meio' => 'pix'])->assertSessionHasNoErrors();
    }
    expect(DB::table('assoc_doacoes')->where('associacao_id', $this->a->id)->orderBy('recibo')->pluck('recibo')->all())->toBe([1, 2])
        ->and((float) DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->where('status', 'quitado')->sum('valor_total'))->toBe(50.0);
    $d = (int) DB::table('assoc_doadores')->where('contact_id', $c)->value('id');
    ($this->acao)("doadores/{$d}/recibo", ['ano' => 2027])->assertSessionHasNoErrors();
    expect(collect(session('associacoes_textos'))->last()['texto'])->toContain('50,00')->toContain('recibo 1');
    $this->travelTo(Carbon::parse('2027-04-01 01:40:00'));
    $this->artisan('associacoes:acertar', ['--empresa' => $this->b])->assertSuccessful();
    $this->artisan('associacoes:acertar', ['--empresa' => $this->b])->assertSuccessful();
    expect(DB::table('assoc_doacoes')->where('doador_id', $d)->count())->toBe(2);
});

it('UC-ASSOCV-30 · voluntário aceita o termo antes das horas e o certificado se confere', function () {
    ($this->ligar)('voluntarios');
    ($this->acao)('voluntarios', ['nome' => 'Voluntária Fixture', 'atividade' => 'Oficina de crochê'])->assertSessionHasNoErrors();
    $link = session('associacoes_textos.0.texto');
    $v = (int) DB::table('assoc_voluntarios')->where('associacao_id', $this->a->id)->value('id');
    $h = ['dia' => '2027-03-05', 'horas' => 2.5, 'o_que' => 'Aula'];
    ($this->acao)("voluntarios/{$v}/horas", $h)->assertSessionHasErrors();
    $this->get($link)->assertOk()->assertSee('9.608/1998')->assertSee('Oficina de crochê');
    $this->post($link)->assertOk()->assertSee('Termo aceito');
    $this->get($link)->assertSee('não vale mais');
    ($this->acao)("voluntarios/{$v}/horas", $h)->assertSessionHasNoErrors();
    ($this->acao)("voluntarios/{$v}/horas", $h)->assertSessionHasNoErrors();
    ($this->acao)("voluntarios/{$v}/certificado", ['de' => '2027-03-01', 'ate' => '2027-03-31'])->assertSessionHasNoErrors();
    $c = DB::table('assoc_certificados')->where('voluntario_id', $v)->first();
    expect((float) $c->horas)->toBe(2.5);
    $this->get(route('associacoes.certificado', $c->codigo))->assertOk()->assertSee('2,5 horas');
    $this->get(route('associacoes.certificado', 'AAAAAAAAAAAA'))->assertNotFound();
});

it('UC-ASSOCV-31 · contribuição das filiadas: uma por mês, e quem não tem representante é avisado', function () {
    ($this->ligar)('contribuicao', ['valor' => 2.5, 'base' => 'associado', 'dia' => 15]);
    $this->a->forceFill(['representante_contact_id' => ($this->contato)('Representante Fixture')])->save();
    ($this->assoc)();
    ($this->assoc)();
    ($this->assoc)(['situacao' => 'desligada']);
    ($this->acao)('contribuicoes', ['mes' => '2027-03-01'])->assertSessionHasNoErrors();
    ($this->acao)('contribuicoes', ['mes' => '2027-03-20'])->assertSessionHasNoErrors();
    $c = DB::table('assoc_contribuicoes')->where('associacao_id', $this->a->id)->get();
    expect($c)->toHaveCount(1)->and((float) $c[0]->valor)->toBe(5.0)->and(DB::table('fin_titulos')->where('origem_chave', 'like', 'assoc_contribuicao:'.$c[0]->id.'%')->count())->toBe(1);
});

it('UC-ASSOCV-32 · mandato avisa antes, troca de diretoria mostra ou corta o acesso, e a transparência só abre publicada', function () {
    ($this->ligar)('mandato', ['dias' => 90]);
    ($this->acao)('mandato', ['ate' => '2027-04-30'])->assertSessionHasNoErrors();
    expect(($this->bloco)('/associacoes/gestao', 'mandato')['linhas'][0]['aviso']['texto'])->toContain('Faltam 53 dias');
    $sai = $this->usuarioComPermissoes($this->perms, $this->t98);
    DB::table('users')->where('id', $sai->id)->update(['first_name' => 'Tesoureira', 'last_name' => 'Antiga', 'allow_login' => 1]);
    $this->a->forceFill(['diretoria' => [['cargo' => 'Tesoureira', 'nome' => 'tesoureira  antiga']]])->save();
    $s = app(PerfisDaAssociacao::class);
    $this->a->forceFill(['diretoria' => [['cargo' => 'Tesoureira', 'nome' => 'Nova Pessoa']]])->save();
    $antes = [['cargo' => 'Tesoureira', 'nome' => 'tesoureira  antiga']];
    expect($s->aoTrocarDiretoria($this->a, $antes, (int) $this->u->id)['ficaram'])->toBe(['Tesoureira Antiga'])->and((int) DB::table('users')->where('id', $sai->id)->value('allow_login'))->toBe(1);
    ($this->ligar)('corta_acesso');
    expect($s->aoTrocarDiretoria($this->a, $antes, (int) $this->u->id)['cortados'])->toBe(['Tesoureira Antiga'])->and((int) DB::table('users')->where('id', $sai->id)->value('allow_login'))->toBe(0);
    ($this->ligar)('transparencia');
    ($this->acao)('transparencia')->assertSessionHasNoErrors();
    $u = route('associacoes.transparencia', $this->a->fresh()->transparencia_codigo);
    $this->get($u)->assertOk()->assertSee('Nova Pessoa')->assertDontSee('Associada Fixture');
    ($this->acao)('transparencia')->assertSessionHasNoErrors();
    $this->get($u)->assertNotFound();
});

it('UC-ASSOCV-33 · perfil abre só a parte dele, e quem não tem perfil continua como antes', function () {
    $x = ($this->assoc)();
    ($this->ligar)('perfis');
    ($this->acao)('perfis')->assertSessionHasNoErrors();
    $papel = Spatie\Permission\Models\Role::query()->where('business_id', $this->b)->where('name', 'Associação Tesouraria#'.$this->b)->firstOrFail();
    $tes = $this->usuarioComPermissoes([], $this->t98);
    $tes->assignRole($papel);
    $this->get('/associacoes/gestao/associados')->assertOk();
    ($this->entrar)($tes->fresh());
    $this->get('/associacoes/gestao/contas')->assertOk();
    $this->get('/associacoes/gestao/associados')->assertForbidden();
    $this->get('/captacao/projetos')->assertForbidden();
    expect(collect(($this->tela)('/associacoes/gestao')['abas'])->pluck('rotulo')->all())->toBe(['Números', 'Contas']);
    // As telas abertas a partir da ficha seguem a mesma regra.
    foreach (["associadas/{$x->id}/dossi%65", "associadas/{$x->id}/d%6Fssie", "associados/{$x->id}", 'gest%61o/associados', "associadas/{$x->id}/profission%61is"] as $u) {
        $this->get('/associacoes/'.$u)->assertForbidden();
    }
    $sec = $this->usuarioComPermissoes([], $this->t98);
    $sec->assignRole(Spatie\Permission\Models\Role::query()->where('business_id', $this->b)->where('name', 'Associação Secretaria#'.$this->b)->firstOrFail());
    ($this->entrar)($sec->fresh());
    foreach (["associadas/{$x->id}/mens%61lidade", "associadas/{$x->id}/mensalidade", "associadas/{$x->id}/dossi%65"] as $u) {
        $this->get('/associacoes/'.$u)->assertForbidden();
    }
    $this->post("/associacoes/gestao/associados/{$x->id}/acord%6F", [])->assertForbidden();
});

it('UC-ASSOCV-34 · histórico guarda quem mudou, com antes e depois, e não aceita edição', function () {
    $x = ($this->assoc)();
    $this->a->forceFill(['mensalidade_valor' => 40])->save();
    $t = DB::table('assoc_trilha')->where('business_id', $this->b)->where('sujeito', 'associacao')->where('sujeito_id', $this->a->id)->where('acao', 'mudou')->latest('id')->first();
    expect((float) json_decode($t->antes, true)['mensalidade_valor'])->toBe(30.0)->and((float) json_decode($t->depois, true)['mensalidade_valor'])->toBe(40.0)->and((int) $t->user_id)->toBe((int) $this->u->id);
    expect(fn () => DB::table('assoc_trilha')->where('id', $t->id)->update(['acao' => 'x']))->toThrow(Illuminate\Database\QueryException::class);
    expect(json_encode(($this->tela)('/associacoes/gestao/historico')))->toContain('mensalidade_valor');
});

it('UC-ASSOCV-35 · com muita gente a geração vai em lotes para a fila, e repetir o lote não duplica', function () {
    $x = ($this->assoc)();
    $lote = [];
    foreach (range(1, MensalidadesController::NA_HORA) as $i) {
        $lote[] = ['business_id' => $this->b, 'type' => 'customer', 'name' => 'Escala '.$i, 'mobile' => '48900000000', 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('contacts')->insert($lote);
    DB::table('assoc_associadas')->insertUsing(['business_id', 'associacao_id', 'contact_id', 'entrou_em', 'situacao'], DB::table('contacts')->where('business_id', $this->b)->where('name', 'like', 'Escala %')->select([DB::raw($this->b), DB::raw($this->a->id), 'id', DB::raw("'2027-01-01'"), DB::raw("'ativa'")]));
    Queue::fake();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    $jobs = Queue::pushed(GerarMensalidadesEmLote::class);
    expect($jobs->sum(fn ($j) => count($j->ids)))->toBe(MensalidadesController::NA_HORA + 1)->and($jobs->max(fn ($j) => count($j->ids)))->toBeLessThanOrEqual(200);
    $j = new GerarMensalidadesEmLote($this->b, [(int) $x->id]);
    expect($j->handle($this->m)['geradas'])->toBe(1)->and($j->handle($this->m)['recusas'])->toBe([])->and(($this->titulos)($x))->toHaveCount(1);
});

it('UC-ASSOCV-36 · mensalidade suspensa aparece na gestão, retoma pela lista, e a tela diz quando há mais associados do que mostra', function () {
    $x = ($this->assoc)();
    $this->m->gerar($x);
    $this->m->suspender($x);
    expect(collect(($this->bloco)('/associacoes/gestao/associados', 'associados')['linhas'])->firstWhere('id', $x->id)['situacao']['texto'])->toBe('Mensalidade suspensa');
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'retomar', 'associadas' => [$x->id]])->assertSessionHasNoErrors();
    expect(collect(($this->bloco)('/associacoes/gestao/associados', 'associados')['linhas'])->firstWhere('id', $x->id)['situacao']['texto'])->toBe('Ativa');
    ($this->assoc)();
    $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $n = $this->get('/associacoes/associadas', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v, 'X-Inertia-Partial-Component' => 'Associacoes/Associadas', 'X-Inertia-Partial-Data' => 'total_no_filtro'])->json('props.total_no_filtro');
    expect($n)->toBe(Associada::query()->where('business_id', $this->b)->count());
});

it('UC-ASSOCV-37 · Pix ou boleto pago dá baixa sozinho na mensalidade certa, uma vez, mesmo com o aviso do banco repetido', function () {
    $x = ($this->assoc)();
    ($this->atrasar)($x, 2);
    $t = ($this->titulos)($x);
    $alvo = $t->first();
    $c = (int) DB::table('cobrancas')->insertGetId(['business_id' => $this->b, 'tipo' => 'pix', 'status' => 'paga', 'valor_centavos' => 3000, 'valor_pago_centavos' => 3000, 'vencimento' => now()->toDateString(), 'paga_em' => now(), 'contact_id' => $x->contact_id, 'descricao' => 'Mensalidade', 'idempotency_key' => uniqid('a37', true),
        'origem_type' => 'fin_titulo', 'origem_id' => $alvo->id, 'forma_pagamento' => 'pix', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([1, 2] as $_) {
        event(new \Modules\PaymentGateway\Events\CobrancaPaga($c, $this->b, 3000, new DateTimeImmutable(now()->toDateTimeString()), 'pix', new DateTimeImmutable(), null, 'fin_titulo', (int) $alvo->id));
    }
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $alvo->id)->pluck('valor_baixa')->map(fn ($v) => (float) $v)->all())->toBe([30.0])
        ->and(DB::table('fin_titulos')->where('id', $alvo->id)->value('status'))->toBe('quitado')
        ->and(($this->titulos)($x)->where('status', 'aberto')->count())->toBe($t->where('status', 'aberto')->count() - 1)
        ->and($this->m->situacoes($this->b, [(int) $x->contact_id])[(int) $x->contact_id]['meses'])->toBe($t->where('vencimento', '<', now()->toDateString())->count() - 1);
});

it('UC-ASSOCV-38 · sem ligar as funções, desligar e marcar como pago continuam como sempre foram, e a tela avisa da cobrança', function () {
    $x = ($this->assoc)();
    ($this->atrasar)($x, 2);
    $this->travelTo(now()->copy()->addMonth()->startOfMonth());
    $this->m->pagar($x, (int) $this->u->id);
    expect(($this->titulos)($x)->whereIn('status', ['aberto', 'parcial']))->toBeEmpty();
    $this->from('/associacoes/associadas')->post("/associacoes/associadas/{$x->id}/desligar", ['desligada_em' => now()->toDateString()])->assertSessionHas('warning');
    expect($this->m->cobrando($x->fresh()))->toBeTrue();
    $l = collect(($this->bloco)('/associacoes/gestao/associados?situacao=desligada', 'associados')['linhas'])->firstWhere('id', $x->id);
    expect($l['_acoes'])->toContain('parar_mensalidade');
    ($this->acao)("associados/{$x->id}/parar_mensalidade")->assertSessionHasNoErrors();
    expect($this->m->cobrando($x->fresh()))->toBeFalse();
});

it('UC-ASSOCV-39 · acordo não entra por cima de mensalidade que acabou de ser paga', function () {
    $x = ($this->assoc)();
    ($this->atrasar)($x, 2);
    ($this->ligar)('acordos');
    // O Financeiro recusa o cancelamento quando já há recebimento: o acordo inteiro volta atrás.
    app()->instance(Modules\Financeiro\Contracts\CancelaTituloDaOrigem::class, new class implements Modules\Financeiro\Contracts\CancelaTituloDaOrigem
    {
        public function cancelarDaOrigem(int $businessId, string $origemTipo, int $origemId, string $motivo, ?int $autorId = null, ?int $parcelaNumero = null): string
        {
            return self::RECEBIDO;
        }

        public function reabrirDaOrigem(int $businessId, string $origemTipo, int $origemId, float $valor, ?int $autorId = null, ?int $parcelaNumero = null): bool
        {
            return false;
        }
    });
    $antes = ($this->titulos)($x)->count();
    ($this->acao)("associados/{$x->id}/acordo", ['parcelas' => 2, 'primeira' => now()->addDays(5)->toDateString()])->assertSessionHasErrors();
    expect(DB::table('assoc_acordos')->where('associada_id', $x->id)->count())->toBe(0)->and(($this->titulos)($x)->count())->toBe($antes);
});

it('UC-ASSOCV-40 · quem saiu da diretoria é achado pelo cargo, e nome parecido vira aviso, nunca corte', function () {
    ($this->ligar)('corta_acesso');
    $sai = $this->usuarioComPermissoes($this->perms, $this->t98);
    DB::table('users')->where('id', $sai->id)->update(['first_name' => 'Joana', 'last_name' => 'Prado', 'allow_login' => 1]);
    $entra = fn () => (int) DB::table('users')->where('id', $sai->id)->value('allow_login');
    $trocar = fn (array $m) => $this->from('/associacoes/documentos')->post("/associacoes/{$this->a->id}/diretoria/membros", ['membros' => $m]);
    $trocar([['cargo' => 'Tesoureira', 'nome' => 'Joana Maria Prado']])->assertSessionHasNoErrors();
    // Sem ligação, o nome só parecido não corta: avisa e diz quem pode ser.
    $trocar([['cargo' => 'Tesoureira', 'nome' => 'Nova Pessoa']])->assertSessionHas('warning', fn ($w) => str_contains((string) $w, 'Joana Maria Prado (pode ser o usuário') && str_contains((string) $w, 'Joana Prado'));
    expect($entra())->toBe(1);
    $trocar([['cargo' => 'Tesoureira', 'nome' => 'Joana Maria Prado'], ['cargo' => 'Presidente', 'nome' => 'Pessoa Que Fica']]);
    ($this->acao)('cargos/1', ['nome' => 'Outra Pessoa', 'user_id' => $sai->id])->assertSessionHasErrors();
    ($this->acao)('cargos/1', ['nome' => 'Joana Maria Prado', 'user_id' => $this->usuarioComPermissoes($this->perms, $this->t99)->id])->assertSessionHasErrors();
    ($this->acao)('cargos/1', ['nome' => 'Joana Maria Prado', 'user_id' => $sai->id])->assertSessionHasNoErrors();
    // Gravar a mesma pessoa em outro cargo guarda a ligação; sair corta quem está ligado.
    $trocar([['cargo' => 'Conselheira', 'nome' => 'Joana Maria Prado'], ['cargo' => 'Presidente', 'nome' => 'Pessoa Que Fica']]);
    expect($entra())->toBe(1)->and((int) $this->a->fresh()->diretoria[0]['user_id'])->toBe((int) $sai->id);
    $trocar([['cargo' => 'Presidente', 'nome' => 'Pessoa Que Fica']])->assertSessionHas('success', fn ($s) => str_contains((string) $s, 'Joana Prado'));
    expect($entra())->toBe(0);
});

it('UC-ASSOCV-41 · em cada perfil, todo botão que aparece funciona, e acordo de dinheiro é só da tesouraria', function () {
    foreach (['perfis', 'categorias', 'exclusao', 'acordos', 'doacoes', 'conselho', 'transparencia', 'votacao', 'convocacao', 'eventos', 'voluntarios', 'mandato', 'contribuicao'] as $f) {
        ($this->ligar)($f);
    }
    $x = ($this->assoc)();
    ($this->atrasar)($x, 2);
    ($this->assembleia)(['data' => now()->addDays(20)]);
    ($this->acao)('perfis')->assertSessionHasNoErrors();
    $vistos = [];
    foreach (['Secretaria', 'Tesouraria', 'Projetos', 'Saúde'] as $nome) {
        $papel = Spatie\Permission\Models\Role::query()->where('business_id', $this->b)->where('name', 'Associação '.$nome.'#'.$this->b)->firstOrFail();
        $u = $this->usuarioComPermissoes([], $this->t98);
        $u->assignRole($papel);
        ($this->entrar)($u->fresh());
        $p = app(PerfisDaAssociacao::class);
        foreach (($this->tela)('/associacoes/gestao')['abas'] as $aba) {
            $tela = ($this->tela)($aba['href']);
            $urls = [];
            array_walk_recursive($tela['blocos'], function ($v, $k) use (&$urls) {
                in_array($k, ['url', 'href'], true) && is_string($v) && str_starts_with($v, '/') && $urls[] = str_replace('{id}', '1', $v);
            });
            foreach ($urls as $url) {
                $q = Illuminate\Http\Request::create($url);
                $q->setLaravelSession(session()->driver());
                expect($p->barra($u->fresh(), $q))->toBeFalse("{$nome} vê {$url} e não abre");
            }
            $vistos[$nome] = array_merge($vistos[$nome] ?? [], $urls);
        }
    }
    expect($vistos['Tesouraria'])->toContain('/associacoes/gestao/associados/1/acordo', '/associacoes/gestao/pareceres', '/associacoes/gestao/doadores')
        ->and($vistos['Secretaria'])->toContain('/associacoes/gestao/categorias', '/associacoes/gestao/votacoes')->not->toContain('/associacoes/gestao/associados/1/acordo');
    $sec = $this->usuarioComPermissoes([], $this->t98);
    $sec->assignRole('Associação Secretaria#'.$this->b);
    ($this->entrar)($sec->fresh());
    ($this->acao)("associados/{$x->id}/acordo", ['parcelas' => 2, 'primeira' => now()->addDays(5)->toDateString()])->assertForbidden();
    expect(DB::table('assoc_acordos')->where('associada_id', $x->id)->count())->toBe(0);
});

it('UC-ASSOCV-42 · transparência traz cada item da lei, diz o que falta e sai do ar com a função', function () {
    ($this->ligar)('transparencia');
    // SUPERADMIN: fixture gravada direto na empresa do teste.
    $p = Modules\Captacao\Entities\Projeto::withoutGlobalScopes()->create(['business_id' => $this->b, 'titulo' => 'Oficinas Fixture', 'objetivo' => 'Aulas de artesanato', 'proponente_nome' => 'Associação Fixture', 'instrumento' => 'fomento', 'numero_termo' => '12/2026', 'situacao' => 'execucao', 'valor_aprovado' => 5000, 'execucao_inicio' => '2026-06-01', 'execucao_fim' => '2027-12-31', 'prestacao_contas_ate' => '2028-03-31', 'created_by' => $this->u->id]);
    ($this->acao)('transparencia')->assertSessionHasNoErrors();
    $url = route('associacoes.transparencia', $this->a->fresh()->transparencia_codigo);
    $this->get($url)->assertOk()->assertSee('não informada');
    expect(($this->bloco)('/associacoes/gestao/contas', 'parcerias')['linhas'][0]['falta']['texto'])->toContain('data da assinatura')->toContain('equipe');
    ($this->acao)("parcerias/{$p->id}", ['prestacao_resultado' => 'regular'])->assertSessionHasErrors();
    ($this->acao)("parcerias/{$p->id}", ['equipe_total' => 3000, 'equipe' => 'sem valor'])->assertSessionHasErrors();
    $p->forceFill(['prestacao_entregue_em' => '2027-02-10'])->save();
    ($this->acao)("parcerias/{$p->id}", ['assinado_em' => '2026-05-20', 'prestacao_analise_ate' => '2027-07-10', 'prestacao_resultado' => 'ressalvas', 'prestacao_analisada_em' => '2027-03-01', 'equipe_total' => 3000, 'equipe' => "Coordenação; 1.000,00\nOficineira; 500,50"])->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSee('20/05/2026')->assertSee('10/07/2027')->assertSee('aprovada com ressalvas em 01/03/2027')->assertSee('Oficineira')->assertSee('500,50')->assertSee('3.000,00');
    app(FuncoesDaEmpresa::class)->definir($this->b, 'associacoes', 'transparencia', false, [], (int) $this->u->id);
    $this->get($url)->assertNotFound();
    ($this->acao)('transparencia')->assertSessionHasNoErrors();
    expect($this->a->fresh()->transparencia_codigo)->toBeNull();
    ($this->acao)('transparencia')->assertNotFound();
});

it('UC-ASSOCV-43 · dinheiro de projeto fica fora do saldo da associação, com o que entrou e o que gastou', function () {
    // SUPERADMIN: fixture gravada direto na empresa do teste.
    $p = Modules\Captacao\Entities\Projeto::withoutGlobalScopes()->create(['business_id' => $this->b, 'titulo' => 'Projeto Fixture', 'proponente_nome' => 'Associação Fixture', 'situacao' => 'execucao', 'created_by' => $this->u->id]);
    $s = app(ContasDaAssociacao::class);
    $antes = $s->balancete($this->b, now()->copy()->startOfMonth(), now()->copy());
    $aporte = ['projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 1000, 'recebido_em' => now()->toDateString()];
    ($this->entrar)($this->usuarioComPermissoes([...$this->perms, 'captacao.access', 'captacao.editar'], $this->t98));
    foreach (range(1, 6) as $i) {
        $this->from('/captacao/aportes')->post('/captacao/aportes', $aporte)->assertRedirect();
    }
    expect(DB::table('captacao_aportes')->where('projeto_id', $p->id)->count())->toBe(1);
    DB::table('captacao_comprovantes')->insert(['business_id' => $this->b, 'projeto_id' => $p->id, 'descricao' => 'Material', 'numero_nota' => '1', 'fornecedor' => 'Loja Fixture', 'valor' => 400, 'pago_em' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    $b = $s->balancete($this->b, now()->copy()->startOfMonth(), now()->copy());
    expect($b['saldo_final'])->toBe($antes['saldo_final'])->and(round($b['projetos']['saldo'] - $antes['projetos']['saldo'], 2))->toBe(600.0)
        ->and($s->textoParaAssociados('Fixture', now()->copy()->startOfMonth(), now()->copy(), $b))->toContain('conta à parte');
});

it('UC-ASSOCV-44 · evento fora do ar com a função desligada, e pedido torto não derruba a página', function () {
    ($this->ligar)('eventos');
    ($this->acao)('eventos', ['titulo' => 'Encontro Fixture', 'inicio' => now()->addDays(10)->format('Y-m-d H:i'), 'vagas' => 5])->assertSessionHasNoErrors();
    $url = '/a/evento/'.DB::table('assoc_eventos')->where('business_id', $this->b)->latest('id')->value('codigo');
    $this->from($url)->post($url, ['nome' => ['a', 'b'], 'celular' => ['x']])->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('Encontro Fixture');
    ($this->ligar)('voluntarios');
    ($this->acao)('voluntarios', ['nome' => ['a'], 'atividade' => ['b']])->assertSessionHasErrors();
    app(FuncoesDaEmpresa::class)->definir($this->b, 'associacoes', 'eventos', false, [], (int) $this->u->id);
    $this->get($url)->assertDontSee('Encontro Fixture');
    $this->post($url, ['nome' => 'Pessoa Fixture', 'celular' => '48999990000'])->assertStatus(409); // número fictício de teste # pii-allowlist
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    ($this->ligar)('acordos');
    $this->a->forceFill(['plano' => 'premium'])->save();
    $x = ($this->assoc)([], ['name' => 'Deve Fixture']);
    ($this->atrasar)($x, 2);
    $aba = fn () => array_column(($this->tela)('/associacoes/gestao')['abas'] ?? [], 0) ?: json_encode(($this->tela)('/associacoes/gestao'), JSON_UNESCAPED_UNICODE);
    $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $props = function (string $url, string $componente, string $prop) use ($v) {
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v, 'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop])->assertOk()->json('props.'.$prop);
        $this->flushHeaders();

        return $r;
    };
    $telas = fn () => ['lista' => collect($props('/associacoes/associadas', 'Associacoes/Associadas', 'associadas'))->firstWhere('id', $x->id)['mensalidade'], 'contagem' => $props('/associacoes/associadas', 'Associacoes/Associadas', 'contagem_mensalidade'),
        'ficha' => $props("/associacoes/associadas/{$x->id}/dossie", 'Associacoes/Paciente', 'mensalidade'), 'painel' => $props('/associacoes', 'Associacoes/Painel', 'ficha')['kpis']['em_aberto'], 'retrato' => $props("/associacoes/{$this->a->id}/dossie", 'Associacoes/Dossie', 'gestao')['financas'],
        'relatorio' => $props('/associacoes/relatorios', 'Associacoes/Relatorios', 'painel')['stats']['atrasadas'], 'dossie' => $this->get("/associacoes/associadas/{$x->id}/mensalidade")->status()];
    $fechadas = ['/associacoes/gestao/contas', '/associacoes/mensalidades', '/associacoes/mensalidades/exportar'];

    // Quem vê tudo: igual a antes.
    $antes = $telas();
    expect($antes['lista'])->toBe(['situacao' => 'atrasada', 'meses' => 2])->and($antes['contagem']['atrasada'])->toBe(1)->and($antes['ficha']['meses'])->toBe(2)->and((float) $antes['painel'])->toBe(60.0)->and((float) $antes['retrato']['em_aberto'])->toBe(60.0)
        ->and($antes['relatorio'])->toBe(1)->and($antes['dossie'])->toBe(200)->and(json_encode($aba()))->toContain('Contas');
    foreach ($fechadas as $url) {
        $this->get($url)->assertOk();
    }
    expect(json_encode(($this->tela)('/associacoes/gestao')))->toContain('Mensalidade de 03');

    // Quem só vê parte das contas: nada que some a empresa, e nenhum "em dia" que ela não tem como saber.
    ($this->entrar)(Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes($this->perms, $this->t98), $tipo));
    foreach ($fechadas as $url) {
        $this->get($url)->assertForbidden();
    }
    foreach (['atrasados/mensagens', 'pareceres', 'contribuicoes', 'acordos/1/desfazer'] as $url) {
        ($this->acao)($url, ['parcelas' => 2, 'primeira' => '2027-04-10'])->assertForbidden();
    }
    $y = ($this->assoc)([], ['name' => 'Outra Fixture']);
    ($this->atrasar)($y, 1);
    $z = ($this->assoc)([], ['name' => 'Acordo Fixture']);
    ($this->atrasar)($z, 3);
    $aberto = fn ($a) => (float) DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $a->contact_id)->whereNull('deleted_at')->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto');
    $pagar = fn (array $quem) => $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => $quem]);
    $pagar([$x->id, $y->id])->assertForbidden();
    $antes = [$aberto($x), $aberto($y), $aberto($z)];
    expect($antes)->toBe([90.0, 60.0, 120.0]);
    // A ficha é a tela de trabalho: ela vê a mensalidade daquele associado, recebe e faz o acordo dele.
    $agora = $telas();
    expect($agora['ficha']['meses'])->toBe(2);
    $pagar([$x->id])->assertRedirect()->assertSessionHasNoErrors();
    ($this->acao)("associados/{$z->id}/acordo", ['parcelas' => 2, 'primeira' => '2027-04-10'])->assertSessionHasNoErrors();
    expect([$aberto($x), $aberto($y), $aberto($z), DB::table('assoc_acordos')->where('associada_id', $z->id)->count()])->toBe([0.0, $antes[1], $antes[2], 1]);
    expect(Illuminate\Support\Arr::except($agora, 'ficha'))->toBe(['lista' => null, 'contagem' => null, 'painel' => null, 'retrato' => null, 'relatorio' => null, 'dossie' => 200])
        ->and(json_encode(($this->tela)('/associacoes/gestao')))->not->toContain('Mensalidade de 03')->and(json_encode($aba()))->not->toContain('Contas');
})->with(Tests\Support\PessoaLimitada::TIPOS);
