<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\Services\Jana\RascunhosAoLado;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;
use Tests\Support\WithSeededTenant;

/**
 * O prazo de um orçamento já gravado, preenchido pela Jana (UC-JUNICA-34/35, RUNBOOK-tela-unica §8).
 *
 * A mudança é o formulário: a Jana guarda um rascunho com o prazo de antes e o novo, e
 * `/comunicacao-visual?orcamento={id}` entrega à calculadora o rascunho aberto DESTA pessoa. Nada é gravado
 * até o Salvar, que é o `PUT /comunicacao-visual/api/orcamentos/{id}` de sempre e fecha o rascunho. A regra é
 * a do Salvar: quem cria orçamento, orçamento editável e sem OS, prazo a partir de hoje.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Pacote liberado por mock do ModuleUtil; chaves da Jana ligadas por
 * stub só enquanto a tool roda. Nada envia mensagem a cliente.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_materiais') || ! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual e da Jana.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => true);
    Mail::fake();
    Notification::fake();

    $agora = Carbon::now();
    $this->operador = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $mat = (int) DB::table('comvis_materiais')->insertGetId([
        'business_id' => $this->biz->id, 'nome' => 'Lona JANA-'.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_custo_m2' => 20.00, 'preco_venda_m2' => 60.00, 'ativo' => 1, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->payload = ['data_emissao' => Carbon::today()->toDateString(), 'data_prazo' => Carbon::today()->addDays(5)->toDateString(), 'itens' => [[
        'material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 60,
    ]]];
    $this->orc = (int) cvpComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $this->payload)
        ->assertStatus(201)->json('id');
    $this->numero = (string) DB::table('comvis_orcamentos')->where('id', $this->orc)->value('numero');
});

function cvpComo($t, \App\User $user)
{
    return $t->actingAs($user)->withSession([
        'user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $user->id,
        'business.name' => $t->biz->name, 'business.currency_symbol' => 'R$',
    ]);
}

/** A Jana preenche como na conversa, com as chaves ligadas só durante a chamada. */
function cvpPreencher(int $biz, \App\User $user, string $ref, string $prazo): array
{
    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return true;
        }
    });
    try {
        return (new PreencherAoLadoTool($biz, $user->id))->preencher(PrazoDoOrcamentoAoLado::TIPO, $ref, ['prazo' => $prazo], 'cliente pediu');
    } finally {
        app()->forgetInstance(FeatureFlagService::class);
    }
}

function cvpTela($t, \App\User $user, int $orc): ?array
{
    $resposta = cvpComo($t, $user)->get('/comunicacao-visual?orcamento='.$orc);
    $resposta->assertOk();

    return $resposta->viewData('page')['props']['rascunhoPrazo'] ?? null;
}

function cvpPrazo(int $orc): ?string
{
    $v = DB::table('comvis_orcamentos')->where('id', $orc)->value('data_prazo');

    return $v ? Carbon::parse($v)->toDateString() : null;
}

it('UC-JUNICA-34 [T0] · a Jana preenche o prazo, a calculadora traz o antes → depois e só o Salvar grava', function () {
    $antes = cvpPrazo($this->orc);
    $novo = Carbon::today()->addDays(12);

    // Como a pessoa fala: minúsculo e com a data em dia/mês/ano.
    $r = cvpPreencher($this->biz->id, $this->operador, mb_strtolower($this->numero), $novo->format('d/m/Y'));

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'])->toBe(['Prazo de entrega: '.Carbon::parse($antes)->format('d/m/Y').' → '.$novo->format('d/m/Y')])
        ->and($r['registros'])->toBe([['tipo' => 'orcamento_grafica', 'id' => $this->orc]])
        ->and(cvpPrazo($this->orc))->toBe($antes);

    $tela = cvpTela($this, $this->operador, $this->orc);
    expect($tela)->toMatchArray(['id' => $r['rascunho'], 'de' => $antes, 'para' => $novo->toDateString(), 'vencido' => false]);

    // O Salvar de sempre, com o prazo da tela e o id do rascunho: grava e fecha o rascunho.
    $total = round((float) DB::table('comvis_orcamentos')->where('id', $this->orc)->value('total'), 2);
    cvpComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", [
        'data_prazo' => $novo->toDateString(), 'rascunho' => $r['rascunho'], 'total_mostrado' => $total,
    ] + $this->payload)->assertOk();

    expect(cvpPrazo($this->orc))->toBe($novo->toDateString())
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('salvo')
        ->and(cvpTela($this, $this->operador, $this->orc))->toBeNull();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-35 [T0] · só preenche o prazo que a pessoa pode mudar, na própria empresa e pela regra do Salvar', function () {
    $soVer = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);
    $amanha = Carbon::today()->addDay()->toDateString();

    // Pessoa de outra empresa não acha o orçamento desta, nem pelo número completo (o número é por empresa:
    // se a outra tiver um igual, é o dela que aparece).
    $daLa = cvpPreencher($this->outra->id, $daOutra, $this->numero, $amanha);
    expect($daLa['registros'][0]['id'] ?? null)->not->toBe($this->orc);

    expect(cvpPreencher($this->biz->id, $soVer, $this->numero, $amanha)['ok'])->toBeFalse()
        ->and(cvpPreencher($this->biz->id, $this->operador, $this->numero, Carbon::yesterday()->toDateString())['erro'])
        ->toBe('O prazo de entrega não pode ser antes de hoje.')
        ->and(cvpPreencher($this->biz->id, $this->operador, $this->numero, '31/02/2030')['ok'])->toBeFalse();

    // Orçamento que virou OS é registro: não muda mais.
    DB::table('comvis_os')->insert([
        'business_id' => $this->biz->id, 'orcamento_id' => $this->orc, 'numero' => 'OS-1997-'.substr($this->numero, -5),
        'status_etapa' => 'producao', 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(cvpPreencher($this->biz->id, $this->operador, $this->numero, $amanha)['erro'])->toContain('não pode mais ser alterado');

    expect(DB::table('jana_rascunhos')->where('business_id', $this->biz->id)->where('registro_id', $this->orc)->where('tipo', PrazoDoOrcamentoAoLado::TIPO)->count())->toBe(0);
});

it('UC-JUNICA-34 [T0] · o rascunho é só de quem pediu; e se o prazo mudou depois, a calculadora marca como vencido', function () {
    $r = cvpPreencher($this->biz->id, $this->operador, $this->numero, Carbon::today()->addDays(9)->toDateString());
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);

    expect(cvpTela($this, $colega, $this->orc))->toBeNull()
        ->and(app(RascunhosAoLado::class)->fechar($this->biz->id, $colega->id, $r['rascunho'], 'descartado'))->toBeFalse();

    DB::table('comvis_orcamentos')->where('id', $this->orc)->update(['data_prazo' => Carbon::today()->addDays(20)->toDateString()]);
    expect(cvpTela($this, $this->operador, $this->orc)['vencido'])->toBeTrue();
});

it('UC-JUNICA-37 [T0] · um colega salvou o orçamento depois que a Jana preencheu: o Salvar não sobrescreve e diz o que mudou', function () {
    $total = fn () => round((float) DB::table('comvis_orcamentos')->where('id', $this->orc)->value('total'), 2);
    $salvar = fn (\App\User $quem, int $rascunho, array $mais = []) => cvpComo($this, $quem)
        ->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", $mais + ['rascunho' => $rascunho, 'total_mostrado' => $total()] + $this->payload);
    $antes = cvpPrazo($this->orc);
    $daJana = Carbon::today()->addDays(9);
    $r = cvpPreencher($this->biz->id, $this->operador, $this->numero, $daJana->toDateString());

    // O colega muda o prazo pela calculadora, sem a Jana.
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $doColega = Carbon::today()->addDays(20);
    cvpComo($this, $colega)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", ['data_prazo' => $doColega->toDateString()] + $this->payload)->assertOk();

    // Rascunho de outra pessoa não grava; o meu, com o prazo de antes, também não, e diz o que mudou.
    $salvar($colega, $r['rascunho'], ['data_prazo' => $daJana->toDateString()])->assertStatus(409)
        ->assertJsonFragment(['message' => 'Esse rascunho da Jana não está mais aberto. Nada foi gravado; peça de novo na conversa.']);
    $recusou = $salvar($this->operador, $r['rascunho'], ['data_prazo' => $daJana->toDateString()])->assertStatus(409);
    expect($recusou->json('message'))->toBe("O orçamento {$this->numero} mudou depois que a Jana preencheu: Prazo de entrega era "
        .Carbon::parse($antes)->format('d/m/Y').' e agora é '.$doColega->format('d/m/Y').'. Nada foi gravado. '
        .'Descarte o rascunho e peça de novo na conversa, sobre o orçamento como está agora.')
        ->and($recusou->json('mudou.0.campo'))->toBe('prazo')
        ->and(cvpPrazo($this->orc))->toBe($doColega->toDateString())
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('aberto')
        ->and(cvpTela($this, $this->operador, $this->orc)['vencido'])->toBeTrue();

    // A peça que a Jana mudou foi mudada por outro: também não grava, e a peça segue como o outro deixou.
    $p = app(PrazoDoOrcamentoAoLado::class)->propor($this->operador, $this->biz->id, $this->orc, ['item_1_quantidade' => '3']);
    $rp = app(RascunhosAoLado::class)->guardar($this->biz->id, $this->operador->id, PrazoDoOrcamentoAoLado::TIPO, $this->orc, $p['campos'], 'teste');
    DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc)->update(['quantidade' => 2]);
    $peca = $salvar($this->operador, $rp, ['data_prazo' => $doColega->toDateString()])->assertStatus(409);
    expect($peca->json('mudou'))->toBe([['campo' => 'item_1_quantidade', 'rotulo' => 'Peça 1 (Banner), quantidade', 'era_rotulo' => '1', 'agora_rotulo' => '2']])
        ->and((int) DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc)->value('quantidade'))->toBe(2);

    // CONTROLE: com o orçamento como a Jana viu, o mesmo Salvar grava e fecha o rascunho.
    DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc)->update(['quantidade' => 1]);
    $salvar($this->operador, $rp, ['data_prazo' => $doColega->toDateString()])->assertOk();
    expect(DB::table('jana_rascunhos')->where('id', $rp)->value('estado'))->toBe('salvo');
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

/** Os valores gravados do orçamento, para provar que desfazer o prazo não mexe em valor. */
function cvpValores(int $orc): array
{
    return (array) DB::table('comvis_orcamentos')->where('id', $orc)
        ->first(['subtotal', 'desconto', 'extras', 'acabamentos', 'custo_instalacao', 'custo_entrega', 'total']);
}

/** Salva na calculadora o prazo que a Jana preencheu, como a tela manda. */
function cvpSalvarDaJana($t, array $rascunho, string $prazo, array $mudar = [])
{
    $total = round((float) DB::table('comvis_orcamentos')->where('id', $t->orc)->value('total'), 2);

    return cvpComo($t, $t->operador)->putJson("/comunicacao-visual/api/orcamentos/{$t->orc}", array_merge($t->payload, [
        'data_prazo' => $prazo, 'rascunho' => $rascunho['rascunho'],
    ], $mudar === [] ? ['total_mostrado' => $total] : $mudar));
}

it('UC-JUNICA-38 [T0] · salvar só o prazo da Jana oferece Desfazer, que volta só o prazo e só para quem salvou', function () {
    if (! Schema::hasColumn('jana_rascunhos', 'volta')) {
        $this->markTestSkipped('Requer a coluna volta em jana_rascunhos.');
    }
    $antes = cvpPrazo($this->orc);
    $novo = Carbon::today()->addDays(12)->toDateString();
    $r = cvpPreencher($this->biz->id, $this->operador, $this->numero, $novo);

    $salvou = cvpSalvarDaJana($this, $r, $novo)->assertOk();
    expect($salvou->json('desfazer.rascunho'))->toBe($r['rascunho'])
        ->and($salvou->json('desfazer.rotulo'))->toBe('Desfazer: o prazo volta para '.Carbon::parse($antes)->format('d/m/Y'))
        ->and(cvpPrazo($this->orc))->toBe($novo);
    $valores = cvpValores($this->orc);

    // Colega da mesma empresa não desfaz o que outra pessoa salvou; outra empresa nem acha o orçamento.
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    cvpComo($this, $colega)->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/desfazer-jana", ['rascunho' => $r['rascunho']])
        ->assertStatus(410);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);
    $this->actingAs($daOutra)->withSession(['user.business_id' => $this->outra->id, 'business.id' => $this->outra->id, 'user.id' => $daOutra->id])
        ->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/desfazer-jana", ['rascunho' => $r['rascunho']])
        ->assertNotFound();
    expect(cvpPrazo($this->orc))->toBe($novo);

    cvpComo($this, $this->operador)->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/desfazer-jana", ['rascunho' => $r['rascunho']])
        ->assertOk()
        ->assertJson(['data_prazo' => $antes, 'message' => 'Desfeito: o prazo voltou para '.Carbon::parse($antes)->format('d/m/Y').'.']);

    // Só o prazo voltou: os valores gravados são os mesmos, campo a campo.
    expect(cvpPrazo($this->orc))->toBe($antes)
        ->and(cvpValores($this->orc))->toBe($valores)
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('desfeito');
    // Uma vez só.
    cvpComo($this, $this->operador)->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/desfazer-jana", ['rascunho' => $r['rascunho']])
        ->assertStatus(410);
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-38 [T0] · sem Desfazer quando o Salvar mudou valor ou fechou o link do cliente; e não desfaz depois do tempo nem sobre prazo mudado', function () {
    if (! Schema::hasColumn('jana_rascunhos', 'volta')) {
        $this->markTestSkipped('Requer a coluna volta em jana_rascunhos.');
    }
    $desfazer = fn (array $r) => cvpComo($this, $this->operador)
        ->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/desfazer-jana", ['rascunho' => $r['rascunho']]);

    // O Salvar mudou a quantidade também: o valor mudou, voltar só o prazo não seria desfazer.
    $d1 = Carbon::today()->addDays(7)->toDateString();
    $r1 = cvpPreencher($this->biz->id, $this->operador, $this->numero, $d1);
    $itens = $this->payload['itens'];
    $itens[0]['quantidade'] = 3;
    expect(cvpSalvarDaJana($this, $r1, $d1, ['itens' => $itens])->assertOk()->json('desfazer'))->toBeNull();
    $desfazer($r1)->assertStatus(410);
    expect(cvpPrazo($this->orc))->toBe($d1);
    $this->payload['itens'] = $itens;

    // Havia um link aberto para o cliente: o Salvar fechou, e isso não volta.
    cvpComo($this, $this->operador)->postJson("/comunicacao-visual/api/orcamentos/{$this->orc}/link")->assertSuccessful();
    $d2 = Carbon::today()->addDays(8)->toDateString();
    $r2 = cvpPreencher($this->biz->id, $this->operador, $this->numero, $d2);
    expect(cvpSalvarDaJana($this, $r2, $d2)->assertOk()->json('desfazer'))->toBeNull();
    $desfazer($r2)->assertStatus(410);

    // Passou o tempo.
    $d3 = Carbon::today()->addDays(9)->toDateString();
    $r3 = cvpPreencher($this->biz->id, $this->operador, $this->numero, $d3);
    expect(cvpSalvarDaJana($this, $r3, $d3)->assertOk()->json('desfazer'))->not->toBeNull();
    Carbon::setTestNow(Carbon::now()->addMinutes(RascunhosAoLado::MINUTOS_PARA_DESFAZER + 1));
    try {
        $desfazer($r3)->assertStatus(410);
    } finally {
        Carbon::setTestNow();
    }
    expect(cvpPrazo($this->orc))->toBe($d3);

    // O prazo mudou de novo depois do Salvar: não sobrescreve.
    $d4 = Carbon::today()->addDays(10)->toDateString();
    $r4 = cvpPreencher($this->biz->id, $this->operador, $this->numero, $d4);
    expect(cvpSalvarDaJana($this, $r4, $d4)->assertOk()->json('desfazer'))->not->toBeNull();
    $outro = Carbon::today()->addDays(30)->toDateString();
    DB::table('comvis_orcamentos')->where('id', $this->orc)->update(['data_prazo' => $outro]);
    $desfazer($r4)->assertStatus(409)->assertJsonFragment(['message' => 'O prazo mudou depois que você salvou: está '.Carbon::parse($outro)->format('d/m/Y').'. Nada foi desfeito.']);
    expect(cvpPrazo($this->orc))->toBe($outro)
        ->and(DB::table('jana_rascunhos')->where('id', $r4['rascunho'])->value('estado'))->toBe('salvo');
    Mail::assertNothingSent();
});

/**
 * Chama a tela única da Jana como o painel chama (`mudou-ao-lado` e `desfazer-ao-lado`), com as chaves ligadas
 * só durante a chamada. Devolve status e corpo.
 *
 * @return array{0: int, 1: array<string, mixed>|null}
 */
function cvpConversa($t, \App\User $quem, string $metodo, int $conversa, array $dados): array
{
    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return true;
        }
    });
    $t->actingAs($quem);
    session(['user.business_id' => (int) $quem->business_id, 'business.id' => (int) $quem->business_id, 'user.id' => $quem->id]);
    $request = \Illuminate\Http\Request::create("/ia/unica/conversas/{$conversa}/x", 'POST', $dados);
    $request->setUserResolver(fn () => $quem);
    $request->setLaravelSession(app('session.store'));
    app()->instance('request', $request);
    try {
        $r = app()->call([app(\Modules\Jana\Http\Controllers\TelaUnicaController::class), $metodo], ['request' => $request, 'id' => $conversa]);

        return [$r->getStatusCode(), $r->getData(true)];
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        return [$e->getStatusCode(), null];
    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        return [404, null];
    } finally {
        app()->forgetInstance(FeatureFlagService::class);
    }
}

it('UC-JUNICA-38 [T0] · o Desfazer aparece também na conversa e volta o prazo pelo mesmo caminho, só para quem salvou', function () {
    if (! Schema::hasColumn('jana_rascunhos', 'volta') || ! Schema::hasTable('jana_conversas')) {
        $this->markTestSkipped('Requer a coluna volta em jana_rascunhos e as conversas da Jana.');
    }
    $conversaDe = fn (\App\User $u, int $biz) => \Modules\Jana\Entities\Conversa::create([
        'business_id' => $biz, 'user_id' => $u->id, 'titulo' => 'Teste', 'status' => 'ativa', 'iniciada_em' => now(),
    ])->id;
    $minha = $conversaDe($this->operador, $this->biz->id);
    $antes = cvpPrazo($this->orc);
    $antesRotulo = Carbon::parse($antes)->format('d/m/Y');
    $novo = Carbon::today()->addDays(12)->toDateString();
    $r = cvpPreencher($this->biz->id, $this->operador, $this->numero, $novo);
    cvpSalvarDaJana($this, $r, $novo)->assertOk();
    $valores = cvpValores($this->orc);
    $registro = ['tipo' => PrazoDoOrcamentoAoLado::TIPO, 'registro' => $this->orc];

    // O painel conta à conversa o que mudou: vem a linha do prazo e a oferta de Desfazer.
    [$st, $mudou] = cvpConversa($this, $this->operador, 'mudouAoLado', $minha, $registro + ['antes' => [['chave' => 'prazo', 'valor' => $antesRotulo]]]);
    expect($st)->toBe(201)
        ->and($mudou['linha'])->toContain('Prazo de entrega: '.$antesRotulo.' → '.Carbon::parse($novo)->format('d/m/Y'))
        ->and($mudou['desfazer']['rascunho'])->toBe($r['rascunho'])
        ->and($mudou['desfazer']['rotulo'])->toBe('Desfazer: o prazo volta para '.$antesRotulo);

    // Colega da mesma empresa, na conversa dele: não há o que desfazer. Outra empresa: não acha nada.
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    [$stColega] = cvpConversa($this, $colega, 'desfazerAoLado', $conversaDe($colega, $this->biz->id), $registro + ['rascunho' => $r['rascunho']]);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);
    [$stOutra] = cvpConversa($this, $daOutra, 'desfazerAoLado', $conversaDe($daOutra, $this->outra->id), $registro + ['rascunho' => $r['rascunho']]);
    // Nem pela conversa de outra pessoa.
    [$stAlheia] = cvpConversa($this, $colega, 'desfazerAoLado', $minha, $registro + ['rascunho' => $r['rascunho']]);
    expect([$stColega, $stOutra, $stAlheia])->toBe([410, 404, 404])
        ->and(cvpPrazo($this->orc))->toBe($novo);

    [$st, $desfez] = cvpConversa($this, $this->operador, 'desfazerAoLado', $minha, $registro + ['rascunho' => $r['rascunho']]);
    expect($st)->toBe(200)
        ->and($desfez['message'])->toBe('Desfeito: o prazo voltou para '.$antesRotulo.'.')
        ->and($desfez['linha'])->toContain('Prazo de entrega: '.Carbon::parse($novo)->format('d/m/Y').' → '.$antesRotulo)
        ->and(cvpPrazo($this->orc))->toBe($antes)
        ->and(cvpValores($this->orc))->toBe($valores)
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('desfeito')
        ->and(DB::table('jana_mensagens')->where('conversa_id', $minha)->where('role', 'system')->count())->toBe(2);

    // Uma vez só, e a conversa não oferece mais.
    [$stDeNovo] = cvpConversa($this, $this->operador, 'desfazerAoLado', $minha, $registro + ['rascunho' => $r['rascunho']]);
    [, $semOferta] = cvpConversa($this, $this->operador, 'mudouAoLado', $minha, $registro + ['antes' => []]);
    expect($stDeNovo)->toBe(410)->and($semOferta['desfazer'])->toBeNull();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});
