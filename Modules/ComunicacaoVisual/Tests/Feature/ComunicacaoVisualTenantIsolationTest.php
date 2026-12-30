<?php
// @covers-us US-COMVIS-088

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\ComunicacaoVisual\Events\InstalacaoAgendada;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * Uma gráfica não vê nem altera o que é de outra (Tier 0, ADR 0093): orçamento, OS, cadastro, produção e instalação.
 *
 * Tudo pela rota de verdade, com a sessão da 98 e o registro da 99 (empresas fictícias, ADR 0358). Todo caso tem o par:
 *   controle negativo: o registro da 99 não aparece, responde 404 (ou 422) e fica idêntico no banco;
 *   controle positivo: o mesmo pedido, da mesma pessoa, funciona no registro da 98.
 * Sem o positivo, uma sessão que recebesse 403 em tudo deixaria o teste verde sem provar nada.
 *
 * O pacote do módulo é fixado por mock, como no PacoteRotasContratoTest: a trava do pacote tem teste próprio.
 * O filtro dos models sem rota por número (Substrato, OrdemProducao) não é provado aqui.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13). Roda de verdade na `verticais-pest.yml`.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_os_pendencias', []);
    $this->partialMock(ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    DB::table('comvis_recursos')->where('business_id', $this->biz->id)->delete(); // as funções opcionais não mudam estes casos

    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.view',
        'comvis.os.update_status', 'comvis.material.manage', 'comvis.apontamento.create'], $this->biz);
    $this->vizinho = $this->usuarioComPermissoes([], $this->outra);
    expect($this->biz->id)->toBe(98)->and($this->outra->id)->toBe(99);

    /** Abre a tela com a sessão da 98 e devolve as props pedidas, inclusive as adiadas. Closure: `como()` é protegido no trait. */
    $this->tela = function (string $rota, string $tela, string $props): array {
        $versao = (string) app(HandleInertiaRequests::class)->version(request()); // antes do 1º pedido o Inertia ainda não sabe a versão
        $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao,
            'X-Inertia-Partial-Component' => $tela, 'X-Inertia-Partial-Data' => $props]);
        $r = $this->como($this->user, 'GET', $rota);
        $this->flushHeaders();
        $r->assertOk();
        expect($r->json('component'))->toBe($tela);

        return (array) $r->json('props');
    };
});

afterEach(fn () => Carbon::setTestNow());

/** O registro inteiro como está no banco, para provar que nada mudou nele. */
function cvIsoLinha(string $tabela, int $id): array
{
    return (array) DB::table($tabela)->where('id', $id)->first();
}

/** O que a calculadora manda ao salvar: uma peça de 2 m². */
function cvIsoPedido(string $peca = 'Banner', array $x = []): array
{
    return $x + ['data_emissao' => '2026-10-20',
        'itens' => [['descricao' => $peca, 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]];
}

function cvIsoOrcamento(int $biz): int
{
    return (int) app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(cvIsoPedido(), $biz))->id;
}

// ── Listas ──────────────────────────────────────────────────────────────────────────────────────

it('a lista e a busca de orçamentos trazem só os desta gráfica', function () {
    $nosso = cvIsoLinha('comvis_orcamentos', $this->por('comvis_orcamentos', ['numero' => 'T-NOSSO-'.random_int(1000, 9999), 'data_emissao' => '2026-10-20']));
    $dela = cvIsoLinha('comvis_orcamentos', $this->por('comvis_orcamentos', ['business_id' => $this->outra->id, 'numero' => 'T-DELA-'.random_int(1000, 9999), 'data_emissao' => '2026-10-20']));

    $ids = collect($this->api('GET', 'orcamentos')->assertOk()->json())->pluck('id');
    expect($ids)->toContain($nosso['id'])->and($ids)->not->toContain($dela['id']);

    // Procurar pelo número exato acha o nosso e não acha o da outra.
    expect($this->api('GET', "orcamentos?busca={$nosso['numero']}")->assertOk()->json('*.id'))->toBe([$nosso['id']])
        ->and($this->api('GET', "orcamentos?busca={$dela['numero']}")->assertOk()->json())->toBe([]);
});

it('a tela Ordens e a agenda de instalação mostram só as desta gráfica', function () {
    $nossa = $this->novaOs('instalacao');
    $dela = $this->novaOs('instalacao', biz: $this->outra->id);
    $nossaIda = $this->novaInstalacao($nossa, [$this->user->id]);
    $idaDela = $this->novaInstalacao($dela, [$this->vizinho->id], ['business_id' => $this->outra->id]);

    $ordens = collect(($this->tela)('ordens', 'ComunicacaoVisual/Ordens', 'ordens')['ordens'])->pluck('id');
    expect($ordens)->toContain($nossa)->and($ordens)->not->toContain($dela);

    $idas = collect($this->api('GET', 'instalacoes?de=2026-10-20&ate=2026-10-21')->assertOk()->json('data'))->pluck('id');
    expect($idas)->toContain($nossaIda)->and($idas)->not->toContain($idaDela);
});

it('a tela Materiais mostra só os materiais e acabamentos desta gráfica', function () {
    $material = $this->material('Lona nossa', 50);
    $materialDela = $this->material('Lona dela', 50, $this->outra->id);
    $acabamento = $this->por('cv_acabamentos', ['nome' => 'Ilhós nosso', 'tipo' => 'unitario', 'preco' => 2]);
    $acabamentoDela = $this->por('cv_acabamentos', ['business_id' => $this->outra->id, 'nome' => 'Ilhós dela', 'tipo' => 'unitario', 'preco' => 2]);

    $tela = ($this->tela)('materiais', 'ComunicacaoVisual/Materiais', 'materiais,acabamentos');
    $materiais = collect($tela['materiais'])->pluck('id');
    $acabamentos = collect($tela['acabamentos'])->pluck('id');
    expect($materiais)->toContain($material)->and($materiais)->not->toContain($materialDela)
        ->and($acabamentos)->toContain($acabamento)->and($acabamentos)->not->toContain($acabamentoDela);
});

// ── Abrir pelo número ───────────────────────────────────────────────────────────────────────────

it('abrir orçamento, OS ou instalação de outra gráfica pelo número dá não encontrado', function () {
    $orcamento = cvIsoOrcamento($this->biz->id);
    $orcamentoDela = cvIsoOrcamento($this->outra->id);
    $os = $this->novaOs('instalacao');
    $osDela = $this->novaOs('instalacao', biz: $this->outra->id);
    $ida = $this->novaInstalacao($os, [$this->user->id]);
    $idaDela = $this->novaInstalacao($osDela, [$this->vizinho->id], ['business_id' => $this->outra->id]);

    foreach (["api/orcamentos/{$orcamentoDela}", "ordens/{$osDela}", "instalacoes/{$idaDela}", "api/instalacoes/{$idaDela}/comprovante"] as $rota) {
        $this->como($this->user, 'GET', $rota)->assertNotFound();
    }

    $lido = $this->api('GET', "orcamentos/{$orcamento}")->assertOk();
    expect($lido->json('id'))->toBe($orcamento)->and($lido->json('itens.0.descricao'))->toBe('Banner')
        ->and(($this->tela)("ordens/{$os}", 'ComunicacaoVisual/Ordem', 'os')['os']['id'])->toBe($os)
        ->and(($this->tela)("instalacoes/{$ida}", 'ComunicacaoVisual/Instalacao', 'instalacao')['instalacao']['id'])->toBe($ida);
    $this->api('GET', "instalacoes/{$ida}/comprovante")->assertOk();
});

// ── Gravar com o número da outra ────────────────────────────────────────────────────────────────

it('salvar por cima e aprovar o orçamento de outra gráfica não muda nada nele nem cria OS', function () {
    $nosso = cvIsoOrcamento($this->biz->id);
    $dela = cvIsoOrcamento($this->outra->id);
    $pecas = fn (int $id) => DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->orderBy('id')->get()->map(fn ($i) => (array) $i)->all();
    [$antes, $pecasAntes] = [cvIsoLinha('comvis_orcamentos', $dela), $pecas($dela)];

    $this->api('PUT', "orcamentos/{$dela}", cvIsoPedido('Trocada'))->assertNotFound();
    $this->api('POST', "orcamentos/{$dela}/aprovar")->assertNotFound();
    expect(cvIsoLinha('comvis_orcamentos', $dela))->toEqual($antes)->and($pecas($dela))->toEqual($pecasAntes)
        ->and(DB::table('comvis_os')->where('orcamento_id', $dela)->exists())->toBeFalse();

    $this->api('PUT', "orcamentos/{$nosso}", cvIsoPedido('Trocada'))->assertOk();
    expect(array_column($pecas($nosso), 'descricao'))->toBe(['Trocada']);
    $this->api('POST', "orcamentos/{$nosso}/aprovar")->assertCreated();
    expect((int) DB::table('comvis_os')->where('orcamento_id', $nosso)->value('business_id'))->toBe($this->biz->id);
});

it('orçamento novo não aceita cliente de outra gráfica nem busca o preço no material dela', function () {
    $cliente = $this->cliente();
    $clienteDela = $this->cliente($this->outra->id);
    $material = $this->material('Lona nossa', 50);
    $materialDela = $this->material('Lona dela', 70, $this->outra->id);
    // Sem preço digitado, o servidor busca o preço no cadastro do material.
    $com = fn (int $m, int $c) => cvIsoPedido(x: ['contato_id' => $c, 'itens' => [['material_id' => $m, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1]]]);
    $quantos = fn () => DB::table('comvis_orcamentos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->count();
    $antes = $quantos();

    $this->api('POST', 'orcamentos', $com($material, $clienteDela))->assertStatus(422)->assertJsonValidationErrors('contato_id');
    $this->api('POST', 'orcamentos', $com($materialDela, $cliente))->assertStatus(422);
    expect($quantos())->toBe($antes);

    $id = $this->api('POST', 'orcamentos', $com($material, $cliente))->assertCreated()->json('id');
    $gravado = cvIsoLinha('comvis_orcamentos', $id);
    expect((int) $gravado['business_id'])->toBe($this->biz->id)->and((int) $gravado['contato_id'])->toBe($cliente)
        ->and((float) $gravado['total'])->toBe(100.0); // 2 m² × 50 do nosso cadastro
});

it('mudar a etapa da OS e apagar pendência de outra gráfica não altera nada nela', function () {
    $this->ligar('pendencias');
    $os = $this->novaOs('producao');
    $osDela = $this->novaOs('producao', biz: $this->outra->id);
    $pendencia = $this->por('comvis_os_pendencias', ['os_id' => $os, 'tipo' => 'local', 'descricao' => 'Parede']);
    $pendenciaDela = $this->por('comvis_os_pendencias', ['business_id' => $this->outra->id, 'os_id' => $osDela, 'tipo' => 'local', 'descricao' => 'Parede']);
    $antes = [cvIsoLinha('comvis_os', $osDela), cvIsoLinha('comvis_os_pendencias', $pendenciaDela)];

    $this->api('POST', "os/{$osDela}/etapa", ['etapa' => 'finalizando'])->assertNotFound();
    $this->api('DELETE', "pendencias/{$pendenciaDela}")->assertNotFound();
    expect([cvIsoLinha('comvis_os', $osDela), cvIsoLinha('comvis_os_pendencias', $pendenciaDela)])->toEqual($antes);

    $this->api('POST', "os/{$os}/etapa", ['etapa' => 'finalizando'])->assertOk();
    $this->api('DELETE', "pendencias/{$pendencia}")->assertOk();
    expect(cvIsoLinha('comvis_os', $os)['status_etapa'])->toBe('finalizando')
        ->and(DB::table('comvis_os_pendencias')->where('id', $pendencia)->exists())->toBeFalse();
});

it('mudar o preço de material e de acabamento de outra gráfica dá não encontrado e o preço dela fica', function () {
    $material = $this->material('Lona nossa', 50);
    $materialDela = $this->material('Lona dela', 50, $this->outra->id);
    $acabamento = $this->por('cv_acabamentos', ['nome' => 'Ilhós nosso', 'tipo' => 'unitario', 'preco' => 2]);
    $acabamentoDela = $this->por('cv_acabamentos', ['business_id' => $this->outra->id, 'nome' => 'Ilhós dela', 'tipo' => 'unitario', 'preco' => 2]);
    $antes = [cvIsoLinha('comvis_materiais', $materialDela), cvIsoLinha('cv_acabamentos', $acabamentoDela)];

    $this->api('PUT', "materiais/{$materialDela}", ['preco_venda_m2' => 77])->assertNotFound();
    $this->api('PUT', "acabamentos/{$acabamentoDela}", ['preco' => 7])->assertNotFound();
    expect([cvIsoLinha('comvis_materiais', $materialDela), cvIsoLinha('cv_acabamentos', $acabamentoDela)])->toEqual($antes);

    $this->api('PUT', "materiais/{$material}", ['preco_venda_m2' => 77])->assertOk();
    $this->api('PUT', "acabamentos/{$acabamento}", ['preco' => 7])->assertOk();
    expect((float) cvIsoLinha('comvis_materiais', $material)['preco_venda_m2'])->toBe(77.0)
        ->and((float) cvIsoLinha('cv_acabamentos', $acabamento)['preco'])->toBe(7.0);
});

// ── Produção e instalação ───────────────────────────────────────────────────────────────────────

it('a produção de outra gráfica não aparece, não termina, não se cancela e não começa daqui', function () {
    $os = $this->novaOs('producao');
    $osDela = $this->novaOs('producao', biz: $this->outra->id);
    $trabalho = $this->por('comvis_apontamentos', ['os_id' => $os, 'operador_id' => $this->user->id, 'iniciado_em' => '2026-10-20 07:00:00']);
    $trabalhoDela = $this->por('comvis_apontamentos', ['business_id' => $this->outra->id, 'os_id' => $osDela, 'operador_id' => $this->vizinho->id, 'iniciado_em' => '2026-10-20 07:00:00']);
    $antes = cvIsoLinha('comvis_apontamentos', $trabalhoDela);

    $ids = collect($this->api('GET', 'apontamentos')->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($trabalho)->and($ids)->not->toContain($trabalhoDela);

    // Aqui a recusa é 422 com a mensagem; ela é conferida para não passar por outro motivo.
    foreach (['finalizar' => ['m2_produzido' => 3], 'cancelar' => ['motivo' => 'Teste de isolamento']] as $acao => $dados) {
        expect($this->api('POST', "apontamentos/{$trabalhoDela}/{$acao}", $dados)->assertStatus(422)->json('message'))->toContain('não encontrado');
    }
    expect(cvIsoLinha('comvis_apontamentos', $trabalhoDela))->toEqual($antes);

    $this->api('POST', "apontamentos/{$trabalho}/finalizar", ['m2_produzido' => 3])->assertOk();
    expect((float) cvIsoLinha('comvis_apontamentos', $trabalho)['m2_produzido'])->toBe(3.0);

    // Sem trabalho aberto, a pessoa pode começar outro: na OS dela sim, na da outra gráfica não.
    $this->api('POST', 'apontamentos/iniciar', ['os_id' => $osDela])->assertStatus(422)->assertJsonValidationErrors('os_id');
    expect(DB::table('comvis_apontamentos')->where('os_id', $osDela)->count())->toBe(1);
    $novo = $this->api('POST', 'apontamentos/iniciar', ['os_id' => $os])->assertCreated()->json('id');
    expect((int) cvIsoLinha('comvis_apontamentos', $novo)['business_id'])->toBe($this->biz->id);
});

it('agendar instalação não aceita a OS nem a equipe de outra gráfica', function () {
    Event::fake([InstalacaoAgendada::class]);
    $os = $this->novaOs('instalacao');
    $osDela = $this->novaOs('instalacao', biz: $this->outra->id);
    $ida = fn (int $pessoa) => ['inicio' => '2026-10-21 09:00:00', 'fim' => '2026-10-21 11:00:00', 'equipe' => [$pessoa]];

    $this->api('POST', "os/{$osDela}/instalacao", $ida($this->user->id))->assertNotFound();
    expect($this->api('POST', "os/{$os}/instalacao", $ida($this->vizinho->id))->assertStatus(422)->json('message'))->toContain('desta empresa');
    expect(DB::table('cv_instalacoes')->whereIn('os_id', [$os, $osDela])->exists())->toBeFalse();
    Event::assertNotDispatched(InstalacaoAgendada::class);

    $id = $this->api('POST', "os/{$os}/instalacao", $ida($this->user->id))->assertCreated()->json('id');
    expect((int) cvIsoLinha('cv_instalacoes', $id)['business_id'])->toBe($this->biz->id);
});
