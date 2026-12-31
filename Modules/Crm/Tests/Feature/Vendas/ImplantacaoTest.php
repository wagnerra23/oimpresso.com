<?php
// @covers-us US-CRM-109
// @covers-us US-CRM-110
// @covers-us US-CRM-111

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

use Carbon\Carbon;
use Modules\Crm\Services\Vendas\DiasUteis;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\ModelosDeImplantacao;

function vdImplantacao(array $x = [], int $biz = 98): int
{
    vdLigar('implantacao', $biz);
    $g = vdGerente($biz);

    return app(ImplantacaoService::class)->criar($biz, $x + ['contact_id' => vdContato([], $biz), 'titulo' => 'Loja da Rua', 'ramo' => 'geral', 'inicio' => '2027-01-04', 'responsavel_id' => $g->id], $g->id);
}

/** Modelo curto: a → b (cliente) → c, e d solta. */
function vdModeloCurto(): int
{
    return app(ModelosDeImplantacao::class)->salvar(98, null, 'Curto', 'geral', [
        ['chave' => 'c', 'fase' => 'Dois', 'titulo' => 'Treinar', 'dias' => 1, 'depende_de' => 'b'], ['chave' => 'a', 'fase' => 'Um', 'titulo' => 'Começar', 'dias' => 2],
        ['chave' => 'b', 'fase' => 'Um', 'titulo' => 'Mandar listas', 'dias' => 3, 'de_quem' => 'cliente', 'depende_de' => 'a'], ['chave' => 'd', 'fase' => 'Dois', 'titulo' => 'Solta', 'dias' => 1]]);
}

function vdT(int $id, string $chave): object
{
    return DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->where('chave', $chave)->first();
}

function vdAcao(int $id, array $x): \Illuminate\Testing\TestResponse
{
    return test()->actingAs(vdGerente())->post("/crm/implantacoes/{$id}/acao", $x);
}

it('UC-VDIMP-01 · modelo por ramo com fases, prazos e donos; círculo e tarefa sem anterior são recusados', function () {
    $m = app(ModelosDeImplantacao::class);
    foreach (array_keys(ModelosDeImplantacao::RAMOS) as $r) {
        $t = $m->tarefas(98, $r);
        expect(count($t))->toBeGreaterThanOrEqual(10)->and(array_unique(array_column($t, 'de_quem')))->toContain('cliente');
    }
    expect(array_column($m->tarefas(98, 'grafica'), 'chave'))->toContain('maquinas')->and(array_column($m->tarefas(98, 'oficina'), 'chave'))->not->toContain('maquinas');
    $g = $this->actingAs(vdGerente());
    vdLigar('implantacao');
    $g->post('/crm/vendas/ajustes/modelos', ['nome' => 'X', 'ramo' => 'geral', 'tarefas' => [['chave' => 'a', 'titulo' => 'A', 'depende_de' => 'b'], ['chave' => 'b', 'titulo' => 'B', 'depende_de' => 'a']]])->assertSessionHasErrors('geral');
    $g->post('/crm/vendas/ajustes/modelos', ['nome' => 'X', 'ramo' => 'geral', 'tarefas' => [['chave' => 'a', 'titulo' => 'A', 'depende_de' => 'zz']]])->assertSessionHasErrors('geral');
});

it('UC-VDIMP-02 · prazos em dias úteis seguem a dependência e se refazem quando o início muda', function () {
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]); // segunda, 4 de janeiro
    expect([vdT($id, 'a')->prazo, vdT($id, 'b')->prazo, vdT($id, 'c')->prazo, vdT($id, 'd')->prazo])->toBe(['2027-01-05', '2027-01-08', '2027-01-11', '2027-01-04']);
    vdAcao($id, ['acao' => 'inicio', 'data' => '2027-01-08'])->assertSessionHasNoErrors(); // sexta
    expect([vdT($id, 'a')->prazo, vdT($id, 'b')->prazo, vdT($id, 'c')->prazo])->toBe(['2027-01-11', '2027-01-14', '2027-01-15'])->and(DB::table('crm_implantacoes')->where('id', $id)->value('prazo'))->toBe('2027-01-15');
});

it('UC-VDIMP-03 · tarefa que depende de outra só abre quando a anterior termina; desfazer respeita a ordem', function () {
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]);
    $u = vdGerente();
    $marca = fn (string $c, bool $f = true) => $this->actingAs($u)->post("/crm/implantacoes/{$id}/tarefas/".vdT($id, $c)->id, ['feita' => $f]);
    $marca('b')->assertSessionHasErrors(['geral' => 'Antes, termine: Começar.']);
    $marca('a')->assertSessionHasNoErrors();
    $marca('b')->assertSessionHasNoErrors();
    $marca('a', false)->assertSessionHasErrors('geral');
    expect(collect(app(ImplantacaoService::class)->tarefas(98, $id))->firstWhere('chave', 'c')['liberada'])->toBeTrue();
});

it('UC-VDIMP-04 · pausa por culpa do cliente empurra o prazo e não conta como atraso; pausa da equipe não empurra', function () {
    $this->travelTo(Carbon::parse('2027-01-04 09:00'));
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]);
    vdAcao($id, ['acao' => 'pausar', 'de' => 'cliente', 'motivo' => ''])->assertSessionHasErrors();
    vdAcao($id, ['acao' => 'pausar', 'de' => 'cliente', 'motivo' => 'Dono viajou'])->assertSessionHasNoErrors();
    $this->actingAs(vdGerente())->post("/crm/implantacoes/{$id}/tarefas/".vdT($id, 'a')->id, ['feita' => true])->assertSessionHasErrors('geral');
    $this->travelTo(Carbon::parse('2027-01-11 09:00')); // cinco dias úteis depois
    expect(app(ImplantacaoService::class)->quadro(98)[0]['dias_de_atraso'])->toBe(0);
    vdAcao($id, ['acao' => 'retomar'])->assertSessionHasNoErrors();
    expect(vdT($id, 'a')->prazo)->toBe('2027-01-12')->and((int) DB::table('crm_implantacoes')->where('id', $id)->value('dias_pausada_cliente'))->toBe(5);
    vdAcao($id, ['acao' => 'pausar', 'de' => 'equipe', 'motivo' => 'Falta gente']);
    $this->travelTo(Carbon::parse('2027-01-18 09:00'));
    vdAcao($id, ['acao' => 'retomar']);
    expect(vdT($id, 'a')->prazo)->toBe('2027-01-12');
    $q = collect(app(ImplantacaoService::class)->quadro(98))->firstWhere('id', $id);
    expect($q['dias_de_atraso'])->toBe(5); // a tarefa solta venceu no dia 11
});

it('UC-VDIMP-05 · quadro mostra todas, de quem é a vez e o atraso; o do cliente não conta contra a equipe', function () {
    $this->travelTo(Carbon::parse('2027-01-04 09:00'));
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]);
    $s = app(ImplantacaoService::class);
    $s->concluirTarefa(98, $id, (int) vdT($id, 'a')->id, vdGerente()->id);
    $s->concluirTarefa(98, $id, (int) vdT($id, 'd')->id, vdGerente()->id);
    $this->travelTo(Carbon::parse('2027-01-15 09:00'));
    vdImplantacao([], 99);
    $q = vdProp(vdGerente(), '/crm/implantacoes', 'Crm/Implantacoes/Index', 'implantacoes');
    expect(array_column($q, 'id'))->toBe([$id])->and($q[0]['vez_de'])->toBe('cliente')->and($q[0]['proxima'])->toBe('Mandar listas')->and($q[0]['cliente_atrasado'])->toBeTrue()->and($q[0]['feitas'])->toBe(2)->and($q[0]['total'])->toBe(4);
});

it('UC-VDIMP-06 · o cliente acompanha pelo link, marca só as tarefas dele e nada interno aparece', function () {
    vdLigar('link_da_implantacao');
    $id = vdImplantacao(['modelo_id' => vdModeloCurto(), 'prometido' => 'Segredo interno']);
    $t = substr($this->actingAs(vdGerente())->postJson("/crm/implantacoes/{$id}/link")->assertOk()->json('url'), -48);
    auth()->logout();
    $this->get("/implantacao/{$t}")->assertOk();
    $doc = json_encode(app(ImplantacaoService::class)->paraCliente(app(ImplantacaoService::class)->peloLink($t)), JSON_UNESCAPED_UNICODE);
    expect($doc)->not->toContain('Segredo')->not->toContain('horas')->not->toContain('responsavel')->not->toContain('valor');
    $this->post("/implantacao/{$t}/tarefas/".vdT($id, 'a')->id, ['nome' => 'Joana'])->assertNotFound();
    app(ImplantacaoService::class)->concluirTarefa(98, $id, (int) vdT($id, 'a')->id, vdGerente()->id);
    $this->post("/implantacao/{$t}/tarefas/".vdT($id, 'b')->id, ['nome' => 'Joana'])->assertSessionHasNoErrors();
    expect(vdT($id, 'b')->feita_por_nome)->toBe('Joana')->and(vdT($id, 'b')->feita_por)->toBeNull();
    DB::table('crm_recursos')->where('recurso', 'link_da_implantacao')->update(['ligado' => false]);
    $this->get("/implantacao/{$t}")->assertNotFound();
});

it('UC-VDIMP-07 · horas gastas contra as vendidas e o lucro da implantação', function () {
    vdAjuste('capacidade', ['custo_hora' => 50]);
    $id = vdImplantacao();
    DB::table('crm_implantacoes')->where('id', $id)->update(['horas_vendidas' => 10, 'valor_vendido' => 1000]);
    foreach ([90, 150] as $m) {
        $this->actingAs(vdGerente())->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'hora', 'titulo' => 'Carga', 'minutos' => $m])->assertSessionHasNoErrors();
    }
    $this->actingAs(vdGerente())->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'hora', 'titulo' => 'Carga', 'minutos' => 0])->assertSessionHasErrors('geral');
    expect(app(ImplantacaoService::class)->contaDeHoras(98, $id))->toBe(['vendidas' => 10.0, 'gastas' => 4.0, 'valor_vendido' => 1000.0, 'custo_da_hora' => 50.0, 'custo' => 200.0, 'lucro' => 800.0]);
});

it('UC-VDIMP-08 · treinamento por função com quem participou', function () {
    $id = vdImplantacao();
    $g = $this->actingAs(vdGerente());
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'treino', 'titulo' => 'Caixa', 'data' => '2027-01-12', 'dados' => ['funcao' => 'Caixa']])->assertSessionHasNoErrors();
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'treino', 'titulo' => 'Estoque', 'data' => '2027-02-20', 'dados' => ['funcao' => 'Estoque']])->assertSessionHasNoErrors();
    // O que falta vem pela data mais próxima, não pela mais distante.
    expect(collect(vdProp(vdGerente(), "/crm/implantacoes/{$id}", 'Crm/Implantacoes/Ficha', 'registros'))->where('tipo', 'treino')->pluck('titulo')->all())->toBe(['Caixa', 'Estoque']);
    $r = (int) DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('titulo', 'Caixa')->value('id');
    $g->post("/crm/implantacoes/{$id}/registros/{$r}", ['texto' => 'Foi bem'])->assertSessionHasErrors('geral');
    $g->post("/crm/implantacoes/{$id}/registros/{$r}", ['texto' => 'Foi bem', 'dados' => ['participantes' => ['Joana', 'Caio']]])->assertSessionHasNoErrors();
    $x = DB::table('crm_implantacao_registros')->where('id', $r)->first();
    expect(json_decode($x->dados, true))->toEqual(['funcao' => 'Caixa', 'participantes' => ['Joana', 'Caio']])->and($x->feito_em)->not->toBeNull();
    vdAjuste('trilhas', ['trilhas' => [['funcao' => 'Caixa', 'aulas' => [['titulo' => 'Abrir o caixa', 'ajuda' => 'https://exemplo.local/aula']]]]]);
    expect(fn () => vdAjuste('trilhas', ['trilhas' => [['funcao' => 'Caixa', 'aulas' => [['titulo' => 'x', 'ajuda' => 'javascript:alert(1)']]]]]))->toThrow(DomainException::class);
});

it('UC-VDIMP-09 · risco tem dono e prazo, e risco aberto segura o encerramento', function () {
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]);
    $u = vdGerente();
    $g = $this->actingAs($u);
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'risco', 'titulo' => 'Certificado vencido'])->assertSessionHasErrors('geral');
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'risco', 'titulo' => 'Certificado vencido', 'data' => '2027-01-10', 'responsavel_id' => $u->id])->assertSessionHasNoErrors();
    vdAcao($id, ['acao' => 'encerrar', 'quem' => 'Joana Lima'])->assertSessionHasErrors(['geral' => 'Faltam 4 tarefa(s).']);
    DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->update(['feita_em' => now()]);
    vdAcao($id, ['acao' => 'encerrar', 'quem' => 'Joana Lima'])->assertSessionHasErrors(['geral' => 'Há 1 risco(s) em aberto.']);
    DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'risco')->update(['feito_em' => now()]);
    vdAcao($id, ['acao' => 'encerrar', 'quem' => 'Joana Lima'])->assertSessionHasNoErrors();
    $i = DB::table('crm_implantacoes')->where('id', $id)->first();
    expect($i->situacao)->toBe('concluida')->and($i->aceita_por)->toBe('Joana Lima');
    vdAcao($id, ['acao' => 'cancelar', 'motivo' => 'engano'])->assertSessionHasErrors('geral');
});

it('UC-VDIMP-10 · aceite por fase guarda quem aprovou, só com a fase pronta, e uma vez', function () {
    $id = vdImplantacao(['modelo_id' => vdModeloCurto()]);
    vdAcao($id, ['acao' => 'aceitar_fase', 'fase' => 'Um', 'quem' => 'Joana Lima'])->assertSessionHasErrors('geral');
    DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->where('fase', 'Um')->update(['feita_em' => now()]);
    foreach ([1, 2] as $x) {
        vdAcao($id, ['acao' => 'aceitar_fase', 'fase' => 'Um', 'quem' => 'Joana Lima'])->assertSessionHasNoErrors();
    }
    $a = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'aceite')->get();
    expect($a)->toHaveCount(1)->and(json_decode($a[0]->dados, true)['quem'])->toBe('Joana Lima');
});

it('UC-VDIMP-11 · mês cheio avisa antes de aceitar mais uma implantação', function () {
    vdAjuste('capacidade', ['por_mes' => 1]);
    vdImplantacao(['inicio' => '2027-03-02']);
    $d = ['contact_id' => vdContato(), 'titulo' => 'Mais uma', 'ramo' => 'geral', 'inicio' => '2027-03-20', 'responsavel_id' => vdGerente()->id];
    $this->actingAs(vdGerente())->post('/crm/implantacoes', $d)->assertSessionHasErrors('capacidade');
    $this->actingAs(vdGerente())->post('/crm/implantacoes', ['inicio' => '2027-04-05'] + $d)->assertSessionHasNoErrors();
    $this->actingAs(vdGerente())->post('/crm/implantacoes', $d + ['acima_da_capacidade' => true])->assertSessionHasNoErrors();
    expect(app(ImplantacaoService::class)->capacidade(98, Carbon::parse('2027-03-01')))->toBe(['limite' => 1, 'no_mes' => 2, 'cabem' => 0]);
});

it('UC-VDIMP-12 · rede: um projeto com várias empresas', function () {
    $rede = vdImplantacao(['titulo' => 'Rede']);
    $loja = vdImplantacao(['titulo' => 'Loja 1', 'rede_de_id' => $rede]);
    vdImplantacao(['titulo' => 'Loja 2', 'rede_de_id' => $rede]);
    $this->actingAs(vdGerente())->get("/crm/implantacoes/{$rede}")->assertOk()->assertInertia(fn ($p) => $p->component('Crm/Implantacoes/Ficha', false)->has('rede', 2));
    $this->actingAs(vdGerente())->get("/crm/implantacoes/{$loja}")->assertInertia(fn ($p) => $p->has('rede', 2));
    expect(fn () => vdImplantacao(['rede_de_id' => $loja]))->toThrow(DomainException::class);
});

it('UC-VDIMP-13 · quem só vê não mexe, e implantação de outra empresa dá 404 em tudo [T0]', function () {
    $id = vdImplantacao([], 99);
    vdLigar(['implantacao', 'link_da_implantacao']);
    $u = vdGerente();
    $this->actingAs($u)->get("/crm/implantacoes/{$id}")->assertNotFound();
    foreach (['pausar', 'retomar', 'inicio', 'encerrar', 'cancelar', 'aceitar_fase'] as $a) {
        vdAcao($id, ['acao' => $a, 'de' => 'cliente', 'motivo' => 'teste', 'quem' => 'Joana', 'fase' => 'Preparar'])->assertNotFound();
    }
    $this->actingAs($u)->postJson("/crm/implantacoes/{$id}/link")->assertNotFound();
    $this->actingAs($u)->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'nota', 'titulo' => 'x'])->assertNotFound();
    $this->actingAs($u)->post("/crm/implantacoes/{$id}/tarefas/".DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->value('id'), ['feita' => true])->assertNotFound();
    $meu = vdImplantacao();
    $v = vdPessoa('olha', ['crm.implantacao.ver']);
    $this->actingAs($v)->get("/crm/implantacoes/{$meu}")->assertOk();
    $this->actingAs($v)->post("/crm/implantacoes/{$meu}/acao", ['acao' => 'cancelar', 'motivo' => 'teste'])->assertForbidden();
});

it('UC-VDCLI-01 · começou a usar: contatos de 7, 30, 60 e 90 dias e reunião a cada três meses ficam marcados, sem cair no fim de semana', function () {
    vdLigar('primeiros_90_dias');
    $id = vdImplantacao();
    $this->travelTo(Carbon::parse('2027-01-08 10:00'));
    vdAcao($id, ['acao' => 'em_uso', 'data' => '2027-01-08'])->assertSessionHasNoErrors();
    vdAcao($id, ['acao' => 'em_uso', 'data' => '2027-01-08'])->assertSessionHasErrors('geral');
    $r = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->whereIn('tipo', ['contato', 'reuniao'])->orderBy('id')->get();
    expect($r->where('tipo', 'contato')->pluck('data')->all())->toBe(['2027-01-15', '2027-02-08', '2027-03-09', '2027-04-08'])->and($r->where('tipo', 'reuniao')->count())->toBe(4);
    expect($r->every(fn ($x) => ! Carbon::parse($x->data)->isWeekend()))->toBeTrue();
    $this->travelTo(Carbon::parse('2027-01-20 10:00'));
    expect(collect(vdProp(vdGerente(), '/crm/implantacoes', 'Crm/Implantacoes/Index', 'contatos_do_dia'))->pluck('atrasado', 'titulo')->all())->toBe(['Contato de 7 dias' => true]);
});

it('UC-VDCLI-02 · satisfação de 0 a 10 com comentário', function () {
    $id = vdImplantacao();
    $g = $this->actingAs(vdGerente());
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'satisfacao', 'titulo' => 'Pesquisa', 'nota' => 11])->assertSessionHasErrors('geral');
    $g->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'satisfacao', 'titulo' => 'Pesquisa', 'nota' => 9, 'texto' => 'Rápido'])->assertSessionHasNoErrors();
    $r = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'satisfacao')->first();
    expect((int) $r->nota)->toBe(9)->and($r->texto)->toBe('Rápido');
});

it('UC-VDCLI-03 · dias úteis', function () {
    expect(DiasUteis::terminaEm(Carbon::parse('2027-01-08'), 2)->toDateString())->toBe('2027-01-11')->and(DiasUteis::entre(Carbon::parse('2027-01-08'), Carbon::parse('2027-01-12')))->toBe(2)->and(DiasUteis::proximo(Carbon::parse('2027-01-09'))->toDateString())->toBe('2027-01-11');
});

it('UC-VDCLI-07 · pedido de saída guarda o motivo, o que foi oferecido e como terminou', function () {
    $id = vdImplantacao();
    $g = vdGerente();
    $this->actingAs($g)->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'retencao', 'titulo' => 'Quer sair', 'texto' => 'Achou caro. Oferecemos treino.', 'responsavel_id' => $g->id])->assertSessionHasNoErrors();
    $r = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('tipo', 'retencao')->first();
    expect($r->feito_em)->toBeNull();
    $this->actingAs($g)->post("/crm/implantacoes/{$id}/registros/{$r->id}", ['feito' => true, 'texto' => 'Aceitou o treino', 'dados' => ['decisao' => 'ficou']])->assertSessionHasNoErrors();
    $v = collect(vdPagina($g, "/crm/implantacoes/{$id}")['registros'])->firstWhere('id', $r->id);
    expect($v['feito'])->toBeTrue()->and($v['dados']['decisao'])->toBe('ficou')->and($v['texto'])->toContain('Oferecemos treino')->toContain('Aceitou');
});

it('UC-VDIMP-14 · aula gravada com perguntas comuns aparece para a equipe e para o cliente no link', function () {
    vdLigar('link_da_implantacao');
    $id = vdImplantacao();
    $g = vdGerente();
    $this->actingAs($g)->put('/crm/vendas/ajustes/valor/trilhas', ['valor' => ['trilhas' => [['funcao' => 'Caixa', 'aulas' => [['titulo' => 'Abrir o caixa', 'ajuda' => 'https://aulas.teste/caixa', 'perguntas' => [['pergunta' => 'Como estorno?', 'resposta' => 'Abra a venda.'], ['pergunta' => 'Sem resposta?', 'resposta' => ' ']]]]]]]])->assertSessionHasNoErrors();
    $aula = vdPagina($g, "/crm/implantacoes/{$id}")['trilhas'][0]['aulas'][0];
    expect($aula['ajuda'])->toBe('https://aulas.teste/caixa')->and($aula['perguntas'])->toBe([['pergunta' => 'Como estorno?', 'resposta' => 'Abra a venda.']]);
    $url = parse_url($this->actingAs($g)->postJson("/crm/implantacoes/{$id}/link")->assertOk()->json('url'), PHP_URL_PATH);
    expect(vdPagina($g, $url)['implantacao']['aulas'][0]['aulas'][0]['perguntas'][0]['resposta'])->toBe('Abra a venda.');
});

it('UC-VDIMP-15 · com o aceite, o cliente passa para o suporte com o que foi prometido e quem foi treinado; sem ninguém escolhido, fica com quem implantou', function () {
    $lia = vdPessoa('lia');
    $termina = function (array $x = []) {
        $id = vdImplantacao(['modelo_id' => vdModeloCurto(), 'prometido' => 'Etiqueta em janeiro'] + $x);
        DB::table('crm_implantacao_tarefas')->where('implantacao_id', $id)->update(['feita_em' => now()]);
        app(ImplantacaoService::class)->registrar(98, $id, 'treino', 'Caixa', ['feito' => true, 'dados' => ['participantes' => ['Joana', 'Beto']]], null);
        vdAcao($id, ['acao' => 'encerrar', 'quem' => 'Joana Lima'])->assertSessionHasNoErrors();

        return $id;
    };
    $ninguem = $termina();
    expect(DB::table('crm_implantacao_registros')->where('implantacao_id', $ninguem)->where('tipo', 'contato')->where('titulo', 'like', 'Suporte%')->count())->toBe(0);
    $this->actingAs(vdGerente())->put('/crm/vendas/ajustes/valor/capacidade', ['valor' => ['por_mes' => 0, 'custo_hora' => 0, 'suporte_id' => vdPessoa('bia', [], 99)->id]])->assertSessionHasErrors('geral');
    vdAjuste('capacidade', ['suporte_id' => $lia->id]);
    $id = $termina();
    $r = DB::table('crm_implantacao_registros')->where('implantacao_id', $id)->where('titulo', 'like', 'Suporte%')->get();
    expect($r)->toHaveCount(1)->and((int) $r[0]->responsavel_id)->toBe((int) $lia->id)->and($r[0]->feito_em)->toBeNull()->and($r[0]->texto)->toContain('Etiqueta em janeiro')->toContain('Joana, Beto')
        ->and((int) DB::table('crm_implantacoes')->where('id', $id)->value('responsavel_id'))->toBe((int) $lia->id);
});
