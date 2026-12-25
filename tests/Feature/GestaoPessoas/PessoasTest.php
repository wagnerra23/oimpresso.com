<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\Equipe;
use App\Services\Gestao\Pessoas;
use App\Services\Gestao\PlanoDeFerias;
use App\Services\Gestao\VagasEClima;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Ficha das pessoas: quem vê quem, documentos, listas, cargo, pedidos com níveis e férias. */
beforeEach(function () {
    Notification::fake();
    Storage::fake('arquivos');
    G::relogio('2026-11-16 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    G::ligar($this->biz, 'pessoas');
    $this->diretoria = G::categoria($this->biz, 'Diretoria');
    $this->suporte = G::categoria($this->biz, 'Suporte');
    $this->dir = G::pessoa($this->biz, 'Dora', $this->diretoria, 0, '2020-01-10');
    $this->gestor = G::pessoa($this->biz, 'Gil', $this->suporte, 0, '2021-01-10');
    $this->ana = G::pessoa($this->biz, 'Ana', $this->suporte, 3000, '2024-02-01', ['dob' => '1990-11-20']);
    $this->beto = G::pessoa($this->biz, 'Beto', $this->diretoria, 0, '2025-03-01');
    G::responsavel($this->biz, $this->diretoria, $this->dir->id);
    G::responsavel($this->biz, $this->suporte, $this->gestor->id, ['setor_pai_id' => $this->diretoria]);
    $this->rh = $this->usuarioComPermissoes(['user.view', 'user.update', 'user.create', 'user.delete', 'essentials.view_all_payroll', 'essentials.approve_leave', 'essentials.crud_all_leave', 'access_all_locations'], $this->t);
    $this->actingAs($this->rh);
});
afterEach(fn () => G::relogio(null));

it('UC-PES-01: o responsável vê a equipe dele e os setores abaixo; a pessoa vê só a si', function () {
    $e = app(Equipe::class);
    expect($e->visiveis($this->rh))->toBeNull()
        ->and($e->visiveis($this->gestor))->toEqualCanonicalizing([$this->gestor->id, $this->ana->id])
        ->and($e->visiveis($this->dir))->toContain($this->ana->id, $this->beto->id)
        ->and($e->visiveis($this->ana))->toBe([$this->ana->id]);
    $this->actingAs($this->gestor)->get("/gestao/pessoas?pessoa={$this->ana->id}")->assertOk();
    $this->get("/gestao/pessoas?pessoa={$this->beto->id}")->assertForbidden();
});

it('UC-PES-02: o substituto aprova no lugar do responsável só nas datas combinadas', function () {
    $this->put("/gestao/pessoas/setores/{$this->suporte}", ['responsavel_id' => $this->gestor->id, 'substituto_id' => $this->beto->id, 'substituto_de' => '2026-11-10', 'substituto_ate' => '2026-11-20', 'setor_pai_id' => $this->diretoria])->assertSessionHasNoErrors();
    $e = app(Equipe::class);
    expect($e->aprovadores($this->biz, $this->ana->id))->toBe([$this->beto->id, $this->dir->id])
        ->and($e->aprovadores($this->biz, $this->ana->id, CarbonImmutable::parse('2026-11-21')))->toBe([$this->gestor->id, $this->dir->id]);
    $this->put("/gestao/pessoas/setores/{$this->diretoria}", ['responsavel_id' => $this->dir->id, 'setor_pai_id' => $this->suporte])->assertSessionHasErrors('gestao'); // volta em círculo
});

it('UC-PES-03: o responsável do setor aprova a licença da equipe; de outro setor, não', function () {
    $daEquipe = G::licenca($this->biz, $this->ana->id, '2026-12-01', '2026-12-02', false, 'pending');
    $deFora = G::licenca($this->biz, $this->beto->id, '2026-12-01', '2026-12-02', false, 'pending');
    $modulos = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $modulos->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(\App\Utils\ModuleUtil::class, $modulos);
    $this->actingAs($this->gestor);
    $this->postJson('/hrm/change-status', ['leave_id' => $daEquipe, 'status' => 'approved', 'status_note' => ''])->assertOk()->assertJson(['success' => true]);
    $this->postJson('/hrm/change-status', ['leave_id' => $deFora, 'status' => 'approved', 'status_note' => ''])->assertForbidden();
    expect(DB::table('essentials_leaves')->where('id', $deFora)->value('status'))->toBe('pending');
});

it('UC-PES-04: documento fica cifrado e restrito, avisa antes de vencer, e renovar tira o aviso', function () {
    $this->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'documento', 'titulo' => 'CNH', 'vence_em' => '2026-12-05', 'comentario' => 'texto reservado', 'arquivo' => UploadedFile::fake()->create('cnh.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
    $r = DB::table('gestao_pessoa_registros')->where('user_id', $this->ana->id)->first();
    expect($r->dados)->not->toContain('reservado')->and(Crypt::decryptString($r->dados))->toContain('reservado');
    Storage::disk('arquivos')->assertExists($r->arquivo);

    $this->get("/gestao/pessoas/registros/{$r->id}/arquivo")->assertOk();
    $this->actingAs($this->beto)->get("/gestao/pessoas/registros/{$r->id}/arquivo")->assertNotFound();
    expect(app(Pessoas::class)->vencendo($this->gestor)->pluck('titulo')->all())->toBe(['CNH'])
        ->and(app(Pessoas::class)->vencendo($this->beto))->toHaveCount(0);

    $this->actingAs($this->rh)->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'documento', 'titulo' => 'CNH', 'vence_em' => '2031-12-05']);
    expect(app(Pessoas::class)->vencendo($this->gestor))->toHaveCount(0);
});

it('UC-PES-05: só a própria pessoa confirma que leu', function () {
    $this->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'leitura', 'titulo' => 'Regras da casa', 'vence_em' => '2026-11-30'])->assertSessionHasNoErrors();
    $id = DB::table('gestao_pessoa_registros')->where('tipo', 'leitura')->value('id');
    $this->post("/gestao/pessoas/registros/{$id}/concluir")->assertSessionHasErrors('gestao');
    $this->actingAs($this->ana)->post("/gestao/pessoas/registros/{$id}/concluir")->assertSessionHasNoErrors();
    $r = DB::table('gestao_pessoa_registros')->where('id', $id)->first();
    expect($r->situacao)->toBe('aceito')->and($r->concluido_em)->toStartWith('2026-11-16');
});

it('UC-PES-06: avaliação guarda critérios e média, e o histórico fica na ficha', function () {
    foreach ([[8, 6], [10, 9]] as [$a, $b]) {
        $this->actingAs($this->gestor)->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'avaliacao', 'titulo' => 'Semestre', 'criterios' => [['nome' => 'Prazo', 'nota' => $a], ['nome' => 'Equipe', 'nota' => $b]]])->assertSessionHasNoErrors();
    }
    expect(app(Pessoas::class)->registros($this->gestor, $this->ana->id, 'avaliacao')->map(fn ($r) => $r->dados['media'])->all())->toEqual([9.5, 7.0]);
    $this->actingAs($this->ana)->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'avaliacao', 'titulo' => 'Eu', 'criterios' => [['nome' => 'x', 'nota' => 10]]])->assertSessionHasErrors('gestao');
});

it('UC-PES-07: listas de entrada e de saída nascem com responsável e prazo, sem repetir', function () {
    $this->post('/gestao/pessoas/listas', ['pessoa' => $this->ana->id, 'tipo' => 'entrada', 'data' => '2026-11-16'])->assertSessionHasNoErrors();
    $this->post('/gestao/pessoas/listas', ['pessoa' => $this->ana->id, 'tipo' => 'entrada', 'data' => '2026-11-16'])->assertSessionHasErrors('gestao');
    $this->post('/gestao/pessoas/listas', ['pessoa' => $this->ana->id, 'tipo' => 'saida', 'data' => '2026-11-30'])->assertSessionHasErrors('gestao'); // sem motivo
    $this->post('/gestao/pessoas/listas', ['pessoa' => $this->ana->id, 'tipo' => 'saida', 'data' => '2026-11-30', 'motivo' => 'acordo'])->assertSessionHasNoErrors();

    $l = DB::table('gestao_pessoa_registros')->where('user_id', $this->ana->id)->get();
    expect($l->where('tipo', 'entrada')->count())->toBe(5)->and($l->pluck('responsavel_id')->unique()->all())->toEqual([$this->gestor->id])
        ->and($l->where('tipo', 'saida')->pluck('titulo'))->toContain('Recolher o equipamento');
    $this->actingAs($this->gestor)->post("/gestao/pessoas/registros/{$l->first()->id}/concluir")->assertSessionHasNoErrors();
    expect(DB::table('gestao_pessoa_registros')->where('id', $l->first()->id)->value('situacao'))->toBe('feito');
});

it('UC-PES-08: mudança de cargo e salário guarda o antes, espera a data e esconde o salário de quem não pode ver', function () {
    $cargo = G::categoria($this->biz, 'Líder', 'hrm_designation');
    $this->post('/gestao/pessoas/cargo', ['pessoa' => $this->ana->id, 'a_partir_de' => '2026-12-01', 'cargo_id' => $cargo, 'salario' => 3500, 'motivo' => 'Promoção'])->assertSessionHasNoErrors();
    expect((float) DB::table('users')->where('id', $this->ana->id)->value('essentials_salary'))->toEqual(3000.0);
    G::relogio('2026-12-01 05:10:00');
    $this->artisan('gestao:diario', ['--business-id' => $this->biz])->assertSuccessful();
    $this->artisan('gestao:diario', ['--business-id' => $this->biz])->assertSuccessful();
    $u = DB::table('users')->where('id', $this->ana->id)->first();
    expect((float) $u->essentials_salary)->toEqual(3500.0)->and((int) $u->essentials_designation_id)->toBe($cargo);

    $rh = app(Pessoas::class)->registros($this->rh, $this->ana->id, 'cargo')->first();
    $gestor = app(Pessoas::class)->registros($this->gestor, $this->ana->id, 'cargo')->first();
    expect($rh->dados['salario_antes'])->toEqual(3000)->and($rh->dados['salario'])->toEqual(3500)->and($gestor->dados)->not->toHaveKeys(['salario', 'salario_antes']);
    $this->actingAs($this->gestor)->post('/gestao/pessoas/cargo', ['pessoa' => $this->ana->id, 'a_partir_de' => '2026-12-01', 'salario' => 9000, 'motivo' => 'x'])->assertSessionHasErrors('gestao');
});

it('UC-PES-09: quem leu dado de outra pessoa fica anotado; ler o próprio, não', function () {
    $this->post('/gestao/pessoas/registros', ['pessoa' => $this->ana->id, 'tipo' => 'documento', 'titulo' => 'RG']);
    $this->get("/gestao/pessoas?pessoa={$this->ana->id}")->assertOk();
    $this->actingAs($this->ana)->get('/gestao/pessoas')->assertOk();
    $l = DB::table('gestao_acessos_sensiveis')->where('de_quem_id', $this->ana->id)->get();
    expect($l)->toHaveCount(1)->and((int) $l[0]->quem_id)->toBe($this->rh->id)->and($l[0]->o_que)->toBe('documento');
});

it('UC-PES-10: reembolso pede foto, ninguém aprova o próprio, e acima do limite sobe um nível antes de virar conta', function () {
    $empresa = \App\Business::findOrFail($this->biz);
    $empresa->common_settings = ['gestao_limite_primeiro_nivel' => 100] + (array) $empresa->common_settings;
    $empresa->save();
    $this->actingAs($this->ana);
    $this->post('/gestao/pessoas/pedidos', ['tipo' => 'reembolso', 'titulo' => 'Táxi', 'valor' => 250, 'data' => '2026-11-14'])->assertSessionHasErrors('arquivo');
    $this->post('/gestao/pessoas/pedidos', ['tipo' => 'reembolso', 'titulo' => 'Táxi', 'valor' => 250, 'data' => '2026-11-14', 'arquivo' => UploadedFile::fake()->image('nota.jpg')])->assertSessionHasNoErrors();
    $id = DB::table('gestao_pessoa_registros')->where('tipo', 'reembolso')->value('id');
    $contas = fn () => DB::table('transactions')->where('business_id', $this->biz)->where('type', 'expense')->where('expense_for', $this->ana->id)->count();

    $this->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasErrors('gestao');
    $this->actingAs($this->gestor)->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasNoErrors();
    expect($contas())->toBe(0);
    $this->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasErrors('gestao'); // já deu a dele
    $this->actingAs($this->dir)->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasNoErrors();
    $this->post("/gestao/pessoas/pedidos/{$id}", ['aprova' => true])->assertSessionHasErrors('gestao');
    expect($contas())->toBe(1)->and((float) DB::table('transactions')->where('expense_for', $this->ana->id)->value('final_total'))->toEqual(250.0);
});

it('UC-PES-11: organograma mostra setores em árvore com responsável e pessoas', function () {
    $o = collect(app(Equipe::class)->organograma($this->biz))->firstWhere('id', $this->diretoria);
    expect(collect($o['pessoas'])->firstWhere('id', $this->dir->id)['responsavel'])->toBeTrue()
        ->and($o['abaixo'][0]['nome'])->toBe('Suporte')->and(collect($o['abaixo'][0]['pessoas'])->pluck('nome')->all())->toBe(['Ana Teste', 'Gil Teste']);
});

it('UC-PES-12: aniversário sem o ano e tempo de casa', function () {
    $a = app(Pessoas::class)->lista($this->gestor)->firstWhere('id', $this->ana->id);
    expect($a['aniversario'])->toBe('11-20')->and($a['faz_anos_no_mes'])->toBeTrue()->and($a['tempo_de_casa'])->toBe('2 anos e 9 meses');
    $tempo = function (string $entrada) {
        DB::table('ponto_colaborador_config')->where('user_id', $this->ana->id)->update(['admissao' => $entrada]);

        return app(Pessoas::class)->lista($this->gestor)->firstWhere('id', $this->ana->id)['tempo_de_casa'];
    };
    $hoje = \Carbon\CarbonImmutable::now();
    expect($tempo($hoje->subMonths(13)->toDateString()))->toBe('1 ano e 1 mês')->and($tempo($hoje->subYears(3)->toDateString()))->toBe('3 anos')
        ->and($tempo($hoje->subDays(5)->toDateString()))->toBe('menos de 1 mês');
});

it('UC-PES-13: entradas e saídas do ano por setor e motivo', function () {
    G::pessoa($this->biz, 'Nova', $this->suporte, 0, '2026-05-02');
    app(Pessoas::class)->abrirLista($this->rh, $this->beto->id, 'saida', CarbonImmutable::parse('2026-10-30'), 'pedido da pessoa');
    DB::table('ponto_colaborador_config')->where('user_id', $this->beto->id)->update(['desligamento' => '2026-10-30']);
    $r = app(Pessoas::class)->rotatividade($this->biz, 2026);
    expect($r['entradas'])->toBe(1)->and($r['saidas'])->toBe(1)->and($r['por_motivo'])->toBe(['pedido da pessoa' => 1])
        ->and(collect($r['por_setor'])->firstWhere('setor', 'Suporte')['entradas'])->toBe(1)->and($r['rotatividade_pct'])->toBeGreaterThan(0);
});

it('UC-PES-14: a pessoa baixa a cópia dos próprios dados; apagar só o que a lei não manda guardar, de quem saiu', function () {
    DB::table('users')->where('id', $this->ana->id)->update(['permanent_address' => 'Rua Fictícia, 1', 'contact_number' => '000', 'essentials_salary' => 3000]);
    $this->actingAs($this->beto)->get("/gestao/pessoas/{$this->ana->id}/dados")->assertForbidden();
    expect($this->actingAs($this->ana)->get("/gestao/pessoas/{$this->ana->id}/dados")->assertOk()->json('cadastro.permanent_address'))->toBe('Rua Fictícia, 1');
    $this->actingAs($this->rh)->delete("/gestao/pessoas/{$this->ana->id}/dados")->assertSessionHasErrors('gestao'); // ainda trabalha
    DB::table('users')->where('id', $this->ana->id)->update(['status' => 'terminated']);
    $this->delete("/gestao/pessoas/{$this->ana->id}/dados")->assertSessionHasNoErrors();
    $u = DB::table('users')->where('id', $this->ana->id)->first();
    expect($u->permanent_address)->toBeNull()->and($u->first_name)->toBe('Ana')->and((float) $u->essentials_salary)->toEqual(3000.0);
});

it('UC-PES-15: férias do ano mostram quem do setor tira junto', function () {
    G::licenca($this->biz, $this->ana->id, '2026-12-01', '2026-12-14', true);
    G::licenca($this->biz, $this->gestor->id, '2026-12-10', '2026-12-24', true, 'pending');
    G::licenca($this->biz, $this->beto->id, '2026-12-10', '2026-12-24', true);
    $a = collect(app(PlanoDeFerias::class)->doAno($this->biz, 2026))->firstWhere('user_id', $this->ana->id);
    expect($a['junto_com'])->toBe(['Gil'])->and($a['aprovada'])->toBeTrue();
});

it('UC-PES-16: vender férias vai até um terço e sai do saldo', function () {
    $p = fn () => collect(app(PlanoDeFerias::class)->periodos($this->biz, $this->ana->id))->firstWhere('inicio', '2024-02-01');
    expect($p()['saldo'])->toBe(30);
    $this->post('/gestao/pessoas/ferias/venda', ['pessoa' => $this->ana->id, 'periodo' => '2024-02-01', 'dias' => 11])->assertSessionHasErrors('gestao');
    $this->post('/gestao/pessoas/ferias/venda', ['pessoa' => $this->ana->id, 'periodo' => '2026-02-01', 'dias' => 5])->assertSessionHasErrors('gestao'); // incompleto
    $this->post('/gestao/pessoas/ferias/venda', ['pessoa' => $this->ana->id, 'periodo' => '2024-02-01', 'dias' => 10])->assertSessionHasNoErrors();
    expect($p()['saldo'])->toBe(20)->and($p()['dias_vendidos'])->toBe(10);
});

it('UC-PES-17: férias coletivas lançam para o setor todo ou para ninguém', function () {
    DB::table('essentials_leave_types')->where('business_id', $this->biz)->update(['ferias_clt' => 0]);
    $choque = G::licenca($this->biz, $this->ana->id, '2026-12-22', '2026-12-23', false);
    DB::table('essentials_leave_types')->insert(['business_id' => $this->biz, 'leave_type' => 'Férias T', 'ferias_clt' => 1, 'created_at' => now()]);
    $dados = ['setor_id' => $this->suporte, 'de' => '2026-12-21', 'ate' => '2027-01-04'];
    $this->post('/gestao/pessoas/ferias/coletivas', ['ate' => '2026-12-24'] + $dados)->assertSessionHasErrors('gestao'); // menos de 10 dias
    $this->post('/gestao/pessoas/ferias/coletivas', $dados)->assertSessionHasErrors('gestao');
    expect(DB::table('essentials_leaves')->where('business_id', $this->biz)->where('reason', 'like', 'Férias coletivas%')->count())->toBe(0);
    DB::table('essentials_leaves')->where('id', $choque)->delete();
    $this->post('/gestao/pessoas/ferias/coletivas', $dados)->assertSessionHasNoErrors();
    expect(DB::table('essentials_leaves')->where('business_id', $this->biz)->where('reason', 'like', 'Férias coletivas%')->pluck('user_id')->all())->toEqualCanonicalizing([$this->gestor->id, $this->ana->id]);
});

it('UC-PES-18: vaga recebe candidatos e fecha na contratação', function () {
    $this->post('/gestao/pessoas/vagas', ['titulo' => 'Atendente', 'setor_id' => $this->suporte])->assertSessionHasNoErrors();
    $vaga = DB::table('gestao_vagas')->where('business_id', $this->biz)->value('id');
    $this->post("/gestao/pessoas/vagas/{$vaga}/candidatos", ['nome' => 'Fictícia Silva', 'contato' => 'teste@example.com'])->assertSessionHasNoErrors();
    $c = DB::table('gestao_candidatos')->where('vaga_id', $vaga)->first();
    expect($c->dados)->not->toContain('example.com');
    $this->post("/gestao/pessoas/candidatos/{$c->id}", ['etapa' => 'contratado'])->assertSessionHasNoErrors();
    expect(DB::table('gestao_vagas')->where('id', $vaga)->value('situacao'))->toBe('preenchida');
    $this->post("/gestao/pessoas/vagas/{$vaga}/candidatos", ['nome' => 'Outra'])->assertSessionHasErrors('gestao');
});

it('UC-PES-19: pesquisa anônima: uma resposta por pessoa, sem ligação com o nome, e resultado só com cinco', function () {
    $this->post('/gestao/pessoas/pesquisas', ['titulo' => 'Clima', 'perguntas' => ['Você está bem aqui?']])->assertSessionHasNoErrors();
    $id = DB::table('gestao_pesquisas')->where('business_id', $this->biz)->value('id');
    $quem = [$this->ana, $this->beto, $this->gestor, $this->dir];
    foreach ($quem as $i => $p) {
        $this->actingAs($p)->post("/gestao/pessoas/pesquisas/{$id}", ['notas' => [6 + $i]])->assertSessionHasNoErrors();
    }
    $this->post("/gestao/pessoas/pesquisas/{$id}", ['notas' => [1]])->assertSessionHasErrors('gestao');
    $ver = fn () => collect(app(VagasEClima::class)->pesquisas($this->rh, true))->firstWhere('id', $id);
    expect($ver()['medias'])->toBeNull()->and(\Illuminate\Support\Facades\Schema::getColumnListing('gestao_pesquisa_respostas'))->not->toContain('user_id', 'created_at');
    $this->actingAs($this->rh)->post("/gestao/pessoas/pesquisas/{$id}", ['notas' => [10]])->assertSessionHasNoErrors();
    expect($ver()['medias'])->toEqual([8.0]);
});

it('UC-PES-20: pessoa e registro da empresa vizinha não abrem', function () {
    $outra = (int) \App\Business::where('id', '!=', $this->biz)->orderByDesc('id')->value('id');
    $dela = G::pessoa($outra, 'Vizinha');
    $r = DB::table('gestao_pessoa_registros')->insertGetId(['business_id' => $outra, 'user_id' => $dela->id, 'tipo' => 'leitura', 'titulo' => 'x', 'criado_por' => $dela->id, 'arquivo' => 'x.pdf']);
    $this->get("/gestao/pessoas?pessoa={$dela->id}")->assertForbidden();
    $this->post('/gestao/pessoas/registros', ['pessoa' => $dela->id, 'tipo' => 'documento', 'titulo' => 'x'])->assertSessionHasErrors('gestao');
    $this->post("/gestao/pessoas/registros/{$r}/concluir")->assertSessionHasErrors('gestao');
    $this->get("/gestao/pessoas/registros/{$r}/arquivo")->assertNotFound();
    $this->get("/gestao/pessoas/{$dela->id}/dados")->assertForbidden();
});
