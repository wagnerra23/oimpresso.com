<?php

declare(strict_types=1);
// @covers-us US-CLIN-010
// Quatro cliques ao mesmo tempo, em quatro processos de verdade (UC-JUNTOS-01..06): só um vale. Sem transação de
// teste, porque os outros processos precisam ver o dado; tudo o que o teste cria ele apaga no fim. Empresa 98.

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! function_exists('proc_open') || ! Schema::hasTable('jr_custodia') || ! Schema::hasTable('clinica_consultas') || ! Schema::hasTable('fisio_appointments')) {
        $this->markTestSkipped('Exige MySQL e processos (ADR 0358).');
    }
    $this->b = (int) $this->seededTenant()->id;
    $this->marca = 'JUNTOS '.uniqid();
    $this->limpar = [];
    /** Roda o mesmo caso em quatro processos, na mesma hora. @return list<string> */
    $this->juntos = function (string $caso, array $d): array {
        $c = config('database.connections.mysql');
        $env = ['PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $c['host'], 'DB_PORT' => (string) ($c['port'] ?? 3306), 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'], 'DB_DATABASE' => $c['database'], 'APP_KEY' => (string) config('app.key')];
        $ps = [];
        $hora = (string) (microtime(true) + 8);
        foreach (range(1, 4) as $i) {
            $p = proc_open([PHP_BINARY, base_path('tests/Support/clique-junto.php'), $caso, (string) json_encode(['biz' => $this->b, 'i' => $i] + $d), $hora], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $tubos, null, $env);
            $ps[] = [$p, $tubos[1]];
        }

        return array_map(function (array $x) {
            $o = trim((string) stream_get_contents($x[1]));
            proc_close($x[0]);

            return $o;
        }, $ps);
    };
    $this->contato = function (string $nome) {
        $id = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900001111', 'contact_status' => 'active', 'created_by' => (int) DB::table('users')->where('business_id', $this->b)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $this->limpar[] = fn () => DB::table('contacts')->where('id', $id)->delete();

        return $id;
    };
});

afterEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach (array_reverse($this->limpar ?? []) as $f) {
            $f();
        }
    } finally {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
});

it('UC-JUNTOS-01 · clínica: quatro marcações no mesmo horário do mesmo profissional, uma só entra', function () {
    $u = $this->usuarioComPermissoes([], $this->seededTenant());
    DB::table('clinica_membros')->insert(['business_id' => $this->b, 'user_id' => $u->id, 'profissao' => 'fisio', 'created_at' => now(), 'updated_at' => now()]);
    $this->limpar[] = function () use ($u) {
        $ids = DB::table('clinica_consultas')->where('profissional_user_id', $u->id)->pluck('id');
        DB::table('clinica_consultas')->whereIn('id', $ids)->delete();
        DB::table('clinica_membros')->where('user_id', $u->id)->delete();
        DB::table('contacts')->where('business_id', $this->b)->where('name', $this->marca)->delete();
        DB::table('users')->where('id', $u->id)->delete();
    };
    $r = ($this->juntos)('clinica', ['prof' => $u->id, 'nome' => $this->marca, 'dia' => now()->addDays(40)->toDateString()]);
    expect(array_count_values($r)['ok'] ?? 0)->toBe(1, json_encode($r))->and(DB::table('clinica_consultas')->where('profissional_user_id', $u->id)->count())->toBe(1);
});

it('UC-JUNTOS-02 · fisioterapia: quatro marcações no mesmo horário, uma só entra', function () {
    $u = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $p = F::paciente($this->b, $u->id);
    $t = (int) DB::table('fisio_appointment_types')->insertGetId(['business_id' => $this->b, 'name' => $this->marca, 'duration_min' => 50, 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->limpar[] = function () use ($u, $p, $t) {
        DB::table('fisio_appointments')->where('professional_id', $u->id)->delete();
        DB::table('fisio_appointment_types')->where('id', $t)->delete();
        DB::table('fisio_patients')->where('id', $p->id)->delete();
        DB::table('contacts')->where('id', $p->contact_id)->delete();
        DB::table('users')->where('id', $u->id)->delete();
    };
    // Dia de semana comum, longe de feriado fixo.
    $ini = now()->addDays(40)->startOfWeek()->addDays(2)->setTime(9, 0)->format('Y-m-d H:i:s');
    $r = ($this->juntos)('fisio', ['pac' => $p->id, 'prof' => $u->id, 'tipo' => $t, 'ini' => $ini]);
    expect(array_count_values($r)['ok'] ?? 0)->toBe(1, json_encode($r))->and(DB::table('fisio_appointments')->where('professional_id', $u->id)->count())->toBe(1);
});

it('UC-JUNTOS-03 · associação: quatro cliques em Gerar mensalidade cobram uma vez', function () {
    // SUPERADMIN: fixture na empresa 98.
    $a = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b, 'nome' => $this->marca, 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 5]);
    $c = ($this->contato)($this->marca);
    $x = Associada::withoutGlobalScopes()->create(['business_id' => $this->b, 'associacao_id' => $a->id, 'contact_id' => $c, 'entrou_em' => now()->subMonth()->toDateString(), 'situacao' => 'ativa']); // SUPERADMIN: idem.
    $this->limpar[] = function () use ($a, $c, $x) {
        $s = DB::table('rb_subscriptions')->where('contact_id', $c)->pluck('id');
        DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->delete();
        DB::table('rb_invoices')->where('contact_id', $c)->delete();
        DB::table('rb_subscription_events')->whereIn('subscription_id', $s)->delete();
        DB::table('rb_subscriptions')->whereIn('id', $s)->delete();
        DB::table('rb_plans')->where('business_id', $this->b)->where('slug', 'mensalidade-associacao-'.$a->id)->delete();
        DB::table('assoc_associadas')->where('id', $x->id)->delete();
        DB::table('assoc_associacoes')->where('id', $a->id)->delete();
    };
    $r = ($this->juntos)('mensalidade', ['id' => $x->id]);
    expect(DB::table('rb_subscriptions')->where('contact_id', $c)->count())->toBe(1, json_encode($r))->and(DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->count())->toBe(1);
});

it('UC-JUNTOS-05 · associação: acordo e pagamento na mesma hora, a mensalidade segue um caminho só', function () {
    $u = (int) DB::table('users')->where('business_id', $this->b)->value('id');
    if (! DB::table('fin_contas_bancarias')->where('business_id', $this->b)->exists()) {
        $ac = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b, 'name' => $this->marca, 'account_number' => '1', 'created_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        $ct = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->b, 'account_id' => $ac, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->limpar[] = fn () => DB::table('accounts')->where('id', $ac)->delete();
        $this->limpar[] = fn () => DB::table('fin_contas_bancarias')->where('id', $ct)->delete();
    }
    foreach (range(1, 2) as $vez) {
        // SUPERADMIN: fixture na empresa 98.
        $a = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b, 'nome' => $this->marca.' '.$vez, 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 5]);
        $c = ($this->contato)($this->marca);
        $x = Associada::withoutGlobalScopes()->create(['business_id' => $this->b, 'associacao_id' => $a->id, 'contact_id' => $c, 'entrou_em' => now()->subMonth()->toDateString(), 'situacao' => 'ativa']); // SUPERADMIN: idem.
        $this->limpar[] = function () use ($a, $c, $x) {
            $s = DB::table('rb_subscriptions')->where('contact_id', $c)->pluck('id');
            DB::table('fin_titulo_baixas')->whereIn('titulo_id', DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->pluck('id'))->delete();
            DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->delete();
            DB::table('assoc_acordos')->where('associada_id', $x->id)->delete();
            DB::table('rb_invoices')->where('contact_id', $c)->delete();
            DB::table('rb_subscription_events')->whereIn('subscription_id', $s)->delete();
            DB::table('rb_subscriptions')->whereIn('id', $s)->delete();
            DB::table('rb_plans')->where('business_id', $this->b)->where('slug', 'mensalidade-associacao-'.$a->id)->delete();
            DB::table('assoc_associadas')->where('id', $x->id)->delete();
            DB::table('assoc_associacoes')->where('id', $a->id)->delete();
        };
        app(Modules\Associacoes\Services\MensalidadesDaAssociada::class)->gerar($x);
        DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->update(['vencimento' => today()->subDays(20)->toDateString()]);
        $r = ($this->juntos)('acordo_ou_pago', ['id' => $x->id, 'user' => $u]);
        $t = DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->get(['status', 'origem_chave', 'valor_total']);
        $parcelas = $t->filter(fn ($l) => str_starts_with((string) $l->origem_chave, 'assoc_acordo:'))->count();
        $mensal = $t->first(fn ($l) => ! str_starts_with((string) $l->origem_chave, 'assoc_acordo:'))->status;
        // Paga e sem parcelas, ou trocada por duas parcelas (que o outro clique pode ter quitado). Nunca as duas coisas.
        expect([$mensal, $parcelas])->toBeIn([['quitado', 0], ['cancelado', 2]], json_encode([$r, $t]));
    }
});

it('UC-JUNTOS-06 · associação: quatro cliques em Marcar como pago, com atraso e o mês seguinte já lançado, baixam só o atraso', function () {
    $u = (int) DB::table('users')->where('business_id', $this->b)->value('id');
    if (! DB::table('fin_contas_bancarias')->where('business_id', $this->b)->exists()) {
        $ac = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b, 'name' => $this->marca, 'account_number' => '1', 'created_by' => $u, 'created_at' => now(), 'updated_at' => now()]);
        $ct = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->b, 'account_id' => $ac, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->limpar[] = fn () => DB::table('accounts')->where('id', $ac)->delete();
        $this->limpar[] = fn () => DB::table('fin_contas_bancarias')->where('id', $ct)->delete();
    }
    // SUPERADMIN: fixture na empresa 98.
    $a = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b, 'nome' => $this->marca, 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 5]);
    $c = ($this->contato)($this->marca);
    $x = Associada::withoutGlobalScopes()->create(['business_id' => $this->b, 'associacao_id' => $a->id, 'contact_id' => $c, 'entrou_em' => now()->subMonth()->toDateString(), 'situacao' => 'ativa']); // SUPERADMIN: idem.
    $this->limpar[] = function () use ($a, $c, $x) {
        $s = DB::table('rb_subscriptions')->where('contact_id', $c)->pluck('id');
        DB::table('fin_titulo_baixas')->whereIn('titulo_id', DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->pluck('id'))->delete();
        DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->delete();
        DB::table('assoc_acordos')->where('associada_id', $x->id)->delete();
        DB::table('rb_invoices')->where('contact_id', $c)->delete();
        DB::table('rb_subscription_events')->whereIn('subscription_id', $s)->delete();
        DB::table('rb_subscriptions')->whereIn('id', $s)->delete();
        DB::table('rb_plans')->where('business_id', $this->b)->where('slug', 'mensalidade-associacao-'.$a->id)->delete();
        DB::table('assoc_associadas')->where('id', $x->id)->delete();
        DB::table('assoc_associacoes')->where('id', $a->id)->delete();
    };
    app(Modules\Associacoes\Services\MensalidadesDaAssociada::class)->gerar($x);
    DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->update(['vencimento' => today()->subDays(20)->toDateString()]);
    // O mês seguinte, já lançado pela mesma assinatura.
    $t = DB::table('fin_titulos')->where('business_id', $this->b)->where('cliente_id', $c)->first();
    $f = (array) DB::table('rb_invoices')->where('contact_id', $c)->first();
    $mes = today()->startOfMonth()->addMonthNoOverflow()->addDays(4)->toDateString();
    unset($f['id']);
    $nova = (int) DB::table('rb_invoices')->insertGetId(array_merge($f, ['vencimento' => $mes, 'numero_documento' => $f['numero_documento'].'-B']));
    $outro = (array) $t;
    unset($outro['id']);
    $prox = (int) DB::table('fin_titulos')->insertGetId(array_merge($outro, ['numero' => $t->numero.'B', 'origem_id' => $t->origem_id !== null ? $nova : null, 'origem_chave' => 'recurring:'.$nova, 'vencimento' => $mes]));
    $r = ($this->juntos)('pago', ['id' => $x->id, 'user' => $u]);
    expect(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('quitado', json_encode($r))
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->count())->toBe(1)
        ->and(DB::table('fin_titulos')->where('id', $prox)->value('status'))->toBe('aberto')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $prox)->count())->toBe(0);
});

it('UC-JUNTOS-04 · escritório: quatro repasses do mesmo dinheiro do cliente, um só sai', function () {
    $u = $this->usuarioComPermissoes([], $this->seededTenant());
    $adv = J::advogado($u, '4'.random_int(1000, 9999));
    // SUPERADMIN: fixture na empresa 98.
    $k = Caso::withoutGlobalScopes()->create(['business_id' => $this->b, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $adv->id, 'contact_id' => ($this->contato)($this->marca), 'tipo' => 'outro', 'situacao' => 'novo']);
    DB::table('jr_custodia')->insert(['business_id' => $this->b, 'caso_id' => $k->id, 'tipo' => 'entrada', 'valor' => 1000, 'dia' => today()->toDateString(), 'descricao' => 'Fixture', 'created_by' => $u->id, 'created_at' => now()]);
    $r = ($this->juntos)('custodia', ['caso' => $k->id, 'user' => $u->id]);
    // O lançamento não se apaga nem no teste (gatilho no banco): o caso fictício fica encerrado, com o saldo zerado.
    $k->forceFill(['situacao' => 'encerrado'])->save();
    $this->limpar = [];
    expect(array_count_values($r)['ok'] ?? 0)->toBe(1, json_encode($r))->and((float) DB::table('jr_custodia')->where('caso_id', $k->id)->where('tipo', 'repasse')->sum('valor'))->toBe(1000.0);
});
