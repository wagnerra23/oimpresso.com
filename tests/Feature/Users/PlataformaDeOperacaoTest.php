<?php
// @covers-us US-USER-005
// @covers-us US-BKP-001
// @covers-us US-SUPER-001

declare(strict_types=1);

use App\Services\Acesso\DependenciaDeModulos;
use App\Services\SituacaoDoSistema;
use App\Support\MesmaVersao;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

/**
 * Situação pública, dependência entre módulos, voltar uma empresa e cópia de teste sem dado pessoal.
 * Empresa de teste 98 x cliente fictício 99 (ADR 0358). A "cópia" é um segundo banco de verdade, feito e
 * desfeito pelo teste.
 */

uses(DatabaseTransactions::class);

const OPE_BANCO = 'oimpresso_ensaio_teste';

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt') || ! Schema::hasTable('sistema_avisos')) {
        $this->markTestSkipped('Schema MySQL com as tabelas de situação ausente — rode com DB_CONNECTION=mysql.');
    }
    Cache::flush();
    $this->seededTenant();
    $this->withoutVite();
});

/** Banco separado com as tabelas pedidas, copiadas do banco do teste. */
function opeCopia($teste, array $tabelas): void
{
    $c = config('database.connections.mysql');
    config(['database.connections.ensaio' => ['database' => OPE_BANCO] + $c, 'database.connections.montagem' => $c]);
    try {
        DB::connection('montagem')->statement('DROP DATABASE IF EXISTS '.OPE_BANCO);
        DB::connection('montagem')->statement('CREATE DATABASE '.OPE_BANCO);
    } catch (\Illuminate\Database\QueryException) {
        $teste->markTestSkipped('Usuário do banco sem permissão para criar outro banco.');
    }
    foreach ($tabelas as $t) {
        DB::connection('montagem')->statement('CREATE TABLE '.OPE_BANCO.".`{$t}` LIKE `{$c['database']}`.`{$t}`");
    }
}

afterEach(function () {
    if (config('database.connections.montagem')) {
        DB::connection('montagem')->statement('DROP DATABASE IF EXISTS '.OPE_BANCO);
        DB::purge('ensaio');
        DB::purge('montagem');
    }
});

it('UC-SITU-01 a situação abre sem login e não chama de parada o dia que não foi contado', function () {
    DB::table('sistema_batimentos')->delete();
    DB::table('sistema_batimentos')->insert([['dia' => now()->subDays(3)->toDateString(), 'minutos' => 400, 'ultimo' => now()->subDays(3)],
        ['dia' => now()->subDays(2)->toDateString(), 'minutos' => 1438, 'ultimo' => now()->subDays(2)], ['dia' => now()->subDay()->toDateString(), 'minutos' => 715, 'ultimo' => now()->subDay()]]);
    app(SituacaoDoSistema::class)->bater();
    $this->get('/situacao')->assertNotFound(); // nasce desligada
    config(['acesso.pagina_de_situacao' => true]);
    $this->get('/situacao')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Site/Situacao')->where('equipe', false)->where('ensaio', null)
        ->where('partes.2', ['nome' => 'Tarefas automáticas', 'ok' => true])
        ->where('dias.0.pct', null)->where('dias.26.pct', null)->where('dias.27.pct', fn ($v) => (float) $v === 100.0)->where('dias.28.pct', fn ($v) => (float) $v === 50.0)->where('dias.29.pct', null));

    DB::table('sistema_batimentos')->update(['ultimo' => now()->subHour()]);
    Cache::flush();
    expect(app(SituacaoDoSistema::class)->agora()['tudo_certo'])->toBeFalse();
});

it('UC-SITU-02 só a plataforma publica e encerra o aviso, que aparece para quem usa', function () {
    $comum = User::factory()->create(['business_id' => 98, 'user_type' => 'user']);
    $this->actingAs($comum)->post('/situacao/avisos', ['titulo' => 'Lento'])->assertForbidden();
    $equipe = User::factory()->create(['business_id' => 98, 'user_type' => 'user', 'username' => 'plat'.uniqid()]);
    config(['constants.administrator_usernames' => $equipe->username]);
    $this->actingAs(User::findOrFail($equipe->id))->post('/situacao/avisos', ['titulo' => 'Lentidão na emissão', 'texto' => 'Estamos vendo.'])->assertRedirect();
    $s = app(SituacaoDoSistema::class);
    expect($s->avisoAberto()['titulo'])->toBe('Lentidão na emissão')->and($s->agora()['tudo_certo'])->toBeFalse();

    $id = (int) DB::table('sistema_avisos')->max('id');
    $this->actingAs($comum)->put("/situacao/avisos/{$id}")->assertForbidden();
    $this->actingAs(User::findOrFail($equipe->id))->put("/situacao/avisos/{$id}")->assertRedirect();
    expect($s->avisoAberto())->toBeNull();
});

it('UC-SAPAC-17 o pacote não fica com um módulo sem o que ele precisa, e o que já estava assim não trava', function () {
    expect(DependenciaDeModulos::problema(['nfse_module' => 1]))->toContain('NFS-e precisa de NF-e')
        ->and(DependenciaDeModulos::problema(['nfse_module' => 1, 'nfebrasil_module' => 1]))->toBeNull()
        ->and(DependenciaDeModulos::problema(['nfse_module' => 1], ['nfse_module' => 1]))->toBeNull()
        ->and(DependenciaDeModulos::problema(['nfse_module' => 1], ['nfse_module' => 1, 'nfebrasil_module' => 1]))->toContain('NF-e');

    $equipe = User::factory()->create(['business_id' => 98, 'user_type' => 'user', 'username' => 'plat'.uniqid()]);
    config(['constants.administrator_usernames' => $equipe->username]);
    $pacote = ['name' => 'Pacote '.uniqid(), 'interval' => 'months', 'interval_count' => 1, 'price' => '10.00', 'custom_permissions' => ['fiscal_module' => 1]];
    $this->actingAs(User::findOrFail($equipe->id));
    session(['user.business_id' => 98, 'user.id' => $equipe->id]);
    DB::table('system')->updateOrInsert(['key' => 'app_currency_id'], ['value' => (string) DB::table('currencies')->value('id')]);
    config(['acesso.pacote_confere_dependencia' => true]);
    $this->post('/superadmin/packages', $pacote)->assertSessionHasErrors('custom_permissions');
    $this->post('/superadmin/packages', ['custom_permissions' => ['fiscal_module' => 1, 'nfebrasil_module' => 1]] + $pacote)->assertSessionHasNoErrors();
    expect(DB::table('packages')->where('name', $pacote['name'])->count())->toBe(1);

    // desligada, o pacote é salvo como sempre
    config(['acesso.pacote_confere_dependencia' => false]);
    $this->post('/superadmin/packages', ['name' => 'Livre '.uniqid()] + $pacote)->assertSessionHasNoErrors();
});

it('UC-BKP-14 volta só uma empresa: o que sumiu, e com --exato também o que mudou, sem tocar na outra', function () {
    $marca = fn (int $biz, string $nome) => (int) DB::table('brands')->insertGetId(['business_id' => $biz, 'name' => $nome, 'created_by' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    [$apagada, $mudada, $dela] = [$marca(98, 'Apagada'), $marca(98, 'Certa'), $marca(99, 'Dela')];
    opeCopia($this, ['business', 'brands']);
    $copiar = fn (string $t, $q) => DB::connection('ensaio')->table($t)->insert($q->get()->map(fn ($l) => (array) $l)->all());
    DB::connection('ensaio')->statement('SET FOREIGN_KEY_CHECKS = 0');
    $copiar('business', DB::table('business')->whereIn('id', [98, 99]));
    $copiar('brands', DB::table('brands')->whereIn('id', [$apagada, $mudada, $dela]));
    DB::table('brands')->whereIn('id', [$apagada, $dela])->delete();
    DB::table('brands')->where('id', $mudada)->update(['name' => 'Errada']);
    $nova = $marca(98, 'Nasceu depois');

    $this->artisan('empresa:voltar', ['empresa' => 98])->assertExitCode(2);
    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => config('database.default')])->assertExitCode(2);
    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => 'ensaio'])->assertSuccessful();
    expect(DB::table('brands')->where('id', $apagada)->exists())->toBeFalse();

    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => 'ensaio', '--gravar' => true])->assertSuccessful();
    expect(DB::table('brands')->where('id', $apagada)->value('name'))->toBe('Apagada')->and(DB::table('brands')->where('id', $mudada)->value('name'))->toBe('Errada')
        ->and(DB::table('brands')->where('id', $nova)->exists())->toBeTrue()->and(DB::table('brands')->where('id', $dela)->exists())->toBeFalse();

    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => 'ensaio', '--gravar' => true, '--exato' => true])->assertSuccessful();
    expect(DB::table('brands')->where('id', $mudada)->value('name'))->toBe('Certa')->and(DB::table('brands')->where('id', $dela)->exists())->toBeFalse()
        ->and(DB::table('activity_log')->where('business_id', 98)->where('description', 'empresa_voltou_da_copia')->count())->toBe(2);
});

it('UC-BKP-14 a pessoa que volta traz a função e o produto traz a loja; ligação tirada depois só volta com --exato', function () {
    $loja = (int) (DB::table('business_locations')->where('business_id', 98)->value('id') ?: 1);
    $funcao = \Spatie\Permission\Models\Role::create(['name' => 'Volta'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web']);
    $funcao->syncPermissions([\Spatie\Permission\Models\Permission::findOrCreate('brand.view', 'web')]);
    $some = User::factory()->create(['business_id' => 98, 'username' => 'volta'.uniqid()]);
    $fica = User::factory()->create(['business_id' => 98, 'username' => 'fica'.uniqid()]);
    $dela = User::factory()->create(['business_id' => 99, 'username' => 'dela'.uniqid()]);
    foreach ([$some, $fica, $dela] as $u) {
        $u->assignRole($funcao);
    }
    $produto = (int) DB::table('products')->insertGetId(['business_id' => 98, 'name' => 'Peça', 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => 'V'.uniqid(), 'created_by' => 1]);
    DB::table('product_locations')->insert(['product_id' => $produto, 'location_id' => $loja]);

    $tabelas = ['business', 'users', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'products', 'product_locations'];
    opeCopia($this, $tabelas);
    DB::connection('ensaio')->statement('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tabelas as $t) {
        foreach (DB::table($t)->get()->map(fn ($l) => (array) $l)->chunk(200) as $parte) {
            DB::connection('ensaio')->table($t)->insert($parte->values()->all());
        }
    }
    DB::table('model_has_roles')->whereIn('model_id', [$some->id, $fica->id, $dela->id])->delete();
    DB::table('product_locations')->where('product_id', $produto)->delete();
    DB::table('users')->where('id', $some->id)->delete();
    DB::table('products')->where('id', $produto)->delete();
    $tem = fn (User $u) => DB::table('model_has_roles')->where('model_id', $u->id)->where('role_id', $funcao->id)->exists();

    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => 'ensaio', '--gravar' => true])->expectsOutputToContain('voltam sem senha')->assertSuccessful();
    expect($tem($some))->toBeTrue()->and($tem($fica))->toBeFalse()->and($tem($dela))->toBeFalse()
        ->and(DB::table('product_locations')->where('product_id', $produto)->pluck('location_id')->all())->toBe([$loja]);
    $this->artisan('empresa:voltar', ['empresa' => 98, '--conexao' => 'ensaio', '--gravar' => true, '--exato' => true])->assertSuccessful();
    expect($tem($fica))->toBeTrue()->and($tem($dela))->toBeFalse();
});

it('UC-BKP-15 a cópia de teste sai sem dado pessoal, e o banco em uso é recusado', function () {
    $semRepetir = ['transaction_orcamento_aceites', 'fin_titulo_links_pagamento', 'pcp_aprovacoes_arte', 'clinica_ofertas', 'clinica_satisfacao', 'clinica_teleconsultas', 'comvis_extras', 'comvis_links',
        'comvis_orcamento_aceites', 'jr_links', 'ponto_push_dispositivos'];
    opeCopia($this, [...$semRepetir, 'contacts', 'users', 'products', 'activity_log', 'transaction_payments', 'vehicles', 'fin_cheques', 'fin_extrato_lancamentos', 'fisio_patient_social', 'acesso_contas', 'crm_schedules', 'accounts', 'jr_provas', 'invoice_layouts']);
    $c = DB::connection('ensaio');
    $c->statement('SET FOREIGN_KEY_CHECKS = 0');
    $c->table('contacts')->insert(['business_id' => 98, 'type' => 'customer', 'name' => 'Fulana de Teste', 'mobile' => '(48) 99999-1234', 'email' => 'fulana@real.test.br', 'tax_number' => implode('.', ['111', '222', '333-44']), 'created_by' => 1]);
    $c->table('contacts')->update(['street_name' => 'Rua das Flores', 'neighborhood' => 'Centro Real', 'rg' => '4445556', 'tel2' => '4833221100', 'ie' => '255000111']);
    $c->table('transaction_payments')->insert(['business_id' => 98, 'amount' => 5, 'method' => 'card', 'card_number' => '4111000011112222', 'card_holder_name' => 'Fulana', 'bank_account_number' => '778899']);
    $c->table('vehicles')->insert(['business_id' => 98, 'plate' => 'REA1L23', 'chassis' => '9BWREAL', 'renavam' => '123123123']);
    $c->table('users')->insert(['business_id' => 98, 'first_name' => 'Fulana', 'username' => 'fulana', 'password' => 'hash', 'email' => 'fulana@real.test.br', 'language' => 'pt']);
    $c->table('products')->insert(['business_id' => 98, 'name' => 'Camiseta', 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => 'S1', 'created_by' => 1]);
    $c->table('activity_log')->insert(['description' => 'x', 'properties' => '{"nome":"Fulana"}']);

    $c->table('users')->update(['id_proof_number' => '5556667', 'gender' => 'female', 'blood_group' => 'O+']);
    opeLinha($c, 'fin_cheques', ['emitente' => 'Fulana do Cheque']);
    opeLinha($c, 'fin_extrato_lancamentos', ['raw_payload' => json_encode(['nome' => 'Fulana', 'doc' => '529'.'98224725'])]);
    opeLinha($c, 'fisio_patient_social', []);

    opeLinha($c, 'acesso_contas', ['senhas_antigas' => '["cifrada"]', 'codigos_reserva' => '["cifrado"]']);
    opeLinha($c, 'crm_schedules', ['title' => 'Ligar para Fulana', 'description' => 'Fulana, 48 99999-1234']);
    opeLinha($c, 'accounts', ['name' => 'Conta', 'account_number' => '77889-9']);
    opeLinha($c, 'jr_provas', ['texto_lido' => 'Laudo de Fulana']);

    // Duas linhas em tabela com código que não se repete: o código some e a cópia não para no meio.
    foreach ($semRepetir as $t) {
        $colunas = collect($c->select('SHOW COLUMNS FROM `'.$t.'`'))->filter(fn ($col) => $col->Key !== 'PRI' && $col->Default === null);
        foreach ([1, 2] as $n) {
            opeLinha($c, $t, $colunas->filter(fn ($col) => $col->Key === 'UNI' && str_contains($col->Type, 'char'))->mapWithKeys(fn ($col) => [$col->Field => "segredo {$n}"])->all()
                + $colunas->filter(fn ($col) => $col->Null === 'NO' && str_contains($col->Type, 'int'))->mapWithKeys(fn ($col) => [$col->Field => $n])->all());
        }
    }

    $this->artisan('copia:sem-dado-pessoal')->assertExitCode(2);
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => config('database.default')])->assertExitCode(2);
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertSuccessful();
    $p = $c->table('contacts')->first();
    $u = $c->table('users')->first();
    expect($p->name)->not->toContain('Fulana')->and($p->mobile)->not->toContain('99999')->and($p->email)->toEndWith('@exemplo.test')->and($p->tax_number)->not->toContain('111')
        ->and($u->first_name)->not->toContain('Fulana')->and($u->password)->not->toBe('hash')
        ->and($c->table('products')->value('name'))->toBe('Camiseta')->and($c->table('activity_log')->count())->toBe(0);

    expect([$p->street_name, $p->neighborhood, $p->rg, $p->tel2, $p->ie])->not->toContain('Rua das Flores', 'Centro Real', '4445556', '4833221100', '255000111')
        ->and((array) $c->table('transaction_payments')->first(['card_number', 'card_holder_name', 'bank_account_number']))->not->toContain('4111000011112222', 'Fulana', '778899')
        ->and((array) $c->table('vehicles')->first(['plate', 'chassis', 'renavam']))->not->toContain('REA1L23', '9BWREAL', '123123123')
        ->and((float) $c->table('transaction_payments')->value('amount'))->toBe(5.0);

    foreach ($semRepetir as $t) {
        expect($c->table($t)->count())->toBeIn([0, 2])->and(json_encode($c->table($t)->get()))->not->toContain('segredo');
    }

    expect((array) $c->table('users')->first(['id_proof_number', 'gender', 'blood_group']))->not->toContain('5556667', 'female', 'O+')
        ->and($c->table('fin_cheques')->value('emitente'))->not->toContain('Fulana')
        ->and($c->table('fin_extrato_lancamentos')->value('raw_payload'))->toBe('{}')
        ->and($c->table('fisio_patient_social')->count())->toBe(0);

    // Coluna que ninguém classificou sai trocada: estrutura vazia no lugar de estrutura, texto neutro no lugar de texto.
    expect((array) $c->table('acesso_contas')->first(['senhas_antigas', 'codigos_reserva']))->toBe(['senhas_antigas' => '[]', 'codigos_reserva' => '[]'])
        ->and((string) $c->table('accounts')->value('account_number'))->not->toContain('77889');
    expect($c->table('crm_schedules')->value('title').$c->table('crm_schedules')->value('description').$c->table('jr_provas')->value('texto_lido'))->not->toContain('Fulana')->not->toContain('99999');

    // Dado pessoal onde a regra não olha é achado e reprova a cópia.
    $c->table('contacts')->update(['name' => 'Beltrana de Souza Real']);
    $c->table('products')->update(['image' => 'beltrana-souza.png']);
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertSuccessful(); // nome de coisa não conta
    opeLinha($c, 'crm_schedules', ['status' => 'x']);
    $c->table('contacts')->update(['name' => 'Beltrana de Souza Real']);
    $c->table('transaction_payments')->update(['method' => 'beltrana souza']);
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertFailed();
    $c->table('transaction_payments')->update(['method' => 'cash']);
    $c->table('products')->update(['sku' => '48 99999 1234']); // celular sem parênteses
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertFailed();
    $c->table('products')->update(['sku' => 'cliente@real.test.br']);
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertFailed();
    $c->table('products')->update(['sku' => '529'.'98224725']); // documento sem pontuação
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertFailed();
    $c->table('products')->update(['sku' => '52998224720']); // onze números que não são documento
    $this->artisan('copia:sem-dado-pessoal', ['--conexao' => 'ensaio'])->assertSuccessful();
});

/** Uma linha com o que a tabela exige, preenchido com valor neutro. */
function opeLinha(Illuminate\Database\Connection $c, string $tabela, array $campos): void
{
    foreach ($c->select('SHOW COLUMNS FROM `'.$tabela.'`') as $col) {
        if ($col->Null === 'NO' && $col->Default === null && $col->Extra === '' && ! array_key_exists($col->Field, $campos)) {
            $campos[$col->Field] = match (true) {
                str_contains($col->Type, 'date') || str_contains($col->Type, 'timestamp') => '2026-01-01',
                str_starts_with($col->Type, 'enum') => explode("'", $col->Type)[1],
                str_contains($col->Type, 'json') => '{}',
                default => 1,
            };
        }
    }
    $c->table($tabela)->insert($campos);
}

it('UC-CEDI-07 quem salva por último é avisado de que outra pessoa mudou o cadastro, e decide', function () {
    $c = \App\Contact::create(['business_id' => 98, 'type' => 'customer', 'name' => 'Cliente', 'mobile' => '1', 'created_by' => 1]);
    $aberta = MesmaVersao::de($c->fresh());
    $pedido = fn (array $x) => \Illuminate\Http\Request::create('/x', 'PUT', $x);

    DB::table('contacts')->where('id', $c->id)->update(['balance' => 50, 'updated_at' => now()->addHour()]);
    MesmaVersao::conferir($pedido(['_versao' => $aberta]), $c->fresh()); // saldo é conta do sistema
    DB::table('contacts')->where('id', $c->id)->update(['mobile' => '2']);
    expect(fn () => MesmaVersao::conferir($pedido(['_versao' => $aberta]), $c->fresh()))->toThrow(ValidationException::class);
    MesmaVersao::conferir($pedido(['_versao' => $aberta, '_por_cima' => 1]), $c->fresh());
    MesmaVersao::conferir($pedido([]), $c->fresh()); // tela antiga, API e importação

    $admin = User::factory()->create(['business_id' => 98, 'user_type' => 'user']);
    $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    $this->actingAs(User::findOrFail($admin->id));
    session(['user.business_id' => 98, 'user.id' => $admin->id, 'business.id' => 98]);
    $this->put('/contacts/'.$c->id, ['type' => 'customer', 'first_name' => 'Outro', 'mobile' => '9', '_versao' => $aberta])->assertSessionHasErrors('_versao');
    expect($c->fresh()->mobile)->toBe('2');
});

it('UC-PEDIT-43 mudança de preço por outra pessoa também conta', function () {
    $id = (int) DB::table('products')->insertGetId(['business_id' => 98, 'name' => 'Peça', 'type' => 'single', 'tax_type' => 'inclusive', 'sku' => 'S'.uniqid(), 'created_by' => 1]);
    $pv = DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $id, 'is_dummy' => 1]);
    DB::table('variations')->insert(['name' => 'DUMMY', 'product_id' => $id, 'product_variation_id' => $pv, 'sub_sku' => 'S1', 'default_sell_price' => 10, 'sell_price_inc_tax' => 10]);
    $p = \App\Product::findOrFail($id);
    $aberta = MesmaVersao::de($p, MesmaVersao::precos($id));
    expect(MesmaVersao::de($p->fresh(), MesmaVersao::precos($id)))->toBe($aberta);
    DB::table('variations')->where('product_id', $id)->update(['sell_price_inc_tax' => 12]);
    expect(MesmaVersao::de($p->fresh(), MesmaVersao::precos($id)))->not->toBe($aberta);
});

it('UC-SITU-03 a equipe da plataforma muda as regras do sistema inteiro pela tela, e só ela', function () {
    $regras = fn () => app(\App\Services\Acesso\RegrasDaPlataforma::class);
    $todas = ['senha_em_todo_cadastro' => false, 'pacote_confere_dependencia' => false, 'pagina_de_situacao' => false, 'conector_por_minuto_empresa' => 0, 'guardar_auditoria_meses' => 0, 'app_versao_minima' => '', 'fila_em_rodizio' => false, 'guarda_apos_contrato_dias' => 0];
    $pessoa = User::factory()->create(['business_id' => 98, 'username' => 'comum'.uniqid(), 'status' => 'active', 'allow_login' => 1]);
    $equipe = User::factory()->create(['business_id' => 98, 'username' => 'plataforma'.uniqid(), 'status' => 'active', 'allow_login' => 1]);
    config(['constants.administrator_usernames' => $equipe->username]);

    $this->actingAs(User::findOrFail($pessoa->id))->put('/situacao/regras', ['pagina_de_situacao' => true] + $todas)->assertForbidden();
    $this->actingAs(User::findOrFail($equipe->id));
    $this->get('/situacao')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('regras', count($todas)));

    $novas = ['senha_em_todo_cadastro' => true, 'pagina_de_situacao' => true, 'conector_por_minuto_empresa' => 90, 'guardar_auditoria_meses' => 24, 'app_versao_minima' => '2.3.0'] + $todas;
    $this->put('/situacao/regras', $novas)->assertSessionHasNoErrors();
    expect($regras()->valor('conector_por_minuto_empresa'))->toBe(90)->and($regras()->valor('app_versao_minima'))->toBe('2.3.0')->and($regras()->vale('pacote_confere_dependencia'))->toBeFalse()
        ->and(app(\App\Services\Acesso\RegrasDaEmpresa::class)->vale('senha_em_todo_cadastro', 99))->toBeTrue()
        ->and(DB::table('activity_log')->where('description', 'regra_da_plataforma_alterada')->where('causer_id', $equipe->id)->count())->toBe(1);
    $app = \Illuminate\Http\Request::create('/api/app/inicio', server: ['HTTP_X_APP_VERSAO' => '2.2.9']);
    expect((new \App\Http\Middleware\VersaoDoApp)->handle($app, fn () => response('ok'))->getStatusCode())->toBe(426);

    foreach ([['conector_por_minuto_empresa' => 10], ['guardar_auditoria_meses' => 3], ['app_versao_minima' => 'nova']] as $ruim) {
        $this->put('/situacao/regras', $ruim + $novas)->assertSessionHasErrors(array_key_first($ruim));
    }
    // O que o servidor define manda e aparece como tal.
    config(['acesso.conector_por_minuto_empresa' => 300]);
    expect(collect($regras()->paraATela())->firstWhere('chave', 'conector_por_minuto_empresa'))->toBe(['chave' => 'conector_por_minuto_empresa', 'valor' => 300, 'do_servidor' => true]);

    auth()->logout();
    $this->get('/situacao')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('regras', null));
    config(['acesso.conector_por_minuto_empresa' => 0]);
    $this->actingAs(User::findOrFail($equipe->id))->put('/situacao/regras', $todas)->assertSessionHasNoErrors();
    auth()->logout();
    $this->get('/situacao')->assertNotFound();
});
