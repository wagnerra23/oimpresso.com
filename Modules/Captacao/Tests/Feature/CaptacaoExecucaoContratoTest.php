<?php

declare(strict_types=1);
// @covers-us US-CAPT-020
// Gestão da captação (UC-CAPTX-01..11): resultado, conta própria, remanejamento, rateio, frequência por meta, impacto,
// editais, trava da entrega, volume e rascunho por IA. Cada função nasce desligada. Tudo fictício.

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Plataforma\IaSemResposta;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\RateLimitedException;
use Modules\Captacao\Ai\Agents\RascunhoDoProjetoAgent;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\ExecucaoDoProjeto;
use Modules\Captacao\Services\PrestacaoDeContas;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_frequencias') || ! Schema::hasTable('empresa_funcoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations da captação (ADR 0358).');
    }
    Http::fake();
    $this->withoutVite();
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $this->travelTo(Carbon::parse('2027-03-08 09:00:00'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b = (int) $this->t98->id;
    $f = Mockery::mock(ModuleUtil::class)->makePartial();
    $f->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $p) => $p === CaptacaoAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $f);
    $this->perms = [CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR];
    $this->entrar = function ($u) {
        $this->actingAs($u);
        session(['user.business_id' => (int) $u->business_id, 'user.id' => (int) $u->id]);
    };
    $this->u = $this->usuarioComPermissoes($this->perms, $this->t98);
    $this->outra = $this->usuarioComPermissoes($this->perms, $this->t98);
    ($this->entrar)($this->u);
    // SUPERADMIN: fixtures gravadas direto na empresa do teste.
    $this->projeto = fn (array $o = []) => Projeto::unguarded(fn () => Projeto::withoutGlobalScopes()->create($o + ['business_id' => $this->b, 'titulo' => 'Projeto Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture', 'tipo' => 'outro', 'objetivo' => 'Oficinas de artesanato', 'situacao' => 'execucao', 'situacao_desde' => '2026-10-01',
        'execucao_inicio' => '2026-10-01', 'execucao_fim' => '2027-06-30']));
    $this->item = fn (Projeto $p, int $n, float $v) => PlanoItem::withoutGlobalScopes()->create(['business_id' => $this->b, 'projeto_id' => $p->id, 'numero' => $n, 'descricao' => 'Item '.$n, 'meta' => 'Atender 20 pessoas', 'valor_previsto' => $v]); // SUPERADMIN: fixture.
    $this->nota = fn () => UploadedFile::fake()->create('nota.pdf', 20, 'application/pdf');
    $this->despesa = fn (Projeto $p, PlanoItem $i, float $v, string $nota = '') => $this->from('/captacao/prestacao')->post("/captacao/prestacao/projetos/{$p->id}/despesas", ['plano_item_id' => $i->id, 'descricao' => 'Material', 'numero_nota' => $nota ?: uniqid(), 'fornecedor' => 'Loja Fixture', 'valor' => $v, 'pago_em' => '2027-03-01', 'arquivo' => ($this->nota)()]);
    $this->ligar = fn (string $f) => app(FuncoesDaEmpresa::class)->definir($this->b, 'captacao', $f, true, [], (int) $this->u->id);
    $this->acao = function (string $url, array $d = []) {
        $r = $this->from('/captacao/gestao')->post('/captacao/gestao/'.$url, $d);
        expect($r->status())->toBeLessThan(500, (string) $r->exception?->getMessage());

        return $r;
    };
    $this->tela = function (string $url) {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
        $this->flushHeaders();

        return $r;
    };
    $this->bloco = fn (string $url, string $id) => collect(($this->tela)($url)['blocos'])->firstWhere('id', $id);
    $this->s = app(ExecucaoDoProjeto::class);
    $this->fin = fn (Projeto $p) => app(PrestacaoDeContas::class)->financeiro($p);
});

it('UC-CAPTX-01 · tudo nasce desligado, quem só lê não grava e a vizinha não alcança o projeto', function () {
    $p = ($this->projeto)();
    foreach (['conta', 'remanejar', 'frequencia', 'rascunho'] as $a) {
        ($this->acao)("projetos/{$p->id}/{$a}")->assertNotFound();
    }
    ($this->acao)('rateios')->assertNotFound();
    ($this->tela)('/captacao/gestao');
    ($this->tela)("/captacao/gestao/projetos/{$p->id}");
    ($this->entrar)($this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO], $this->t98));
    ($this->acao)("projetos/{$p->id}/remanejar")->assertForbidden();
    ($this->entrar)($this->usuarioComPermissoes($this->perms, $this->t99));
    $this->get("/captacao/gestao/projetos/{$p->id}")->assertNotFound();
});

it('UC-CAPTX-02 · remanejar: outra pessoa aprova, o total não muda e não sai mais que o saldo', function () {
    ($this->ligar)('remanejar');
    $p = ($this->projeto)();
    [$a, $b] = [($this->item)($p, 1, 1000), ($this->item)($p, 2, 500.55)];
    ($this->despesa)($p, $a, 700)->assertSessionHasNoErrors();
    $d = ['de' => $a->id, 'para' => $b->id, 'motivo' => 'Material mais barato'];
    ($this->acao)("projetos/{$p->id}/remanejar", $d + ['valor' => 300.01])->assertSessionHasErrors();
    ($this->acao)("projetos/{$p->id}/remanejar", $d + ['valor' => 200.45])->assertSessionHasNoErrors();
    $id = (int) DB::table('captacao_remanejamentos')->where('projeto_id', $p->id)->value('id');
    ($this->acao)("remanejamentos/{$id}/aprovar")->assertSessionHasErrors();
    expect((float) $a->fresh()->valor_previsto)->toBe(1000.0);
    ($this->entrar)($this->outra);
    ($this->acao)("remanejamentos/{$id}/aprovar", ['orgao' => 'Ofício de 05/03/2027'])->assertSessionHasNoErrors();
    ($this->acao)("remanejamentos/{$id}/aprovar")->assertSessionHasErrors();
    expect((float) $a->fresh()->valor_previsto)->toBe(799.55)->and((float) $b->fresh()->valor_previsto)->toBe(701.0)->and(($this->fin)($p)['previsto'])->toBe(1500.55);
});

it('UC-CAPTX-03 · rateio: as partes somam a nota, centavo por centavo, em cada projeto', function () {
    ($this->ligar)('rateio');
    $i = collect(range(1, 3))->map(fn () => ($this->item)(($this->projeto)(), 1, 5000));
    $d = ['descricao' => 'Contador', 'numero_nota' => 'N1', 'fornecedor' => 'Contador Fixture', 'total' => 100, 'pago_em' => '2027-03-01', 'item_1' => $i[0]->id, 'pct_1' => 33.33, 'item_2' => $i[1]->id, 'pct_2' => 33.33, 'item_3' => $i[2]->id];
    ($this->acao)('rateios', $d + ['pct_3' => 33.33, 'arquivo' => ($this->nota)()])->assertSessionHasErrors();
    ($this->acao)('rateios', $d + ['pct_3' => 33.34, 'arquivo' => ($this->nota)()])->assertSessionHasNoErrors();
    $v = DB::table('captacao_comprovantes')->where('business_id', $this->b)->whereNotNull('rateio_id')->pluck('valor')->map(fn ($x) => (float) $x);
    expect($v)->toHaveCount(3)->and(round($v->sum(), 2))->toBe(100.0);
    ($this->acao)('rateios', $d + ['pct_3' => 33.34, 'arquivo' => ($this->nota)()])->assertSessionHasErrors();
    expect(DB::table('captacao_rateios')->where('business_id', $this->b)->count())->toBe(1);
});

it('UC-CAPTX-04 · despesa acima do item avisa ao lançar e nota repetida é recusada', function () {
    $p = ($this->projeto)();
    $a = ($this->item)($p, 1, 100);
    ($this->despesa)($p, $a, 80, 'NF-7')->assertSessionHasNoErrors()->assertSessionMissing('warning');
    ($this->despesa)($p, $a, 80, 'NF-7')->assertSessionHasErrors();
    ($this->despesa)($p, $a, 30.5)->assertSessionHasNoErrors()->assertSessionHas('warning', fn ($m) => str_contains((string) $m, '10,50'));
});

it('UC-CAPTX-05 · conta própria: não é a da mensalidade nem a de outro projeto, e avisa aporte em outra conta', function () {
    ($this->ligar)('conta_propria');
    config(['captacao.titulo_no_financeiro' => true]);
    $conta = function (string $n) {
        $c = (int) DB::table('accounts')->insertGetId(['business_id' => $this->b, 'name' => $n, 'account_number' => uniqid(), 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->b, 'account_id' => $c, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
    };
    [$geral, $doProjeto] = [$conta('Geral'), $conta('Projeto')];
    [$p, $q] = [($this->projeto)(), ($this->projeto)()];
    ($this->acao)("projetos/{$p->id}/conta", ['conta_id' => $doProjeto])->assertSessionHasNoErrors();
    ($this->acao)("projetos/{$q->id}/conta", ['conta_id' => $doProjeto])->assertSessionHasErrors();
    $this->post('/captacao/aportes', ['projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 500, 'recebido_em' => now()->toDateString()])->assertSessionHasNoErrors();
    $ap = (int) DB::table('captacao_aportes')->where('projeto_id', $p->id)->value('id');
    app(Modules\Financeiro\Contracts\RecebeTituloDaOrigem::class)->receberDaOrigem($this->b, 'captacao_aporte', $ap, null, 'pix', (int) $this->u->id, 'x', null, $geral);
    expect($this->s->foraDaConta($p->fresh()))->toHaveCount(1);
});

it('UC-CAPTX-06 · aporte vira um título só, e retirado sai do Financeiro', function () {
    config(['captacao.titulo_no_financeiro' => true]);
    $p = ($this->projeto)();
    $this->post('/captacao/aportes', ['projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 500, 'recebido_em' => now()->toDateString()])->assertSessionHasNoErrors();
    $id = (int) DB::table('captacao_aportes')->where('projeto_id', $p->id)->value('id');
    $t = fn () => DB::table('fin_titulos')->where('origem_chave', 'like', 'captacao_aporte:'.$id.'%')->whereNull('deleted_at')->pluck('status')->all();
    expect($t())->toHaveCount(1);
    $this->post("/captacao/aportes/{$id}/remover", ['motivo' => 'lançado errado'])->assertSessionHasNoErrors();
    expect(array_diff($t(), ['cancelado']))->toBe([]);
});

it('UC-CAPTX-07 · frequência por oficina e por meta conta pessoa uma vez, sem repetir o dia', function () {
    ($this->ligar)('frequencia');
    $p = ($this->projeto)();
    $i = ($this->item)($p, 1, 100);
    $c = collect(range(1, 3))->map(fn ($n) => (int) DB::table('contacts')->insertGetId(['business_id' => $this->b, 'type' => 'customer', 'name' => 'Participante '.$n, 'mobile' => '48990000000', 'contact_status' => 'active', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]))->all();
    $d = ['plano_item_id' => $i->id, 'oficina' => 'Crochê'];
    ($this->acao)("projetos/{$p->id}/frequencia", $d + ['dia' => '2027-03-01', 'vieram' => [$c[0], $c[1]], 'faltaram' => [$c[2]]])->assertSessionHasNoErrors();
    ($this->acao)("projetos/{$p->id}/frequencia", $d + ['dia' => '2027-03-01', 'vieram' => [$c[0], $c[1]], 'faltaram' => [$c[2]]])->assertSessionHasNoErrors();
    ($this->acao)("projetos/{$p->id}/frequencia", $d + ['dia' => '2027-03-05', 'vieram' => [$c[0]]])->assertSessionHasNoErrors();
    ($this->acao)("projetos/{$p->id}/frequencia", $d + ['dia' => '2027-04-05', 'vieram' => [$c[0]]])->assertSessionHasErrors();
    expect($this->s->frequenciaPorMeta($p)[0])->toMatchArray(['encontros' => 2, 'pessoas' => 3, 'presencas' => 3, 'frequencia' => 75.0]);
});

it('UC-CAPTX-08 · resultado por projeto mostra o que devolver, e impacto separa por financiador e período', function () {
    $f = (int) DB::table('captacao_fontes')->insertGetId(['business_id' => $this->b, 'nome' => 'Financiador Fixture '.uniqid(), 'created_at' => now(), 'updated_at' => now()] + (Schema::hasColumn('captacao_fontes', 'tipo') ? ['tipo' => 'outro'] : []));
    $p = ($this->projeto)(['fonte_id' => $f, 'execucao_fim' => '2027-03-05']);
    $i = ($this->item)($p, 1, 500);
    DB::table('captacao_aportes')->insert(['business_id' => $this->b, 'projeto_id' => $p->id, 'natureza' => 'financeiro', 'valor' => 500, 'recebido_em' => '2027-01-10', 'created_at' => now(), 'updated_at' => now()]);
    ($this->despesa)($p, $i, 420.10)->assertSessionHasNoErrors();
    $r = collect($this->s->resultados($this->b))->firstWhere('id', $p->id);
    expect($r['devolver'])->toBe(79.9);
    $x = fn ($de, $ate) => collect($this->s->impactoPorFinanciador($this->b, Carbon::parse($de), Carbon::parse($ate)))->firstWhere('id', $f)['recebido'];
    expect($x('2027-01-01', '2027-03-31'))->toBe(500.0)->and($x('2027-02-01', '2027-03-31'))->toBe(0.0);
});

it('UC-CAPTX-09 · edital aberto aparece com os dias que faltam; o que já fechou some', function () {
    $e = fn (string $t, string $ate) => DB::table('captacao_editais_catalogo')->insert(array_filter(['titulo' => $t, 'orgao' => 'Órgão Fixture', 'situacao' => 'publicado', 'inscricao_ate' => $ate, 'created_at' => now(), 'updated_at' => now(), 'origem' => 'fixture', 'origem_id' => crc32($t)]));
    $e('Aberto Fixture', '2027-03-15');
    $e('Fechado Fixture', '2027-03-01');
    $l = collect(($this->bloco)('/captacao/gestao', 'editais')['linhas'])->keyBy('titulo');
    expect($l->has('Fechado Fixture'))->toBeFalse()->and($l['Aberto Fixture']['aviso'])->toBe(['texto' => 'Faltam 7 dias', 'tom' => 'danger']);
});

it('UC-CAPTX-10 · com 400 despesas de centavos quebrados a prestação fecha igual à soma das linhas', function () {
    $p = ($this->projeto)();
    $i = [($this->item)($p, 1, 90000), ($this->item)($p, 2, 90000)];
    $c = 0;
    $l = [];
    foreach (range(1, 400) as $n) {
        $v = 1000 + ($n * 37) % 9973;
        $c += $v;
        $l[] = ['business_id' => $this->b, 'projeto_id' => $p->id, 'plano_item_id' => $i[$n % 2]->id, 'descricao' => 'D'.$n, 'numero_nota' => 'V'.$n, 'fornecedor' => 'F', 'valor' => $v / 100, 'pago_em' => '2027-02-01', 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('captacao_comprovantes')->insert($l);
    $f = ($this->fin)($p);
    expect((int) round($f['executado'] * 100))->toBe($c)->and((int) round(array_sum(array_column($f['itens'], 'executado')) * 100))->toBe($c);
});

it('UC-CAPTX-11 · a IA só devolve rascunho para copiar, sem documento no pedido e dentro do limite da empresa', function () {
    ($this->ligar)('ia_projeto');
    RascunhoDoProjetoAgent::fake([['texto' => 'Rascunho da justificativa [completar: quantas pessoas]']]);
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->andReturnUsing(fn ($b, $o, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    config(['captacao.robo_editais.provider' => 'anthropic']);
    DB::table('contacts')->insert(['business_id' => $this->b, 'type' => 'customer', 'name' => 'Ozilda Quirino', 'mobile' => '', 'created_by' => $this->u->id, 'created_at' => now(), 'updated_at' => now()]);
    // título fixo: o uniqid() começa pela hora em hexadecimal e às vezes contém o "529" procurado abaixo
    $p = ($this->projeto)(['titulo' => 'Projeto Fixture']);
    $antes = $p->fresh()->getAttributes();
    ($this->acao)("projetos/{$p->id}/rascunho", ['parte' => 'justificativa', 'dados' => 'curto'])->assertSessionHasErrors();
    ($this->acao)("projetos/{$p->id}/rascunho", ['parte' => 'justificativa', 'dados' => 'Atendemos mulheres do bairro. Contato: pessoa@exemplo.com. OZILDA QUIRINO tem lúpus, RG 4.555.666, fone 48 9 9111 2233, CPF 529 982 247 25, Rua das Acácias, 120.'])->assertSessionHasNoErrors();
    expect(session('captacao_textos.0.texto'))->toContain('[completar')->and($p->fresh()->getAttributes())->toBe($antes);
    RascunhoDoProjetoAgent::assertPrompted(fn ($x) => preg_match('/pessoa@exemplo|OZILDA|QUIRINO|4\.555|9111|529|Acácias/u', (string) $x->prompt) === 0 && str_contains((string) $x->prompt, 'mulheres do bairro')); // número fictício de teste # pii-allowlist
    // Só vai a provedor que não usa o conteúdo para treino.
    config(['captacao.robo_editais.provider' => 'outro']);
    ($this->acao)("projetos/{$p->id}/rascunho", ['parte' => 'justificativa', 'dados' => 'Atendemos mulheres do bairro toda semana.'])->assertSessionHasErrors();
});

it('UC-CAPTX-11 · quando a IA não responde, a pessoa lê uma frase e nada muda no projeto', function () {
    ($this->ligar)('ia_projeto');
    config(['captacao.robo_editais.provider' => 'anthropic']);
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->andReturnUsing(fn ($b, $o, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    RascunhoDoProjetoAgent::fake(fn () => throw RateLimitedException::forProvider('anthropic', 429));
    $p = ($this->projeto)();
    $antes = $p->fresh()->getAttributes();
    ($this->acao)("projetos/{$p->id}/rascunho", ['parte' => 'justificativa', 'dados' => 'Atendemos mulheres do bairro toda semana.'])->assertRedirect()->assertSessionHasErrors();
    expect(session('errors')->all())->toContain(IaSemResposta::AVISO)->and($p->fresh()->getAttributes())->toBe($antes);
});

it('UC-CAPTX-12 · com a prestação entregue, despesa nova só depois de reabrir', function () {
    $p = ($this->projeto)();
    $a = ($this->item)($p, 1, 100);
    DB::table('captacao_projetos')->where('id', $p->id)->update(['prestacao_entregue_em' => '2027-02-20']);
    ($this->despesa)($p, $a, 10, 'NF-9')->assertSessionHasErrors('pago_em');
    expect(DB::table('captacao_comprovantes')->where('projeto_id', $p->id)->count())->toBe(0);
    DB::table('captacao_projetos')->where('id', $p->id)->update(['prestacao_entregue_em' => null]);
    ($this->despesa)($p, $a, 10, 'NF-9')->assertSessionHasNoErrors();
    expect(DB::table('captacao_comprovantes')->where('projeto_id', $p->id)->count())->toBe(1);
});
