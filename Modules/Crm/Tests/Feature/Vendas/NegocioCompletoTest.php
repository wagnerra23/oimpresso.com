<?php
// @covers-us US-CRM-099
// @covers-us US-CRM-100
// @covers-us US-CRM-101
// @covers-us US-CRM-102
// @covers-us US-CRM-108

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

it('UC-VDAJU-01 · tudo nasce desligado: página do negócio, funil próprio, proposta, implantação e migração respondem 404', function () {
    $g = vdGerente();
    $n = vdNegocio($g);
    foreach (["/crm/negocios/{$n}", "/crm/negocios/{$n}/proposta", '/crm/vendas', '/crm/implantacoes', '/crm/migracao', '/crm/funil/exportar'] as $url) {
        $this->actingAs($g)->get($url)->assertNotFound();
    }
    $this->actingAs($g)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'proposta'])->assertNotFound();
    expect(vdD($n)->stage)->toBe('lead');
});

it('UC-VDAJU-02 · só quem gerencia vendas liga função, e ela vale só para a empresa dela', function () {
    $v = vdPessoa('ana');
    $this->actingAs($v)->post('/crm/vendas/ajustes/funcao', ['recurso' => 'negocio_completo', 'ligado' => true])->assertForbidden();
    $this->actingAs($v)->get('/crm/vendas/ajustes')->assertForbidden();
    $this->actingAs(vdGerente())->post('/crm/vendas/ajustes/funcao', ['recurso' => 'negocio_completo', 'ligado' => true])->assertRedirect();
    expect(DB::table('crm_recursos')->where('recurso', 'negocio_completo')->where('ligado', true)->whereIn('business_id', [98, 99])->pluck('business_id')->all())->toBe([98]);
    $this->actingAs(vdGerente())->get('/crm/vendas/ajustes')->assertOk();
});

it('UC-VDNEG-01 · corrige valor, previsão, título e responsável, e a história guarda antes e depois', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $outro = vdPessoa('beto');
    $n = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_estimado' => 250.5, 'titulo' => 'Sistema novo', 'data_fechamento_prevista' => '2027-02-10', 'owner_user_id' => $outro->id])->assertSessionHasNoErrors();
    $d = vdD($n);
    expect((float) $d->valor_estimado)->toBe(250.5)->and($d->titulo)->toBe('Sistema novo')->and((int) $d->owner_user_id)->toBe($outro->id)->and($d->data_fechamento_prevista)->toStartWith('2027-02-10');
    $h = collect(vdProp($u, "/crm/negocios/{$n}", 'Crm/Negocio/Index', 'historia'))->firstWhere('tipo', 'edicao');
    expect($h['dados']['antes']['valor_estimado'])->toEqual(100)->and($h['dados']['depois']['valor_estimado'])->toEqual(250.5)->and($h['quem'])->toBe('Ana');
});

it('UC-VDNEG-02 · duas pessoas editando: a segunda não apaga a primeira', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_estimado' => 200])->assertSessionHasNoErrors();
    $this->actingAs(vdPessoa('beto'))->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_estimado' => 300])->assertSessionHasErrors('geral');
    expect((float) vdD($n)->valor_estimado)->toBe(200.0);
});

it('UC-VDNEG-03 · perder exige motivo, pela página e pelo quadro; "outro" exige explicar', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/funil/{$n}/etapa", ['etapa' => 'perdido'])->assertSessionHasErrors('etapa');
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'perdido', 'motivo' => 'outro'])->assertSessionHasErrors('geral');
    expect(vdD($n)->stage)->toBe('lead');
    $this->actingAs($u)->patch("/crm/funil/{$n}/etapa", ['etapa' => 'perdido', 'motivo' => 'preco', 'razao' => 'Achou caro'])->assertSessionHasNoErrors();
    expect(vdD($n)->stage)->toBe('perdido')->and(vdD($n)->motivo_perda)->toBe('preco')->and(vdD($n)->fechado_em)->not->toBeNull();
});

it('UC-VDNEG-04 · reabrir pede motivo, volta para uma etapa aberta e fica na história', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u, ['stage' => 'perdido', 'motivo_perda' => 'preco']);
    $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'ganho', 'motivo' => 'Engano'])->assertSessionHasErrors('geral');
    $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'negociacao', 'motivo' => 'Voltou a falar'])->assertSessionHasNoErrors();
    expect(vdD($n)->stage)->toBe('negociacao')->and(vdD($n)->motivo_perda)->toBeNull();
    expect(collect(vdProp($u, "/crm/negocios/{$n}", 'Crm/Negocio/Index', 'historia'))->firstWhere('tipo', 'reaberto')['texto'])->toContain('Voltou a falar');
});

it('UC-VDNEG-05 · tarefa no negócio: hoje e atrasadas aparecem, fazer duas vezes grava uma, e o primeiro retorno fica marcado', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'ligacao', 'titulo' => 'Ligar para a dona', 'vence_em' => now()->subDay()->toDateTimeString()])->assertSessionHasNoErrors();
    $this->actingAs($u)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'reuniao', 'titulo' => 'Reunião na semana que vem', 'vence_em' => now()->addWeek()->toDateTimeString()]);
    $t = vdProp($u, '/crm/vendas', 'Crm/Vendas/Index', 'hoje')['tarefas'];
    expect(array_column($t, 'titulo'))->toBe(['Ligar para a dona'])->and($t[0]['atrasada'])->toBeTrue();
    foreach ([1, 2] as $x) {
        $this->actingAs($u)->patch("/crm/negocios/{$n}/tarefas/{$t[0]['id']}", ['feita' => true, 'resultado' => 'Quer ver na quinta'])->assertSessionHasNoErrors();
    }
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('tipo', 'tarefa')->count())->toBe(1)->and(vdD($n)->primeiro_retorno_em)->not->toBeNull();
});

it('UC-VDNEG-06 · parado além do prazo da etapa e negócio sem próxima tarefa aparecem em destaque', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $parado = vdNegocio($u, ['titulo' => 'Parado', 'stage' => 'proposta', 'etapa_desde' => now()->subDays(20)]);
    $emDia = vdNegocio($u, ['titulo' => 'Em dia', 'stage' => 'proposta', 'etapa_desde' => now()]);
    DB::table('crm_negocio_tarefas')->insert(['business_id' => 98, 'deal_id' => $emDia, 'titulo' => 'x', 'vence_em' => now()->addDay(), 'responsavel_id' => $u->id]);
    $semTarefa = vdNegocio($u, ['titulo' => 'Sem tarefa', 'stage' => 'proposta', 'etapa_desde' => now()]);
    $p = collect(vdProp($u, '/crm/vendas', 'Crm/Vendas/Index', 'hoje')['parados'])->keyBy('id');
    expect($p[$parado]['parado'])->toBeTrue()->and($p[$semTarefa]['parado'])->toBeFalse()->and($p[$semTarefa]['sem_tarefa'])->toBeTrue()->and($p->has($emDia))->toBeFalse()->and($p[$parado]['sugestao'])->not->toBe('');
    $quadro = collect(vdProp($u, '/crm/funil', 'Crm/Funil/Index', 'negocios'))->keyBy('id');
    expect($quadro[$parado]['parado'])->toBeTrue()->and($quadro[$emDia]['parado'])->toBeFalse();
});

it('UC-VDNEG-07 · pessoas da negociação com papel de quem decide e quem usa', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->put("/crm/negocios/{$n}/pessoas", ['versao' => (int) vdD($n)->versao, 'pessoas' => [['nome' => 'Rosa', 'papel' => 'decide'], ['nome' => 'Caio', 'papel' => 'usa', 'email' => 'caio@teste.local']]])->assertSessionHasNoErrors();
    $this->actingAs($u)->put("/crm/negocios/{$n}/pessoas", ['versao' => (int) vdD($n)->versao, 'pessoas' => [['nome' => 'X', 'papel' => 'chefe']]])->assertSessionHasErrors();
    expect(DB::table('crm_negocio_pessoas')->where('deal_id', $n)->pluck('papel', 'nome')->all())->toBe(['Rosa' => 'decide', 'Caio' => 'usa']);
});

it('UC-VDNEG-08 · negócio de outra empresa não abre nem muda [T0]', function () {
    vdLigar('negocio_completo');
    vdLigar('negocio_completo', 99);
    $n = vdNegocio(vdPessoa('eva', biz: 99), [], 99);
    $u = vdGerente();
    $this->actingAs($u)->get("/crm/negocios/{$n}")->assertNotFound();
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_estimado' => 1])->assertNotFound();
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'proposta'])->assertNotFound();
    $this->actingAs($u)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'ligacao', 'titulo' => 'x', 'vence_em' => now()])->assertNotFound();
    $meu = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/negocios/{$meu}", ['versao' => 0, 'contact_id' => vdContato([], 99)])->assertSessionHasErrors('geral');
    $this->actingAs($u)->patch("/crm/negocios/{$meu}", ['versao' => 0, 'owner_user_id' => vdPessoa('eva', biz: 99)->id])->assertSessionHasErrors('geral');
    expect((float) vdD($n)->valor_estimado)->toBe(100.0);
});

it('UC-VDAJU-03 · etapas e chance da empresa: a previsão usa a chance dela e a etapa com negócio não some', function () {
    vdLigar(['negocio_completo', 'funis_proprios']);
    $g = vdGerente();
    $this->actingAs($g)->post('/crm/vendas/ajustes/funis', ['nome' => 'Migração', 'uso' => 'migracao', 'etapas' => [['rotulo' => 'Conversa', 'chance' => 20, 'prazo_dias' => 3], ['rotulo' => 'Simulação', 'chance' => 60, 'prazo_dias' => 5]]])->assertSessionHasNoErrors();
    $f = (int) DB::table('crm_funis')->where('business_id', 98)->value('id');
    $this->actingAs($g)->post('/crm/funil', ['titulo' => 'Migrar', 'contact_id' => vdContato(), 'valor_estimado' => 1000, 'funil_id' => $f, 'data_fechamento_prevista' => today()->toDateString()])->assertSessionHasNoErrors();
    $n = (int) DB::table('crm_deals')->where('funil_id', $f)->value('id');
    expect(vdD($n)->stage)->toBe('conversa');
    $this->actingAs($g)->patch("/crm/funil/{$n}/etapa", ['etapa' => 'simulacao'])->assertSessionHasNoErrors();
    expect(vdProp($g, "/crm/funil?funil={$f}", 'Crm/Funil/Index', 'resumo')['previsao_mes'])->toEqual(600);
    expect(array_column(vdProp($g, "/crm/funil?funil={$f}", 'Crm/Funil/Index', 'negocios'), 'id'))->toBe([$n])->and(vdProp($g, '/crm/funil', 'Crm/Funil/Index', 'negocios'))->toBe([]);
    $this->actingAs($g)->post("/crm/vendas/ajustes/funis/{$f}", ['nome' => 'Migração', 'uso' => 'migracao', 'etapas' => [['id' => 'conversa', 'rotulo' => 'Conversa', 'chance' => 20]]])->assertSessionHasErrors('geral');
    $this->actingAs($g)->delete("/crm/vendas/ajustes/funis/{$f}")->assertSessionHasErrors('geral');
    $this->actingAs($g)->post('/crm/vendas/ajustes/funcao', ['recurso' => 'funis_proprios', 'ligado' => false])->assertSessionHasErrors('geral');
});

it('UC-VDAJU-04 · a etapa exige campos antes de avançar, mesmo pulando etapa', function () {
    vdLigar(['negocio_completo', 'funis_proprios']);
    $g = vdGerente();
    $f = app(\Modules\Crm\Services\Vendas\FunilDaEmpresa::class)->salvar(98, null, 'Próprio', 'venda', [['rotulo' => 'Chegou', 'chance' => 10], ['rotulo' => 'Proposta', 'chance' => 50, 'obrigatorios' => ['data_fechamento_prevista', 'pessoa_decide']], ['rotulo' => 'Acerto', 'chance' => 80]]);
    $n = vdNegocio($g, ['funil_id' => $f, 'stage' => 'chegou']);
    $this->actingAs($g)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'acerto'])->assertSessionHasErrors(['geral' => 'Antes de avançar, preencha: previsão de fechamento, quem decide.']);
    $this->actingAs($g)->patch("/crm/negocios/{$n}", ['versao' => 0, 'data_fechamento_prevista' => '2027-01-20']);
    $this->actingAs($g)->put("/crm/negocios/{$n}/pessoas", ['versao' => (int) vdD($n)->versao, 'pessoas' => [['nome' => 'Rosa', 'papel' => 'decide']]]);
    $this->actingAs($g)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'acerto'])->assertSessionHasNoErrors();
    expect(vdD($n)->stage)->toBe('acerto');
});

it('UC-VDNEG-09 · vendedor vê só os seus, gerente de equipe vê a equipe, quem gerencia vendas vê todos', function () {
    vdLigar(['negocio_completo', 'visao_por_vendedor']);
    $ana = vdPessoa('ana');
    $beto = vdPessoa('beto');
    $lia = vdPessoa('lia');
    vdAjuste('equipes', ['equipes' => [['nome' => 'Sul', 'gerente_id' => $lia->id, 'membros' => [$ana->id]]]]);
    $a = vdNegocio($ana);
    $b = vdNegocio($beto);
    $ids = fn ($u) => collect(vdProp($u, '/crm/funil', 'Crm/Funil/Index', 'negocios'))->pluck('id')->sort()->values()->all();
    expect($ids($ana))->toBe([$a])->and($ids($lia))->toBe([$a])->and($ids(vdGerente()))->toBe([$a, $b]);
    $this->actingAs($ana)->get("/crm/negocios/{$b}")->assertNotFound();
    $this->actingAs($ana)->patch("/crm/funil/{$b}/etapa", ['etapa' => 'proposta'])->assertNotFound();
    // pela coluna Número: no texto solto, "26;" também casa com o ano de "Criado em"
    $linhas = array_slice(explode("\n", trim($this->actingAs($ana)->get('/crm/funil/exportar')->assertOk()->streamedContent())), 1);
    expect(array_map(fn ($l) => (int) str_getcsv($l, ';', '"', '')[0], $linhas))->toBe([$a]);
    $this->actingAs($ana)->post('/crm/negocios/em-massa', ['ids' => [$a, $b], 'etapa' => 'proposta']);
    expect(vdD($a)->stage)->toBe('proposta')->and(vdD($b)->stage)->toBe('lead');
    $this->actingAs($ana)->patch("/crm/negocios/{$a}", ['versao' => vdD($a)->versao, 'owner_user_id' => $beto->id])->assertSessionHasErrors('geral');
});

it('UC-VDNEG-10 · passar tudo de quem saiu para outro, com as tarefas abertas; fechado não muda', function () {
    vdLigar('negocio_completo');
    $ana = vdPessoa('ana');
    $beto = vdPessoa('beto');
    $a = vdNegocio($ana);
    $g = vdNegocio($ana, ['stage' => 'ganho']);
    DB::table('crm_negocio_tarefas')->insert(['business_id' => 98, 'deal_id' => $a, 'titulo' => 'x', 'vence_em' => now()->addDay(), 'responsavel_id' => $ana->id]);
    $this->actingAs($ana)->post('/crm/negocios/transferir', ['de' => $ana->id, 'para' => $beto->id])->assertForbidden();
    $this->actingAs(vdGerente())->post('/crm/negocios/transferir', ['de' => $ana->id, 'para' => $beto->id])->assertSessionHas('success', '1 negócio passou para o novo responsável.');
    expect((int) vdD($a)->owner_user_id)->toBe($beto->id)->and((int) vdD($g)->owner_user_id)->toBe($ana->id)->and((int) DB::table('crm_negocio_tarefas')->where('deal_id', $a)->value('responsavel_id'))->toBe($beto->id);
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $a)->where('tipo', 'responsavel')->count())->toBe(1);
});

it('UC-VDNEG-11 · mudança em massa passa pelas mesmas regras e diz quem ficou', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    [$a, $b] = [vdNegocio($u), vdNegocio($u, ['stage' => 'ganho'])];
    $this->actingAs($u)->post('/crm/negocios/em-massa', ['ids' => [$a, $b], 'etapa' => 'negociacao'])->assertSessionHasErrors('geral');
    expect(vdD($a)->stage)->toBe('negociacao')->and(vdD($b)->stage)->toBe('ganho');
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $a)->where('tipo', 'etapa')->count())->toBe(1);
});

it('UC-VDNEG-12 · exporta o funil em planilha, com acento, e texto perigoso não vira fórmula', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    vdNegocio($u, ['titulo' => '=2+2', 'valor_estimado' => 1234.5]);
    vdNegocio(vdPessoa('eva', biz: 99), ['titulo' => 'Da vizinha'], 99);
    $csv = $this->actingAs($u)->get('/crm/funil/exportar')->assertOk()->streamedContent();
    expect($csv)->toContain('Previsão')->toContain("'=2+2")->toContain('1234,50')->not->toContain('Da vizinha');
});

it('UC-VDNEG-21 · a planilha traz os mesmos negócios que o quadro com a busca e o responsável da tela [T0]', function (string $filtro, array $esperados) {
    vdLigar('negocio_completo');
    [$ana, $beto] = [vdPessoa('ana'), vdPessoa('beto')];
    $n = [
        'titulo' => vdNegocio($ana, ['titulo' => 'Placa Xisto da frente']),
        'cliente' => vdNegocio($beto, ['contact_id' => vdContato(['name' => 'Xisto Lima'])]),
        'empresa' => vdNegocio($ana, ['contact_id' => vdContato(['supplier_business_name' => 'Gráfica Xisto'])]),
        'outro' => vdNegocio($ana, ['titulo' => 'Sem relação']),
    ];
    vdNegocio(vdPessoa('eva', biz: 99), ['titulo' => 'Xisto da vizinha'], 99);
    $filtro = str_replace('{ana}', (string) $ana->id, $filtro);
    $quadro = array_column(vdProp($ana, "/crm/funil?{$filtro}", 'Crm/Funil/Index', 'negocios'), 'id');
    $linhas = array_slice(explode("\n", trim($this->actingAs($ana)->get("/crm/funil/exportar?{$filtro}")->assertOk()->streamedContent())), 1);
    $planilha = array_map(fn ($l) => (int) str_getcsv($l, ';', '"', '')[0], $linhas);
    expect($planilha)->toEqualCanonicalizing(array_map(fn ($k) => $n[$k], $esperados))->toEqualCanonicalizing($quadro);
})->with([
    'busca' => ['q=Xisto', ['titulo', 'cliente', 'empresa']],
    'busca e responsável' => ['q=Xisto&responsavel={ana}', ['titulo', 'empresa']],
    'busca sem resultado' => ['q=NadaComEsteNome', []],
    'responsável inválido é ignorado, como na tela' => ['q=Xisto&responsavel=abc', ['titulo', 'cliente', 'empresa']],
    'sem filtro' => ['', ['titulo', 'cliente', 'empresa', 'outro']],
]);

it('UC-CRMFN-07 · com mais de 100 negócios na etapa, a soma da coluna vem do banco e bate com o topo', function () {
    $u = vdPessoa('ana');
    $c = vdContato();
    $antes = (float) DB::table('crm_deals')->where('business_id', 98)->whereNull('deleted_at')->where('stage', 'lead')->sum('valor_estimado');
    DB::table('crm_deals')->insert(array_map(fn ($i) => ['business_id' => 98, 'contact_id' => $c, 'titulo' => "N{$i}", 'stage' => 'lead', 'valor_estimado' => 10, 'owner_user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()], range(1, 510)));
    $colunas = vdProp($u, '/crm/funil', 'Crm/Funil/Index', 'colunas');
    $resumo = vdProp($u, '/crm/funil', 'Crm/Funil/Index', 'resumo');
    expect($colunas['lead']['total'])->toEqual($antes + 5100)->and($colunas['lead']['total'])->toEqual($resumo['por_etapa']['lead']['valor_total'])->and($colunas['lead']['quantos'])->toBeGreaterThanOrEqual(510);
    expect(collect(vdProp($u, '/crm/funil', 'Crm/Funil/Index', 'negocios'))->where('etapa', 'lead')->count())->toBe(100);
});

it('UC-CRMFN-08 · repetir a etapa não grava passagem falsa, e quem mudou fica gravado', function () {
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    foreach ([1, 2, 3] as $i) {
        $this->actingAs($u)->patch("/crm/funil/{$n}/etapa", ['etapa' => 'ganho']);
    }
    $t = json_decode(vdD($n)->metadata, true)['transitions'];
    expect($t)->toHaveCount(1)->and($t[0]['user_id'])->toBe($u->id);
});

it('UC-VDNEG-13 · demonstração: marca com link, guarda o que o cliente viu e já deixa o próximo passo; o segundo clique não repete', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'demonstracao', 'titulo' => 'Mostrar', 'vence_em' => '2027-01-05 10:00', 'link' => 'javascript:alert(1)'])->assertSessionHasErrors('geral');
    $this->actingAs($u)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'demonstracao', 'titulo' => 'Mostrar', 'vence_em' => '2027-01-05 10:00', 'link' => 'https://sala.teste/abc'])->assertSessionHasNoErrors();
    $t = DB::table('crm_negocio_tarefas')->where('deal_id', $n)->first();
    expect($t->link)->toBe('https://sala.teste/abc');
    foreach ([1, 2] as $i) {
        $this->actingAs($u)->patch("/crm/negocios/{$n}/tarefas/{$t->id}", ['feita' => true, 'resultado' => 'Viu: orçamento. Faltou: etiqueta', 'proxima' => ['titulo' => 'Mandar proposta', 'vence_em' => '2027-01-06 09:00']])->assertSessionHasNoErrors();
    }
    $l = DB::table('crm_negocio_tarefas')->where('deal_id', $n)->orderBy('id')->get();
    expect($l)->toHaveCount(2)->and($l[0]->resultado)->toContain('etiqueta')->and($l[1]->titulo)->toBe('Mandar proposta')->and($l[1]->feita_em)->toBeNull();
});

it('UC-VDAJU-06 · perguntas e roteiro por ramo chegam ao negócio certo, e a resposta fica guardada pela pergunta', function () {
    vdLigar('negocio_completo');
    $g = vdGerente();
    $this->actingAs($g)->put('/crm/vendas/ajustes/valor/perguntas', ['valor' => ['ramos' => [['ramo' => 'grafica', 'perguntas' => ['Quantas máquinas?', ' ', 'Usa outro sistema?']]]]])->assertSessionHasNoErrors();
    $this->actingAs($g)->put('/crm/vendas/ajustes/valor/roteiros', ['valor' => ['ramos' => [['ramo' => 'grafica', 'mostrar' => ['Orçamento'], 'nao_prometer' => ['Data de função que não existe']], ['ramo' => 'oficina', 'mostrar' => ['Ordem de serviço'], 'nao_prometer' => []]]]])->assertSessionHasNoErrors();
    $this->actingAs($g)->put('/crm/vendas/ajustes/valor/roteiros', ['valor' => ['ramos' => [['ramo' => 'inventado', 'mostrar' => ['x']]]]])->assertSessionHasErrors('geral');
    $n = vdNegocio($g, ['qualificacao' => json_encode(['ramo' => 'grafica'])]);
    $p = vdPagina($g, "/crm/negocios/{$n}");
    expect($p['roteiro']['mostrar'])->toBe(['Orçamento'])->and($p['perguntas'][0]['perguntas'])->toBe([['chave' => 'p_quantas_maquinas', 'texto' => 'Quantas máquinas?'], ['chave' => 'p_usa_outro_sistema', 'texto' => 'Usa outro sistema?']]);
    $this->actingAs($g)->patch("/crm/negocios/{$n}", ['versao' => 0, 'qualificacao' => ['ramo' => 'grafica', 'p_quantas_maquinas' => 'Quatro']])->assertSessionHasNoErrors();
    expect(vdPagina($g, "/crm/negocios/{$n}")['negocio']['qualificacao']['p_quantas_maquinas'])->toBe('Quatro');
});
