<?php
// @covers-us US-CRM-100
// @covers-us US-CRM-103
// @covers-us US-CRM-104
// @covers-us US-CRM-105
// @covers-us US-CRM-106
// @covers-us US-CRM-107
// @covers-us US-CRM-109
// @covers-us US-CRM-112
// @covers-us US-CRM-113

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\FechamentoService;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\ImportacaoDeLista;
use Modules\Crm\Services\Vendas\MigracaoService;
use Modules\Crm\Services\Vendas\OfertaService;
use Modules\Crm\Services\Vendas\RelatoriosDeVendas;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** O que a avaliação independente de 24/12/2026 achou: cada teste falha sem o conserto. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

function vdUm(float $preco, string $nome = 'Plano', float $desconto = 0): array
{
    return vdProposta(['opcoes' => [['itens' => [['descricao' => $nome, 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => $preco, 'desconto_pct' => $desconto]]]]]);
}

/** Manda a proposta e o cliente aceita. @return array{0: int, 1: string} */
function vdMandaEAceita(\App\User $u, int $negocio, array $dados, bool $aceita = true): array
{
    [$id, $t] = vdPropostaEnviada($u, $negocio, $dados);
    if ($aceita) {
        app(OfertaService::class)->decidir($t, true, ['opcao' => 1, 'nome' => 'Joana Lima'], '10.0.0.1', 'teste');
    }

    return [$id, $t];
}

it('UC-VDFEC-08 · duas propostas aceitas somam no negócio, no contrato e na mensalidade', function () {
    vdLigar(['negocio_completo', 'fechamento', 'mensalidade_do_contrato']);
    $u = vdGerente();
    $n = vdNegocio($u);
    vdMandaEAceita($u, $n, vdUm(100, 'Sistema'));
    vdMandaEAceita($u, $n, vdUm(50.1, 'Loja a mais'));
    expect((float) vdD($n)->valor_estimado)->toBe(150.1);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $c = app(FechamentoService::class)->contrato(98, $n);
    expect($c['valor_mensal'])->toBe(150.1)->and(array_column($c['itens'], 'descricao'))->toBe(['Sistema', 'Loja a mais']);
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => today()->addDays(9)->toDateString()])->assertSessionHasNoErrors();
    expect(json_decode(DB::table('rb_subscriptions')->where('contact_id', vdD($n)->contact_id)->value('metadata'), true)['valor'])->toBe('150.10');
});

it('UC-VDFEC-09 · cancelada a implantação ou a mensalidade, o negócio reabre; o que foi feito fica guardado', function () {
    vdLigar(['negocio_completo', 'fechamento', 'implantacao', 'mensalidade_do_contrato']);
    $u = vdGerente();
    $n = vdNegocio($u);
    vdMandaEAceita($u, $n, vdUm(100));
    $ganha = fn () => $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $reabre = fn () => $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'negociacao', 'motivo' => 'O cliente mudou']);
    $ganha();
    $i = DB::table('crm_implantacoes')->where('deal_id', $n)->value('id');
    DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i)->orderBy('id')->limit(1)->update(['feita_em' => now()]);
    $reabre()->assertSessionHasErrors('geral');
    $this->actingAs($u)->post("/crm/implantacoes/{$i}/acao", ['acao' => 'cancelar', 'motivo' => 'Desistiu'])->assertSessionHasNoErrors();
    $reabre()->assertSessionHasNoErrors();
    expect(vdD($n)->stage)->toBe('negociacao')->and(DB::table('crm_implantacoes')->where('id', $i)->value('situacao'))->toBe('cancelada')->and(DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i)->whereNotNull('feita_em')->count())->toBe(1);

    $ganha(); // agora com mensalidade
    $this->actingAs($u)->post("/crm/negocios/{$n}/mensalidade", ['primeira_cobranca' => today()->addDays(9)->toDateString()])->assertSessionHasNoErrors();
    $reabre()->assertSessionHasErrors('geral');
    DB::table('rb_subscriptions')->where('contact_id', vdD($n)->contact_id)->update(['status' => 'canceled', 'canceled_at' => '2026-12-20 10:00:00']);
    $c = app(FechamentoService::class)->contrato(98, $n);
    expect($c['mensalidade_cancelada_em'])->toBe('20/12/2026')->and($c['cobra_hoje'])->toBeNull()->and($c['mensalidade_diferente'])->toBeFalse();
    $this->actingAs($u)->patch("/crm/negocios/{$n}/mensalidade", ['valor_visto' => 100])->assertSessionHasErrors('geral');
    $reabre()->assertSessionHasNoErrors();
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('texto', 'Contrato desfeito')->count())->toBe(2);
});

it('UC-VDFEC-10 · contrato com acréscimo ou implantação concluída não se desfaz', function () {
    vdLigar(['negocio_completo', 'fechamento', 'implantacao']);
    $u = vdGerente();
    $n = vdNegocio($u, ['valor_confirmado' => 1]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $f = (int) DB::table('crm_fechamentos')->where('deal_id', $n)->value('id');
    $reabre = fn () => $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'negociacao', 'motivo' => 'Engano']);
    $outro = vdNegocio($u, ['valor_confirmado' => 1]);
    $a = DB::table('crm_fechamentos')->insertGetId(['business_id' => 98, 'deal_id' => $outro, 'contact_id' => vdD($n)->contact_id, 'aditivo_de_id' => $f, 'itens' => '[]', 'valor_mensal' => 10]);
    $reabre()->assertSessionHasErrors(['geral' => 'Este contrato tem acréscimo. Reabra o negócio do acréscimo antes.']);
    DB::table('crm_fechamentos')->where('id', $a)->delete();
    DB::table('crm_implantacoes')->where('fechamento_id', $f)->update(['situacao' => 'concluida']);
    $reabre()->assertSessionHasErrors('geral');
    expect(vdD($n)->stage)->toBe('ganho');
});

it('UC-VDPRO-17 · a prévia que o WhatsApp monta não conta como o cliente abrindo', function (string $navegador, int $conta) {
    [$id, $t] = vdPropostaEnviada($u = vdPessoa('ana'), vdNegocio($u));
    auth()->logout();
    $this->get("/proposta/{$t}", ['User-Agent' => $navegador])->assertOk();
    $o = DB::table('crm_ofertas')->where('id', $id)->first();
    expect((int) $o->aberturas)->toBe($conta)->and($o->aberta_em === null)->toBe($conta === 0);
})->with([['WhatsApp/2.24.20.89 A', 0], ['facebookexternalhit/1.1', 0], ['TelegramBot (like TwitterBot)', 0], ['', 0],
    ['Mozilla/5.0 (Linux; Android 13; CUBOT X70) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36', 1], ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1', 1]]);

it('UC-VDPRO-18 · com a tabela ligada, pedaço de unidade e nome trocado não escondem desconto', function () {
    vdLigar(['proposta_com_itens', 'tabela_de_precos']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $t = (int) DB::table('crm_tabela_precos')->insertGetId(['business_id' => 98, 'nome' => 'Item simples', 'tipo' => 'mensal', 'preco' => 10]);
    $manda = fn (array $i) => $this->actingAs($u)->post("/crm/negocios/{$n}/proposta", vdProposta(['opcoes' => [['itens' => [$i + ['tabela_id' => $t]]]]]));
    $manda(['quantidade' => 0.1])->assertSessionHasErrors('geral');
    $manda(['quantidade' => 1.5])->assertSessionHasErrors('geral');
    $manda(['quantidade' => 2, 'descricao' => 'Plano completo', 'tipo' => 'unico'])->assertSessionHasNoErrors();
    $i = DB::table('crm_oferta_itens')->where('business_id', 98)->orderByDesc('id')->first();
    expect($i->descricao)->toBe('Item simples')->and($i->tipo)->toBe('mensal')->and((float) $i->total)->toBe(20.0);
});

it('UC-VDPRO-19 · mudar o rascunho fica na história com antes e depois, e a tela antiga não grava por cima', function () {
    vdLigar(['negocio_completo', 'proposta_com_itens']);
    $ana = vdPessoa('ana');
    $n = vdNegocio($ana);
    $id = app(OfertaService::class)->salvar(98, $n, null, vdUm(100, desconto: 5), $ana->id);
    $vista = vdPagina($ana, "/crm/negocios/{$n}/proposta/{$id}")['proposta']['edicao'];
    $this->actingAs($ana)->post("/crm/negocios/{$n}/proposta/{$id}", vdUm(100, desconto: 60) + ['edicao' => $vista])->assertSessionHasNoErrors();
    $this->actingAs(vdPessoa('beto'))->post("/crm/negocios/{$n}/proposta/{$id}", vdUm(100, desconto: 5) + ['edicao' => $vista])->assertSessionHasErrors('geral');
    $this->actingAs(vdPessoa('beto'))->post("/crm/negocios/{$n}/proposta/{$id}", vdUm(100, desconto: 5))->assertSessionHasErrors('edicao');
    expect((float) DB::table('crm_ofertas')->where('id', $id)->value('desconto_pct'))->toBe(60.0);
    $e = collect(vdProp($ana, "/crm/negocios/{$n}", 'Crm/Negocio/Index', 'historia'))->first(fn ($x) => str_contains($x['texto'], 'corrigida'));
    expect(collect($e['mudancas'])->firstWhere('campo', 'Desconto'))->toBe(['campo' => 'Desconto', 'de' => '5%', 'para' => '60%'])->and($e['quem'])->toBe('Ana');
});

it('UC-VDPRO-20 · quem mudou os valores não aprova o desconto, mesmo sem ter criado a proposta', function () {
    vdLigar(['negocio_completo', 'proposta_com_itens', 'aprovar_desconto']);
    $ana = vdPessoa('ana');
    $g = vdGerente();
    $n = vdNegocio($ana);
    $id = app(OfertaService::class)->salvar(98, $n, null, vdUm(100, desconto: 5), $ana->id);
    $this->actingAs($g)->post("/crm/negocios/{$n}/proposta/{$id}", vdUm(100, desconto: 60) + ['edicao' => 0])->assertSessionHasNoErrors();
    $this->actingAs($ana)->post("/crm/negocios/{$n}/proposta/{$id}", ['titulo' => 'Só o título'] + vdUm(100, desconto: 60) + ['edicao' => 1])->assertSessionHasNoErrors();
    $this->actingAs($g)->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertSessionHasErrors('geral');
    $this->actingAs(vdPessoa('dona', ['crm.funil.ver', 'crm.vendas.gerir']))->post("/crm/ofertas/{$id}/aprovar", ['aprova' => true])->assertSessionHasNoErrors();
});

it('UC-VDPRO-21 · negócio fechado, função desligada ou proposta cancelada: o cliente não aceita mais pelo link', function () {
    vdLigar(['negocio_completo', 'proposta_com_itens']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$id, $t] = vdMandaEAceita($u, $n, vdUm(900), aceita: false);
    $aceita = fn () => $this->post("/proposta/{$t}/aceitar", ['opcao' => 1, 'nome' => 'Joana Lima', 'li' => true]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'perdido', 'motivo' => 'preco'])->assertSessionHasNoErrors();
    $aceita()->assertSessionHasErrors(['geral' => OfertaService::AVISO['encerrada']]);
    expect((float) vdD($n)->valor_estimado)->toBe(100.0)->and(app(OfertaService::class)->doNegocio(98, $n)[0]['situacao'])->toBe('encerrada')->and(app(OfertaService::class)->paraRetorno(98, null, 30))->toBe([]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/reabrir", ['etapa' => 'proposta', 'motivo' => 'Voltou a falar'])->assertSessionHasNoErrors();
    expect(app(OfertaService::class)->paraCliente($t)['situacao'])->toBe('aberta'); // reaberto, o link volta a valer

    DB::table('crm_recursos')->where('business_id', 98)->where('recurso', 'proposta_com_itens')->update(['ligado' => false]);
    $this->get("/proposta/{$t}")->assertNotFound();
    $aceita()->assertNotFound();
    vdLigar('proposta_com_itens');

    $sql = [];
    DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
    $this->actingAs($u)->post("/crm/ofertas/{$id}/cancelar", ['motivo' => 'Preço errado'])->assertSessionHasNoErrors();
    // trava o negócio antes da proposta, como o aceite: na ordem trocada, cancelar e aceitar juntos travavam os dois
    $travas = array_values(array_filter($sql, fn ($q) => str_contains($q, 'for update')));
    expect($travas[0])->toContain('`crm_deals`')->and($travas[1])->toContain('`crm_ofertas`');
    $aceita()->assertSessionHasErrors(['geral' => OfertaService::AVISO['cancelada']]);
    $this->actingAs($u)->post("/crm/ofertas/{$id}/cancelar")->assertSessionHasErrors('geral');
    expect(DB::table('crm_ofertas')->where('id', $id)->value('situacao'))->toBe('cancelada')->and(app(OfertaService::class)->paraCliente($t))->not->toHaveKey('motivo');
    $this->flushSession();
    vdLigar(['proposta_com_itens'], 99);
    $this->actingAs(vdPessoa('bia', biz: 99))->post("/crm/ofertas/{$id}/cancelar")->assertNotFound();
});

it('UC-VDPRO-22 · a resposta do cliente sempre vira tarefa do responsável, sem depender de regra automática', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    vdMandaEAceita($u, $n, vdUm(100));
    [$id, $t] = vdMandaEAceita($u, $n, vdUm(50), aceita: false);
    $this->post("/proposta/{$t}/recusar", ['motivo' => 'Ficou caro'])->assertSessionHasNoErrors();
    $tarefas = collect(vdProp($u, '/crm/vendas', 'Crm/Vendas/Index', 'hoje')['tarefas'])->where('negocio_id', $n);
    $l = $tarefas->pluck('titulo');
    expect($l)->toHaveCount(2)->and($l[0])->toContain('aceita por Joana Lima')->and($l[1])->toContain('recusada')
        ->and($tarefas->pluck('atrasada')->all())->toBe([false, false]); // acabou de chegar: não nasce atrasada
});

it('UC-VDPRO-23 · propostas ao mesmo tempo: a empresa é travada antes de escolher o número', function () {
    vdLigar('proposta_com_itens');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $sql = [];
    DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
    app(OfertaService::class)->salvar(98, $n, null, vdUm(1), $u->id);
    $onde = fn (string $a, string $b) => collect($sql)->search(fn ($s) => str_contains($s, $a) && str_contains($s, $b));
    expect($onde('from `business`', 'for update'))->toBeInt()->toBeLessThan($onde('max(`numero`)', 'crm_ofertas'));
});

it('UC-VDNEG-14 · anotação no negócio fica na história com quem escreveu; vazia é recusada e a vizinha não alcança [T0]', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->post("/crm/negocios/{$n}/anotacoes", ['texto' => "Prefere falar de tarde\nUsa planilha"])->assertSessionHasNoErrors();
    $this->actingAs($u)->post("/crm/negocios/{$n}/anotacoes", ['texto' => '  '])->assertSessionHasErrors();
    $this->actingAs(vdPessoa('leitor', ['crm.funil.ver']))->post("/crm/negocios/{$n}/anotacoes", ['texto' => 'x'])->assertForbidden();
    $h = vdProp($u, "/crm/negocios/{$n}", 'Crm/Negocio/Index', 'historia');
    expect($h[0]['tipo'])->toBe('nota')->and($h[0]['texto'])->toContain('Usa planilha')->and($h[0]['quem'])->toBe('Ana');
    $this->flushSession();
    vdLigar('negocio_completo', 99);
    $this->actingAs(vdPessoa('bia', biz: 99))->post("/crm/negocios/{$n}/anotacoes", ['texto' => 'x'])->assertNotFound();
});

it('UC-VDNEG-15 · duas pessoas mexendo nas pessoas do negócio: a tela antiga é avisada e nada some', function () {
    vdLigar('negocio_completo');
    $n = vdNegocio(vdPessoa('ana'));
    $grava = fn (string $quem, string $nome, int $versao) => $this->actingAs(vdPessoa($quem))->put("/crm/negocios/{$n}/pessoas", ['versao' => $versao, 'pessoas' => [['nome' => $nome, 'papel' => 'decide']]]);
    $grava('ana', 'Rosa', 0)->assertSessionHasNoErrors();
    $grava('beto', 'Caio', 0)->assertSessionHasErrors('geral');
    expect(DB::table('crm_negocio_pessoas')->where('deal_id', $n)->pluck('nome')->all())->toBe(['Rosa']);
    $this->actingAs(vdPessoa('beto'))->put("/crm/negocios/{$n}/pessoas", ['pessoas' => []])->assertSessionHasErrors('versao');
    $grava('beto', 'Caio', 1)->assertSessionHasNoErrors();
});

it('UC-VDNEG-16 · a história mostra antes e depois no jeito que se lê, e nome de gente de fora não aparece [T0]', function () {
    vdLigar('negocio_completo');
    [$ana, $beto] = [vdPessoa('ana'), vdPessoa('beto')];
    $n = vdNegocio($ana, ['qualificacao' => json_encode(['porte' => 'micro'])]);
    $this->actingAs($ana)->patch("/crm/negocios/{$n}", ['versao' => 0, 'valor_estimado' => 1234.5, 'owner_user_id' => $beto->id, 'data_fechamento_prevista' => '2027-01-05', 'qualificacao' => ['porte' => 'media', 'ramo' => 'grafica']])->assertSessionHasNoErrors();
    $ler = fn () => collect(vdProp($ana, "/crm/negocios/{$n}", 'Crm/Negocio/Index', 'historia'))->firstWhere('tipo', 'edicao')['mudancas'];
    $m = collect($ler())->keyBy('campo');
    expect($m['Valor'])->toMatchArray(['de' => 'R$ 100,00', 'para' => 'R$ 1.234,50'])->and($m['Responsável'])->toMatchArray(['de' => 'Ana', 'para' => 'Beto'])->and($m['Previsão']['para'])->toBe('05/01/2027')->and($m['Tamanho'])->toMatchArray(['de' => 'Até 5 pessoas', 'para' => 'De 21 a 100'])->and($m['Ramo']['de'])->toBe('vazio');
    $fora = vdPessoa('eva', biz: 99);
    DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('tipo', 'edicao')->update(['dados' => json_encode(['antes' => ['owner_user_id' => $fora->id], 'depois' => ['owner_user_id' => $ana->id]])]);
    expect($ler()[0]['de'])->toBe('pessoa de fora');
});

it('UC-VDREL-07 · quem chegou no mês passado e fechou hoje conta nos ganhos por origem e por indicação', function () {
    DB::table('crm_deals')->where('business_id', 98)->delete();
    $quem = vdContato(['name' => 'Indicador Fictício']);
    vdNegocio(vdPessoa('ana'), ['origem' => 'indicacao', 'indicado_por_id' => $quem, 'stage' => 'ganho', 'valor_estimado' => 300, 'fechado_em' => now(), 'created_at' => now()->subDays(40)]);
    vdNegocio(vdPessoa('ana'), ['origem' => 'indicacao', 'stage' => 'ganho', 'valor_estimado' => 900, 'fechado_em' => now()->subDays(35), 'created_at' => now()->subDays(40)]);
    $r = app(RelatoriosDeVendas::class)->periodo(98, now()->subDays(5), now(), null);
    expect($r['origens'])->toEqual([['origem' => 'Indicação', 'campanha' => '', 'quantos' => 0, 'ganhos' => 1, 'valor' => 300]])->and($r['indicacoes'])->toEqual([['quem' => 'Indicador Fictício', 'quantos' => 0, 'ganhos' => 1, 'valor' => 300]])->and($r['ganhos']['valor'])->toEqual(300);
});

it('UC-VDCON-12 · valor em formato americano entra certo, e o que dá para ler de dois jeitos é recusado', function (string $v, ?string $certo) {
    expect(ImportacaoDeLista::valor($v))->toBe($certo);
})->with([['1,234.56', '1234.56'], ['1.234,56', '1234.56'], ['R$ 1.234.567,8', '1234567.80'], ['1,234,567.89', '1234567.89'], ['1234.56', '1234.56'], ['0,500', '0.50'], ['1.234', '1234.00'], ['1,234', null], ['1.2,3.4', null], ['1e3', null], ['12x', null], ['1,2,3', null]]);

it('UC-VDCON-13 · listas da empresa rodam uma por vez: a mesma planilha em dois lotes não repete ninguém', function () {
    $s = app(ImportacaoDeLista::class);
    $csv = "nome;telefone\nLia Rocha;48 98888-7777\n";
    [$a, $b] = [$s->receber(98, 'contatos', 'Feira', $csv, vdPessoa('dono')->id), $s->receber(98, 'contatos', 'Feira', $csv, vdPessoa('dono')->id)];
    $sql = [];
    DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
    $s->pedaco(98, $a);
    expect($sql[0])->toContain('crm_lotes_importacao')->toContain('for update')->not->toContain('`id` = ?'); // trava todas as listas antes de procurar repetido
    $s->pedaco(98, $b);
    expect(DB::table('contacts')->where('business_id', 98)->where('mobile', '48988887777')->count())->toBe(1);
});

it('UC-CEDI-10 · a lista importada grava a sigla do estado, e pula com o motivo a linha com estado que não existe', function () {
    $s = app(ImportacaoDeLista::class);
    $lote = $s->receber(98, 'contatos', 'Feira', "nome;telefone;estado\nAna Extenso;48 98888-1111;Santa Catarina\nBia Cortada;48 98888-2222;Sa\n", vdPessoa('dono')->id);
    $s->pedaco(98, $lote);
    expect(DB::table('contacts')->where('business_id', 98)->where('name', 'Ana Extenso')->value('state'))->toBe('SC')
        ->and(DB::table('contacts')->where('business_id', 98)->where('name', 'Bia Cortada')->exists())->toBeFalse()
        ->and((string) DB::table('crm_lotes_importacao')->where('id', $lote)->value('pulados'))->toContain('Estado não reconhecido');
});

it('UC-VDCON-14 · endereço com lista no lugar de texto abre a tela em vez de dar erro', function (string $url) {
    vdLigar(['negocio_completo', 'proposta_com_itens']);
    $u = vdPessoa('ana');
    $this->actingAs($u)->get(str_replace('{n}', (string) vdNegocio($u), $url))->assertOk();
})->with(['/crm/funil?q[]=x', '/crm/funil?funil[]=1', '/crm/funil?responsavel[]=1', '/crm/funil/exportar?funil[]=1&responsavel[]=2', '/crm/negocios/{n}/proposta?de[]=1']);

it('UC-VDIMP-16 · clique duplo em Nova implantação abre a mesma; outro início é outra', function () {
    vdLigar('implantacao');
    $g = vdGerente();
    $d = ['contact_id' => vdContato(), 'titulo' => 'Loja da Rua', 'ramo' => 'geral', 'inicio' => '2027-01-04', 'responsavel_id' => $g->id];
    $s = app(ImplantacaoService::class);
    $a = $s->criar(98, $d, $g->id);
    expect($s->criar(98, $d, $g->id))->toBe($a)->and($s->criar(98, ['inicio' => '2027-02-01'] + $d, $g->id))->not->toBe($a);
    $s->cancelar(98, $a, 'Engano', $g->id);
    expect($s->criar(98, $d, $g->id))->not->toBe($a);
});

it('UC-VDIMP-17 · aceite de fase não se forja nem sobrevive a tarefa reaberta', function () {
    vdLigar('implantacao');
    $g = vdGerente();
    $s = app(ImplantacaoService::class);
    $i = $s->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => '2026-12-01', 'responsavel_id' => $g->id], $g->id);
    $t = $s->tarefas(98, $i);
    $fase = $t[0]['fase'];
    $this->actingAs($g)->post("/crm/implantacoes/{$i}/registros", ['tipo' => 'aceite', 'titulo' => $fase])->assertSessionHasErrors('tipo');
    DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i)->where('fase', $fase)->update(['feita_em' => now()]);
    $aceita = fn (string $q) => $this->actingAs($g)->post("/crm/implantacoes/{$i}/acao", ['acao' => 'aceitar_fase', 'fase' => $fase, 'quem' => $q]);
    $aceita('Joana Lima')->assertSessionHasNoErrors();
    $aceita('Joana Lima')->assertSessionHasNoErrors(); // segundo clique
    $aceita('Outra Pessoa')->assertSessionHasErrors('geral');
    $aceites = fn () => DB::table('crm_implantacao_registros')->where('implantacao_id', $i)->where('tipo', 'aceite')->pluck('texto')->all();
    expect($aceites())->toBe(['Aprovado por Joana Lima']);
    $ultima = collect($t)->where('fase', $fase)->last();
    $this->actingAs($g)->post("/crm/implantacoes/{$i}/tarefas/{$ultima['id']}", ['feita' => false])->assertSessionHasNoErrors();
    expect($aceites())->toBe([])->and(DB::table('crm_implantacao_registros')->where('implantacao_id', $i)->where('titulo', "Aceite desfeito: {$fase}")->value('texto'))->toContain('Joana Lima');
});

it('UC-VDIMP-18 · feriado cadastrado no RH da empresa não conta como dia útil', function () {
    if (! app()->bound(\App\Contracts\Rh\CalendarioDaEmpresa::class)) {
        $this->markTestSkipped('Sem o módulo de RH.');
    }
    vdLigar('implantacao');
    $g = vdGerente();
    $nova = fn (string $titulo) => DB::table('crm_implantacao_tarefas')->where('implantacao_id', app(ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => $titulo, 'ramo' => 'geral', 'inicio' => '2027-04-19', 'responsavel_id' => $g->id], $g->id))->orderBy('ordem')->first();
    $antes = $nova('Sem feriado');
    foreach ([98, 99] as $b) {
        DB::table('essentials_holidays')->insert(['business_id' => $b, 'name' => 'Feriado fictício', 'start_date' => $b === 98 ? '2027-04-19' : '2027-04-20', 'end_date' => $b === 98 ? '2027-04-19' : '2027-04-20']);
    }
    $depois = $nova('Com feriado');
    expect($depois->prazo)->toBe(\Modules\Crm\Services\Vendas\DiasUteis::proximo(\Carbon\Carbon::parse($antes->prazo)->addDay())->toDateString());
});

it('UC-VDMIG-08 · enquanto os dois rodam juntos a venda do antigo é aceita; depois do prazo ela é apontada, e antes dele não se confirma', function () {
    config(['constants.operator_business_id' => 98, 'officeimpresso.mensalidade_business_id' => 0]);
    vdLigar('fila_de_migracao');
    DB::table('transactions')->where('business_id', 99)->delete();
    $corte = today()->subDays(40);
    $id = (int) DB::table('crm_migracoes')->insertGetId(['business_id' => 98, 'empresa_id' => 99, 'situacao' => 'virada', 'virada_em' => $corte->toDateString(), 'juntos_ate' => $corte->copy()->addDays(10)->toDateString()]);
    $venda = fn (int $dias, string $ref) => DB::table('transactions')->insert(['business_id' => 99, 'type' => 'sell', 'status' => 'final', 'contact_id' => vdContato([], 99), 'ref_no' => $ref, 'transaction_date' => $corte->copy()->addDays($dias)->setTime(15, 0), 'final_total' => 50, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $s = app(MigracaoService::class);
    $venda(10, '801');
    expect($s->conferir(98, $id))->toMatchArray(['pendencias' => [], 'vindas_depois' => 0, 'vindas_juntos' => 1]);
    $venda(11, '802');
    expect($s->conferir(98, $id)['pendencias'])->toBe(['1 venda(s) do programa antigo com data de depois do prazo em que os dois rodavam juntos']);
    DB::table('transactions')->where('ref_no', '802')->where('business_id', 99)->delete();
    DB::table('crm_migracoes')->where('id', $id)->update(['juntos_ate' => today()->toDateString()]);
    expect(fn () => $s->mudar(98, $id, 'confirmada', [], 1))->toThrow(DomainException::class, 'Os dois ainda rodam juntos');
});

it('UC-CAP-10 · a empresa cria, desliga e religa o formulário do site pela tela, sem comando e sem chave no servidor', function () {
    config(['crm.captura_lead_enabled' => false]);
    $g = vdGerente();
    $corpo = ['nome' => 'Página de contato', 'owner_user_id' => $g->id, 'obrigado_url' => null, 'ativo' => true];
    $this->actingAs($g)->post('/crm/vendas/ajustes/formularios', $corpo)->assertNotFound();
    $this->actingAs($g)->post('/crm/vendas/ajustes/funcao', ['recurso' => 'formulario_do_site', 'ligado' => true])->assertSessionHasNoErrors();
    $this->actingAs(vdPessoa('ana'))->post('/crm/vendas/ajustes/formularios', $corpo)->assertForbidden();
    $this->actingAs($g)->post('/crm/vendas/ajustes/formularios', ['obrigado_url' => 'http://sem-s.teste'] + $corpo)->assertSessionHasErrors('obrigado_url');
    $this->actingAs($g)->post('/crm/vendas/ajustes/formularios', ['owner_user_id' => vdPessoa('eva', biz: 99)->id] + $corpo)->assertSessionHasErrors('geral');
    $this->actingAs($g)->post('/crm/vendas/ajustes/formularios', $corpo)->assertSessionHasNoErrors();
    $f = collect(vdPagina($g, '/crm/vendas/ajustes')['formularios'])->firstWhere('nome', 'Página de contato');
    $url = parse_url($f['endereco'], PHP_URL_PATH);
    $manda = fn (string $fone) => $this->postJson($url, ['nome' => 'Rui Visitante', 'telefone' => $fone, 'utm_source' => 'google']);
    $manda('48955554444')->assertOk();
    expect(DB::table('crm_deals')->where('business_id', 98)->orderByDesc('id')->value('utm_source'))->toBe('google');
    $this->actingAs($g)->post("/crm/vendas/ajustes/formularios/{$f['id']}", ['ativo' => false] + $corpo)->assertSessionHasNoErrors();
    $manda('48955553333')->assertNotFound();
    $this->actingAs($g)->post("/crm/vendas/ajustes/formularios/{$f['id']}", $corpo);
    DB::table('crm_recursos')->where('business_id', 98)->where('recurso', 'formulario_do_site')->update(['ligado' => false]);
    $manda('48955552222')->assertNotFound();
    $this->flushSession();
    vdLigar('formulario_do_site', 99);
    $this->actingAs(vdGerente(99))->post("/crm/vendas/ajustes/formularios/{$f['id']}", ['owner_user_id' => vdGerente(99)->id] + $corpo)->assertNotFound();
});

it('UC-VDCON-15 · a agenda apaga dado de contato parado só na empresa que ligou, sem chave no servidor', function () {
    config(['crm.retention.enabled' => false]);
    $velho = ['type' => 'lead', 'name' => 'Pessoa Antiga', 'mobile' => '48999991234', 'email' => 'antiga@teste.local', 'updated_at' => now()->subDays(800)];
    [$minha, $vizinha] = [vdContato($velho), vdContato($velho, 99)];
    $email = fn (int $id) => DB::table('contacts')->where('id', $id)->value('email');
    DB::table('contacts')->where('id', $minha)->update(['city' => 'Tubarão', 'zip_code' => '88700000', 'cep' => '88700000', 'custom_field1' => 'Pessoa Antiga gosta de café']);
    $neg = vdNegocio(vdPessoa('dono98'), ['contact_id' => $minha, 'stage' => 'perdido', 'updated_at' => now()->subDays(800)]);
    $oferta = DB::table('crm_ofertas')->insertGetId(['business_id' => 98, 'deal_id' => $neg, 'contact_id' => $minha, 'numero' => 9901, 'situacao' => 'recusada', 'titulo' => 'Para Pessoa Antiga', 'texto' => 'Olá, Pessoa Antiga', 'opcoes' => '[]', 'valida_ate' => '2025-01-01',
        'decidida_por' => 'Pessoa Antiga', 'decidida_ip' => '10.0.0.1', 'motivo' => 'Pessoa Antiga desistiu', 'retrato' => '{"cliente":"Pessoa Antiga"}', 'retrato_hash' => str_repeat('a', 64), 'created_at' => now(), 'updated_at' => now()]);
    $datas = ['created_at' => now()->subDays(800), 'updated_at' => now()->subDays(800)];
    foreach (['Ajuste de Pessoa Antiga' => null, 'Plano da tabela' => 1] as $item => $tabela) {
        DB::table('crm_oferta_itens')->insert(['business_id' => 98, 'oferta_id' => $oferta, 'opcao' => 'A', 'ordem' => 1, 'tabela_id' => $tabela, 'descricao' => $item, 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => 10, 'total' => 10] + $datas);
    }
    $retorno = fn (int $biz, int $contato) => DB::table('crm_schedules')->insertGetId(['business_id' => $biz, 'contact_id' => $contato, 'title' => 'Ligar para Pessoa Antiga', 'description' => 'RG de Pessoa Antiga', 'schedule_type' => 'call', 'allow_notification' => 0, 'notify_type' => 'hour', 'created_by' => 1, 'is_recursive' => 0] + $datas);
    [$meu, $alheio] = [$retorno(98, $minha), $retorno(99, $vizinha)];
    DB::table('crm_schedule_logs')->insert(['schedule_id' => $meu, 'log_type' => 'call', 'start_datetime' => now(), 'end_datetime' => now(), 'subject' => 'Falei com Pessoa Antiga', 'description' => 'Antiga', 'created_by' => 1] + $datas);
    DB::table('crm_call_logs')->insert(['business_id' => 98, 'contact_id' => $minha, 'mobile_number' => '48999991234', 'mobile_name' => 'Pessoa Antiga', 'created_by' => 1] + $datas);
    DB::table('crm_proposals')->insert(['business_id' => 98, 'contact_id' => $minha, 'subject' => 'Pessoa Antiga', 'body' => 'Olá, Pessoa Antiga', 'sent_by' => 1] + $datas);
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'updated', 'subject_type' => \Modules\Crm\Entities\CrmContact::class, 'subject_id' => $minha, 'properties' => '{"old":{"name":"Pessoa Antiga"}}'] + $datas);
    foreach ([[98, $minha], [99, $vizinha]] as [$b, $dono]) {
        $nota = DB::table('document_and_notes')->insertGetId(['business_id' => $b, 'notable_id' => $dono, 'notable_type' => \App\Contact::class, 'heading' => 'RG da Pessoa Antiga', 'description' => 'Antiga', 'is_private' => 0, 'created_by' => 1] + $datas);
        DB::table('media')->insert(['business_id' => $b, 'file_name' => "antiga-{$b}.pdf", 'model_type' => \App\DocumentAndNote::class, 'model_id' => $nota] + $datas);
    }
    \Illuminate\Support\Facades\File::ensureDirectoryExists(public_path('uploads/media'));
    file_put_contents(public_path('uploads/media/antiga-98.pdf'), 'x');
    $doContato = fn () => json_encode([DB::table('crm_oferta_itens')->where('oferta_id', $oferta)->get(), DB::table('crm_schedules')->where('id', $meu)->get(), DB::table('crm_schedule_logs')->where('schedule_id', $meu)->get(),
        DB::table('crm_call_logs')->where('contact_id', $minha)->get(), DB::table('crm_proposals')->where('contact_id', $minha)->get(), DB::table('activity_log')->where('subject_type', \Modules\Crm\Entities\CrmContact::class)->where('subject_id', $minha)->get(),
        DB::table('document_and_notes')->where('business_id', 98)->where('notable_id', $minha)->get(), DB::table('media')->where('business_id', 98)->where('file_name', 'antiga-98.pdf')->get()], JSON_UNESCAPED_UNICODE);
    $antes = $doContato();
    $this->artisan('crm:esquecer-contatos', ['--ligadas' => true])->assertSuccessful();
    expect($email($minha))->toBe('antiga@teste.local')->and($doContato())->toBe($antes);
    vdLigar('esquecer_contatos');
    $this->artisan('crm:esquecer-contatos', ['--ligadas' => true])->assertSuccessful();
    expect($email($minha))->toBeNull()->and($email($vizinha))->toBe('antiga@teste.local');
    $sobra = json_encode([DB::table('contacts')->find($minha), DB::table('crm_deals')->find($neg), DB::table('crm_ofertas')->find($oferta)], JSON_UNESCAPED_UNICODE).$doContato();
    expect($sobra)->toContain('Plano da tabela')->and(file_exists(public_path('uploads/media/antiga-98.pdf')))->toBeFalse()
        ->and(DB::table('crm_schedules')->where('id', $alheio)->value('title'))->toBe('Ligar para Pessoa Antiga')
        ->and(DB::table('document_and_notes')->where('business_id', 99)->where('notable_id', $vizinha)->count())->toBe(1);
    foreach (['Antiga', 'antiga', 'Tubarão', '88700000', '10.0.0.1', '48999991234'] as $dado) {
        expect($sobra)->not->toContain($dado);
    }
    // a agenda do módulo só entra em produção, com o CRM instalado
    config(['app.env' => 'live']);
    DB::table('system')->updateOrInsert(['key' => 'crm_version'], ['value' => '2.0']);
    (new \Modules\Crm\Providers\CrmServiceProvider(app()))->registerScheduleCommands();
    config(['app.env' => 'testing']);
    $agenda = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'crm:esquecer-contatos --ligadas'));
    expect($agenda?->expression)->toBe('20 3 1 * *');
});

it('UC-CRMCAM-13 · a ficha do cliente marca que ele não quer receber, e a campanha o deixa de fora', function () {
    $u = vdPessoa('ana', ['customer.update', 'customer.view']);
    $c = vdContato(['name' => 'Nina Fictícia', 'is_customer' => 1, 'email' => 'n@teste.local', 'mobile' => '48999990000']);
    $marca = fn (string $v) => $this->actingAs($u)->withSession(['user.business_id' => 98])->patchJson("/cliente/{$c}/contato", ['recebe' => $v]);
    $recebe = fn (string $tipo) => \Modules\Crm\Entities\CrmContact::withoutGlobalScopes()->where('id', $c)->aceitaMensagem($tipo)->exists();
    expect($recebe('email'))->toBeTrue();
    $marca('sem_email')->assertOk()->assertJsonPath('contact.recebe', 'sem_email');
    expect($recebe('email'))->toBeFalse()->and($recebe('sms'))->toBeTrue()->and(DB::table('contacts')->where('id', $c)->value('consent_updated_at'))->not->toBeNull();
    $linha = collect(vdProp($u, '/contacts?type=customer&q=Nina', 'Cliente/Index', 'customers')['data'] ?? [])->firstWhere('id', $c);
    expect($linha['recebe'] ?? null)->toBe('sem_email'); // é o que a ficha abre mostrando
    $marca('nada')->assertOk();
    expect($recebe('sms'))->toBeFalse();
    $marca('talvez')->assertStatus(422);
    $marca('tudo')->assertOk()->assertJsonPath('contact.recebe', 'tudo');
    $alheio = vdContato([], 99);
    $this->actingAs($u)->patchJson("/cliente/{$alheio}/contato", ['recebe' => 'nada'])->assertNotFound();
    expect(DB::table('contacts')->where('id', $alheio)->value('email_consent'))->toBeNull();
});

it('UC-PPAS-08 · quem implanta liga os primeiros passos na empresa do cliente pela ficha, e só nela', function () {
    config(['constants.operator_business_id' => 98, 'officeimpresso.mensalidade_business_id' => 0, 'feature-flags.forced_on' => '']);
    vdLigar(['implantacao', 'primeiros_90_dias']);
    $g = vdPessoa('operador', ['crm.implantacao.ver', 'crm.implantacao.editar', 'superadmin']);
    $i = app(ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => '2027-01-04', 'responsavel_id' => $g->id], $g->id);
    $liga = fn (bool $s) => $this->actingAs($g)->post("/crm/implantacoes/{$i}/acao", ['acao' => 'primeiros_passos', 'mostrar' => $s]);
    $liga(true)->assertSessionHasErrors('geral'); // ainda sem a empresa do cliente
    DB::table('crm_implantacoes')->where('id', $i)->update(['empresa_id' => 99]);
    $liga(true)->assertSessionHasNoErrors();
    $s = app(\App\Services\Dashboard\PrimeirosPassosService::class);
    expect($s->ligado(99))->toBeTrue()->and($s->ligado(98))->toBeFalse()->and(vdPagina($g, "/crm/implantacoes/{$i}")['implantacao']['primeiros_passos'])->toBeTrue();
    $this->flushSession();
    $dona = vdPessoa('dona', ['business_settings.access'], 99);
    $this->actingAs($dona)->withSession(['user.business_id' => 99])->from('/home')->post('/home/primeiros-passos', ['acao' => 'pular', 'passo' => 'venda'])->assertStatus(303);
    expect($s->ligado(99))->toBeTrue(); // escolher um passo não desliga o card
    $this->flushSession();
    $this->actingAs(vdGerente())->post("/crm/implantacoes/{$i}/acao", ['acao' => 'primeiros_passos', 'mostrar' => false])->assertForbidden();
});

it('UC-PPAS-09 · cada um dos seis passos fica feito pelo dado gravado, um de cada vez', function () {
    $s = app(\App\Services\Dashboard\PrimeirosPassosService::class);
    foreach (['transactions', 'products', 'contacts', 'nfe_certificados'] as $t) {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table($t)->where('business_id', 98)->delete();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
    }
    DB::table('users')->where('business_id', 98)->update(['deleted_at' => now()]);
    DB::table('business')->where('id', 98)->update(['tax_number_1' => null]);
    $feitos = fn () => collect($s->estado(98)['passos'])->where('status', 'feito')->pluck('chave')->all();
    expect($feitos())->toBe([]);
    DB::table('business')->where('id', 98)->update(['tax_number_1' => '00000000000191']);
    expect($feitos())->toBe(['empresa']);
    DB::table('nfe_certificados')->insert(array_intersect_key(['business_id' => 98, 'ativo' => 1, 'cnpj_titular' => '00000000000191', 'valido_de' => now(), 'valido_ate' => now()->addYear(), 'encrypted_pfx' => 'x', 'encrypted_password' => 'x', 'created_at' => now(), 'updated_at' => now()], array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('nfe_certificados'))));
    expect($feitos())->toBe(['empresa', 'fiscal']);
    DB::table('products')->insert(['business_id' => 98, 'name' => 'Produto fictício', 'type' => 'single', 'sku' => 'FIC-1', 'created_by' => 1, 'tax_type' => 'exclusive', 'barcode_type' => 'C128']);
    expect($feitos())->toBe(['empresa', 'fiscal', 'produto']);
    $c = vdContato();
    expect($feitos())->toBe(['empresa', 'fiscal', 'produto', 'cliente']);
    DB::table('transactions')->insert(['business_id' => 98, 'type' => 'sell', 'status' => 'final', 'contact_id' => $c, 'transaction_date' => now(), 'created_by' => 1]);
    expect($feitos())->toBe(['empresa', 'fiscal', 'produto', 'cliente', 'venda']);
    vdPessoa('novaum');
    vdPessoa('novadois');
    expect($feitos())->toBe(['empresa', 'fiscal', 'produto', 'cliente', 'venda', 'equipe'])->and($s->estado(98)['visivel'])->toBeFalse();
});

it('UC-SANEG-24 · o documento de quem veio do programa instalado também avisa da segunda empresa, e barra com a recusa ligada', function () {
    config(['superadmin_empresas.recusar_documento_repetido' => true]);
    DB::table('business')->where('id', 99)->update(['tax_number_1' => null, 'cnpj' => '11.222.333/0001-81']); // pii-allowlist (número fictício de teste)
    $confere = fn (string $doc) => \Illuminate\Support\Facades\Validator::make(['d' => $doc], ['d' => [new \Modules\Superadmin\Rules\CnpjSemEmpresa]]);
    expect($confere('11222333000181')->fails())->toBeTrue()->and($confere('11222333000181')->errors()->first())->toContain('nº 99')->and($confere('99.888.777/0001-66')->fails())->toBeFalse(); // pii-allowlist (número fictício de teste)
    config(['superadmin_empresas.recusar_documento_repetido' => false]);
    expect($confere('11222333000181')->fails())->toBeFalse()->and(\Modules\Superadmin\Rules\CnpjSemEmpresa::aviso('11222333000181'))->toContain('nº 99');
    config(['superadmin_empresas.recusar_documento_repetido' => true]);
    expect($confere('00.000.000/0000-00')->fails())->toBeFalse(); // valor padrão da coluna não é documento de ninguém · pii-allowlist
});

it('UC-CVHIG-06 · a demonstração da gráfica não entra em empresa protegida, nem para limpar', function () {
    config(['app.protected_business_ids' => [98]]);
    $conta = fn () => array_map(fn ($t) => DB::table($t)->where('business_id', 98)->count(), ['comvis_orcamentos', 'comvis_os', 'comvis_materiais', 'contacts']);
    $antes = $conta();
    $this->artisan('comvis:demo-seed', ['--business' => 98])->expectsOutputToContain('é protegida')->assertFailed();
    $this->artisan('comvis:demo-seed', ['--business' => 98, '--clean' => true])->assertFailed();
    expect($conta())->toBe($antes);
});
