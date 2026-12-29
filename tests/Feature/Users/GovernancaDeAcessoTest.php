<?php
// @covers-us US-USER-004
// @covers-us US-USER-005

declare(strict_types=1);

use App\Http\Middleware\SenhaDeNovo;
use App\Services\Acesso\ArquivoDaAuditoria;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SeloDaAuditoria;
use App\Services\Acesso\UsoPorArea;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Substituto temporário, revisão de acessos, tarefas a separar, troca de dono, funções em arquivo,
 * excluídos, senha de novo e trava da auditoria. Empresa de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('acesso_revisoes')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de acesso ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    $this->seededSupportClientTenant();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    foreach (['access_all_locations', 'user.view', 'user.create', 'user.update', 'roles.view', 'roles.create', 'roles.update', 'sell.create', 'sell.delete', 'supplier.create', 'purchase.payments', 'crm.access_all_leads'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $this->papelAdmin = Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]);
    DB::table('model_has_roles')->where('role_id', $this->papelAdmin->id)->delete();
    $this->admin = govPessoa($this->papelAdmin);
    $this->withoutVite();
});

function govFuncao(array $permissoes, int $empresa = 98): Role
{
    return Role::create(['name' => 'Gov'.uniqid().'#'.$empresa, 'business_id' => $empresa, 'guard_name' => 'web'])->syncPermissions($permissoes);
}

function govPessoa(?Role $papel, int $empresa = 98): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'first_name' => 'Pessoa', 'last_name' => uniqid(),
        'email' => 'gov'.uniqid().'@exemplo.test', 'username' => 'gov'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
    $papel && $u->assignRole($papel);

    return User::findOrFail($u->id);
}

function govLoja(int $empresa = 98): int
{
    return (int) DB::table('business_locations')->insertGetId(['business_id' => $empresa, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão', 'zip_code' => '88700000',
        'invoice_scheme_id' => DB::table('invoice_schemes')->insertGetId(['business_id' => $empresa, 'name' => 'E'.uniqid(), 'scheme_type' => 'blank']),
        'invoice_layout_id' => DB::table('invoice_layouts')->insertGetId(['business_id' => $empresa, 'name' => 'L'.uniqid()]), 'created_at' => now(), 'updated_at' => now()]);
}

function govEntrar($teste, User $u): User
{
    app()->forgetScopedInstances();
    $teste->actingAs($u);
    session(['user.business_id' => $u->business_id, 'user.id' => $u->id, 'business.id' => $u->business_id]);

    return $u;
}

it('UC-SEGU-18 o substituto pode o que o titular pode, nas lojas dele, até a data', function () {
    $titular = govPessoa(govFuncao(['sell.create']));
    $loja = govLoja();
    $titular->givePermissionTo(Permission::findOrCreate('location.'.$loja, 'web'));
    $quem = govPessoa(govFuncao(['supplier.create']));
    expect(Gate::forUser($quem)->allows('sell.create'))->toBeFalse();

    govEntrar($this, $this->admin);
    $url = "/seguranca/pessoas/{$quem->id}/substituicao";
    $this->putJson($url, ['titular_id' => $titular->id, 'ate' => now()->addDays(10)->toDateString()])->assertOk();
    app()->forgetScopedInstances();
    expect(Gate::forUser($quem)->allows('sell.create'))->toBeTrue()
        ->and(Gate::forUser($quem)->allows('sell.delete'))->toBeFalse()
        ->and(Gate::forUser($quem)->allows('superadmin'))->toBeFalse()
        ->and($quem->permitted_locations(98))->toBe([$loja])
        ->and($quem->fresh()->hasPermissionTo('supplier.create'))->toBeTrue();

    $this->travel(11)->days();
    app()->forgetScopedInstances();
    expect(Gate::forUser($quem)->allows('sell.create'))->toBeFalse()->and($quem->permitted_locations(98))->toBe([]);
    $this->travelBack();

    // Administrador não é substituído, prazo tem teto, e pessoa de outra empresa não existe aqui.
    $this->putJson($url, ['titular_id' => $this->admin->id, 'ate' => now()->addDay()->toDateString()])->assertStatus(422);
    $this->putJson($url, ['titular_id' => $titular->id, 'ate' => now()->addDays(91)->toDateString()])->assertStatus(422);
    $this->putJson($url, ['titular_id' => govPessoa(null, 99)->id, 'ate' => now()->addDay()->toDateString()])->assertNotFound();
    $this->putJson($url, ['titular_id' => null])->assertOk();
    app()->forgetScopedInstances();
    expect(Gate::forUser($quem)->allows('sell.create'))->toBeFalse()
        ->and(DB::table('activity_log')->where('business_id', 98)->where('subject_id', $quem->id)->where('description', 'substituicao_alterada')->count())->toBe(2);
});

it('UC-SEGU-19 a revisão só fecha com todos decididos, fica assinada e mudança depois aparece', function () {
    $pessoa = govPessoa(govFuncao(['sell.create']));
    govEntrar($this, $this->admin);
    $this->postJson('/seguranca/revisoes')->assertOk();
    $this->postJson('/seguranca/revisoes')->assertOk(); // abrir de novo continua a mesma
    $r = DB::table('acesso_revisoes')->where('business_id', 98)->get();
    expect($r)->toHaveCount(1);
    $id = (int) $r[0]->id;
    $itens = collect(json_decode($r[0]->itens, true));
    expect($itens->pluck('id'))->toContain($pessoa->id);

    $this->postJson("/seguranca/revisoes/{$id}/fechar")->assertStatus(422);
    foreach ($itens as $i) {
        $this->putJson("/seguranca/revisoes/{$id}", ['pessoa' => $i['id'], 'decisao' => $i['id'] === $pessoa->id ? 'retirar' : 'manter'])->assertOk();
    }
    $this->postJson("/seguranca/revisoes/{$id}/fechar")->assertOk();
    $this->putJson("/seguranca/revisoes/{$id}", ['pessoa' => $pessoa->id, 'decisao' => 'manter'])->assertStatus(422);
    $ver = fn () => app(\App\Services\Acesso\RevisaoDeAcessos::class)->daEmpresa(98);
    expect($ver()['fechadas'][0]['integra'])->toBeTrue()->and($ver()['vencida'])->toBeFalse();
    expect($this->get("/seguranca/revisoes/{$id}.csv")->assertOk()->streamedContent())->toContain('Tirar o acesso')->toContain('Sem alteração');

    DB::table('acesso_revisoes')->where('id', $id)->update(['itens' => str_replace('retirar', 'manter', (string) DB::table('acesso_revisoes')->where('id', $id)->value('itens'))]);
    expect($ver()['fechadas'][0]['integra'])->toBeFalse();

    // Outra empresa não vê nem baixa.
    govEntrar($this, govPessoa(Role::firstOrCreate(['name' => 'Admin#99', 'guard_name' => 'web'], ['business_id' => 99]), 99));
    $this->get("/seguranca/revisoes/{$id}.csv")->assertNotFound();
});

it('UC-SEGU-20 avisa quando a mesma pessoa acumula tarefas que convém separar', function () {
    $junta = govPessoa(govFuncao(['supplier.create', 'purchase.payments']));
    $separa = govPessoa(govFuncao(['supplier.create']));
    $lista = collect(app(\App\Services\Acesso\ConflitosDeFuncao::class)->daEmpresa(98))->keyBy('id');
    expect($lista[$junta->id]['riscos'])->toBe(['Cadastra fornecedor e paga conta'])->and($lista->has($separa->id))->toBeFalse()->and($lista->has($this->admin->id))->toBeFalse();

    govEntrar($this, $this->admin);
    $this->post('/roles', ['name' => 'Tudo junto '.uniqid(), 'permissions' => ['supplier.create', 'purchase.payments']])->assertRedirect();
    expect(session('status')['success'])->toBe(1)->and(session('status')['msg'])->toContain('cadastra fornecedor e paga conta');
});

it('UC-SEGU-21 sugere tirar da função a área que ninguém dela usa, só depois de 30 dias de contagem', function () {
    $funcao = govFuncao(['sell.create', 'crm.access_all_leads']);
    $quem = govPessoa($funcao);
    $uso = app(UsoPorArea::class);
    expect($uso->areaDo('sells/10/edit'))->toBe('vendas')->and($uso->areaDo('home'))->toBeNull();

    govEntrar($this, $quem);
    $this->get('/sells');
    expect(DB::table('acesso_uso')->where('user_id', $quem->id)->exists())->toBeFalse(); // nasce desligada
    app(RegrasDaEmpresa::class)->salvar(98, ['contar_uso' => true]);
    $this->get('/sells');
    $this->get('/sells');
    expect(DB::table('acesso_uso')->where('user_id', $quem->id)->count())->toBeLessThanOrEqual(1);
    DB::table('acesso_uso')->insertOrIgnore(['business_id' => 98, 'user_id' => $quem->id, 'area' => 'vendas', 'dia' => now()->toDateString()]);
    expect($uso->sugestoes(98)['pronto'])->toBeFalse();

    DB::table('acesso_uso')->insert(['business_id' => 98, 'user_id' => $quem->id, 'area' => 'vendas', 'dia' => now()->subDays(40)->toDateString()]);
    $s = collect($uso->sugestoes(98)['funcoes'])->firstWhere('id', $funcao->id);
    expect(array_column($s['sobra'], 'area'))->toBe(['CRM']);
});

it('UC-SEGU-22 só o dono passa a empresa, para um administrador ativo, com a senha e com registro', function () {
    $outro = govPessoa($this->papelAdmin);
    $comum = govPessoa(govFuncao(['sell.create']));
    DB::table('business')->where('id', 98)->update(['owner_id' => $this->admin->id]);

    govEntrar($this, $outro);
    $this->postJson('/seguranca/dono', ['pessoa' => $outro->id, 'senha' => 'Senha-atual-1'])->assertStatus(422);
    govEntrar($this, $this->admin);
    $this->postJson('/seguranca/dono', ['pessoa' => $outro->id, 'senha' => 'errada'])->assertStatus(422);
    $this->postJson('/seguranca/dono', ['pessoa' => $comum->id, 'senha' => 'Senha-atual-1'])->assertStatus(422);
    expect((int) DB::table('business')->where('id', 98)->value('owner_id'))->toBe((int) $this->admin->id);

    $this->postJson('/seguranca/dono', ['pessoa' => $outro->id, 'senha' => 'Senha-atual-1'])->assertOk();
    expect((int) DB::table('business')->where('id', 98)->value('owner_id'))->toBe((int) $outro->id)
        ->and(DB::table('activity_log')->where('business_id', 98)->where('description', 'dono_alterado')->exists())->toBeTrue();
});

it('UC-SEGU-23 as funções vão para outra empresa em arquivo, sem loja e sem mexer no que já existe', function () {
    $nome = 'Balcao '.uniqid();
    $r = Role::create(['name' => $nome.'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions(['user.view', 'supplier.create']);
    $r->givePermissionTo(Permission::findOrCreate('selling_price_group.777', 'web'));
    govEntrar($this, $this->admin);
    $arquivo = $this->get('/seguranca/funcoes.json')->assertOk()->streamedContent();
    expect($arquivo)->toContain($nome)->not->toContain('selling_price_group.777');

    govEntrar($this, govPessoa(Role::firstOrCreate(['name' => 'Admin#99', 'guard_name' => 'web'], ['business_id' => 99]), 99));
    $previa = $this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo])->assertOk()->json('previa.funcoes');
    expect(collect($previa)->firstWhere('nome', $nome)['situacao'])->toBe('nova')->and(Role::where('name', $nome.'#99')->exists())->toBeFalse();

    $this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo, 'confirmar' => true])->assertOk();
    $nova = Role::where('name', $nome.'#99')->firstOrFail();
    expect((int) $nova->business_id)->toBe(99)->and($nova->permissions->pluck('name')->sort()->values()->all())->toBe(['supplier.create', 'user.view']);
    $nova->syncPermissions(['user.view']);
    $this->postJson('/seguranca/funcoes', ['conteudo' => $arquivo, 'confirmar' => true])->assertOk();
    expect($nova->fresh()->permissions)->toHaveCount(1);

    foreach (['{}', 'nada', json_encode(['formato' => 'oimpresso-funcoes-1', 'funcoes' => [['nome' => ['x'], 'permissoes' => []]]])] as $ruim) {
        $this->postJson('/seguranca/funcoes', ['conteudo' => $ruim])->assertStatus(422);
    }
    // Permissão que o sistema não oferece no formulário não entra pelo arquivo.
    $forjado = json_encode(['formato' => 'oimpresso-funcoes-1', 'funcoes' => [['nome' => 'Forjada', 'permissoes' => ['superadmin', 'user.view']]]]);
    $this->postJson('/seguranca/funcoes', ['conteudo' => $forjado, 'confirmar' => true])->assertOk();
    expect(Role::where('name', 'Forjada#99')->firstOrFail()->permissions->pluck('name')->all())->toBe(['user.view']);
});

it('UC-SEGU-24 traz de volta o que foi excluído; usuário volta sem entrar', function () {
    $marca = \App\Brands::create(['name' => 'Marca '.uniqid(), 'business_id' => 98, 'created_by' => $this->admin->id]);
    $dela = \App\Brands::create(['name' => 'Marca '.uniqid(), 'business_id' => 99, 'created_by' => $this->admin->id]);
    $quem = govPessoa(null);
    govEntrar($this, $this->admin);
    $marca->delete();
    $dela->delete();
    $quem->delete();

    $lista = collect(app(\App\Services\Acesso\Excluidos::class)->daEmpresa(98));
    expect($lista->where('tipo', 'marca')->pluck('id'))->toContain($marca->id)->not->toContain($dela->id);
    $this->postJson('/seguranca/excluidos', ['tipo' => 'marca', 'id' => $marca->id])->assertOk();
    $this->postJson('/seguranca/excluidos', ['tipo' => 'marca', 'id' => $dela->id])->assertNotFound();
    $this->postJson('/seguranca/excluidos', ['tipo' => 'usuario', 'id' => $quem->id])->assertOk();
    $volta = User::findOrFail($quem->id);
    expect(\App\Brands::find($marca->id))->not->toBeNull()->and((int) $volta->allow_login)->toBe(0)->and($volta->status)->toBe('inactive');
});

it('UC-SEGU-25 com a regra ligada, tela sensível pede a senha de novo e volta para onde a pessoa ia', function () {
    govEntrar($this, $this->admin);
    $this->get('/seguranca')->assertOk();
    app(RegrasDaEmpresa::class)->salvar(98, ['pedir_senha_de_novo' => true]);

    $this->get('/seguranca?aba=revisao')->assertRedirect('/confirmar-senha');
    $this->putJson('/seguranca/regras', ['sem_uso_dias' => 30])->assertStatus(423)->assertJsonPath('confirmar', '/confirmar-senha');
    $this->get('/seguranca?aba=revisao')->assertRedirect('/confirmar-senha');
    $this->from('/confirmar-senha')->post('/confirmar-senha', ['atual' => 'errada'])->assertSessionHasErrors('atual');
    $this->post('/confirmar-senha', ['atual' => 'Senha-atual-1'])->assertRedirect('/seguranca?aba=revisao');
    $this->get('/seguranca')->assertOk();
    $this->get('/home')->assertStatus(200);

    session([SenhaDeNovo::CHAVE => now()->subMinutes(16)->getTimestamp()]);
    $this->get('/seguranca')->assertRedirect('/confirmar-senha');
    session(['acesso.volta' => 'https://fora.exemplo.test/x']);
    $this->post('/confirmar-senha', ['atual' => 'Senha-atual-1'])->assertRedirect('/home');
});

it('UC-SEGU-26 com a regra ligada, abrir um cadastro fica registrado uma vez, só na própria empresa', function () {
    $c = \App\Contact::create(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente '.uniqid(), 'mobile' => '000', 'created_by' => $this->admin->id]);
    govEntrar($this, $this->admin);
    $this->get('/contacts/'.$c->id);
    expect(DB::table('acesso_leituras')->where('business_id', 98)->count())->toBe(0);

    app(RegrasDaEmpresa::class)->salvar(98, ['auditar_leitura' => true]);
    $r = $this->get('/%63ontacts/'.$c->id); // a grafia do endereço não muda o registro
    $this->get('/contacts/'.$c->id);
    expect($r->getStatusCode())->toBe(200)->and(DB::table('acesso_leituras')->where('business_id', 98)->where('registro_id', $c->id)->count())->toBe(1)
        ->and(\App\Services\Acesso\LeituraSensivel::de(98)[0]['nome'])->toBe($c->name)->and(\App\Services\Acesso\LeituraSensivel::de(99))->toBe([]);
});

it('UC-SEGU-40 [T0] o suporte na conta da pessoa sai como suporte, e não some atrás da leitura dela', function () {
    $c = \App\Contact::create(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente '.uniqid(), 'mobile' => '000', 'created_by' => $this->admin->id]);
    app(RegrasDaEmpresa::class)->salvar(98, ['auditar_leitura' => true]);
    $dono = trim($this->admin->first_name.' '.$this->admin->last_name);
    $suporte = User::where('business_id', '!=', 98)->firstOrFail();
    $quem = fn (): array => array_column(array_filter(\App\Services\Acesso\LeituraSensivel::de(98), fn (array $l): bool => $l['nome'] === $c->name), 'quem');

    govEntrar($this, $this->admin);
    $this->get('/contacts/'.$c->id)->assertOk();
    expect($quem())->toBe([$dono]);

    // Dentro dos 5 minutos, a mesma conta, agora com o suporte dentro: outra linha, uma vez só.
    session(['acesso_plataforma_por' => $suporte->id, 'previous_user_id' => $suporte->id, 'previous_username' => 'atendente.teste', 'acesso_plataforma_desde' => now()->getTimestamp()]);
    $this->get('/contacts/'.$c->id)->assertOk();
    $this->get('/contacts/'.$c->id)->assertOk();
    expect($quem())->toBe(['Suporte · atendente.teste, na conta de '.$dono, $dono]);

    // A pessoa de volta na própria conta: não repete a linha dela. Linha antiga, sem a coluna preenchida, segue com o nome da pessoa.
    session()->forget(['acesso_plataforma_por', 'previous_user_id', 'previous_username', 'acesso_plataforma_desde']);
    $this->get('/contacts/'.$c->id)->assertOk();
    expect($quem())->toHaveCount(2)
        ->and(DB::table('acesso_leituras')->where('registro_id', $c->id)->whereNull('suporte_id')->count())->toBe(1);
});

it('UC-SEGU-27 mudar ou apagar linha da auditoria aparece na conferência', function () {
    config(['acesso.testemunho_da_auditoria' => sys_get_temp_dir().'/selos-'.uniqid().'.ndjson']);
    DB::table('acesso_selos')->delete();
    DB::table('activity_log')->delete();
    foreach (['um', 'dois', 'tres'] as $d) {
        DB::table('activity_log')->insert(['log_name' => 'default', 'description' => $d, 'business_id' => 98, 'properties' => '{"attributes":{"nome":"Peça"}}', 'created_at' => now()->subDays(2), 'updated_at' => now()]);
    }
    $selo = app(SeloDaAuditoria::class);
    expect($selo->selar())->toHaveLength(64)->and($selo->selar())->toBeNull()->and($selo->conferir()['ok'])->toBeTrue();

    $id = (int) DB::table('activity_log')->where('description', 'dois')->max('id');
    DB::table('activity_log')->where('id', $id)->update(['reverted_at' => now()]); // marcar que foi desfeito é do sistema
    expect($selo->conferir()['ok'])->toBeTrue();
    DB::table('activity_log')->where('id', $id)->update(['description' => 'outra']);
    expect($selo->conferir()['ok'])->toBeFalse();
    $this->artisan('auditoria', ['acao' => 'conferir'])->assertFailed();
    \Illuminate\Support\Facades\Log::spy();
    $this->artisan('auditoria', ['acao' => 'conferir', '--avisar' => true])->assertFailed();
    \Illuminate\Support\Facades\Log::shouldHaveReceived('critical')->once();
    DB::table('activity_log')->where('id', $id)->update(['description' => 'dois']);
    expect($selo->conferir()['ok'])->toBeTrue();
    DB::table('activity_log')->where('id', $id)->delete();
    expect($selo->conferir()['problemas'][0]['achadas'])->toBe(2);
});

it('UC-SEGU-28 auditoria antiga vai para arquivo conferido, só com prazo definido', function () {
    config(['acesso.testemunho_da_auditoria' => sys_get_temp_dir().'/selos-'.uniqid().'.ndjson']);
    DB::table('acesso_selos')->delete();
    DB::table('activity_log')->delete();
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'antiga', 'business_id' => 98, 'properties' => '{}', 'created_at' => now()->subYears(3), 'updated_at' => now()]);
    $id = (int) DB::table('activity_log')->max('id');
    app(SeloDaAuditoria::class)->selar();
    DB::table('acesso_selos')->where('ate_id', $id)->update(['created_at' => now()->subYears(3)]);
    $arquivo = app(ArquivoDaAuditoria::class);

    config(['acesso.guardar_auditoria_meses' => 0]);
    expect($arquivo->arquivar())->toBeNull();
    config(['acesso.guardar_auditoria_meses' => 24]);
    expect($arquivo->arquivar(simular: true))->toBe(['trechos' => 1, 'linhas' => 1])->and(DB::table('activity_log')->where('id', $id)->exists())->toBeTrue();
    expect($arquivo->arquivar())->toBe(['trechos' => 1, 'linhas' => 1])->and(DB::table('activity_log')->where('id', $id)->exists())->toBeFalse()
        ->and(app(SeloDaAuditoria::class)->conferir()['ok'])->toBeTrue();
    $gz = glob(storage_path('app/auditoria/*-'.$id.'.ndjson.gz'));
    expect($gz)->toHaveCount(1)->and((string) gzdecode((string) file_get_contents($gz[0])))->toContain('antiga');
    unlink($gz[0]);
});

it('UC-CONN-39 a auditoria vai em lotes para o endereço da empresa, sem o conteúdo dos campos', function () {
    if (! Schema::hasTable('connector_webhook_destinos')) {
        $this->markTestSkipped('Tabelas de aviso ausentes.');
    }
    Queue::fake();
    $evento = \Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida::AUDITORIA_LOTE;
    \Modules\Connector\Entities\WebhookDestino::withoutGlobalScopes()->create(['business_id' => 98, 'url' => 'https://exemplo.test/a', 'segredo' => 's', 'eventos' => [$evento], 'ativo' => true]);
    foreach ([98, 99] as $biz) {
        DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'editou-'.$biz, 'business_id' => $biz, 'properties' => '{"attributes":{"telefone":"48 99999-0000"}}', 'created_at' => now()->addMinute(), 'updated_at' => now()]);
    }
    $this->artisan('auditoria:enviar')->assertSuccessful();
    $this->artisan('auditoria:enviar')->assertSuccessful();
    $entregas = DB::table('connector_webhook_entregas')->where('evento', $evento)->get();
    expect($entregas)->toHaveCount(1)->and((int) $entregas[0]->business_id)->toBe(98)
        ->and($entregas[0]->payload)->toContain('editou-98')->toContain('telefone')->not->toContain('99999')->not->toContain('editou-99');
});

it('UC-CONN-40 aplicativo mais antigo que o mínimo recebe o aviso para atualizar', function () {
    \Laravel\Passport\Passport::actingAs($this->admin);
    $semTravar = $this->getJson('/api/app/inicio')->getStatusCode();
    expect($semTravar)->not->toBe(426);
    config(['acesso.app_versao_minima' => '2.3.0']);
    $this->getJson('/api/app/inicio')->assertStatus(426)->assertJsonPath('atualizar', true);
    $this->getJson('/api/app/inicio', ['X-App-Versao' => '2.2.9'])->assertStatus(426);
    expect($this->getJson('/api/app/inicio', ['X-App-Versao' => '2.10.0'])->getStatusCode())->toBe($semTravar);
});

it('UC-SEGU-29 com a regra ligada, lançamento de outra loja não abre, não grava e não apaga', function () {
    [$minha, $outra] = [govLoja(), govLoja()];
    $quem = govPessoa(govFuncao(['sell.create', 'supplier.create']));
    foreach (['all_expense.access', 'expense.add', 'expense.edit', 'expense.delete', 'sell.view'] as $p) {
        $quem->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }
    $quem->givePermissionTo(Permission::findOrCreate('location.'.$minha, 'web'));
    $t = fn (int $loja, string $tipo = 'expense', ?int $par = null) => (int) DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $loja, 'type' => $tipo, 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 1, 'created_by' => $quem->id, 'transfer_parent_id' => $par, 'created_at' => now(), 'updated_at' => now()]);
    [$aqui, $la] = [$t($minha), $t($outra)];
    $ida = $t($minha, 'sell_transfer');
    $volta = $t($outra, 'purchase_transfer', $ida);

    $conferir = function (string $metodo, string $endereco, string $rota, string $classe, string $acao, array $campos = []) use ($quem): int {
        $r = \Illuminate\Http\Request::create($endereco, $metodo, $campos, server: ['HTTP_ACCEPT' => 'application/json']);
        $r->setUserResolver(fn () => $quem);
        $r->setRouteResolver(fn () => (new \Illuminate\Routing\Route($metodo, $rota, ['uses' => $classe.'@'.$acao, 'controller' => $classe.'@'.$acao]))->bind($r));

        return app(\App\Http\Middleware\LojaPermitida::class)->handle($r, fn () => response('ok'))->getStatusCode();
    };
    $despesa = \App\Http\Controllers\ExpenseController::class;
    expect($conferir('GET', "/expenses/{$la}/edit", 'expenses/{expense}/edit', $despesa, 'edit'))->toBe(200); // desligada

    app(RegrasDaEmpresa::class)->salvar(98, ['conferir_loja' => true]);
    expect($conferir('GET', "/expenses/{$la}/edit", 'expenses/{expense}/edit', $despesa, 'edit'))->toBe(403)
        ->and($conferir('DELETE', "/expenses/{$la}", 'expenses/{expense}', $despesa, 'destroy'))->toBe(403)
        ->and($conferir('GET', "/expenses/{$aqui}/edit", 'expenses/{expense}/edit', $despesa, 'edit'))->toBe(200)
        ->and($conferir('POST', '/expenses', 'expenses', $despesa, 'store', ['location_id' => $outra]))->toBe(403)
        ->and($conferir('POST', '/expenses', 'expenses', $despesa, 'store', ['location_id' => $minha]))->toBe(200)
        ->and($conferir('PUT', "/expenses/{$aqui}", 'expenses/{expense}', $despesa, 'update', ['location_id' => $outra]))->toBe(403);
    $transf = \App\Http\Controllers\StockTransferController::class;
    expect($conferir('GET', "/stock-transfers/{$ida}", 'stock-transfers/{stock_transfer}', $transf, 'show'))->toBe(200)
        ->and($conferir('GET', "/stock-transfers/{$volta}", 'stock-transfers/{stock_transfer}', $transf, 'show'))->toBe(200)
        ->and($conferir('POST', '/stock-transfers', 'stock-transfers', $transf, 'store', ['location_id' => $minha, 'transfer_location_id' => $outra]))->toBe(200)
        ->and($conferir('POST', '/stock-transfers', 'stock-transfers', $transf, 'store', ['location_id' => $outra, 'transfer_location_id' => $minha]))->toBe(403);
    // A variação no endereço não é confundida com o número de um lançamento.
    expect($conferir('GET', "/sells/pos/get_product_row/{$la}/{$minha}", 'sells/pos/get_product_row/{variation_id}/{location_id}', \App\Http\Controllers\SellPosController::class, 'getProductRow'))->toBe(200);
    $pago = (int) DB::table('transaction_payments')->insertGetId(['transaction_id' => $la, 'business_id' => 98, 'amount' => 1, 'method' => 'cash', 'created_by' => $quem->id]);
    expect($conferir('DELETE', "/payments/{$pago}", 'payments/{payment}', \App\Http\Controllers\TransactionPaymentController::class, 'destroy'))->toBe(403);

    // Pela aplicação inteira, e com a prévia de quem mudaria.
    govEntrar($this, $quem);
    $this->deleteJson("/expenses/{$la}")->assertForbidden();
    expect(DB::table('transactions')->where('id', $la)->exists())->toBeTrue()
        ->and(collect(app(\App\Services\Acesso\QuemMudaria::class)->daEmpresa(98)['conferir_loja'])->firstWhere('pessoa', trim($quem->first_name.' '.$quem->last_name))['muda'])->toContain('2 lançamentos');
});
