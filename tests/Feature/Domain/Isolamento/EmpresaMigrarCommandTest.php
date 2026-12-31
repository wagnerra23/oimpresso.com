<?php

declare(strict_types=1);

use App\Services\MigracaoDeEmpresa\Migrador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

/**
 * Contrato do `empresa:migrar` (mover os dados de uma empresa do grupo para outra).
 * Só dados fictícios: origem 98, destino 99 e uma terceira empresa que não pode mudar em nada.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('empresa_migracoes') || DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Roda na lane MySQL (domain-pest).');
    }
    config(['migracao_empresa.ligada' => true, 'app.saas_owner_business_id' => 1]);
    $this->o = (int) $this->seededTenant()->id;
    $this->d = (int) $this->seededSupportClientTenant()->id;
    $dono = DB::table('users')->where('business_id', $this->o)->value('id');
    $this->t = (int) DB::table('business')->insertGetId(['name' => 'EM Terceira', 'currency_id' => DB::table('currencies')->value('id'), 'owner_id' => $dono,
        'stop_selling_before' => 0, 'weighing_scale_setting' => '', 'certificado' => '', 'officeimpresso_numerodemaquinas' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->user = (int) $dono;

    // O banco do teste pode ter restos de outra suíte: estas empresas começam do zero no que a rotina confere.
    foreach (['rb_invoices', 'rb_subscriptions', 'fin_titulo_baixas', 'fin_titulos', 'fin_contas_bancarias', 'payment_gateway_credentials'] as $t) {
        DB::table($t)->whereIn('business_id', [$this->o, $this->d])->delete();
    }
    $this->usuarios = DB::table('users')->where('business_id', $this->o)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => null])->all();
    $this->decisoes = tempnam(sys_get_temp_dir(), 'em');
    file_put_contents($this->decisoes, json_encode(['usuarios' => $this->usuarios]));
});

afterEach(fn () => isset($this->decisoes) && @unlink($this->decisoes));

function emContato(int $biz, ?string $doc, array $mais = []): int
{
    return (int) DB::table('contacts')->insertGetId($mais + ['business_id' => $biz, 'type' => 'customer', 'name' => 'EM '.uniqid(), 'cpf_cnpj' => $doc,
        'contact_id' => 'EM-'.uniqid(), 'contact_status' => 'active', 'created_by' => test()->user, 'created_at' => now(), 'updated_at' => now()]);
}

function emTitulo(int $biz, int $cliente, string $valor, array $mais = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($mais + ['business_id' => $biz, 'numero' => 'EM'.random_int(1, 999999), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $cliente, 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => '2027-01-02', 'vencimento' => '2027-01-10', 'competencia_mes' => '2027-01',
        'origem' => 'manual', 'created_by' => test()->user, 'created_at' => now(), 'updated_at' => '2026-01-01 00:00:00']);
}

function emBaixa(int $biz, int $titulo, string $chave): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $biz, 'titulo_id' => $titulo, 'valor_baixa' => '10.10', 'data_baixa' => '2027-01-10',
        'meio_pagamento' => 'pix', 'idempotency_key' => $chave, 'created_by' => test()->user, 'created_at' => now()]);
}

function emAssinatura(int $biz, int $cliente, string $status): int
{
    $plano = (int) DB::table('rb_plans')->insertGetId(['business_id' => $biz, 'slug' => 'em-'.uniqid(), 'name' => 'Plano', 'valor' => 100, 'ciclo' => 'monthly', 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => $plano, 'contact_id' => $cliente, 'status' => $status,
        'start_date' => '2026-01-10', 'next_due_date' => '2027-01-10', 'billing_anchor_date' => '2026-01-10', 'created_at' => now(), 'updated_at' => now()]);
}

function emRodar(array $opcoes = []): \Illuminate\Testing\PendingCommand
{
    return test()->artisan('empresa:migrar', ['origem' => test()->o, 'destino' => test()->d, '--decisoes' => test()->decisoes] + $opcoes);
}

function emEmpresaDe(string $tabela, int $id): int
{
    return (int) DB::table($tabela)->where('id', $id)->value('business_id');
}

it('sem a chave ligada só a prévia roda, e ela não grava', function () {
    config(['migracao_empresa.ligada' => false]);
    $c = emContato($this->o, null);

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->expectsOutputToContain('desligada')->assertExitCode(1);
    emRodar(['--ensaiar' => true])->assertExitCode(1);
    emRodar()->expectsOutputToContain('Prévia: nada foi gravado')->assertExitCode(0);

    expect(emEmpresaDe('contacts', $c))->toBe($this->o)->and(DB::table('empresa_migracoes')->count())->toBe(0);
});

it('gravar exige repetir as duas empresas', function () {
    emRodar(['--gravar' => "{$this->d}:{$this->o}"])->assertExitCode(2);
    expect(DB::table('empresa_migracoes')->count())->toBe(0);
});

it('ensaio move, confere e desfaz tudo', function () {
    $t = emTitulo($this->o, emContato($this->o, null), '10.10');
    emRodar(['--ensaiar' => true])->expectsOutputToContain('nada gravado')->assertExitCode(0);
    expect(emEmpresaDe('fin_titulos', $t))->toBe($this->o)->and(DB::table('empresa_migracao_itens')->count())->toBe(0);
});

it('[T0] move título, baixa e cliente com o mesmo id, sem tocar a terceira empresa nem a data de alteração', function () {
    $c = emContato($this->o, null);
    $t = emTitulo($this->o, $c, '10.10');
    $b = emBaixa($this->o, $t, 'app-'.uniqid());
    $cT = emContato($this->t, '11144477735');
    $tT = emTitulo($this->t, $cT, '99.99');
    // Liga/desliga e envio marcado ficam: a mudança não liga função nem manda mensagem pelo destino.
    foreach (['crm_recursos', 'comvis_recursos'] as $chaves) {
        DB::table($chaves)->whereIn('business_id', [$this->o, $this->d])->delete(); // a migration pode ter ligado as funções da gráfica
        DB::table($chaves)->insert(['business_id' => $this->o, 'recurso' => 'em-teste', 'ligado' => 1]);
    }
    DB::table('whatsapp_mensagens_agendadas')->insert(['business_id' => $this->o, 'conversation_id' => 1, 'user_id' => $this->user, 'texto' => 'EM', 'enviar_em' => '2030-01-01 09:00:00']);

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);

    expect(emEmpresaDe('contacts', $c))->toBe($this->d)->and(emEmpresaDe('fin_titulos', $t))->toBe($this->d)->and(emEmpresaDe('fin_titulo_baixas', $b))->toBe($this->d)
        ->and((int) DB::table('fin_titulos')->where('id', $t)->value('cliente_id'))->toBe($c)
        ->and((string) DB::table('fin_titulos')->where('id', $t)->value('updated_at'))->toBe('2026-01-01 00:00:00')
        ->and(emEmpresaDe('contacts', $cT))->toBe($this->t)->and(emEmpresaDe('fin_titulos', $tT))->toBe($this->t)
        ->and(DB::table('fin_titulos')->where('business_id', $this->o)->count())->toBe(0);
    foreach (['crm_recursos', 'comvis_recursos', 'whatsapp_mensagens_agendadas'] as $fica) {
        expect(DB::table($fica)->where('business_id', $this->o)->count())->toBe(1)->and(DB::table($fica)->where('business_id', $this->d)->count())->toBe(0);
    }
});

it('une o cliente que está nas duas: fica o da origem, com o contato de cobrança do destino', function () {
    $daO = emContato($this->o, '111.444.777-35', ['legacy_id' => '777', 'tax_number' => '11144477735', 'email' => 'antigo@exemplo.test', 'mobile' => '48999990000', 'email_consent' => 0]); // CPF fictício com pontuação, de propósito # pii-allowlist
    $doD = emContato($this->d, '11144477735', ['legacy_id' => '11144477735', 'tax_number' => '11144477735', 'email' => 'cobranca@exemplo.test', 'mobile' => '', 'email_consent' => 1]);
    $viva = emAssinatura($this->d, $doD, 'paused');
    $velha = emAssinatura($this->o, $daO, 'paused');
    $outra = emAssinatura($this->o, emContato($this->o, null), 'paused');

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);

    $c = DB::table('contacts')->where('id', $daO)->first();
    expect((int) $c->business_id)->toBe($this->d)->and($c->legacy_id)->toBe('11144477735')->and($c->email)->toBe('cobranca@exemplo.test')
        ->and($c->mobile)->toBe('48999990000') // vazio no destino não apaga o que havia
        ->and((int) $c->email_consent)->toBe(0); // recusa do cliente nunca é trocada
    expect(DB::table('contacts')->where('id', $doD)->value('deleted_at'))->not->toBeNull();
    expect((int) DB::table('rb_subscriptions')->where('id', $viva)->value('contact_id'))->toBe($daO)
        ->and(DB::table('rb_subscriptions')->where('id', $viva)->value('status'))->toBe('paused')
        ->and(DB::table('rb_subscriptions')->where('id', $velha)->value('status'))->toBe('canceled')
        ->and(DB::table('rb_subscriptions')->where('id', $outra)->value('status'))->toBe('paused');
});

it('recusa com assinatura ativa, documento repetido ou usuário sem papel, e não grava', function () {
    emAssinatura($this->o, emContato($this->o, null), 'active');
    emContato($this->o, '11144477735');
    emContato($this->o, '11144477735');
    $c = emContato($this->d, '11144477735');
    file_put_contents($this->decisoes, '{}');

    $p = implode("\n", (new Migrador($this->o, $this->d))->prever()['impedimentos']);
    expect($p)->toContain('assinaturas ativas')->toContain("o cliente {$c} do destino tem 2 cadastros")->toContain('falta o papel do usuário');
    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->expectsOutputToContain('Recusado')->assertExitCode(1);
    expect(DB::table('empresa_migracoes')->count())->toBe(0);
});

it('a conta de boleto da origem vai desligada e a régua do destino passa a lembrar só mensalidade', function () {
    $conta = function (int $biz, string $gateway): array {
        $a = (int) DB::table('accounts')->insertGetId(['business_id' => $biz, 'name' => 'EM', 'account_number' => 'EM', 'created_by' => $this->user, 'created_at' => now(), 'updated_at' => now()]);
        $f = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $biz, 'account_id' => $a, 'banco_codigo' => '077', 'agencia' => '1', 'carteira' => '112', 'beneficiario_documento' => '0',
            'beneficiario_razao_social' => 'EM', 'ativo_para_boleto' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $g = (int) DB::table('payment_gateway_credentials')->insertGetId(['business_id' => $biz, 'gateway_key' => $gateway, 'ambiente' => 'production', 'ativo' => 1, 'conta_bancaria_id' => $a, 'created_at' => now(), 'updated_at' => now()]);

        return [$f, $g];
    };
    [$antiga, $credencial] = $conta($this->o, 'inter');
    expect(implode("\n", (new Migrador($this->o, $this->d, ['usuarios' => $this->usuarios]))->prever()['impedimentos']))->toContain('não tem conta própria');
    [$nova] = $conta($this->d, 'inter_cnab');
    $antigo = emTitulo($this->o, emContato($this->o, null), '10.10', ['origem' => 'recurring', 'origem_id' => 1, 'metadata' => '{"numero_documento":"F1"}']);
    $daCasa = emTitulo($this->d, emContato($this->d, null), '10.10', ['origem' => 'recurring', 'origem_id' => 2]);

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);

    expect((int) DB::table('fin_contas_bancarias')->where('id', $antiga)->value('ativo_para_boleto'))->toBe(0)
        ->and((int) DB::table('payment_gateway_credentials')->where('id', $credencial)->value('ativo'))->toBe(0)
        ->and(\Modules\Financeiro\Models\ContaBancaria::paraBoleto($this->d)?->id)->toBe($nova)
        ->and(app(ReguaCobrancaConfig::class)->soMensalidade($this->d))->toBeTrue()
        ->and(app(ReguaCobrancaConfig::class)->soMensalidade($this->t))->toBeFalse()
        ->and(json_decode((string) DB::table('fin_titulos')->where('id', $antigo)->value('metadata'), true))->toEqual(['migrado_da_empresa' => $this->o, 'numero_documento' => 'F1'])
        ->and(DB::table('fin_titulos')->where('id', $daCasa)->value('metadata'))->toBeNull();
});

it('troca a chave da carga do Delphi, curta ou longa, para a próxima carga achar a baixa', function () {
    $c = emContato($this->o, null);
    $curta = emBaixa($this->o, emTitulo($this->o, $c, '10.10', ['legacy_id' => '1-22-333']), "leg-{$this->o}-1-22-333");
    $id = '1-22222222222222-333333333333333';
    $longa = emBaixa($this->o, emTitulo($this->o, $c, '10.10', ['legacy_id' => $id]), Migrador::chaveDaCarga('leg', $this->o, $id));

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);

    expect(DB::table('fin_titulo_baixas')->where('id', $curta)->value('idempotency_key'))->toBe("leg-{$this->d}-1-22-333")
        ->and(DB::table('fin_titulo_baixas')->where('id', $longa)->value('idempotency_key'))->toBe("leg-{$this->d}-h".substr(sha1($id), 0, 36 - strlen("leg-{$this->d}-h")));
});

it('usuário recebe o papel escolhido no destino e perde o papel e a permissão avulsa da origem', function () {
    $u = (int) DB::table('users')->insertGetId(['first_name' => 'EM', 'username' => 'em_'.uniqid(), 'password' => 'x', 'business_id' => $this->o, 'created_at' => now(), 'updated_at' => now()]);
    $papel = fn (string $nome, int $biz) => (int) DB::table('roles')->insertGetId(['name' => "{$nome}#{$biz}", 'guard_name' => 'web', 'business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
    $velho = $papel('EM Gerente', $this->o);
    $perm = DB::table('permissions')->where('name', 'like', 'sell.%')->value('id');
    DB::table('model_has_roles')->insert(['role_id' => $velho, 'model_type' => \App\User::class, 'model_id' => $u]);
    DB::table('model_has_permissions')->insert(['permission_id' => $perm, 'model_type' => \App\User::class, 'model_id' => $u]);
    file_put_contents($this->decisoes, json_encode(['usuarios' => $this->usuarios + [$u => 'EM Atendimento']]));

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->expectsOutputToContain('ainda não existe no destino')->assertExitCode(1);
    $novo = $papel('EM Atendimento', $this->d);
    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);

    expect(emEmpresaDe('users', $u))->toBe($this->d)
        ->and(DB::table('model_has_roles')->where('model_id', $u)->pluck('role_id')->map(intval(...))->all())->toBe([$novo])
        ->and(DB::table('model_has_permissions')->where('model_id', $u)->count())->toBe(0);
    $m = (int) DB::table('empresa_migracoes')->max('id');
    emRodar(['--voltar' => $m, '--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    expect(emEmpresaDe('users', $u))->toBe($this->o)
        ->and(DB::table('model_has_roles')->where('model_id', $u)->pluck('role_id')->map(intval(...))->all())->toBe([$velho])
        ->and(DB::table('model_has_permissions')->where('model_id', $u)->count())->toBe(1);
});

it('voltar devolve tudo como era, e leva junto a baixa que nasceu depois', function () {
    $foto = fn () => [
        DB::table('contacts')->whereIn('business_id', [$this->o, $this->d])->orderBy('id')->get()->map(fn ($l) => array_diff_key((array) $l, ['updated_at' => 1]))->all(),
        DB::table('fin_titulos')->whereIn('business_id', [$this->o, $this->d])->orderBy('id')->get()->map(fn ($l) => (array) $l)->all(),
        DB::table('rb_subscriptions')->whereIn('business_id', [$this->o, $this->d])->orderBy('id')->get()->map(fn ($l) => (array) $l)->all(),
        DB::table('reference_counts')->whereIn('business_id', [$this->o, $this->d])->orderBy('id')->get()->map(fn ($l) => (array) $l)->all(),
    ];
    $daO = emContato($this->o, '11144477735', ['legacy_id' => '777', 'tax_number' => '11144477735']);
    $doD = emContato($this->d, '11144477735', ['legacy_id' => '11144477735', 'tax_number' => '11144477735']);
    emAssinatura($this->d, $doD, 'paused');
    emAssinatura($this->o, $daO, 'paused');
    $t = emTitulo($this->o, $daO, '10.10');
    $doDestino = emTitulo($this->d, $doD, '55.00', ['origem' => 'recurring']);
    DB::table('reference_counts')->insert(['ref_type' => 'em_teste', 'ref_count' => 7, 'business_id' => $this->o]);
    $antes = $foto();

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    $m = (int) DB::table('empresa_migracoes')->max('id');
    $nova = emBaixa($this->d, $t, 'depois-'.uniqid());
    emRodar(['--voltar' => $m])->expectsOutputToContain('nada gravado')->assertExitCode(0);
    expect(emEmpresaDe('fin_titulos', $t))->toBe($this->d);
    emRodar(['--voltar' => $m, '--gravar' => "{$this->o}:{$this->d}"])->expectsOutputToContain('1 nascidas depois')->assertExitCode(0);

    expect($foto())->toEqual($antes)->and(emEmpresaDe('fin_titulo_baixas', $nova))->toBe($this->o)->and(emEmpresaDe('fin_titulos', $doDestino))->toBe($this->d);
    emRodar(['--voltar' => $m, '--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(1);
});

it('a NF-e do destino recebe o regime e a tributação da origem, sem ligar a emissão automática', function () {
    $criar = fn (int $biz, string $regime, int $auto, ?string $trib) => (int) DB::table('nfe_business_configs')->insertGetId(['business_id' => $biz, 'regime' => $regime,
        'auto_emission_enabled' => $auto, 'tributacao_default' => $trib, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfe_business_configs')->whereIn('business_id', [$this->o, $this->d])->delete();
    $daO = $criar($this->o, 'lucro_presumido', 1, '{"cfop":"5102"}');
    $doD = $criar($this->d, 'simples', 0, '{}');

    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    $c = DB::table('nfe_business_configs')->where('id', $doD)->first();
    expect($c->regime)->toBe('lucro_presumido')->and(json_decode((string) $c->tributacao_default, true))->toBe(['cfop' => '5102'])
        ->and((int) $c->auto_emission_enabled)->toBe(0)->and(emEmpresaDe('nfe_business_configs', $daO))->toBe($this->o);

    emRodar(['--voltar' => (int) DB::table('empresa_migracoes')->max('id'), '--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    expect(DB::table('nfe_business_configs')->where('id', $doD)->value('regime'))->toBe('simples');
});

it('as filas de atendimento que nasceram sozinhas no destino recebem o ajuste da origem, e o trabalho na fila não muda de empresa', function () {
    DB::table('whatsapp_queues')->whereIn('business_id', [$this->o, $this->d])->delete();
    $fila = fn (int $biz, string $slug, string $nome, string $gente) => (int) DB::table('whatsapp_queues')->insertGetId(['business_id' => $biz, 'slug' => $slug, 'label' => $nome,
        'trigger_tags' => '[]', 'members' => $gente, 'created_at' => now(), 'updated_at' => now()]);
    [$daO, $soDaO] = [$fila($this->o, 'comercial', 'Vendas WR2', '[7]'), $fila($this->o, 'financeiro', 'Financeiro', '[8]')];
    $doD = $fila($this->d, 'comercial', 'Comercial', '[]');
    $trabalho = (int) DB::table('jobs')->insertGetId(['queue' => 'em', 'payload' => '{}', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1, 'business_id' => $this->o]);

    emRodar()->doesntExpectOutputToContain('whatsapp_queues: ')->assertExitCode(0);
    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    $f = DB::table('whatsapp_queues')->where('id', $doD)->first();
    expect($f->label)->toBe('Vendas WR2')->and($f->members)->toBe('[7]')->and((int) $f->business_id)->toBe($this->d)
        ->and(emEmpresaDe('whatsapp_queues', $daO))->toBe($this->o)->and(emEmpresaDe('whatsapp_queues', $soDaO))->toBe($this->d)
        ->and(emEmpresaDe('jobs', $trabalho))->toBe($this->o);

    emRodar(['--voltar' => (int) DB::table('empresa_migracoes')->max('id'), '--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    $f = DB::table('whatsapp_queues')->where('id', $doD)->first();
    expect($f->label)->toBe('Comercial')->and($f->members)->toBe('[]')->and(emEmpresaDe('whatsapp_queues', $soDaO))->toBe($this->o);
});

it('na volta, o valor que alguém mudou depois da migração é mantido e contado', function () {
    $daO = emContato($this->o, '11144477735', ['email' => 'antigo@exemplo.test', 'mobile' => '1']);
    emContato($this->d, '11144477735', ['email' => 'cobranca@exemplo.test', 'mobile' => '2']);
    emRodar(['--gravar' => "{$this->o}:{$this->d}"])->assertExitCode(0);
    DB::table('contacts')->where('id', $daO)->update(['email' => 'corrigido@exemplo.test']);

    emRodar(['--voltar' => (int) DB::table('empresa_migracoes')->max('id'), '--gravar' => "{$this->o}:{$this->d}"])->expectsOutputToContain('1 valores mudados depois')->assertExitCode(0);

    $c = DB::table('contacts')->where('id', $daO)->first();
    expect((int) $c->business_id)->toBe($this->o)->and($c->email)->toBe('corrigido@exemplo.test')->and($c->mobile)->toBe('1');
});
