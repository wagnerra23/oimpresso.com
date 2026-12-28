<?php
// @covers-us US-COMVIS-034
// @covers-us US-COMVIS-035
// @covers-us US-COMVIS-036
// @covers-us US-COMVIS-037
// @covers-us US-COMVIS-038

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Services\ConferenciaDoArquivo;
use Modules\ComunicacaoVisual\Services\EsperaDoCliente;
use Modules\ComunicacaoVisual\Services\MudancasDaFicha;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RetalhosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Dia a dia da OS: esperar o cliente, alteração de arte, retalho, peça do cliente, garantia e conferência da arte.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Ordem.casos.md` UC-CVDIA-01..08.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_retalhos')) {
        $this->markTestSkipped('Requer MySQL com a migration do dia a dia da OS.');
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
    $this->api = fn (string $m, string $rota, array $d = []) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->json($m, "/comunicacao-visual/api/{$rota}", $d);
    $this->material = fn (int $biz, array $x = []) => (int) DB::table('comvis_materiais')->insertGetId($x + ['business_id' => $biz, 'nome' => 'Adesivo D '.uniqid(), 'categoria' => 'adesivo', 'unidade' => 'm2',
        'preco_venda_m2' => 50, 'preco_custo_m2' => 30, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->nova = function (int $biz, int $material) {
        $orc = app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'data_prazo' => '2026-10-30',
            'itens' => [['material_id' => $material, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]], $biz), 'enviado');

        return app(OrcamentoViraOs::class)->aprovar($biz, $orc->id)[0];
    };
    $this->mat = ($this->material)($this->biz->id, ['garantia_meses' => 12]);
    $this->os = ($this->nova)($this->biz->id, $this->mat);
    $this->ficha = fn () => app(MudancasDaFicha::class)->montar($this->biz->id, $this->os->id, true, true);
    $this->prazo = fn () => substr((string) DB::table('comvis_os')->where('id', $this->os->id)->value('data_prazo'), 0, 10);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVDIA-01 a OS para esperando o cliente e o prazo anda os mesmos dias quando volta', function () {
    ($this->api)('POST', "os/{$this->os->id}/parar", ['motivo' => 'arte'])->assertNotFound();
    ($this->ligar)('espera_cliente');
    ($this->api)('POST', "os/{$this->os->id}/parar", [])->assertStatus(422);
    ($this->api)('POST', "os/{$this->os->id}/retomar")->assertStatus(422);
    ($this->api)('POST', "os/{$this->os->id}/parar", ['motivo' => 'arte'])->assertOk()->assertJson(['parada_desde' => '2026-10-20']);
    ($this->api)('POST', "os/{$this->os->id}/parar", ['motivo' => 'arte'])->assertStatus(422);

    Carbon::setTestNow('2026-10-26 09:00:00');
    expect(($this->ficha)()['parada'])->toBe(['desde' => '2026-10-20', 'dias' => 6, 'motivo' => 'Falta aprovar a arte', 'passou_do_limite' => false]);
    ($this->api)('POST', "os/{$this->os->id}/retomar")->assertOk();
    expect(($this->prazo)())->toBe('2026-11-05') // 30/10 + 6 dias
        ->and(($this->ficha)()['parada'])->toBeNull()
        ->and(array_column(($this->ficha)()['historico'], 'tipo'))->toBe(['retomada', 'parada_do_cliente']);
});

it('UC-CVDIA-02 parada há mais de 30 dias pede para rever o preço', function () {
    ($this->ligar)('espera_cliente');
    ($this->api)('POST', "os/{$this->os->id}/parar", ['motivo' => 'sinal'])->assertOk();
    Carbon::setTestNow('2026-11-19 08:00:00'); // 30 dias
    expect(($this->ficha)()['parada']['passou_do_limite'])->toBeFalse();
    Carbon::setTestNow('2026-11-20 08:00:00');
    expect(($this->ficha)()['parada']['passou_do_limite'])->toBeTrue();
});

it('UC-CVDIA-03 [V0] alteração de arte além do combinado guarda o valor e entra na venda da OS', function () {
    ($this->ligar)('alteracao_arte', 'regras_preco');
    ($this->api)('POST', 'regras-de-preco', ['tipo' => 'alteracao_arte', 'nome' => 'Alteração', 'modo' => 'fixo', 'valor' => 35, 'a_partir_de' => 2])->assertCreated();
    foreach ([[1, 0], [2, 0], [3, 35], [4, 35]] as [$n, $valor]) {
        $r = ($this->api)('POST', "os/{$this->os->id}/alteracao-de-arte", ['o_que' => "Troca {$n}"])->assertCreated();
        expect([$r->json('numero'), (float) $r->json('valor_cobrar')])->toBe([$n, (float) $valor]);
    }
    $cobrar = (float) DB::table('comvis_os_mudancas')->where('os_id', $this->os->id)->sum('valor_cobrar');
    expect($cobrar)->toBe(70.0)->and(($this->ficha)()['arte'])->toBe(['feitas' => 4, 'limite' => 2, 'valor' => 35.0]);

    // Os dois caminhos: a conta à mão (100 + 35 + 35) e a soma das linhas que viram a venda.
    $ler = new ReflectionMethod(OsViraVenda::class, 'visitasACobrar');
    $itens = [['numero' => 1, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'area_m2' => 2, 'quantidade' => 1, 'subtotal' => '100.00', 'valor_acabamentos' => '0.00']];
    $cab = ['extras' => '0.00', 'custo_instalacao' => '0.00', 'custo_entrega' => '0.00', 'desconto' => '0.00', 'total' => '100.00'];
    $visitas = $ler->invoke(app(OsViraVenda::class), $this->biz->id, $this->os->id);
    $v = OsViraVenda::montar($itens, $cab, $visitas);
    expect($v['final_total'])->toBe(170.0)->and(array_sum(array_column($v['linhas'], 'valor')))->toBe(170.0);
});

it('UC-CVDIA-04 retalho guardado aparece na OS em que serve, girando se precisar, e sai uma vez só', function () {
    ($this->ligar)('retalhos');
    $novo = fn ($l, $a) => (int) ($this->api)('POST', 'retalhos', ['material_id' => $this->mat, 'largura_m' => $l, 'altura_m' => $a, 'onde' => 'Prateleira 2'])->assertCreated()->json('id');
    $grande = $novo(3, 1.5);
    $girado = $novo(1.05, 2.1);
    $novo(1.9, 1);
    expect(array_column(app(RetalhosDaGrafica::class)->paraAOs($this->biz->id, $this->os->id), 'id'))->toBe([$girado, $grande]);

    ($this->api)('POST', "retalhos/{$girado}/baixar", ['os_id' => $this->os->id])->assertOk();
    ($this->api)('POST', "retalhos/{$girado}/baixar", ['os_id' => $this->os->id])->assertStatus(422);
    expect(array_column(($this->ficha)()['retalhos'], 'id'))->toBe([$grande])
        ->and((int) DB::table('comvis_retalhos')->where('id', $girado)->value('os_uso_id'))->toBe($this->os->id);
});

it('UC-CVDIA-05 peça do cliente: estado na entrada, dano, e a OS não conclui antes de devolver', function () {
    ($this->ligar)('pecas_do_cliente');
    ($this->api)('POST', "os/{$this->os->id}/pecas-do-cliente", ['descricao' => 'Fiorino branca', 'conferido_com' => 'Ana'])->assertStatus(422);
    $p = (int) ($this->api)('POST', "os/{$this->os->id}/pecas-do-cliente", ['descricao' => 'Fiorino branca', 'estado' => 'Risco na porta direita', 'conferido_com' => 'Ana', 'placa' => 'abc-1d23'])->assertCreated()->json('id');
    expect(DB::table('comvis_pecas_do_cliente')->where('id', $p)->value('placa'))->toBe('ABC1D23');
    expect(DB::table('comvis_os_mudancas')->where('os_id', $this->os->id)->where('tipo', 'peca_recebida')->value('motivo'))->toContain('Fiorino branca')->toContain('Risco na porta direita'); // UC-CVDIA-05: fica em "O que mudou"
    ($this->api)('POST', "pecas-do-cliente/{$p}/dano", ['dano' => 'Lasca no para-choque'])->assertOk();

    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'entrega']);
    $concluir = fn () => ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida']);
    $r = $concluir();
    expect($r->status())->toBe(422)->and($r->getContent())->toContain('Fiorino');
    ($this->api)('POST', "pecas-do-cliente/{$p}/devolver", ['devolvida_a' => 'Ana'])->assertOk();
    ($this->api)('POST', "pecas-do-cliente/{$p}/devolver", ['devolvida_a' => 'Ana'])->assertStatus(422);
    expect($concluir()->getContent())->not->toContain('Fiorino');
});

it('UC-CVDIA-06 a garantia conta da entrega, pelo prazo do material', function () {
    ($this->ligar)('garantia');
    expect(($this->ficha)()['garantia'])->toBe([]);
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida', 'data_conclusao' => '2026-10-20 10:00:00']);
    expect(($this->ficha)()['garantia'])->toBe([['descricao' => 'Banner', 'vale_ate' => '2027-10-20', 'vencida' => false]]);
    Carbon::setTestNow('2027-10-21 08:00:00');
    expect(($this->ficha)()['garantia'][0]['vencida'])->toBeTrue();
});

it('UC-CVDIA-07 a arte é conferida contra a medida da peça: qualidade, proporção e cor', function () {
    ($this->ligar)('conferir_arquivo');
    Storage::fake(config('filesystems.default'));
    $peca = [['descricao' => 'Banner', 'largura_m' => 2.0, 'altura_m' => 1.0]];
    $img = function (int $l, int $a) {
        $f = UploadedFile::fake()->image("a{$l}x{$a}.jpg", $l, $a);
        Storage::putFileAs('media', $f, $f->getClientOriginalName());

        return Storage::path('media/'.$f->getClientOriginalName());
    };
    // 2 m = 78,74 pol: 6000 px dão 76 ppp; 2000 px dão 25 ppp.
    $boa = ConferenciaDoArquivo::conferir($img(6000, 3000), $peca);
    expect($boa['avisos'])->toHaveCount(1)->and($boa['avisos'][0])->toContain('RGB');
    $ruim = implode(' ', ConferenciaDoArquivo::conferir($img(1000, 2000), $peca)['avisos']);
    expect($ruim)->toContain('25 pontos')->not->toContain('proporção');
    expect(implode(' ', ConferenciaDoArquivo::conferir($img(3000, 3000), $peca)['avisos']))->toContain('proporção');
    // Peça grande, vista de longe: 3 m = 118,1 pol; 6000 px dão 50 ppp e passam (mínimo 45); 4500 px dão 38 e avisam.
    $grande = [['descricao' => 'Lona', 'largura_m' => 3.0, 'altura_m' => 1.0]];
    expect(implode(' ', ConferenciaDoArquivo::conferir($img(6000, 2000), $grande)['avisos']))->not->toContain('Qualidade')
        ->and(implode(' ', ConferenciaDoArquivo::conferir($img(4500, 1500), $grande)['avisos']))->toContain('38 pontos por polegada, e o mínimo para esse tamanho é 45');
    Storage::put('media/a.pdf', "%PDF-1.4\n<< /MediaBox [0 0 200 100] >>");
    Storage::put('media/b.pdf', "%PDF-1.4\n<< /MediaBox [0 0 100 100] >>");
    Storage::put('media/c.cdr', 'x');
    expect(ConferenciaDoArquivo::conferir(Storage::path('media/a.pdf'), $peca)['situacao'])->toBe('ok')
        ->and(ConferenciaDoArquivo::conferir(Storage::path('media/b.pdf'), $peca)['situacao'])->toBe('aviso')
        ->and(ConferenciaDoArquivo::conferir(Storage::path('media/c.cdr'), $peca)['situacao'])->toBe('nao_medido');

    $id = (int) DB::table('media')->insertGetId(['business_id' => $this->biz->id, 'file_name' => 'b.pdf', 'model_type' => Os::class, 'model_id' => $this->os->id, 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->ficha)()['arquivos_conferidos'][$id]['situacao'])->toBe('aviso');
});

it('UC-CVDIA-08 [V0] OS, retalho e peça de outra empresa são 404', function () {
    ($this->ligar)('espera_cliente', 'alteracao_arte', 'retalhos', 'pecas_do_cliente');
    $mat = ($this->material)($this->outra->id);
    $alheia = ($this->nova)($this->outra->id, $mat)->id;
    $ret = (int) DB::table('comvis_retalhos')->insertGetId(['business_id' => $this->outra->id, 'material_id' => $mat, 'largura_m' => 9, 'altura_m' => 9, 'created_at' => now(), 'updated_at' => now()]);
    $peca = (int) DB::table('comvis_pecas_do_cliente')->insertGetId(['business_id' => $this->outra->id, 'os_id' => $alheia, 'descricao' => 'x', 'estado' => 'x', 'conferido_com' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([["os/{$alheia}/parar", ['motivo' => 'arte']], ["os/{$alheia}/retomar", []], ["os/{$alheia}/alteracao-de-arte", ['o_que' => 'x']], ["retalhos/{$ret}/baixar", []],
        ['retalhos', ['material_id' => $mat, 'largura_m' => 1, 'altura_m' => 1]], ["os/{$alheia}/pecas-do-cliente", ['descricao' => 'x', 'estado' => 'x', 'conferido_com' => 'x']],
        ["pecas-do-cliente/{$peca}/dano", ['dano' => 'x']], ["pecas-do-cliente/{$peca}/devolver", ['devolvida_a' => 'x']]] as [$rota, $d]) {
        ($this->api)('POST', $rota, $d)->assertNotFound();
    }
    expect(app(RetalhosDaGrafica::class)->paraAOs($this->biz->id, $this->os->id))->toBe([])
        ->and(EsperaDoCliente::alteracoes($this->biz->id, $alheia))->toBe(0);
});

it('UC-CVDIA-09 a OS parada não muda de etapa antes de voltar', function () {
    ($this->ligar)('espera_cliente');
    ($this->api)('POST', "os/{$this->os->id}/parar", ['motivo' => 'sinal'])->assertOk();
    $r = ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'producao'])->assertStatus(422);
    expect($r->json('message'))->toContain('falta pagar o sinal')
        ->and(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('arte');
    $jana = app(\Modules\ComunicacaoVisual\Services\Jana\EtapaDaOsAoLado::class)->propor($this->user, $this->biz->id, $this->os->id, ['etapa' => 'producao']);
    expect($jana['ok'])->toBeFalse();

    ($this->api)('POST', "os/{$this->os->id}/retomar")->assertOk();
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'producao'])->assertOk();

    // Desligar a função com a OS parada não a deixa presa.
    DB::table('comvis_os')->where('id', $this->os->id)->update(['parada_desde' => '2026-10-20', 'parada_motivo' => 'arte']);
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'espera_cliente', false, null);
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'finalizando'])->assertOk();
});

it('UC-CVDIA-10 retalho marcado por engano volta para a sobra, com registro', function () {
    ($this->ligar)('retalhos');
    $r = (int) ($this->api)('POST', 'retalhos', ['material_id' => $this->mat, 'largura_m' => 3, 'altura_m' => 1.5])->assertCreated()->json('id');
    ($this->api)('POST', "retalhos/{$r}/desfazer")->assertStatus(422);
    ($this->api)('POST', "retalhos/{$r}/baixar", ['os_id' => $this->os->id])->assertOk();
    expect(array_column(($this->ficha)()['retalhos_usados'], 'id'))->toBe([$r])->and(($this->ficha)()['retalhos'])->toBe([]);

    ($this->api)('POST', "retalhos/{$r}/desfazer")->assertOk();
    $f = ($this->ficha)();
    expect($f['retalhos_usados'])->toBe([])->and(array_column($f['retalhos'], 'id'))->toBe([$r])
        ->and(array_column($f['historico'], 'tipo'))->toBe(['retalho_devolvido', 'retalho_usado'])
        ->and($f['historico'][0]['motivo'])->toContain('3 × 1,5 m');

    $alheio = (int) DB::table('comvis_retalhos')->insertGetId(['business_id' => $this->outra->id, 'material_id' => ($this->material)($this->outra->id), 'largura_m' => 1, 'altura_m' => 1, 'created_at' => now(), 'updated_at' => now()]);
    ($this->api)('POST', "retalhos/{$alheio}/desfazer")->assertNotFound();
});
