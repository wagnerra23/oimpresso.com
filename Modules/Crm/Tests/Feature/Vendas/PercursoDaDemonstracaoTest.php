<?php
// @covers-us US-CRM-100
// @covers-us US-CRM-107

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\ComoChamar;
use Modules\Crm\Services\Vendas\FechamentoService;
use Modules\Crm\Services\Vendas\HistoriaDoNegocio;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\OfertaService;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** O que o percurso das telas na empresa de demonstração mostrou de errado (2026-12-28). */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

it('UC-VDFEC-11 · proposta em aberto não deixa ganhar pelo valor confirmado, e a tela diz antes o que falta e qual contrato nasce', function () {
    vdLigar(['negocio_completo', 'fechamento']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u, ['valor_estimado' => 1099.99, 'valor_confirmado' => 1]);
    [$o] = vdPropostaEnviada($u, $n);
    $previsto = fn () => vdPagina($u, "/crm/negocios/{$n}")['ganho'];
    expect($previsto()['falta'])->toContain('ainda não aceitou a proposta 1');
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasErrors('geral');
    expect(vdD($n)->stage)->toBe('lead')->and(DB::table('crm_fechamentos')->where('deal_id', $n)->exists())->toBeFalse();
    // Desistiu da proposta: aí vale o valor confirmado, e a tela mostra que não há mensalidade.
    $this->actingAs($u)->post("/crm/ofertas/{$o}/cancelar")->assertSessionHasNoErrors();
    expect($previsto())->toEqual(['falta' => null, 'mensal' => 0, 'unico' => 1099.99, 'pela_proposta' => false]);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    expect((float) DB::table('crm_fechamentos')->where('deal_id', $n)->value('valor_unico'))->toBe(1099.99);
});

it('UC-VDFEC-12 · aceite dado fora do link: a equipe registra quem e por onde, e o contrato nasce com a mensalidade [T0]', function () {
    vdLigar(['negocio_completo', 'fechamento']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$o, $t] = vdPropostaEnviada($u, $n);
    $aceite = ['opcao' => 1, 'nome' => 'Joana Lima', 'como' => 'telefone'];
    $this->actingAs(vdPessoa('zeca', ['crm.funil.ver']))->post("/crm/ofertas/{$o}/aceite", $aceite)->assertForbidden();
    vdLigar(['proposta_com_itens'], 99);
    $this->flushSession(); // a sessão guarda a empresa de quem entrou antes
    $this->actingAs(vdPessoa('viz', ['crm.funil.ver', 'crm.funil.editar'], 99))->post("/crm/ofertas/{$o}/aceite", $aceite)->assertNotFound();
    $this->flushSession();
    $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", ['como' => 'sonho'] + $aceite)->assertSessionHasErrors('como');
    $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", ['opcao' => 3] + $aceite)->assertSessionHasErrors('geral');
    expect(DB::table('crm_ofertas')->where('id', $o)->value('situacao'))->toBe('enviada');
    $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", $aceite)->assertSessionHasNoErrors();
    $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", ['nome' => 'Outra Pessoa'] + $aceite)->assertSessionHasNoErrors(); // segundo clique
    $l = DB::table('crm_ofertas')->where('id', $o)->first();
    expect($l->situacao)->toBe('aceita')->and($l->decidida_por)->toBe('Joana Lima (por telefone, registrado por Ana)')->and($l->decidida_ip)->toBeNull()
        ->and($l->retrato_hash)->toBe(hash('sha256', $l->retrato))->and((float) vdD($n)->valor_estimado)->toBe(1099.99);
    expect(app(OfertaService::class)->paraCliente($t)['situacao'])->toBe('aceita');
    expect(DB::table('crm_negocio_eventos')->where('deal_id', $n)->where('texto', 'like', 'Proposta 1 aceita por Joana Lima (por telefone%')->where('user_id', $u->id)->count())->toBe(1);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    $c = app(FechamentoService::class)->contrato(98, $n);
    expect($c['valor_mensal'])->toBe(99.99)->and($c['valor_unico'])->toBe(1000.0)->and($c['aceito_por'])->toContain('registrado por Ana');
});

it('UC-VDFEC-13 · aceite não se registra em proposta que espera aprovação, vencida, cancelada ou de negócio fechado', function () {
    vdLigar(['negocio_completo', 'proposta_com_itens', 'aprovar_desconto']);
    vdAjuste('desconto', ['limite' => 5]);
    $u = vdPessoa('ana');
    $s = app(OfertaService::class);
    $aceite = ['opcao' => 1, 'nome' => 'Joana Lima', 'como' => 'papel'];
    $tenta = fn (int $o) => $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", $aceite);
    $comDesconto = $s->salvar(98, vdNegocio($u), null, vdProposta([], 20), (int) $u->id);
    $tenta($comDesconto)->assertSessionHasErrors('geral');
    [$vencida] = vdPropostaEnviada($u, vdNegocio($u));
    DB::table('crm_ofertas')->where('id', $vencida)->update(['valida_ate' => today()->subDay()->toDateString()]);
    $tenta($vencida)->assertSessionHasErrors('geral');
    [$cancelada] = vdPropostaEnviada($u, vdNegocio($u));
    $s->cancelar(98, $cancelada, null, (int) $u->id);
    $tenta($cancelada)->assertSessionHasErrors('geral');
    [$fechado] = vdPropostaEnviada($u, $n = vdNegocio($u));
    DB::table('crm_deals')->where('id', $n)->update(['stage' => 'perdido']);
    $tenta($fechado)->assertSessionHasErrors('geral');
    expect(DB::table('crm_ofertas')->whereIn('id', [$comDesconto, $vencida, $cancelada, $fechado])->where('situacao', 'aceita')->count())->toBe(0);
});

it('UC-VDNEG-17 · ganhar ou perder encerra o que o sistema marcou, e a tarefa que a pessoa marcou continua', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $tarefas = app(\Modules\Crm\Services\Vendas\TarefasDoNegocio::class);
    $abertas = fn (int $n) => DB::table('crm_negocio_tarefas')->where('deal_id', $n)->whereNull('feita_em')->orderBy('id')->pluck('titulo')->all();
    foreach (['perdido' => ['etapa' => 'perdido', 'motivo' => 'preco'], 'ganho' => ['etapa' => 'ganho']] as $x) {
        $n = vdNegocio($u);
        $tarefas->pelaRegra(98, $n, 'primeiro_retorno', 'retorno', 'Primeiro retorno', now()->addHour(), (int) $u->id);
        $tarefas->criar(98, $n, 'ligacao', 'Ligar em junho', now()->addMonths(6), (int) $u->id);
        $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", $x)->assertSessionHasNoErrors();
        expect($abertas($n))->toBe(['Ligar em junho'])->and(vdD($n)->primeiro_retorno_em)->toBeNull();
    }
});

it('UC-VDNEG-18 · reabrir sugere a etapa em que o negócio estava', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'qualificacao']);
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'perdido', 'motivo' => 'adiou']);
    expect(vdPagina($u, "/crm/negocios/{$n}")['veio_de'])->toBe('qualificacao');
});

it('UC-VDNEG-19 · a história escreve a resposta como a tela mostra, e não o código', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'qualificacao' => ['ramo' => 'grafica', 'porte' => 'micro', 'urgencia' => 'este_mes', 'p_maquina' => 'micro']])->assertSessionHasNoErrors();
    $m = collect(HistoriaDoNegocio::do(98, vdD($n))[0]['mudancas'])->pluck('para', 'campo')->all();
    expect($m)->toEqual(['Ramo' => 'Gráfica', 'Tamanho' => 'Até 5 pessoas', 'Quando quer' => 'Este mês', 'Maquina' => 'micro']);
});

it('UC-VDPRO-24 · a mensagem pronta não chama empresa pelo primeiro nome, e prefere quem decide', function (array $contato, string $esperado, ?string $decide = null) {
    $n = vdNegocio(vdPessoa('ana'), ['contact_id' => $c = vdContato($contato)]);
    if ($decide !== null) {
        DB::table('crm_negocio_pessoas')->insert(['business_id' => 98, 'deal_id' => $n, 'nome' => $decide, 'papel' => 'decide', 'created_at' => now(), 'updated_at' => now()]);
    }
    expect(ComoChamar::primeiroNome(98, $n, $c))->toBe($esperado)->and(ComoChamar::primeiroNome(99, $n, $c))->toBe('');
})->with([
    'gráfica' => [['name' => 'Gráfica Modelo'], ''],
    'razão social' => [['name' => 'Silva e Filhos Ltda'], ''],
    'cnpj' => [['name' => 'Silva Impressos', 'cpf_cnpj' => '11222333000181'], ''],
    'conversa sem nome' => [['name' => 'WhatsApp 48999990000'], ''],
    'pessoa' => [['name' => 'Joana Lima'], 'Joana'],
    'pessoa com a empresa ao lado' => [['name' => 'Caio Reis', 'supplier_business_name' => 'Oficina Modelo', 'cpf_cnpj' => '11222333000181'], 'Caio'],
    'quem decide' => [['name' => 'Gráfica Modelo'], 'Rita', 'Rita Souza'],
]);

it('UC-VDIMP-19 · hora trabalhada não é de amanhã, e sem o custo da hora a conta diz que não sabe', function () {
    vdLigar(['negocio_completo', 'fechamento', 'implantacao']);
    $u = vdGerente();
    $id = app(ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Sistema', 'ramo' => 'geral', 'inicio' => today()->toDateString(), 'responsavel_id' => (int) $u->id], (int) $u->id);
    $hora = fn (string $dia) => $this->actingAs($u)->post("/crm/implantacoes/{$id}/registros", ['tipo' => 'hora', 'titulo' => 'Carga', 'minutos' => 60, 'data' => $dia]);
    $hora(today()->addDay()->toDateString())->assertSessionHasErrors('geral');
    $hora(today()->toDateString())->assertSessionHasNoErrors();
    $c = app(ImplantacaoService::class)->contaDeHoras(98, $id);
    expect($c['gastas'])->toBe(1.0)->and($c['custo_da_hora'])->toBe(0.0);
});

it('UC-CRMLD-23 · com "Não repetir contato" ligado, o cadastro de cliente de qualquer tela segue a mesma regra; desligado, nada muda [T0]', function () {
    $u = vdPessoa('ana', ['customer.create', 'supplier.create']);
    $cria = fn (array $x) => $this->actingAs($u)->withSession(['user' => ['id' => $u->id, 'business_id' => 98], 'business' => \App\Business::find(98)])->postJson('/contacts', $x + ['type' => 'customer', 'contact_type_radio' => 'customer', 'first_name' => 'Cliente Novo', 'credit_limit' => '', 'opening_balance' => '0']);
    $n = fn () => DB::table('contacts')->where('business_id', 98)->count();
    vdContato(['name' => 'Da vizinha', 'email' => 'repetido@example.com'], 99);
    $antes = $n();
    $cria([])->assertOk()->assertJson(['success' => true]);
    vdLigar('contato_sem_repetir');
    $cria([])->assertStatus(422)->assertJsonPath('errors.mobile.0', 'Informe um telefone ou um e-mail.');
    $cria(['email' => 'repetido@example.com'])->assertOk()->assertJson(['success' => true]);
    $cria(['email' => 'repetido@example.com'])->assertStatus(422)->assertJsonValidationErrors('mobile');
    $cria(['type' => 'supplier', 'contact_type_radio' => 'business'])->assertOk()->assertJson(['success' => true]);
    expect($n())->toBe($antes + 3);
});

it('UC-VDAJU-07 · sem o CRM no pacote, as telas de Vendas só deixam de abrir pelo endereço com a regra da plataforma ligada', function () {
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    DB::table('subscriptions')->where('business_id', 98)->delete();
    $pacote = fn (array $modulos) => DB::table('subscriptions')->updateOrInsert(['business_id' => 98], [
        'package_id' => 1, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'package_price' => 0,
        'package_details' => json_encode(['name' => 'Plano'] + $modulos), 'created_id' => 1, 'status' => 'approved', 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    vdLigar(['negocio_completo', 'implantacao']);
    $u = vdPessoa('ana');
    $telas = ['/crm/funil', '/crm/vendas', '/crm/implantacoes', '/crm/vendas/ajustes'];
    $abertas = fn () => array_values(array_filter($telas, fn (string $t) => ! str_ends_with((string) $this->actingAs($u)->get($t)->headers->get('Location'), '/home')));

    $pacote([]);
    expect($abertas())->toBe($telas);
    app(\App\Services\Acesso\RegrasDaEmpresa::class)->salvar(98, ['conferir_modulos_do_plano' => true]);
    expect($abertas())->toBe([]);
    $this->actingAs($u)->postJson('/crm/funil', [])->assertStatus(403)->assertJson(['message' => 'Este módulo não faz parte do plano da empresa.']);
    $pacote(['crm_module' => 1]);
    expect($abertas())->toBe($telas);
});

it('UC-VDPRO-25 · com a proposta aceita, a mensagem e a sugestão combinam o começo', function () {
    vdLigar(['negocio_completo', 'fechamento']);
    $u = vdPessoa('ana');
    $n = vdNegocio($u);
    [$o] = vdPropostaEnviada($u, $n);
    DB::table('crm_deals')->where('id', $n)->update(['stage' => 'proposta', 'etapa_desde' => now()->subDays(30)]);
    $atencao = app(\Modules\Crm\Services\Vendas\AtencaoDeVendas::class);
    $ve = fn () => [$atencao->mensagem(98, DB::table('crm_deals')->where('id', $n)->first()), collect($atencao->parados(98, null))->firstWhere('id', $n)['sugestao']];
    expect($ve()[0])->toContain('Conseguiu olhar a proposta')->and($ve()[1])->toBe('Ligar e perguntar o que falta para decidir');
    $this->actingAs($u)->post("/crm/ofertas/{$o}/aceite", ['opcao' => 1, 'nome' => 'Joana Lima', 'como' => 'telefone'])->assertSessionHasNoErrors();
    expect($ve()[0])->toContain('Qual é o melhor dia para a gente começar?')->and($ve()[1])->toBe('Proposta aceita: combinar o começo e marcar como ganho');
});

it('UC-VDNEG-20 · mandar a proposta leva o negócio para Proposta, com o valor dela', function () {
    vdLigar(['negocio_completo', 'proposta_com_itens']);
    $u = vdPessoa('ana');
    $s = app(OfertaService::class);
    $manda = function (int $n) use ($s, $u): int {
        $o = $s->salvar(98, $n, null, vdProposta(), (int) $u->id);
        $this->actingAs($u)->postJson("/crm/ofertas/{$o}/link")->assertOk();

        return $o;
    };
    $n = vdNegocio($u, ['valor_estimado' => 5]);
    $o = $manda($n);
    $valor = (float) json_decode((string) DB::table('crm_ofertas')->where('id', $o)->value('opcoes'), true)[0]['valor_do_negocio'];
    expect(vdD($n)->stage)->toBe('proposta')->and((float) vdD($n)->valor_estimado)->toBe($valor)->and((bool) vdD($n)->valor_confirmado)->toBeFalse();
    // Outro link da mesma proposta não desfaz o que a pessoa mudou depois.
    DB::table('crm_deals')->where('id', $n)->update(['stage' => 'qualificacao', 'valor_estimado' => 7]);
    $this->actingAs($u)->postJson("/crm/ofertas/{$o}/link")->assertOk();
    expect(vdD($n)->stage)->toBe('qualificacao')->and((float) vdD($n)->valor_estimado)->toBe(7.0);
    // Quem já está adiante não volta, e valor confirmado à mão não muda.
    $m = vdNegocio($u, ['stage' => 'negociacao', 'valor_estimado' => 9, 'valor_confirmado' => 1]);
    $manda($m);
    expect(vdD($m)->stage)->toBe('negociacao')->and((float) vdD($m)->valor_estimado)->toBe(9.0);
});
