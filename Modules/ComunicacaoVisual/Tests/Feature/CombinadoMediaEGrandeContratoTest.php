<?php
// @covers-us US-COMVIS-043
// @covers-us US-COMVIS-044
// @covers-us US-COMVIS-045
// @covers-us US-COMVIS-048
// @covers-us US-COMVIS-049

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\DadoVariavel;
use Modules\ComunicacaoVisual\Services\MudancasDaFicha;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoParaCliente;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Combinado da gráfica média e grande: quem aprova, padrão de cor, multa, entrega a outro, duas aprovações, dado
 * variável, laudo e link de andamento. Contratos: `Ordem.casos.md` UC-CVMGR-01..07 e `AndamentoPublico.casos.md`
 * UC-CVAND-01..02. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4. ⚠️ SKIP em SQLite: leia assertions.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_aprovacoes')) {
        $this->markTestSkipped('Requer MySQL com a migration da gráfica média e grande.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00');
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.material.manage'], $this->biz);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->api = fn (string $m, string $rota, array $d = [], $u = null) => $this->actingAs($u ?? $this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => ($u ?? $this->user)->id])->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->cliente = fn (int $biz) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Agência Teste', 'mobile' => '', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->orcar = function (int $biz, ?int $contato = null) {
        $o = app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30',
            'itens' => [['descricao' => 'Crachá', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 5, 'preco_unitario_m2' => 100]]], $biz), 'enviado');
        DB::table('comvis_orcamentos')->where('id', $o->id)->update(['contato_id' => $contato]);

        return $o->refresh();
    };
    $this->os = fn ($orc) => app(OrcamentoViraOs::class)->aprovar($orc->business_id, $orc->id)[0];
    $this->ficha = fn ($os, bool $valor = true) => app(MudancasDaFicha::class)->montar($this->biz->id, $os->id, $valor, true);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVMGR-01 só a pessoa autorizada pelo cliente aprova pelo link, e o nome fica guardado', function () {
    $contato = ($this->cliente)($this->biz->id);
    $deLa = ($this->cliente)($this->outra->id);
    $aceite = app(AceiteDoOrcamento::class);
    ($this->ligar)('combinado_cliente');
    ($this->api)('POST', 'combinado/autorizados', ['contato_id' => $deLa, 'nome' => 'Ana'])->assertNotFound();
    $livre = ($this->orcar)($this->biz->id, $contato);
    expect($aceite->paraCliente($aceite->gerar($this->biz->id, $livre->id)['token'])['pede_nome'])->toBeFalse();
    ($this->api)('POST', 'combinado/autorizados', ['contato_id' => $contato, 'nome' => 'José Álvarez'])->assertCreated();

    $token = $aceite->gerar($this->biz->id, $livre->id)['token'];
    expect($aceite->paraCliente($token)['pede_nome'])->toBeTrue();
    foreach ([null, 'Outra Pessoa'] as $quem) {
        expect(fn () => $aceite->decidir($token, 'aceito', quem: $quem, versao: $aceite->paraCliente($token)['versao']))->toThrow(DomainException::class, 'pessoa autorizada');
    }
    expect(DB::table('comvis_os')->where('orcamento_id', $livre->id)->exists())->toBeFalse();
    $this->post("/orcamento-cv/{$token}/aceitar", ['quem' => ' jose  alvarez ', 'versao' => $aceite->paraCliente($token)['versao']])->assertRedirect("/orcamento-cv/{$token}")->assertSessionHasNoErrors();
    expect(json_decode((string) DB::table('comvis_orcamento_aceites')->where('orcamento_id', $livre->id)->whereNotNull('decisao')->value('retrato_json'), true)['aprovado_por'])->toBe('jose  alvarez');
});

it('UC-CVMGR-02 padrão de cor do cliente aparece na OS e avisa prova que falta ou venceu', function () {
    $contato = ($this->cliente)($this->biz->id);
    ($this->ligar)('combinado_cliente');
    $p = fn (array $d) => ($this->api)('POST', 'combinado/padroes', $d + ['contato_id' => $contato]);
    $p(['nome' => 'Azul da marca'])->assertStatus(422);
    $p(['nome' => 'Azul da marca', 'referencia' => 'Pantone 286 C', 'prova_aprovada_por' => 'Ana', 'prova_aprovada_em' => '2026-10-01', 'vale_ate' => '2026-10-19'])->assertCreated();
    $p(['nome' => 'Branco', 'referencia' => 'Lona fosca'])->assertCreated();
    $p(['nome' => 'Cinza', 'referencia' => 'Cool Gray 7', 'prova_aprovada_por' => 'Ana', 'prova_aprovada_em' => '2026-10-01', 'vale_ate' => '2026-10-20'])->assertCreated();
    expect(array_column(($this->ficha)(($this->os)(($this->orcar)($this->biz->id, $contato)))['combinado']['padroes'], 'situacao', 'nome'))->toBe(['Azul da marca' => 'vencida', 'Branco' => 'sem_prova', 'Cinza' => 'ok']);
});

it('UC-CVMGR-03 [V0] multa do contrato por dia de atraso, até o teto, e só para quem vê valor', function () {
    $contato = ($this->cliente)($this->biz->id);
    ($this->ligar)('combinado_cliente', 'regras_preco');
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'multa_atraso', 'nome' => 'Multa', 'modo' => 'percentual', 'valor' => 2, 'a_partir_de' => 10])->assertStatus(422);
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'multa_atraso', 'nome' => 'Multa', 'modo' => 'percentual', 'valor' => 2, 'a_partir_de' => 10, 'contato_id' => $contato])->assertCreated();
    $os = ($this->os)(($this->orcar)($this->biz->id, $contato)); // 2 × 1 × 5 × 100 = 1.000, prazo 30/10
    $multa = function (string $dia) use ($os) {
        Carbon::setTestNow("{$dia} 08:00:00");

        return ($this->ficha)($os)['combinado']['multa'];
    };
    expect($multa('2026-10-30'))->toBeNull()
        ->and($multa('2026-11-02'))->toBe(['dias' => 3, 'valor' => 60.0, 'teto' => false])   // 3 × 2% de 1.000
        ->and($multa('2026-11-09'))->toBe(['dias' => 10, 'valor' => 100.0, 'teto' => true])   // 20% passa do teto de 10%
        ->and(($this->ficha)($os, false)['combinado']['multa'])->toBeNull()
        ->and((float) DB::table('comvis_os')->where('id', $os->id)->value('valor_total'))->toBe(1000.0); // só mostra
});

it('UC-CVMGR-04 entregar a outro e pedido de compra do cliente saem no documento e na OS', function () {
    $orc = ($this->orcar)($this->biz->id);
    $d = ['entregar_a' => 'Loja Centro', 'entregar_endereco' => 'Rua das Flores, 10', 'pedido_cliente' => 'PO-778'];
    ($this->api)('PUT', "orcamentos/{$orc->id}/combinado", $d)->assertNotFound();
    ($this->ligar)('combinado_cliente');
    ($this->api)('PUT', "orcamentos/{$orc->id}/combinado", $d)->assertOk();
    expect(array_intersect_key(OrcamentoParaCliente::montar($this->biz->id, $orc->id), $d))->toBe($d)
        ->and(view(OrcamentoParaCliente::VIEW, OrcamentoParaCliente::montar($this->biz->id, $orc->id) + ['gerado_em' => ''])->render())->toContain('PO-778', 'Loja Centro, Rua das Flores, 10')
        ->and(array_intersect_key(($this->ficha)(($this->os)($orc))['combinado'], $d))->toBe($d);
});

it('UC-CVMGR-05 [V0] orçamento grande espera duas aprovações de pessoas diferentes, para aquele total', function () {
    $orc = ($this->orcar)($this->biz->id); // 1.000
    $fin = $this->usuarioComPermissoes(['financeiro.access'], $this->biz);
    $ambos = $this->usuarioComPermissoes(['financeiro.access', 'comvis.material.manage', 'comvis.orcamento.view'], $this->biz);
    $aceite = app(AceiteDoOrcamento::class);
    ($this->ligar)('aprovacao_dupla');
    $aceite->gerar($this->biz->id, $orc->id); // sem limite definido, nada muda
    ($this->api)('PUT', 'recursos/aprovacao_dupla/ajustes', ['limite' => 1000])->assertOk();
    $aceite->gerar($this->biz->id, $orc->id); // igual ao limite passa
    ($this->api)('PUT', 'recursos/aprovacao_dupla/ajustes', ['limite' => 999.99])->assertOk();
    expect(fn () => $aceite->gerar($this->biz->id, $orc->id))->toThrow(DomainException::class, 'aprovação do comercial e do financeiro');
    expect(fn () => ($this->os)($orc))->toThrow(DomainException::class);

    ($this->api)('POST', "orcamentos/{$orc->id}/aprovacoes", ['papel' => 'financeiro'])->assertForbidden();
    ($this->api)('POST', "orcamentos/{$orc->id}/aprovacoes", ['papel' => 'comercial'], $ambos)->assertOk()->assertJson(['faltam' => ['financeiro']]);
    ($this->api)('POST', "orcamentos/{$orc->id}/aprovacoes", ['papel' => 'financeiro'], $ambos)->assertStatus(422); // a mesma pessoa
    $linha = fn ($u) => collect(($this->api)('GET', 'orcamentos', [], $u)->assertOk()->json())->firstWhere('id', $orc->id);
    $nome = trim($ambos->first_name.' '.$ambos->last_name);
    expect($linha($ambos)['aprovaram'])->toBe([['papel' => 'comercial', 'nome' => $nome, 'eu' => true]])->and($linha($this->user)['aprovaram'])->toBe([['papel' => 'comercial', 'nome' => $nome, 'eu' => false]]);
    ($this->api)('POST', "orcamentos/{$orc->id}/aprovacoes", ['papel' => 'financeiro'], $fin)->assertOk()->assertJson(['faltam' => []]);
    $aceite->gerar($this->biz->id, $orc->id);
    DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['total' => 1200]);
    expect(fn () => $aceite->gerar($this->biz->id, $orc->id))->toThrow(DomainException::class); // mudou o valor, aprova de novo
    DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['total' => 1000]);
    expect(($this->os)($orc)->id)->toBeGreaterThan(0);
});

it('UC-CVMAT-08 a função de duas aprovações avisa, antes de ligar, quando só uma pessoa pode aprovar', function () {
    $aviso = fn () => collect(app(RecursosDaGrafica::class)->paraTela($this->biz->id))->firstWhere('recurso', 'aprovacao_dupla')['aviso'];
    DB::table('users')->where('business_id', $this->biz->id)->update(['status' => 'inactive']);
    $dono = $this->usuarioComPermissoes(['financeiro.access', 'comvis.material.manage'], $this->biz);
    $this->usuarioComPermissoes(['financeiro.access'], $this->outra); // de outra empresa não conta
    expect($aviso())->toContain('só uma pessoa da empresa pode aprovar');
    $segunda = $this->usuarioComPermissoes(['financeiro.access'], $this->biz);
    expect($aviso())->toBeNull();
    DB::table('users')->where('id', $segunda->id)->update(['allow_login' => 0]);
    expect($aviso())->not->toBeNull();
});

it('UC-CVMGR-06 dado variável: acha vazio e repetido, e devolve só os que falharam', function () {
    expect(DadoVariavel::conferir("Ana\r\nBia\n\nana\nCaio\n"))->toBe(['linhas' => 5, 'vazias' => [3], 'repetidos' => [['valor' => 'Ana', 'linhas' => [1, 4]]]]);
    ($this->ligar)('dado_variavel');
    $peca = ($this->os)(($this->orcar)($this->biz->id))->itens[0]->id;
    $r = ($this->api)('POST', "pecas/{$peca}/dados-variaveis", ['texto' => "Ana\nBia\nana"]);
    expect($r->status())->toBe(422)->and($r->json('message'))->toContain('repetido nas linhas 1, 3');
    ($this->api)('POST', "pecas/{$peca}/dados-variaveis", ['texto' => "Ana\nBia\nCaio\nDora\nEva"])->assertCreated()->assertJson(['total' => 5, 'falhou' => []]);
    ($this->api)('POST', "pecas/{$peca}/dados-variaveis/marcar", ['linhas' => [2, 4], 'situacao' => 'falhou'])->assertOk()
        ->assertJson(['falhou' => [['linha' => 2, 'valor' => 'Bia'], ['linha' => 4, 'valor' => 'Dora']]]);
    ($this->api)('POST', "pecas/{$peca}/dados-variaveis/marcar", ['linhas' => [2], 'situacao' => 'reimpresso'])->assertOk()->assertJsonCount(1, 'falhou');
    ($this->api)('POST', "pecas/{$peca}/dados-variaveis/marcar", ['linhas' => [1], 'situacao' => 'reimpresso'])->assertStatus(422); // não tinha falhado
    ($this->api)('POST', 'pecas/999999999/dados-variaveis', ['texto' => 'Ana'])->assertNotFound();
});

it('UC-CVMGR-07 laudo só aprova o lote com tudo certo e sai em PDF', function () {
    $os = ($this->os)(($this->orcar)($this->biz->id));
    ($this->ligar)('laudo');
    $laudo = fn (bool $cor) => ($this->api)('POST', "os/{$os->id}/laudos", ['responsavel' => 'Rita', 'verificacoes' => [['o_que' => 'Medida', 'medido' => '2,00 × 1,00', 'ok' => true], ['o_que' => 'Cor', 'ok' => $cor]]]);
    $laudo(true)->assertStatus(422); // ainda na arte
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'finalizando']);
    $laudo(false)->assertCreated()->assertJson(['aprovado' => false]);
    $id = $laudo(true)->assertCreated()->assertJson(['aprovado' => true])->json('id');
    ($this->api)('GET', "laudos/{$id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(array_column(($this->ficha)($os)['laudos']['feitos'], 'aprovado'))->toBe([true, false])
        ->and(app(\Modules\ComunicacaoVisual\Services\LaudoDaOs::class)->paraPdf($this->outra->id, $id))->toBeNull();
});

it('UC-CVAND-01 o cliente vê a etapa pelo link, sem valor, nome nem endereço', function () {
    $contato = ($this->cliente)($this->biz->id);
    $orc = ($this->orcar)($this->biz->id, $contato);
    $os = ($this->os)($orc);
    ($this->api)('POST', "os/{$os->id}/andamento")->assertNotFound();
    ($this->ligar)('andamento_link');
    $url = ($this->api)('POST', "os/{$os->id}/andamento")->assertOk()->json('url');
    expect(($this->api)('POST', "os/{$os->id}/andamento")->json('url'))->toBe($url); // o mesmo link
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'producao']);
    auth()->logout();
    $r = $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (AssertableInertia $p) => $p->component('ComunicacaoVisual/AndamentoPublico')->where('andamento.numero', (string) $os->numero)
            ->where('andamento.passos', [['nome' => 'Arte', 'situacao' => 'feito'], ['nome' => 'Impressão', 'situacao' => 'agora'], ['nome' => 'Acabamento', 'situacao' => 'depois'], ['nome' => 'Pronto', 'situacao' => 'depois'], ['nome' => 'Entregue', 'situacao' => 'depois']]));
    $props = json_encode($r->viewData('page')['props']['andamento']);
    expect($props)->not->toContain('Agência Teste')->not->toContain('1000')->not->toContain('valor');
});

it('UC-CVAND-03 entrega em partes: o cliente vê quantas peças já saíram', function () {
    $os = ($this->os)(($this->orcar)($this->biz->id));
    ($this->ligar)('andamento_link', 'entregas');
    $path = parse_url(($this->api)('POST', "os/{$os->id}/andamento")->json('url'), PHP_URL_PATH);
    $peca = $os->itens[0];
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'entrega']);
    DB::table('comvis_os_itens')->where('id', $peca->id)->update(['quantidade' => 5]);
    $pecas = fn () => $this->get($path)->assertOk()->viewData('page')['props']['andamento']['pecas'];
    expect($pecas()[0])->toMatchArray(['quantidade' => 5, 'entregue' => 0]);
    app(\Modules\ComunicacaoVisual\Services\EntregasDaOs::class)->registrar($this->biz->id, $os->id, 'entrega', [$peca->id => 2], 'Rita', 1, null, null);
    expect($pecas()[0])->toMatchArray(['quantidade' => 5, 'entregue' => 2])->and(json_encode($pecas()))->not->toContain('Rita');
});

it('UC-CVAND-02 código errado, OS cancelada, função desligada e link velho respondem 404', function () {
    $os = ($this->os)(($this->orcar)($this->biz->id));
    ($this->ligar)('andamento_link');
    $path = parse_url(($this->api)('POST', "os/{$os->id}/andamento")->json('url'), PHP_URL_PATH);
    $this->get($path)->assertOk();
    $this->get('/andamento-cv/'.str_repeat('a', 48))->assertNotFound();
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'concluida', 'data_conclusao' => '2026-07-01']);
    $this->get($path)->assertNotFound();
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'cancelada', 'data_conclusao' => null]);
    $this->get($path)->assertNotFound();
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'arte']);
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'andamento_link', false, null);
    $this->get($path)->assertNotFound();
});
