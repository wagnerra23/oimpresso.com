<?php

declare(strict_types=1);

// @covers-us US-SUPER-003

use App\Contact;
use App\Services\Acesso\GuardaDosDados;
use App\Services\Acesso\SeloDaAuditoria;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** UC-SAASS-25 e UC-SEGU-27 — prazo de guarda depois do contrato, exclusão marcada à mão e auditoria que segue conferindo. Empresa fictícia 99. */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('acesso_encerramentos')) {
        $this->markTestSkipped('Schema real do Superadmin (MySQL).');
    }
    Carbon::setTestNow('2031-06-01 09:00:00');
    Cache::flush();
    $this->seededTenant();
    $this->biz = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->where('id', $this->biz)->update(['name' => 'Empresa Que Saiu', 'is_active' => 1]);
    DB::table('subscriptions')->where('business_id', $this->biz)->delete();
    DB::table('acesso_encerramentos')->delete();
    $this->assina = fn (string $fim, string $status = 'approved') => DB::table('subscriptions')->insertGetId(['business_id' => $this->biz, 'package_id' => DB::table('packages')->value('id') ?? 1, 'start_date' => '2030-01-01',
        'end_date' => $fim, 'trial_end_date' => $fim, 'package_price' => 10, 'package_details' => '{}', 'created_id' => 1, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    ($this->assina)('2030-12-31');
    Permission::findOrCreate('superadmin', 'web');
    $this->dono = User::factory()->create(['business_id' => 98, 'username' => 'gd'.uniqid(), 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
    $this->dono->givePermissionTo('superadmin');
    config(['constants.administrator_usernames' => $this->dono->username]);
    $this->guarda = fn () => app(GuardaDosDados::class);
});
afterEach(fn () => Carbon::setTestNow());

it('UC-SAASS-25 · sem prazo nada aparece; com prazo, a empresa sem contrato tem data; com contrato valendo, não', function () {
    expect(($this->guarda)()->situacao($this->biz))->toBeNull()->and(($this->guarda)()->daPlataforma())->toBe([]);
    config(['acesso.guarda_apos_contrato_dias' => 180]);
    expect(($this->guarda)()->situacao($this->biz))->toMatchArray(['fim' => '2030-12-31', 'ate' => '2031-06-29', 'apagado_em' => null]);
    expect(collect(($this->guarda)()->daPlataforma())->firstWhere('id', $this->biz))->toMatchArray(['empresa' => 'Empresa Que Saiu', 'venceu' => false]);
    ($this->assina)('2031-12-31');
    expect(($this->guarda)()->situacao($this->biz))->toBeNull();
});

it('UC-SAASS-25 · só a plataforma marca, só depois do prazo e com o nome certo; dá para desistir', function () {
    config(['acesso.guarda_apos_contrato_dias' => 180]);
    $marcar = fn (string $nome = 'empresa que saiu ') => $this->actingAs($this->dono->fresh())->withSession(['user' => ['id' => $this->dono->id, 'business_id' => 98]])->postJson("/superadmin/encerradas/{$this->biz}", ['nome' => $nome]);
    $marcar()->assertStatus(422);
    Carbon::setTestNow('2031-07-01 09:00:00');
    $marcar('Outra')->assertStatus(422);
    $comum = User::factory()->create(['business_id' => 98, 'username' => 'gdc'.uniqid(), 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
    $this->actingAs($comum)->withSession(['user' => ['id' => $comum->id, 'business_id' => 98]])->postJson("/superadmin/encerradas/{$this->biz}", ['nome' => 'Empresa Que Saiu'])->assertForbidden();
    expect(DB::table('acesso_encerramentos')->count())->toBe(0);

    $marcar()->assertRedirect();
    expect(DB::table('acesso_encerramentos')->where('business_id', $this->biz)->value('apagar_em'))->toBe('2031-07-08 09:00:00');
    expect(($this->guarda)()->apagarVencidas())->toBe([]);
    $this->deleteJson("/superadmin/encerradas/{$this->biz}")->assertRedirect();
    Carbon::setTestNow('2031-07-20 09:00:00');
    expect(($this->guarda)()->apagarVencidas())->toBe([]);
});

it('UC-SAASS-25 · a rotina apaga pessoas e acessos, guarda a venda e não toca em outra empresa; quem voltou a pagar sai da fila', function () {
    config(['acesso.guarda_apos_contrato_dias' => 90]);
    $eu = User::factory()->create(['business_id' => $this->biz, 'username' => 'gdu'.uniqid(), 'first_name' => 'Fulana', 'email' => 'fulana@exemplo.test', 'user_type' => 'user', 'status' => 'active', 'allow_login' => 1]);
    $cria = fn (int $biz) => Contact::withoutGlobalScopes()->create(['business_id' => $biz, 'type' => 'both', 'name' => 'Maria Ficticia', 'mobile' => '48900000000', 'contact_id' => 'GD'.uniqid(), 'created_by' => $eu->id]);
    $cliente = $cria($this->biz);
    $deOutra = $cria(98);
    $venda = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $cliente->id, 'final_total' => 120.5, 'transaction_date' => '2030-10-10', 'created_by' => $eu->id]);
    DB::table('acesso_entradas')->insert(['business_id' => $this->biz, 'user_id' => $eu->id, 'usuario' => $eu->username, 'resultado' => 'entrou', 'canal' => 'web', 'ip' => '203.0.113.9', 'created_at' => now()]);
    expect(($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono))->toBeNull();
    Carbon::setTestNow('2031-06-09 09:00:00');

    $volta = ($this->assina)('2031-12-31');
    expect(($this->guarda)()->apagarVencidas()[$this->biz])->toStartWith('não apagada')
        ->and(DB::table('acesso_encerramentos')->where('business_id', $this->biz)->value('apagar_em'))->toBeNull()
        ->and(DB::table('contacts')->where('id', $cliente->id)->value('name'))->toBe('Maria Ficticia');
    DB::table('subscriptions')->where('id', $volta)->delete();
    app()->forgetInstance(GuardaDosDados::class);
    ($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono);
    Carbon::setTestNow('2031-06-17 09:00:00');
    // Pediu para apagar antes e voltou a se cadastrar na mesma ficha: entra de novo. A venda sem cadastro perde o titular do cartão.
    $voltou = $cria($this->biz);
    DB::table('loja_pedidos_de_dados')->insert(['business_id' => $this->biz, 'contact_id' => $voltou->id, 'tipo' => 'apagar', 'pedido_por' => 'loja', 'user_id' => $eu->id, 'created_at' => now()->subYear()]);
    $pago = DB::table('transaction_payments')->insertGetId(['business_id' => $this->biz, 'transaction_id' => $venda, 'amount' => 20, 'method' => 'card', 'card_holder_name' => 'MARIA F', 'cheque_number' => '9', 'note' => 'recado', 'paid_on' => now(), 'created_by' => $eu->id]);
    $this->artisan('acesso:apagar-encerradas', ['--simular' => true])->assertSuccessful();
    expect(DB::table('contacts')->where('id', $cliente->id)->value('name'))->toBe('Maria Ficticia');

    $this->artisan('acesso:apagar-encerradas')->assertSuccessful();
    expect(DB::table('contacts')->where('id', $cliente->id)->value('name'))->toBe("Cliente {$cliente->id} (dados apagados)")
        ->and(DB::table('contacts')->where('id', $voltou->id)->value('name'))->toBe("Cliente {$voltou->id} (dados apagados)")
        ->and((array) DB::table('transaction_payments')->where('id', $pago)->first(['card_holder_name', 'cheque_number', 'note', 'method']))->toBe(['card_holder_name' => null, 'cheque_number' => null, 'note' => null, 'method' => 'card'])
        ->and(DB::table('contacts')->where('id', $deOutra->id)->value('name'))->toBe('Maria Ficticia')
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(120.5)
        ->and((array) DB::table('users')->where('id', $eu->id)->first(['first_name', 'email', 'allow_login']))->toBe(['first_name' => 'Pessoa', 'email' => null, 'allow_login' => 0])
        ->and(DB::table('acesso_entradas')->where('business_id', $this->biz)->count())->toBe(0)
        ->and(DB::table('users')->where('id', $this->dono->id)->value('allow_login'))->toBe(1)
        ->and(($this->guarda)()->situacao($this->biz)['apagado_em'])->not->toBeNull()
        ->and(($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono))->toContain('já foram apagados');
});

it('UC-SEGU-27 · apagar a pedido não quebra a conferência da auditoria, e o trecho já mexido continua acusando', function () {
    config(['acesso.testemunho_da_auditoria' => sys_get_temp_dir().'/selos-'.uniqid().'.ndjson']);
    DB::table('acesso_selos')->delete();
    DB::table('activity_log')->delete();
    $linha = fn (string $quando, int $id) => DB::table('activity_log')->insertGetId(['log_name' => 'default', 'description' => 'updated', 'subject_type' => Contact::class, 'subject_id' => $id, 'business_id' => $this->biz,
        'properties' => json_encode(['old' => ['name' => 'Nome '.$id]]), 'created_at' => $quando, 'updated_at' => $quando]);
    $selo = app(SeloDaAuditoria::class);
    foreach (['2031-06-01', '2031-06-02', '2031-06-03'] as $i => $dia) {
        $ids[] = $linha($dia.' 10:00:00', 7001);
        $linha($dia.' 11:00:00', 7002);
        Carbon::setTestNow(Carbon::parse($dia)->addDay()->setTime(4, 10));
        $selo->selar();
    }
    $ultimo = DB::table('acesso_selos')->max('selo');
    expect($selo->conferir()['ok'])->toBeTrue();
    expect($selo->apagarConteudo(fn ($q) => $q->where('subject_type', Contact::class)->where('subject_id', 7001)))->toBe(3);
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 3])
        ->and(DB::table('activity_log')->where('subject_id', 7001)->pluck('properties')->unique()->all())->toBe([SeloDaAuditoria::APAGADO])
        ->and(DB::table('activity_log')->where('subject_id', 7002)->where('properties', 'like', '%Nome 7002%')->count())->toBe(3);
    expect($selo->apagarConteudo(fn ($q) => $q->where('subject_type', Contact::class)->where('subject_id', 7001)))->toBe(0);

    // O dia seguinte continua a corrente, e outra pessoa também pode pedir.
    $linha('2031-06-04 10:00:00', 7002);
    Carbon::setTestNow('2031-06-05 04:10:00');
    $selo->selar();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 4]);

    // O selo guardado do trecho refeito faz parte da conta, e um trecho continua o outro.
    $trecho = DB::table('acesso_selos')->whereNotNull('selo_original')->orderBy('id')->first();
    DB::table('acesso_selos')->where('id', $trecho->id)->update(['selo_original' => hash('sha256', 'outro selo')]);
    expect($selo->conferir()['ok'])->toBeFalse();
    DB::table('acesso_selos')->where('id', $trecho->id)->update(['selo_original' => $trecho->selo_original, 'de_id' => $trecho->de_id + 1]);
    expect($selo->conferir()['ok'])->toBeFalse();
    DB::table('acesso_selos')->where('id', $trecho->id)->update(['de_id' => $trecho->de_id]);
    expect($selo->conferir()['ok'])->toBeTrue();

    DB::table('activity_log')->where('id', $ids[1])->update(['causer_id' => 999]);
    expect($selo->conferir()['ok'])->toBeFalse();
    $selo->apagarConteudo(fn ($q) => $q->where('subject_id', 7002));
    expect($selo->conferir()['problemas'])->toHaveCount(1);
});

it('UC-SAASS-25 · a exclusão alcança as pessoas que os módulos guardam, com ficha ou sem, e só desta empresa', function () {
    config(['acesso.guarda_apos_contrato_dias' => 90]);
    $q = ['created_at' => now(), 'updated_at' => now()];
    $ids = [];
    DB::statement('SET FOREIGN_KEY_CHECKS = 0'); // o caso e o evento não importam aqui
    foreach ([$this->biz, 98] as $biz) {
        $c = Contact::withoutGlobalScopes()->create(['business_id' => $biz, 'type' => 'customer', 'name' => 'Beltrana Ficticia', 'mobile' => '48911112222', 'contact_id' => 'GM'.uniqid(), 'created_by' => $this->dono->id]);
        $venda = DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'contact_id' => $c->id, 'final_total' => 10, 'transaction_date' => now(), 'created_by' => $this->dono->id]);
        $ids[$biz] = [
            'clinica_marcacoes' => DB::table('clinica_marcacoes')->insertGetId($q + ['business_id' => $biz, 'nome' => 'Beltrana Ficticia', 'celular' => '48911112222', 'canal' => 'telefone', 'pedido_em' => now(), 'created_by' => $this->dono->id]),
            'jr_partes' => DB::table('jr_partes')->insertGetId($q + ['business_id' => $biz, 'caso_id' => 1, 'lado' => 'contra', 'nome' => 'Beltrana Ficticia', 'nome_chave' => 'beltrana ficticia', 'documento' => 'x']),
            'assoc_evento_inscricoes' => DB::table('assoc_evento_inscricoes')->insertGetId($q + ['business_id' => $biz, 'evento_id' => 900000 + $biz, 'nome' => 'Beltrana Ficticia', 'celular' => '48911112222', 'pessoa_hash' => hash('sha256', 'b'.$biz), 'situacao' => 'inscrito']),
            'activity_log' => DB::table('activity_log')->insertGetId($q + ['log_name' => 'default', 'description' => 'edited', 'subject_type' => \App\Transaction::class, 'subject_id' => $venda, 'business_id' => $biz, 'properties' => json_encode(['cliente' => 'Beltrana Ficticia'])]),
        ];
    }
    expect(($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono))->toBeNull();
    Carbon::setTestNow('2031-06-09 09:00:00');
    expect(($this->guarda)()->apagarVencidas()[$this->biz])->toStartWith('apagada');
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');

    foreach ($ids as $biz => $linhas) {
        foreach ($linhas as $tabela => $id) {
            $tem = str_contains((string) json_encode(DB::table($tabela)->where('id', $id)->first()), 'Beltrana');
            expect($tem)->toBe($biz === 98, "{$tabela} da empresa {$biz}");
        }
    }
});

it('UC-SAASS-25 · quem pediu renovação e espera o pagamento não é apagado, e a empresa que voltou e saiu de novo pode ser marcada', function () {
    config(['acesso.guarda_apos_contrato_dias' => 90]);
    ($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono);
    Carbon::setTestNow('2031-06-09 09:00:00');
    $espera = DB::table('subscriptions')->insertGetId(['business_id' => $this->biz, 'package_id' => DB::table('packages')->value('id') ?? 1, 'package_price' => 10, 'package_details' => '{}', 'created_id' => 1, 'status' => 'waiting', 'created_at' => now()->subDays(5), 'updated_at' => now()]);
    expect(($this->guarda)()->apagarVencidas()[$this->biz])->toContain('esperando a confirmação do pagamento');
    DB::table('subscriptions')->where('id', $espera)->delete();
    ($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono);
    Carbon::setTestNow('2031-06-17 09:00:00');
    expect(($this->guarda)()->apagarVencidas()[$this->biz])->toStartWith('apagada');

    ($this->assina)('2032-01-31');
    Carbon::setTestNow('2032-08-01 09:00:00');
    app()->forgetInstance(GuardaDosDados::class);
    expect(($this->guarda)()->situacao($this->biz))->toMatchArray(['fim' => '2032-01-31', 'apagado_em' => null])
        ->and(($this->guarda)()->marcar($this->biz, 'Empresa Que Saiu', $this->dono))->toBeNull();
});
