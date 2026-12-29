<?php

declare(strict_types=1);
// @covers-us US-CLIN-011
// @covers-us US-CLIN-012
// @covers-us US-CLIN-013
// Lote recolhido, medicamento controlado, vacina e temperatura (UC-CLIGES-37..46). Cada função nasce
// desligada. Clínicas, pessoas e lotes são fictícios ("Fixture"), criados e desfeitos no próprio teste.

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\BloqueioDeLote;
use Modules\Clinica\Services\LivroDeControlados;
use Modules\Clinica\Services\MateriaisDaClinica;
use Modules\Clinica\Services\VacinasDaClinica;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('clinica_lancamentos') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations da clínica (ADR 0358).');
    }
    Http::fake();
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->travelTo(Carbon::parse('2027-03-08 08:00:00'));
    $this->seededTenant();
    F::ambiente();
    F::conselhoFalso();
    $c = F::cadastrar($this);
    $this->biz = $c['biz'];
    $this->rt = $c['user'];
    F::sair($this);
    F::como($this, $this->rt, $this->biz);
    $this->ligar = fn (string $f, array $a = [], ?int $biz = null) => app(FuncoesDaEmpresa::class)->definir($biz ?? $this->biz, 'clinica', $f, true, $a, (int) $this->rt->id);
    $this->desligar = fn (string $f) => app(FuncoesDaEmpresa::class)->definir($this->biz, 'clinica', $f, false, [], (int) $this->rt->id);
    $this->paciente = fn (string $nome = 'Paciente Fixture') => (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48990001122',
        'contact_status' => 'active', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()]);
    // Cada envio é um formulário aberto de novo; para repetir o mesmo, o teste manda a própria `_chave`.
    $this->acao = fn (string $url, array $d = []) => $this->from('/clinica/gestao/dia')->post('/clinica/gestao/'.$url, $d + ['_chave' => uniqid('', true)]);
    $this->props = function (string $url) {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
    };
    $this->bloco = fn (string $url, string $id) => collect(($this->props)($url)['blocos'])->firstWhere('id', $id);
    $this->numeros = fn (string $url) => collect(collect(($this->props)($url)['blocos'])->firstWhere('tipo', 'numeros')['itens'])->pluck('valor', 'rotulo')->map(fn ($v) => (float) $v)->all();
    $this->material = fn (string $tipo, string $nome) => (int) DB::table('clinica_materiais')->insertGetId(['business_id' => $this->biz, 'nome' => $nome, 'medida' => 'un', 'minimo' => 0, 'tipo' => $tipo, 'lista' => $tipo === 'controlado' ? 'A1' : null, 'created_at' => now(), 'updated_at' => now()]);
    $this->loteId = fn (string $lote) => (int) DB::table('clinica_material_lotes')->where('business_id', $this->biz)->where('lote', $lote)->value('id');
    $this->movimentos = fn (int $lote) => (float) DB::table('clinica_material_movimentos')->where('lote_id', $lote)->sum('quantidade');
    $this->lancamentos = fn (int $lote) => (float) DB::table('clinica_lancamentos')->where('lote_id', $lote)->sum('quantidade');
    $this->ultimo = fn (string $tipo) => (int) DB::table('clinica_lancamentos')->where('business_id', $this->biz)->where('tipo', $tipo)->max('id');

    $this->ampolas = function (array $ajustes = []): int {
        ($this->ligar)('controlados', $ajustes);
        $m = ($this->material)('controlado', 'Ampola Fixture');
        ($this->acao)('controlados/entrada', ['material_id' => $m, 'lote' => 'CTRL-1', 'validade' => '2028-01-01', 'quantidade' => 20, 'documento' => 'NF 1'])->assertSessionHasNoErrors();

        return ($this->loteId)('CTRL-1');
    };
    $this->vacina = function (): int {
        ($this->ligar)('vacinas');
        $m = ($this->material)('vacina', 'Vacina Fixture');
        ($this->acao)('vacinas/geladeiras', ['nome' => 'Geladeira 1', 'temp_min' => '2', 'temp_max' => '8'])->assertSessionHasNoErrors();
        $this->geladeira = (int) DB::table('clinica_geladeiras')->where('business_id', $this->biz)->value('id');
        ($this->acao)('vacinas/entrada', ['material_id' => $m, 'lote' => 'VAC-1', 'fabricante' => 'Laboratório Fixture', 'validade' => '2028-01-01', 'quantidade' => 30, 'geladeira_id' => $this->geladeira, 'documento' => 'NF 2'])->assertSessionHasNoErrors();

        return ($this->loteId)('VAC-1');
    };
    $this->outraClinica = function (string $funcao): void {
        F::sair($this);
        $o = F::cadastrar($this);
        F::sair($this);
        ($this->ligar)($funcao, [], $o['biz']);
        F::como($this, $o['user'], $o['biz']);
    };
});

it('UC-CLIGES-37 · lote recolhido, controlados e vacinas nascem desligados: telas e gravações dão 404 e nada muda no material comum', function () {
    $m = ($this->material)('comum', 'Gaze Fixture');
    app(MateriaisDaClinica::class)->entrada($this->biz, (int) $this->rt->id, $m, 'G1', null, 5);
    $lote = ($this->loteId)('G1');
    foreach (['lotes', "lotes/{$lote}/pacientes", "lotes/{$lote}/pacientes.csv", 'controlados', "controlados/{$m}/livro", 'vacinas'] as $url) {
        $this->get('/clinica/gestao/'.$url)->assertNotFound();
    }
    foreach (["lotes/{$lote}/recolher", 'controlados', 'controlados/entrada', 'controlados/uso', 'vacinas', 'vacinas/aplicar', 'vacinas/leituras'] as $url) {
        ($this->acao)($url, ['motivo' => 'teste'])->assertNotFound();
    }
    $l = DB::table('clinica_material_lotes')->where('id', $lote)->first();
    expect($l->recolhido_em)->toBeNull()->and($l->isolado_em)->toBeNull()
        ->and(DB::table('clinica_materiais')->where('id', $m)->value('tipo'))->toBe('comum')
        ->and(app(MateriaisDaClinica::class)->lotes($this->biz)[0]['saldo'])->toBe(5.0)
        ->and(array_intersect(['Lote recolhido', 'Controlados', 'Vacinas'], collect(($this->props)('/clinica/gestao')['abas'])->pluck('rotulo')->all()))->toBe([]);
});

it('UC-CLIGES-38 · lote recolhido: 60 entraram, 15 consultas usaram 45, 5 descartadas, 10 bloqueadas e 15 pacientes a avisar', function () {
    ($this->ligar)('materiais');
    ($this->ligar)('lote_recolhido');
    $m = ($this->material)('comum', 'Seringa Fixture');
    ($this->acao)('materiais/entrada', ['material_id' => $m, 'lote' => 'AB-12.3', 'validade' => '2028-01-01', 'quantidade' => 60])->assertSessionHasNoErrors();
    $lote = ($this->loteId)('AB-12.3');
    $servico = (int) DB::table('clinica_servicos')->insertGetId(['business_id' => $this->biz, 'nome' => 'Aplicação', 'duracao_min' => 10, 'valor' => 0, 'created_at' => now(), 'updated_at' => now()]);
    ($this->acao)('materiais/receita', ['servico_id' => $servico, 'material_id' => $m, 'quantidade' => 3])->assertSessionHasNoErrors();
    $marcar = fn (int $p, string $hora) => (int) app(AgendaDaClinica::class)->marcar($this->rt, $this->biz, ['paciente_id' => $p, 'dia' => '2027-03-08', 'hora' => $hora, 'servico_id' => $servico, 'duracao_min' => 10, 'profissional_user_id' => (int) $this->rt->id])->id;
    $consultas = [];
    $pacientes = [];
    foreach (range(0, 14) as $i) {
        $pacientes[] = $p = ($this->paciente)("Paciente Fixture {$i}");
        $consultas[] = $c = $marcar($p, now()->addMinutes(60 + $i * 20)->format('H:i'));
        ($this->acao)("consultas/{$c}/atender")->assertSessionHasNoErrors();
    }
    ($this->acao)("materiais/lotes/{$lote}/descartar", ['quantidade' => 5, 'motivo' => 'caixa molhada'])->assertSessionHasNoErrors();

    // Digitado de outro jeito, o lote é o mesmo.
    $achado = ($this->bloco)('/clinica/gestao/lotes?lote='.urlencode('ab 123'), 'lotes')['linhas'];
    expect($achado)->toHaveCount(1)->and($achado[0]['id'])->toBe($lote)->and($achado[0]['pacientes'])->toBe(15);
    ($this->acao)("lotes/{$lote}/recolher", ['motivo' => 'aviso do fabricante'])->assertSessionHasNoErrors();
    expect(session('status.msg'))->toContain('Ficaram 10 separados');

    // Caminho 1: a soma dos movimentos. Caminho 2: a conta feita consulta a consulta.
    expect(($this->movimentos)($lote))->toBe(10.0)->and(60.0 - 15 * 3 - 5)->toBe(10.0)
        ->and(app(BloqueioDeLote::class)->conta($this->biz, $lote))->toEqual(['entrou' => 60.0, 'usado' => 45.0, 'saldo' => 10.0, 'outras' => 5.0])
        ->and(($this->numeros)("/clinica/gestao/lotes/{$lote}/pacientes"))->toEqual(['Entraram' => 60.0, 'Usados em pacientes' => 45.0, 'Outras saídas' => 5.0, 'Bloqueados' => 10.0, 'Pacientes a avisar' => 15.0])
        ->and(collect(app(BloqueioDeLote::class)->pacientes($this->biz, $lote))->pluck('id')->sort()->values()->all())->toBe($pacientes);

    // Bloqueado: a consulta nova não usa, a entrada é recusada e a saída por descarte continua.
    $nova = $marcar(($this->paciente)('Paciente Depois'), '18:00');
    ($this->acao)("consultas/{$nova}/atender")->assertSessionHasNoErrors();
    expect(session('status.msg'))->toContain('Faltou Seringa Fixture: 3 un')->and(($this->movimentos)($lote))->toBe(10.0);
    ($this->acao)('materiais/entrada', ['material_id' => $m, 'lote' => 'AB-12.3', 'validade' => '2028-01-01', 'quantidade' => 1])->assertSessionHasErrors();

    // Bloquear de novo não grava outro evento; desligar a função não solta o lote.
    ($this->acao)("lotes/{$lote}/recolher", ['motivo' => 'aviso do fabricante'])->assertSessionHasNoErrors();
    expect(DB::table('clinica_lote_eventos')->where('lote_id', $lote)->count())->toBe(1);
    ($this->desligar)('lote_recolhido');
    expect(app(MateriaisDaClinica::class)->lotes($this->biz)[0]['aviso'])->toBe('recolhido');
    ($this->ligar)('lote_recolhido');

    // Avisar duas vezes o mesmo paciente é um aviso só; quem não usou não entra.
    foreach ([1, 2] as $_) {
        ($this->acao)("lotes/{$lote}/pacientes/{$pacientes[0]}/avisado")->assertSessionHasNoErrors();
    }
    ($this->acao)("lotes/{$lote}/pacientes/".($this->paciente)('Não Usou').'/avisado')->assertSessionHasErrors();
    expect(DB::table('clinica_lote_avisos')->where('lote_id', $lote)->count())->toBe(1)
        ->and(($this->numeros)("/clinica/gestao/lotes/{$lote}/pacientes")['Pacientes a avisar'])->toBe(14.0);

    // Consulta reaberta devolve ao lote e tira o paciente da lista; o lote segue bloqueado.
    ($this->acao)("consultas/{$consultas[14]}/desfazer")->assertSessionHasNoErrors();
    expect(($this->movimentos)($lote))->toBe(13.0)->and(app(BloqueioDeLote::class)->pacientes($this->biz, $lote))->toHaveCount(14);
    ($this->acao)("lotes/{$lote}/liberar", ['motivo' => 'fabricante liberou'])->assertSessionHasNoErrors();
    expect(DB::table('clinica_material_lotes')->where('id', $lote)->value('recolhido_em'))->toBeNull()
        ->and(DB::table('clinica_lote_eventos')->where('lote_id', $lote)->count())->toBe(2);
});

it('UC-CLIGES-39 · pacientes do lote: permissão própria na rota, recepção só se a clínica liberar, e cada abertura fica registrada', function () {
    ($this->ligar)('lote_recolhido');
    ($this->ligar)('controlados');
    $m = ($this->material)('controlado', 'Ampola Fixture');
    ($this->acao)('controlados/entrada', ['material_id' => $m, 'lote' => 'P1', 'validade' => '2028-01-01', 'quantidade' => 3, 'documento' => 'NF 1'])->assertSessionHasNoErrors();
    $lote = ($this->loteId)('P1');
    $p = ($this->paciente)('=Paciente Fixture');
    ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => $p, 'quantidade' => 1, 'dose' => '5 mg'])->assertSessionHasNoErrors();
    $url = "/clinica/gestao/lotes/{$lote}/pacientes";
    $registros = fn (string $acao) => DB::table('clinica_acessos')->where('business_id', $this->biz)->where('contact_id', $p)->where('acao', $acao)->count();
    ($this->props)($url);
    ($this->props)($url);
    expect($registros("abriu a lista de pacientes do lote {$lote}"))->toBe(1);
    $csv = $this->get($url.'.csv')->assertOk()->streamedContent();
    expect($csv)->toContain("'=Paciente Fixture")->and($registros("baixou a lista de pacientes do lote {$lote}"))->toBe(1);

    $recepcao = F::membro($this->biz, 'recepcao');
    F::como($this, $recepcao, $this->biz);
    foreach ([$url, $url.'.csv', '/clinica/gestao/lotes'] as $u) {
        $this->get($u)->assertForbidden();
    }
    ($this->acao)("lotes/{$lote}/recolher", ['motivo' => 'teste'])->assertForbidden();
    ($this->acao)("lotes/{$lote}/pacientes/{$p}/avisado")->assertForbidden();
    ($this->ligar)('lote_recolhido', ['recepcao_avisa' => true]);
    $this->get($url)->assertOk();
    ($this->acao)("lotes/{$lote}/pacientes/{$p}/avisado")->assertSessionHasNoErrors();
    ($this->acao)("lotes/{$lote}/recolher", ['motivo' => 'teste'])->assertForbidden();

    ($this->outraClinica)('lote_recolhido');
    $this->get($url)->assertNotFound();
    $this->get($url.'.csv')->assertNotFound();
    ($this->acao)("lotes/{$lote}/recolher", ['motivo' => 'teste'])->assertNotFound();
    expect(($this->bloco)('/clinica/gestao/lotes?lote=P1', 'lotes')['linhas'])->toBe([])
        ->and(DB::table('clinica_material_lotes')->where('id', $lote)->value('recolhido_em'))->toBeNull();
});

it('UC-CLIGES-40 · controlado: 20 ampolas menos 12 aplicadas menos 1 quebrada dá 7, e o livro mostra o saldo linha a linha', function () {
    $lote = ($this->ampolas)();
    foreach (range(1, 12) as $i) {
        ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => ($this->paciente)("Paciente Fixture {$i}"), 'quantidade' => 1, 'dose' => 'DOSE-FIXTURE'])->assertSessionHasNoErrors();
    }
    ($this->acao)("controlados/lotes/{$lote}/perda", ['quantidade' => 1])->assertSessionHasErrors('motivo');
    ($this->acao)("controlados/lotes/{$lote}/perda", ['quantidade' => 1, 'motivo' => 'ampola quebrada'])->assertSessionHasNoErrors();

    $m = (int) DB::table('clinica_material_lotes')->where('id', $lote)->value('material_id');
    $livro = app(LivroDeControlados::class)->livro($this->biz, $m, now()->startOfMonth(), now());
    $soma = fn (string $c) => (float) array_sum(array_column($livro['linhas'], $c));
    // Três caminhos: movimentos, lançamentos e as colunas do livro.
    expect(($this->movimentos)($lote))->toBe(7.0)->and(($this->lancamentos)($lote))->toBe(7.0)
        ->and($soma('entrada') - $soma('saida') - $soma('perda'))->toBe(7.0)->and([$soma('entrada'), $soma('saida'), $soma('perda')])->toBe([20.0, 12.0, 1.0])
        ->and($livro['final'])->toBe(7.0)->and($livro['linhas'])->toHaveCount(14)->and($livro['linhas'][0]['estoque'])->toBe(20.0)->and($livro['linhas'][13]['obs'])->toContain('ampola quebrada');

    // Dose e motivo não ficam em texto puro; o movimento não repete o motivo.
    $cru = DB::table('clinica_lancamentos')->where('lote_id', $lote)->get(['dose', 'motivo'])->toJson().DB::table('clinica_material_movimentos')->where('lote_id', $lote)->pluck('motivo')->toJson();
    expect($cru)->not->toContain('DOSE-FIXTURE')->not->toContain('quebrada');

    // Passar do saldo e usar vencido são recusados; o banco não deixa mudar nem apagar.
    ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => ($this->paciente)(), 'quantidade' => 8, 'dose' => 'x'])->assertSessionHasErrors();
    expect(fn () => DB::table('clinica_lancamentos')->where('lote_id', $lote)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('clinica_lancamentos')->where('lote_id', $lote)->update(['quantidade' => 1]))->toThrow(QueryException::class);
    DB::table('clinica_material_lotes')->where('id', $lote)->update(['validade' => '2027-03-07']);
    ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => ($this->paciente)(), 'quantidade' => 1, 'dose' => 'x'])->assertSessionHasErrors();
    expect(($this->movimentos)($lote))->toBe(7.0);
});

it('UC-CLIGES-41 · contou 6 onde o livro diz 7: a diferença abre ocorrência, não se apaga e só acerta o saldo com explicação', function () {
    $lote = ($this->ampolas)();
    ($this->acao)("controlados/lotes/{$lote}/perda", ['quantidade' => 13, 'motivo' => 'preparo do teste'])->assertSessionHasNoErrors();
    ($this->acao)("controlados/lotes/{$lote}/contagem", ['contado' => 7])->assertSessionHasNoErrors();
    expect(app(LivroDeControlados::class)->ocorrencias($this->biz))->toBe([]);
    ($this->acao)("controlados/lotes/{$lote}/contagem", ['contado' => 6])->assertSessionHasNoErrors();
    $o = app(LivroDeControlados::class)->ocorrencias($this->biz);
    expect($o)->toHaveCount(1)->and($o[0]['falta'])->toBe(-1.0)->and(($this->movimentos)($lote))->toBe(7.0)
        ->and(fn () => DB::table('clinica_contagens')->where('id', $o[0]['id'])->delete())->toThrow(QueryException::class);

    // Lançamento depois da contagem: acertar às cegas contaria a mesma falta duas vezes.
    ($this->acao)("controlados/lotes/{$lote}/perda", ['quantidade' => 1, 'motivo' => 'quebra não anotada'])->assertSessionHasNoErrors();
    ($this->acao)("controlados/contagens/{$o[0]['id']}/explicar", ['explicacao' => 'quebra não anotada', 'acertar' => 1])->assertSessionHasErrors();
    expect(($this->movimentos)($lote))->toBe(6.0);
    ($this->acao)("controlados/contagens/{$o[0]['id']}/explicar", ['explicacao' => 'quebra não anotada'])->assertSessionHasNoErrors();
    expect(app(LivroDeControlados::class)->ocorrencias($this->biz))->toBe([])->and(($this->movimentos)($lote))->toBe(6.0);

    ($this->acao)("controlados/lotes/{$lote}/contagem", ['contado' => 5])->assertSessionHasNoErrors();
    $id = app(LivroDeControlados::class)->ocorrencias($this->biz)[0]['id'];
    ($this->acao)("controlados/contagens/{$id}/explicar", ['explicacao' => 'não foi encontrada', 'acertar' => 1])->assertSessionHasNoErrors();
    ($this->acao)("controlados/contagens/{$id}/explicar", ['explicacao' => 'não foi encontrada', 'acertar' => 1])->assertSessionHasErrors();
    expect(($this->movimentos)($lote))->toBe(5.0)->and(($this->lancamentos)($lote))->toBe(5.0)->and(DB::table('clinica_contagens')->where('lote_id', $lote)->count())->toBe(3);
});

it('UC-CLIGES-42 · controlado: clique repetido grava uma vez, estorno volta uma vez só e a entrada já usada não se estorna', function () {
    $lote = ($this->ampolas)();
    $envio = ['lote_id' => $lote, 'paciente_id' => ($this->paciente)(), 'quantidade' => 2, 'dose' => '5 mg', '_chave' => 'clique-a'];
    foreach ([1, 2] as $_) {
        ($this->acao)('controlados/uso', $envio)->assertSessionHasNoErrors();
        // Sem a memória rápida, quem segura é a chave única do banco.
        \Illuminate\Support\Facades\Cache::flush();
    }
    expect(($this->movimentos)($lote))->toBe(18.0);
    $uso = ($this->ultimo)('uso');
    ($this->acao)('controlados/lancamentos/'.($this->ultimo)('entrada').'/estornar', ['motivo' => 'nota errada'])->assertSessionHasErrors();
    ($this->acao)("controlados/lancamentos/{$uso}/estornar", ['motivo' => 'paciente trocado'])->assertSessionHasNoErrors();
    expect(($this->movimentos)($lote))->toBe(20.0);
    ($this->acao)("controlados/lancamentos/{$uso}/estornar", ['motivo' => 'paciente trocado'])->assertSessionHasErrors();
    ($this->acao)('controlados/lancamentos/'.($this->ultimo)('estorno').'/estornar', ['motivo' => 'desfazer'])->assertSessionHasErrors();
    expect(($this->movimentos)($lote))->toBe(20.0)->and(DB::table('clinica_lancamentos')->where('id', $uso)->exists())->toBeTrue()
        ->and(app(BloqueioDeLote::class)->pacientes($this->biz, $lote))->toBe([]);
    ($this->acao)('controlados/lancamentos/'.($this->ultimo)('entrada').'/estornar', ['motivo' => 'nota errada'])->assertSessionHasNoErrors();
    expect(($this->movimentos)($lote))->toBe(0.0)->and(($this->lancamentos)($lote))->toBe(0.0);
});

it('UC-CLIGES-43 · segunda pessoa é escolha da clínica: sem a regra não pede; com ela, precisa ser outra, da equipe, e ela mesma confirma', function () {
    $lote = ($this->ampolas)();
    $perder = fn (array $o = []) => ($this->acao)("controlados/lotes/{$lote}/perda", $o + ['quantidade' => 1, 'motivo' => 'ampola quebrada']);
    $perder()->assertSessionHasNoErrors();
    ($this->ligar)('controlados', ['segunda_pessoa' => 'perda']);
    $enfermeira = F::membro($this->biz, 'profissional');
    $recepcao = F::membro($this->biz, 'recepcao');
    foreach ([[], ['segunda_pessoa_id' => $this->rt->id], ['segunda_pessoa_id' => $recepcao->id]] as $o) {
        $perder($o)->assertSessionHasErrors();
    }
    expect(($this->movimentos)($lote))->toBe(19.0);
    $perder(['segunda_pessoa_id' => $enfermeira->id])->assertSessionHasNoErrors();
    ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => ($this->paciente)(), 'quantidade' => 1, 'dose' => 'x'])->assertSessionHasNoErrors();
    expect(($this->movimentos)($lote))->toBe(17.0);

    $id = ($this->ultimo)('perda');
    ($this->acao)("controlados/lancamentos/{$id}/confirmar")->assertSessionHasErrors();
    F::como($this, $enfermeira, $this->biz);
    foreach ([1, 2] as $_) {
        ($this->acao)("controlados/lancamentos/{$id}/confirmar")->assertSessionHasNoErrors();
    }
    expect(DB::table('clinica_lancamento_confirmacoes')->where('lancamento_id', $id)->pluck('user_id')->all())->toBe([$enfermeira->id]);

    F::como($this, $this->rt, $this->biz);
    ($this->ligar)('controlados', ['segunda_pessoa' => 'tudo']);
    ($this->acao)('controlados/uso', ['lote_id' => $lote, 'paciente_id' => ($this->paciente)(), 'quantidade' => 1, 'dose' => 'x'])->assertSessionHasErrors();
});

it('UC-CLIGES-44 · controlado e vacina: sem permissão e outra clínica são recusados na rota, e material comum não passa por fora do livro', function () {
    $lote = ($this->ampolas)();
    $vac = ($this->vacina)();
    ($this->ligar)('materiais');
    $m = (int) DB::table('clinica_material_lotes')->where('id', $lote)->value('material_id');
    $p = ($this->paciente)();
    $uso = ['lote_id' => $lote, 'paciente_id' => $p, 'quantidade' => 1, 'dose' => 'x'];
    $dose = ['lote_id' => $vac, 'paciente_id' => $p, 'dose' => 'única', 'quando' => '2027-03-08'];

    // Pela tela de material comum não entra, não sai e não vira receita de serviço.
    ($this->acao)('materiais/entrada', ['material_id' => $m, 'lote' => 'X', 'quantidade' => 1])->assertSessionHasErrors();
    ($this->acao)("materiais/lotes/{$lote}/descartar", ['quantidade' => 1, 'motivo' => 'teste'])->assertSessionHasErrors();
    ($this->acao)('materiais/receita', ['servico_id' => 1, 'material_id' => $m, 'quantidade' => 1])->assertNotFound();

    F::como($this, F::membro($this->biz, 'profissional'), $this->biz);
    $this->get('/clinica/gestao/controlados')->assertOk();
    $this->get("/clinica/gestao/controlados/{$m}/livro")->assertForbidden();
    foreach (['controlados', 'controlados/entrada', "controlados/lotes/{$lote}/contagem", 'controlados/lancamentos/1/estornar', 'vacinas', 'vacinas/entrada', "vacinas/lotes/{$vac}/liberar", 'vacinas/geladeiras'] as $url) {
        ($this->acao)($url, ['motivo' => 'teste'])->assertForbidden();
    }
    F::como($this, F::membro($this->biz, 'recepcao'), $this->biz);
    foreach (['controlados', "controlados/{$m}/livro", "controlados/{$m}/livro.csv", 'vacinas', "vacinas/pacientes/{$p}"] as $url) {
        $this->get('/clinica/gestao/'.$url)->assertForbidden();
    }
    ($this->acao)('controlados/uso', $uso)->assertForbidden();
    ($this->acao)('vacinas/aplicar', $dose)->assertForbidden();

    ($this->outraClinica)('controlados');
    ($this->ligar)('vacinas', [], (int) session('user.business_id'));
    foreach (["controlados/{$m}/livro", "controlados/{$m}/livro.csv", "vacinas/pacientes/{$p}"] as $url) {
        $this->get('/clinica/gestao/'.$url)->assertNotFound();
    }
    ($this->acao)('controlados/uso', $uso)->assertNotFound();
    ($this->acao)('vacinas/aplicar', $dose)->assertNotFound();
    ($this->acao)("controlados/lotes/{$lote}/perda", ['quantidade' => 1, 'motivo' => 'teste'])->assertNotFound();
    ($this->acao)("controlados/lotes/{$lote}/contagem", ['contado' => 1])->assertNotFound();
    ($this->acao)('vacinas/leituras', ['geladeira_id' => $this->geladeira, 'dia' => '2027-03-08', 'minima' => '20', 'maxima' => '20'])->assertNotFound();
    expect(($this->movimentos)($lote))->toBe(20.0)->and(($this->movimentos)($vac))->toBe(30.0)->and(DB::table('clinica_material_lotes')->where('id', $vac)->value('isolado_em'))->toBeNull();
});

it('UC-CLIGES-45 · vacina: 30 doses menos 22 aplicadas menos 2 descartadas dá 6, isoladas quando a temperatura sai da faixa', function () {
    $lote = ($this->vacina)();
    $primeiro = null;
    foreach (range(1, 22) as $i) {
        $p = ($this->paciente)("Paciente Fixture {$i}");
        $primeiro ??= $p;
        ($this->acao)('vacinas/aplicar', ['lote_id' => $lote, 'paciente_id' => $p, 'dose' => '1ª dose', 'quando' => '2027-03-08', 'proxima' => '2027-05-08'])->assertSessionHasNoErrors();
    }
    ($this->acao)("vacinas/lotes/{$lote}/descartar", ['quantidade' => 2, 'motivo' => 'frasco aberto'])->assertSessionHasNoErrors();
    // A mesma vacina, no mesmo dia, para a mesma pessoa, vinda de outra tela: recusada.
    ($this->acao)('vacinas/aplicar', ['lote_id' => $lote, 'paciente_id' => $primeiro, 'dose' => '1ª dose', 'quando' => '2027-03-08'])->assertSessionHasErrors();

    $ler = fn (string $min, string $max) => ($this->acao)('vacinas/leituras', ['geladeira_id' => $this->geladeira, 'dia' => '2027-03-08', 'minima' => $min, 'maxima' => $max]);
    $ler('2,0', '8,0')->assertSessionHasNoErrors();
    expect(DB::table('clinica_material_lotes')->where('id', $lote)->value('isolado_em'))->toBeNull();
    $ler('9', '3')->assertSessionHasErrors();
    $ler('3', '8,1')->assertSessionHasNoErrors();
    expect(session('clinica_textos.0.texto'))->toContain('Doses isoladas nesta geladeira: 6.');

    $doses = app(VacinasDaClinica::class)->doses($this->biz);
    expect(($this->movimentos)($lote))->toBe(6.0)->and(($this->lancamentos)($lote))->toBe(6.0)->and(30 - count($doses) - 2)->toBe(6)
        ->and(($this->numeros)('/clinica/gestao/vacinas')['Doses isoladas'])->toBe(6.0)
        ->and($doses[0]['lote'])->toBe('VAC-1')->and($doses[0]['fabricante'])->toBe('Laboratório Fixture')->and($doses[0]['proxima'])->toBe('2027-05-08');

    // Isolada não é aplicada. Só o responsável libera, e cada leitura fica guardada.
    $nova = ['lote_id' => $lote, 'paciente_id' => ($this->paciente)('Paciente Depois'), 'dose' => 'única', 'quando' => '2027-03-08'];
    ($this->acao)('vacinas/aplicar', $nova)->assertSessionHasErrors();
    ($this->acao)("vacinas/lotes/{$lote}/liberar", ['motivo' => 'fabricante confirmou'])->assertSessionHasNoErrors();
    ($this->acao)('vacinas/aplicar', $nova)->assertSessionHasNoErrors();
    expect(($this->movimentos)($lote))->toBe(5.0)->and(DB::table('clinica_geladeira_leituras')->where('geladeira_id', $this->geladeira)->count())->toBe(2)
        ->and(fn () => DB::table('clinica_geladeira_leituras')->where('geladeira_id', $this->geladeira)->update(['maxima' => 8]))->toThrow(QueryException::class);

    // Estornar a dose devolve ao lote uma vez e a tira do histórico válido do paciente.
    $id = ($this->ultimo)('uso');
    ($this->acao)("vacinas/lancamentos/{$id}/estornar", ['motivo' => 'não foi aplicada'])->assertSessionHasNoErrors();
    ($this->acao)("vacinas/lancamentos/{$id}/estornar", ['motivo' => 'não foi aplicada'])->assertSessionHasErrors();
    expect(($this->movimentos)($lote))->toBe(6.0)->and(app(VacinasDaClinica::class)->doses($this->biz, $nova['paciente_id'])[0]['estornada'])->toBeTrue();
    $tela = ($this->bloco)("/clinica/gestao/vacinas/pacientes/{$primeiro}", 'doses');
    expect($tela['linhas'])->toHaveCount(1)->and($tela['linhas'][0]['dose'])->toBe('1ª dose');
});

it('UC-CLIGES-46 · dia sem leitura vira pendência visível; geladeira nova só cobra a partir do cadastro e aceita temperatura negativa', function () {
    ($this->vacina)();
    $vac = app(VacinasDaClinica::class);
    expect($vac->pendencias($this->biz))->toHaveCount(1);
    $this->travelTo(Carbon::parse('2027-03-11 08:00:00'));
    F::como($this, $this->rt, $this->biz);
    expect(array_column($vac->pendencias($this->biz), 'dia'))->toBe(['2027-03-11', '2027-03-10', '2027-03-09', '2027-03-08'])
        ->and(($this->bloco)('/clinica/gestao/vacinas', 'pendencias')['linhas'])->toHaveCount(4);
    $ler = fn (string $dia, string $min, string $max, ?int $g = null) => ($this->acao)('vacinas/leituras', ['geladeira_id' => $g ?? $this->geladeira, 'dia' => $dia, 'minima' => $min, 'maxima' => $max]);
    $ler('2027-03-09', '3', '6,5')->assertSessionHasNoErrors();
    $ler('2027-03-12', '3', '6')->assertSessionHasErrors();
    $ler('2027-02-01', '3', '6')->assertSessionHasErrors();
    $ler('2027-03-10', 'frio', '6')->assertSessionHasErrors('minima');
    expect($vac->pendencias($this->biz))->toHaveCount(3)->and($vac->leituras($this->biz)[0]['depois'])->toBeTrue();

    ($this->acao)('vacinas/geladeiras', ['nome' => 'Freezer', 'temp_min' => '-25', 'temp_max' => '-15'])->assertSessionHasNoErrors();
    $f = (int) DB::table('clinica_geladeiras')->where('business_id', $this->biz)->where('nome', 'Freezer')->value('id');
    $ler('2027-03-11', '-20', '-15', $f)->assertSessionHasNoErrors();
    expect((bool) DB::table('clinica_geladeira_leituras')->where('geladeira_id', $f)->value('fora'))->toBeFalse();
    ($this->acao)("vacinas/geladeiras/{$this->geladeira}/desativar")->assertSessionHasErrors();
    ($this->acao)("vacinas/geladeiras/{$f}/desativar")->assertSessionHasNoErrors();
});

it('UC-CLIGES-37 · a migration de permissões dá as novas permissões aos papéis que já existiam, sem repetir', function () {
    $papel = fn (string $n) => (int) DB::table('roles')->where('name', "clinica.{$n}#{$this->biz}")->value('id');
    F::membro($this->biz, 'recepcao');
    $ids = DB::table('permissions')->whereIn('name', ['clinica.controlados', 'clinica.vacinas', 'clinica.lote.pacientes'])->pluck('id');
    DB::table('role_has_permissions')->whereIn('permission_id', $ids)->whereIn('role_id', [$papel('responsavel_tecnico'), $papel('profissional')])->delete();
    $m = require base_path('Modules/Clinica/Database/Migrations/2026_12_29_030002_add_permissoes_de_lote_controlado_e_vacina.php');
    $m->up();
    $m->up();
    $tem = fn (string $n) => DB::table('role_has_permissions')->whereIn('permission_id', $ids)->where('role_id', $papel($n))->count();
    expect([$tem('responsavel_tecnico'), $tem('profissional'), $tem('recepcao')])->toBe([3, 2, 0]);
});
