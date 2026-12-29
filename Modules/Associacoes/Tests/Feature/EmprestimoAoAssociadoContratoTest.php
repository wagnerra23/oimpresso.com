<?php

declare(strict_types=1);
// @covers-us US-ASSOC-062
// @covers-us US-ASSET-013
// Cadeira de rodas emprestada a associado, com prazo, devolução e atraso (UC-ASSOCV-51..54). Tudo fictício.

use App\Contracts\Patrimonio\EmprestimoDeBens;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AssetManagement\Services\VidaDoBem;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AvisosDaGestao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_associadas') || ! Schema::hasTable('empresa_funcoes') || ! Schema::hasColumn('asset_transactions', 'receiver_contact_id')) {
        $this->markTestSkipped('Exige MySQL com as migrations das associações e do Patrimônio (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-03-08 09:00:00'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b = (int) $this->t98->id;
    $f = Mockery::mock(ModuleUtil::class)->makePartial();
    $f->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $p) => $p === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $f);
    Associacao::withoutGlobalScopes()->where('business_id', $this->b)->update(['situacao' => 'desligada']); // SUPERADMIN: só a associação do teste fica ativa.
    $this->a = null;
    foreach ([(int) $this->t99->id, $this->b] as $biz) {
        $this->a = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Fixture '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]); // SUPERADMIN: fixture.
    }
    $this->perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->entrar = function (User $u) {
        $this->actingAs($u);
        session(['user.business_id' => (int) $u->business_id, 'user.id' => (int) $u->id]);
    };
    $this->u = $this->usuarioComPermissoes($this->perms, $this->t98);
    ($this->entrar)($this->u);
    $this->ligar = fn (int $biz) => app(FuncoesDaEmpresa::class)->definir($biz, 'associacoes', 'emprestimos', true, [], (int) $this->u->id);
    $this->contato = fn (string $nome, string $fone = '48999990000') => (int) DB::table('contacts')->insertGetId(['business_id' => $this->b, 'type' => 'customer', 'name' => $nome, 'mobile' => $fone, 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->associado = function (string $nome = 'Associada Fixture', string $fone = '48999990000', string $situacao = 'ativa') {
        $c = ($this->contato)($nome, $fone);
        DB::table('assoc_associadas')->insert(['business_id' => $this->b, 'associacao_id' => $this->a->id, 'contact_id' => $c, 'entrou_em' => '2026-01-01', 'situacao' => $situacao, 'created_at' => now(), 'updated_at' => now()]);

        return $c;
    };
    $this->p = app(EmprestimoDeBens::class);
    $this->cadeiras = fn (int $n = 10) => $this->p->cadastrar($this->b, (int) $this->u->id, 'Cadeira de rodas '.uniqid(), $n);
    $this->bem = fn (int $id) => collect($this->p->bens($this->b))->firstWhere('id', $id);
    /** O outro caminho: a conta direto das linhas do Patrimônio. */
    $this->livres = fn (int $id) => (float) DB::table('assets')->where('id', $id)->value('quantity')
        - (float) DB::table('asset_transactions')->where('asset_id', $id)->where('transaction_type', 'allocate')->sum('quantity')
        + (float) DB::table('asset_transactions')->where('asset_id', $id)->where('transaction_type', 'revoke')->sum('quantity')
        - (float) DB::table('asset_maintenances')->where('asset_id', $id)->whereIn('status', ['new', 'in_progress'])->sum('quantidade');
    $this->acao = function (string $url, array $d = []) {
        $r = $this->from('/associacoes/gestao/emprestimos')->post('/associacoes/gestao/emprestimos'.$url, $d);
        expect($r->status())->toBeLessThan(500, $r->status().' '.$r->exception?->getMessage());

        return $r;
    };
    $this->tela = function () {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get('/associacoes/gestao/emprestimos', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
        $this->flushHeaders();

        return $r;
    };
});

it('UC-ASSOCV-51 · 10 cadeiras, 7 emprestadas e 1 no conserto deixam 2; voltam 2 e ficam 5 e 4', function () {
    ($this->ligar)($this->b);
    $id = ($this->cadeiras)();
    foreach (range(1, 7) as $i) {
        ($this->acao)("/bens/{$id}/emprestar", ['contact_id' => ($this->associado)("Associada {$i}"), 'quantidade' => 1, 'prazo' => '2027-04-08'])->assertSessionHasNoErrors();
    }
    ($this->acao)("/bens/{$id}/conserto", ['quantidade' => 1])->assertSessionHasNoErrors();
    expect(($this->bem)($id))->toMatchArray(['total' => 10.0, 'emprestados' => 7.0, 'conserto' => 1.0, 'livres' => 2.0])->and(($this->livres)($id))->toEqualWithDelta(2, 0.0001);

    foreach (array_slice(array_column($this->p->abertos($this->b), 'id'), 0, 2) as $e) {
        ($this->acao)("/{$e}/devolver", ['quantidade' => 1])->assertSessionHasNoErrors();
    }
    expect(($this->bem)($id))->toMatchArray(['emprestados' => 5.0, 'conserto' => 1.0, 'livres' => 4.0])->and(($this->livres)($id))->toEqualWithDelta(4, 0.0001);

    // Mais do que há livre é recusado, também na baixa do Patrimônio.
    ($this->acao)("/bens/{$id}/emprestar", ['contact_id' => ($this->associado)(), 'quantidade' => 5, 'prazo' => '2027-04-08'])->assertSessionHasErrors('geral');
    expect(fn () => app(VidaDoBem::class)->baixar($this->b, $id, 5, 'descarte', null, null))->toThrow(InvalidArgumentException::class);
    // O conserto fica pronto uma vez só.
    $m = $this->p->emConserto($this->b)[0]['id'];
    ($this->acao)("/consertos/{$m}/pronto")->assertSessionHasNoErrors();
    ($this->acao)("/consertos/{$m}/pronto")->assertSessionHasErrors('geral');
    expect(($this->bem)($id)['livres'])->toBe(5.0);
});

it('UC-ASSOCV-52 · véspera e atraso aparecem com nome e telefone na tela, e só com a quantidade no Início', function () {
    ($this->ligar)($this->b);
    $id = ($this->cadeiras)();
    $autor = (int) $this->u->id;
    $this->p->emprestar($this->b, $autor, $id, ($this->associado)('Beatriz Fixture', '48911112222'), 1, '2027-03-09');
    $this->p->emprestar($this->b, $autor, $id, ($this->associado)('Carla Fixture'), 1, '2027-06-30');
    $linha = fn (string $n) => collect(collect(($this->tela)()['blocos'])->firstWhere('id', 'abertos')['linhas'])->firstWhere('nome', $n);
    $avisos = fn () => collect(app(AvisosDaGestao::class)->itens($this->u, $this->b))->pluck('titulo', 'chave')->all();

    expect($linha('Beatriz Fixture')['aviso']['texto'])->toBe('Vence amanhã')->and($linha('Carla Fixture')['aviso']['texto'])->toBe('No prazo')
        ->and($avisos())->toBe(['emprestimo_vespera' => '1 empréstimo vence até amanhã']);

    $this->travelTo(Carbon::parse('2027-03-12 09:00:00'));
    expect($linha('Beatriz Fixture'))->toMatchArray(['telefone' => '48911112222', 'aviso' => ['texto' => 'Atrasado há 3 dias', 'tom' => 'danger']])
        ->and($avisos())->toBe(['emprestimo_atrasado' => '1 empréstimo atrasado']);
});

it('UC-ASSOCV-53 · devolução parcial separa o conserto, repetir não grava de novo e só associado ativo leva', function () {
    ($this->ligar)($this->b);
    $id = ($this->cadeiras)(4);
    $c = ($this->associado)();
    $d = ['contact_id' => $c, 'quantidade' => 3, 'prazo' => '2027-04-08', '_chave' => 'abc'];
    ($this->acao)("/bens/{$id}/emprestar", $d)->assertSessionHasNoErrors();
    ($this->acao)("/bens/{$id}/emprestar", $d);
    expect(($this->bem)($id)['emprestados'])->toBe(3.0);
    $e = $this->p->abertos($this->b)[0]['id'];

    ($this->acao)("/{$e}/devolver", ['quantidade' => 2, 'conserto' => 3])->assertSessionHasErrors('geral');
    ($this->acao)("/{$e}/devolver", ['quantidade' => 4])->assertSessionHasErrors('geral');
    ($this->acao)("/{$e}/devolver", ['quantidade' => 2, 'conserto' => 1])->assertSessionHasNoErrors();
    expect(($this->bem)($id))->toMatchArray(['emprestados' => 1.0, 'conserto' => 1.0, 'livres' => 2.0]);
    ($this->acao)("/{$e}/devolver", ['quantidade' => 1])->assertSessionHasNoErrors();
    ($this->acao)("/{$e}/devolver", ['quantidade' => 1, 'conserto' => 0])->assertSessionHasErrors('geral');
    expect(($this->bem)($id))->toMatchArray(['emprestados' => 0.0, 'livres' => 3.0]);

    foreach ([($this->contato)('Não Associada'), ($this->associado)('Saiu', '1', 'desligada')] as $fora) {
        ($this->acao)("/bens/{$id}/emprestar", ['contact_id' => $fora, 'quantidade' => 1, 'prazo' => '2027-04-08'])->assertSessionHasErrors('geral');
    }
    ($this->acao)("/bens/{$id}/emprestar", ['contact_id' => $c, 'quantidade' => 1, 'prazo' => '2027-03-07'])->assertSessionHasErrors('geral');
});

it('UC-ASSOCV-54 · desligada não existe, a vizinha e quem só lê são recusados, e manutenção antiga não muda o saldo', function () {
    $id = ($this->cadeiras)(3);
    $c = ($this->associado)('Pessoa Sigilo');
    $e = $this->p->emprestar($this->b, (int) $this->u->id, $id, $c, 1, '2027-04-08');
    // Manutenção do Patrimônio como sempre foi, sem quantidade.
    DB::table('asset_maintenances')->insert(['business_id' => $this->b, 'asset_id' => $id, 'status' => 'new', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->bem)($id)['livres'])->toBe(2.0);
    $rotas = ['/bens' => ['nome' => 'Muleta', 'quantidade' => 1], "/bens/{$id}/emprestar" => ['contact_id' => $c, 'quantidade' => 1, 'prazo' => '2027-04-08'], "/bens/{$id}/conserto" => ['quantidade' => 1], "/{$e}/devolver" => ['quantidade' => 1], '/consertos/1/pronto' => []];

    $this->get('/associacoes/gestao/emprestimos')->assertNotFound();
    foreach ($rotas as $url => $d) {
        ($this->acao)($url, $d)->assertNotFound();
    }
    ($this->ligar)($this->b);
    ($this->entrar)($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98));
    $this->get('/associacoes/gestao/emprestimos')->assertForbidden();
    foreach ($rotas as $url => $d) {
        ($this->acao)($url, $d)->assertForbidden();
    }
    ($this->ligar)((int) $this->t99->id);
    ($this->entrar)($this->usuarioComPermissoes($this->perms, $this->t99));
    expect(json_encode(($this->tela)(), JSON_UNESCAPED_UNICODE))->not->toContain('Pessoa Sigilo');
    foreach (["/bens/{$id}/emprestar", "/bens/{$id}/conserto", "/{$e}/devolver"] as $url) {
        ($this->acao)($url, $rotas[$url])->assertSessionHasErrors('geral');
    }
    expect(($this->bem)($id))->toMatchArray(['emprestados' => 1.0, 'conserto' => 0.0, 'livres' => 2.0]);
});
