<?php

declare(strict_types=1);

use App\Services\Jana\RascunhosAoLado;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\Jana\OrcamentoNovoDaJana;
use Tests\Support\WithSeededTenant;

/**
 * O orçamento que a Jana preencheu abre na calculadora (UC-JUNICA-39, RUNBOOK-tela-unica §8).
 *
 * A mudança é o formulário: `/comunicacao-visual?rascunho={id}` entrega à calculadora o rascunho aberto DESTA
 * pessoa nesta empresa, com o cliente e o material relidos na empresa e o preço por m² do cadastro de AGORA.
 * Nada é gravado até o Salvar; o Salvar é o `POST /comunicacao-visual/api/orcamentos` de sempre, que fecha o
 * rascunho dela.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Pacote liberado por mock do ModuleUtil, como o
 * ContratoTelaOrcamentoTest. Nada envia mensagem a cliente.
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

    $agora = Carbon::now();
    $this->material = fn (int $biz, float $preco) => (int) DB::table('comvis_materiais')->insertGetId([
        'business_id' => $biz, 'nome' => 'Lona JANA-'.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_custo_m2' => 20.00, 'preco_venda_m2' => $preco, 'ativo' => 1, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente fictício JANA', 'contact_status' => 'active',
        'created_by' => $this->operador->id, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->operador = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
});

/** Guarda o rascunho como a Jana guardaria: cliente e itens resolvidos, sem preço. */
function cvnRascunho($t, \App\User $user, int $clienteId, array $itens): int
{
    return app(RascunhosAoLado::class)->guardar($t->biz->id, $user->id, OrcamentoNovoDaJana::TIPO, 0, [
        ['campo' => 'orcamento', 'cliente_id' => $clienteId, 'itens' => $itens],
    ], 'pediu na conversa');
}

function cvnComo($t, \App\User $user)
{
    return $t->actingAs($user)->withSession([
        'user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $user->id,
        'business.name' => $t->biz->name, 'business.currency_symbol' => 'R$',
    ]);
}

function cvnTela($t, \App\User $user, int $rascunho): ?array
{
    $resposta = cvnComo($t, $user)->get('/comunicacao-visual?rascunho='.$rascunho);
    $resposta->assertOk();

    return $resposta->viewData('page')['props']['rascunhoJana'] ?? null;
}

it('UC-JUNICA-39 [T0] · a calculadora abre com o rascunho da pessoa, preço do cadastro de agora e nada gravado', function () {
    $mat = ($this->material)($this->biz->id, 60.00);
    $matLa = ($this->material)($this->outra->id, 10.00);
    $cli = ($this->contato)($this->biz->id);
    $id = cvnRascunho($this, $this->operador, $cli, [
        ['material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 2, 'preco_unitario_m2' => 1],
        ['material_id' => $matLa, 'descricao' => 'Faixa', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1],
    ]);
    // O preço mudou depois que a Jana preencheu: vale o de agora, nunca um preço vindo do rascunho.
    DB::table('comvis_materiais')->where('id', $mat)->update(['preco_venda_m2' => 65.00]);
    $orcamentosAntes = DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count();

    $r = cvnTela($this, $this->operador, $id);

    expect($r['id'])->toBe($id)
        ->and($r['motivo'])->toBe('pediu na conversa')
        ->and($r['cliente']['id'])->toBe($cli)
        ->and($r['itens'][0])->toMatchArray(['material_id' => $mat, 'descricao' => 'Banner', 'quantidade' => 2, 'preco_unitario_m2' => 65.0])
        // Material de outra empresa não entra: a peça volta sem material e sem preço, para escolher na tela.
        ->and($r['itens'][1])->toMatchArray(['material_id' => null, 'preco_unitario_m2' => 0.0])
        ->and(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count())->toBe($orcamentosAntes)
        ->and(DB::table('jana_rascunhos')->where('id', $id)->value('estado'))->toBe('aberto');
});

it('UC-JUNICA-39 [T0] · só abre o rascunho aberto da própria pessoa, de quem cria orçamento e com cliente da empresa', function () {
    $mat = ($this->material)($this->biz->id, 60.00);
    $item = [['material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]];
    $id = cvnRascunho($this, $this->operador, ($this->contato)($this->outra->id), $item);

    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $soVer = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);

    expect(cvnTela($this, $this->operador, $id)['cliente'])->toBeNull()
        ->and(cvnTela($this, $colega, $id))->toBeNull()
        ->and(cvnTela($this, $soVer, $id))->toBeNull()
        ->and(cvnTela($this, $this->operador, $id + 999999))->toBeNull();

    app(RascunhosAoLado::class)->fechar($this->biz->id, $this->operador->id, $id, 'descartado');
    expect(cvnTela($this, $this->operador, $id))->toBeNull();
});

it('UC-JUNICA-39 · o Salvar de sempre grava o orçamento e fecha só o rascunho da própria pessoa', function () {
    $mat = ($this->material)($this->biz->id, 60.00);
    $item = ['material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1];
    $meu = cvnRascunho($this, $this->operador, 0, [$item]);
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $doColega = cvnRascunho($this, $colega, 0, [$item]);
    $payload = ['data_emissao' => Carbon::today()->toDateString(), 'itens' => [$item + ['preco_unitario_m2' => 60]]];

    $id = cvnComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $payload + ['rascunho' => $meu])
        ->assertStatus(201)->json('id');
    cvnComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $payload + ['rascunho' => $doColega])
        ->assertStatus(201);

    // O rascunho não mexe no valor: o total gravado é o do OrcamentoCalculator para o mesmo payload.
    $esperado = app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)->calcular($payload, $this->biz->id)['total'];
    expect(number_format((float) DB::table('comvis_orcamentos')->where('id', $id)->value('total'), 2, '.', ''))
        ->toBe(number_format((float) $esperado, 2, '.', ''))
        ->and(DB::table('jana_rascunhos')->where('id', $meu)->value('estado'))->toBe('salvo')
        ->and(DB::table('jana_rascunhos')->where('id', $doColega)->value('estado'))->toBe('aberto');
});

it('UC-JUNICA-36 [T0] · o cadastro mudou entre mostrar e salvar: nada gravado, antes → depois, e o 2º Salvar grava o novo total', function () {
    \Illuminate\Support\Facades\Mail::fake();
    \Illuminate\Support\Facades\Notification::fake();
    $mat = ($this->material)($this->biz->id, 60.00);
    $agora = Carbon::now();
    $acab = (int) DB::table('cv_acabamentos')->insertGetId([
        'business_id' => $this->biz->id, 'nome' => 'Ilhós JANA-'.uniqid(), 'tipo' => 'fixo', 'preco' => 10.00, 'ativo' => 1,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $item = ['material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1];
    $meu = cvnRascunho($this, $this->operador, 0, [$item]);
    $payload = ['data_emissao' => Carbon::today()->toDateString(), 'itens' => [$item + [
        'preco_unitario_m2' => 60, 'acabamentos' => [['acabamento_id' => $acab]],
    ]]];
    $calc = fn () => round((float) app(\Modules\ComunicacaoVisual\Services\OrcamentoCalculator::class)
        ->calcular($payload, $this->biz->id)['total'], 2);

    // A tela mostrou o total com o acabamento a 10; depois o cadastro passou para 25.
    $mostrado = $calc();
    DB::table('cv_acabamentos')->where('id', $acab)->update(['preco' => 25.00]);
    $depois = $calc();
    expect($depois)->toBe(round($mostrado + 15, 2));
    $antes = DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count();

    $r = cvnComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $payload + ['rascunho' => $meu, 'total_mostrado' => $mostrado])
        ->assertStatus(409);
    expect($r->json('message'))->toContain('Nada foi gravado')
        ->and((float) $r->json('era'))->toBe($mostrado)
        ->and((float) $r->json('agora'))->toBe($depois)
        ->and(round((float) $r->json('recalculado.total'), 2))->toBe($depois)
        ->and(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->count())->toBe($antes)
        ->and(DB::table('jana_rascunhos')->where('id', $meu)->value('estado'))->toBe('aberto');

    // Salvar de novo com o total que a tela passou a mostrar grava exatamente esse total.
    $id = cvnComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $payload + ['rascunho' => $meu, 'total_mostrado' => $depois])
        ->assertStatus(201)->json('id');
    expect(round((float) DB::table('comvis_orcamentos')->where('id', $id)->value('total'), 2))->toBe($depois)
        ->and(DB::table('jana_rascunhos')->where('id', $meu)->value('estado'))->toBe('salvo');

    // Salvar não manda nada ao cliente.
    \Illuminate\Support\Facades\Mail::assertNothingSent();
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('UC-JUNICA-36 · sem rascunho da Jana o Salvar de sempre não muda: o total mostrado não é conferido', function () {
    $mat = ($this->material)($this->biz->id, 60.00);
    $payload = ['data_emissao' => Carbon::today()->toDateString(), 'itens' => [[
        'material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 60,
    ]]];

    cvnComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $payload + ['total_mostrado' => 1])
        ->assertStatus(201);
});

it('UC-JUNICA-39 [T0] · o rascunho que a Jana guarda abre ao lado só para quem pediu, sem valor, e leva à calculadora', function () {
    $mat = ($this->material)($this->biz->id, 60.00);
    $cli = ($this->contato)($this->biz->id);
    // Como o orçamento pela conversa guarda: a saída do resolver, com o nome do material e sem preço.
    $id = app(OrcamentoNovoDaJana::class)->guardar($this->biz->id, $this->operador->id, $cli, [
        ['material_id' => $mat, 'material' => 'Lona', 'descricao' => 'Banner', 'largura_m' => 3.0, 'altura_m' => 1.5, 'quantidade' => 2, 'por_area' => false, 'acabamentos' => []],
    ], 'Pedido na conversa');
    $fichas = app(\Modules\Jana\Services\Modulos\FichasAoLado::class);
    $colega = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $soVer = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);

    $ficha = $fichas->abrir($this->operador, $this->biz->id, OrcamentoNovoDaJana::TIPO, $id);
    $campos = collect($ficha->campos)->pluck('valor', 'chave')->all();
    expect($ficha->href)->toBe("/comunicacao-visual?rascunho={$id}")
        ->and($campos['cliente'])->toBe('Cliente fictício JANA')
        ->and($campos['area'])->toBe('9,00 m²')
        ->and($campos)->not->toHaveKey('valor')
        ->and($fichas->abrir($colega, $this->biz->id, OrcamentoNovoDaJana::TIPO, $id))->toBeNull()
        ->and($fichas->abrir($soVer, $this->biz->id, OrcamentoNovoDaJana::TIPO, $id))->toBeNull()
        ->and($fichas->abrir($daOutra, $this->outra->id, OrcamentoNovoDaJana::TIPO, $id))->toBeNull();

    // A calculadora abre com o mesmo rascunho, o preço do cadastro e nada gravado.
    $tela = cvnTela($this, $this->operador, $id);
    expect($tela['itens'][0])->toMatchArray(['material_id' => $mat, 'largura_m' => 3.0, 'altura_m' => 1.5, 'quantidade' => 2, 'preco_unitario_m2' => 60.0])
        ->and(DB::table('jana_rascunhos')->where('id', $id)->value('estado'))->toBe('aberto');
});
