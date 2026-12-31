<?php
// @covers-us US-COMVIS-062
// @covers-us US-COMVIS-063

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Services\AgendaInstalacao;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RoteiroDaVisita;
use Tests\Support\WithSeededTenant;

/**
 * Visita técnica: agenda, roteiro, medidas, fotos e a passagem para o orçamento.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Visita.casos.md` UC-CVVIS-01..10.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_visitas')) {
        $this->markTestSkipped('Requer MySQL com a migration da visita técnica.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake('arquivos');
    Carbon::setTestNow('2026-10-20 08:00:00');
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.orcamento.view'], $this->biz);
    $this->tecnico = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    $this->como = fn ($quem, string $m, string $rota, array $d = []) => $this->actingAs($quem)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $quem->id])->json($m, "/comunicacao-visual/{$rota}", $d);
    $this->api = fn (string $m, string $rota, array $d = []) => ($this->como)($this->user, $m, "api/{$rota}", $d);
    $this->ligar = fn (int $biz, string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($biz, $x, true, null), $r);
    $this->cliente = fn (int $biz) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente V '.uniqid(), 'mobile' => '48 90000-0000', 'address_line_1' => 'Rua A', 'numero' => '10',
        'city' => 'Cidade B', 'state' => 'SC', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->material = fn (int $biz, array $x = []) => (int) DB::table('comvis_materiais')->insertGetId($x + ['business_id' => $biz, 'nome' => 'ACM V '.uniqid(), 'categoria' => 'acm', 'unidade' => 'm2',
        'preco_venda_m2' => 80, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->mat = ($this->material)($this->biz->id);
    $this->cli = ($this->cliente)($this->biz->id);
    $this->orcar = fn (string $status = 'enviado', int $q = 1) => app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'contato_id' => $this->cli,
        'itens' => [['material_id' => $this->mat, 'descricao' => 'Fachada', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => $q, 'preco_unitario_m2' => 100]]], $this->biz->id), $status);
    $this->marcar = fn (array $x = []) => ($this->api)('POST', 'visitas', $x + ['tipo' => 'interna', 'tecnico_id' => $this->tecnico->id, 'contato_id' => $this->cli, 'inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 10:00']);
    $this->responderTudo = fn (int $id) => ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['superficie' => 'alvenaria', 'horario_permitido' => 'De manhã']])->assertOk();
    $this->item = fn (int $orc) => DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc)->orderBy('id')->first();
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVVIS-01 desligada, a visita não existe; ligada, marca com dia, hora e o endereço do cadastro', function () {
    ($this->marcar)()->assertNotFound();
    ($this->como)($this->user, 'GET', 'visitas')->assertNotFound();
    ($this->ligar)($this->biz->id, 'visitas');
    ($this->marcar)(['inicio' => '2026-10-19 09:00', 'fim' => '2026-10-19 10:00'])->assertStatus(422);
    ($this->marcar)(['fim' => '2026-10-21 09:00'])->assertStatus(422);
    ($this->marcar)(['contato_id' => null])->assertStatus(422); // sem cliente e sem endereço
    $id = ($this->marcar)()->assertCreated()->json('id');
    $v = DB::table('comvis_visitas')->where('id', $id)->first();
    expect([$v->business_id, $v->endereco, $v->telefone_local, $v->status, $v->inicio])->toEqual([$this->biz->id, 'Rua A, 10, Cidade B, SC', '48 90000-0000', 'agendada', '2026-10-21 09:00:00']);
});

it('UC-CVVIS-02 o técnico não fica em dois lugares, nem entre visitas nem com instalação', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->assertCreated()->json('id');
    ($this->marcar)(['inicio' => '2026-10-21 09:30', 'fim' => '2026-10-21 11:00'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Horário ocupado'));
    ($this->marcar)(['inicio' => '2026-10-21 10:00', 'fim' => '2026-10-21 11:00'])->assertCreated(); // encostada passa
    ($this->marcar)(['tecnico_id' => $this->user->id])->assertCreated(); // outra pessoa passa

    $os = app(OrcamentoViraOs::class)->aprovar($this->biz->id, ($this->orcar)()->id)[0];
    $agendar = fn (string $de, string $ate) => app(AgendaInstalacao::class)->agendar($this->biz->id, $os->id, Carbon::parse($de), Carbon::parse($ate), [$this->tecnico->id]);
    expect(fn () => $agendar('2026-10-21 09:30', '2026-10-21 12:00'))->toThrow(DomainException::class, 'visita técnica');
    $agendar('2026-10-21 13:00', '2026-10-21 15:00');
    ($this->marcar)(['inicio' => '2026-10-21 14:00', 'fim' => '2026-10-21 14:30'])->assertStatus(422);
    // Remarcar a própria visita não conflita com ela mesma.
    ($this->api)('POST', "visitas/{$id}/remarcar", ['inicio' => '2026-10-21 08:30', 'fim' => '2026-10-21 09:30', 'motivo' => 'Cliente pediu'])->assertOk();
});

it('UC-CVVIS-03 cliente ausente pede motivo, guarda o histórico e volta para a agenda', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    ($this->api)('POST', "visitas/{$id}/ausente", ['motivo' => 'Loja fechada'])->assertStatus(422); // ainda não chegou a hora
    Carbon::setTestNow('2026-10-21 09:20:00');
    ($this->api)('POST', "visitas/{$id}/ausente", [])->assertStatus(422);
    ($this->api)('POST', "visitas/{$id}/ausente", ['motivo' => 'Loja fechada'])->assertOk()->assertJsonPath('status', 'ausente');
    ($this->api)('POST', "visitas/{$id}/remarcar", ['inicio' => '2026-10-23 09:00', 'fim' => '2026-10-23 10:00', 'motivo' => 'Combinado por telefone'])->assertOk()->assertJsonPath('status', 'agendada');
    $h = json_decode((string) DB::table('comvis_visitas')->where('id', $id)->value('historico_json'), true);
    expect(array_column($h, 'o_que'))->toBe(['ausente', 'remarcada'])->and($h[0]['motivo'])->toBe('Loja fechada')->and($h[1]['user_id'])->toBe($this->user->id);
});

it('UC-CVVIS-04 cada tipo de trabalho tem as suas perguntas e só conclui com tudo respondido e medido', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    expect(array_column(RoteiroDaVisita::perguntas('luminoso'), 'chave'))->toContain('energia_no_ponto', 'altura_do_chao_m', 'acesso', 'superficie')
        ->and(array_column(RoteiroDaVisita::perguntas('veiculo'), 'chave'))->toBe(['estado_da_pintura', 'retirar_antigo']);
    $id = ($this->marcar)(['tipo' => 'fachada'])->json('id');
    ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['altura_do_chao_m' => 'alto']])->assertStatus(422);
    ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['superficie' => 'papel']])->assertStatus(422);
    ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['superficie' => 'metal', 'altura_do_chao_m' => '6.5', 'energia_no_ponto' => false, 'lado_do_vidro' => 'por fora']])->assertOk()
        ->assertJsonPath('respostas.altura_do_chao_m', 6.5)->assertJsonPath('respostas.energia_no_ponto', false)->assertJsonMissingPath('respostas.lado_do_vidro');
    ($this->api)('POST', "visitas/{$id}/concluir")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ao menos uma medida') && str_contains($m, 'retirar') && ! str_contains($m, 'Superfície'));
    ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['acesso' => 'Escada', 'retirar_antigo' => true, 'horario_permitido' => 'Até 10 h']])->assertOk();
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Painel', 'largura_m' => 5, 'altura_m' => 1.2])->assertCreated();
    ($this->api)('POST', "visitas/{$id}/concluir", ['relatorio' => 'Parede boa'])->assertOk()->assertJsonPath('status', 'feita');
    ($this->api)('PUT', "visitas/{$id}/respostas", ['respostas' => ['acesso' => 'Outro']])->assertStatus(422);
});

it('UC-CVVIS-05 medida corrigida guarda a antiga, com quem mediu e quando', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 0, 'altura_m' => 1])->assertStatus(422);
    $a = ($this->como)($this->tecnico, 'POST', "api/visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3])->assertCreated()->json('id');
    $b = ($this->api)('POST', "visitas/{$id}/medidas", ['largura_m' => 2.15, 'altura_m' => 1, 'corrige' => $a])->assertCreated()->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['largura_m' => 9, 'altura_m' => 1, 'corrige' => $a])->assertStatus(422); // já corrigida
    $l = DB::table('comvis_visita_medidas')->where('visita_id', $id)->orderBy('id')->get();
    expect($l)->toHaveCount(2)->and([(float) $l[0]->largura_m, (int) $l[0]->substituida_por, (int) $l[0]->user_id])->toBe([2.0, $b, $this->tecnico->id])
        ->and([(float) $l[1]->largura_m, $l[1]->descricao, (int) $l[1]->quantidade, $l[1]->substituida_por, (int) $l[1]->user_id])->toBe([2.15, 'Placa', 3, null, $this->user->id]);
});

it('UC-CVVIS-06 [V0] as medidas viram orçamento sem digitar, ao preço do material', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa A', 'largura_m' => 2, 'altura_m' => 1.5, 'quantidade' => 2, 'material_id' => $this->mat])->assertCreated();
    $semMaterial = ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa B', 'largura_m' => 1, 'altura_m' => 1])->json('id');
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertStatus(422); // ainda não concluída
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Placa B'));
    ($this->api)('POST', "visitas/{$id}/medidas", ['largura_m' => 1, 'altura_m' => 1, 'material_id' => $this->mat, 'corrige' => $semMaterial])->assertCreated();

    // Conta à mão: 2 × 1,5 × 2 = 6 m² e 1 m², a 80 = 480 + 80 = 560.
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertOk()->assertJson(['antes' => null, 'depois' => '560.00', 'situacao' => 'novo']);
    $r = ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk();
    $orc = DB::table('comvis_orcamentos')->where('id', $r->json('orcamento_id'))->first();
    expect([(float) $orc->total, $orc->status, (int) $orc->contato_id, (int) $orc->business_id])->toBe([560.0, 'rascunho', $this->cli, $this->biz->id])
        ->and((float) DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc->id)->sum('subtotal'))->toBe(560.0)
        ->and((int) DB::table('comvis_visitas')->where('id', $id)->value('orcamento_id'))->toBe((int) $orc->id);
    // De novo não duplica: as medidas agora conferem as peças que elas criaram.
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('orcamento_id', (int) $orc->id)->assertJsonPath('total', '560.00');
    expect(DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc->id)->count())->toBe(2);
});

it('UC-CVVIS-07 [V0] medida diferente refaz o preço combinado por m² e fecha o link do cliente', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $orc = ($this->orcar)(); // 4 × 1 a 100 = 400, enviado
    ($this->api)('POST', "orcamentos/{$orc->id}/link")->assertSuccessful();
    $aberto = fn () => DB::table('comvis_orcamento_aceites')->where('orcamento_id', $orc->id)->where('expira_em', '>', now())->whereNull('decidido_em')->count();
    expect($aberto())->toBe(1);
    $id = ($this->marcar)(['orcamento_id' => $orc->id])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Fachada', 'largura_m' => 4.5, 'altura_m' => 1.1, 'orcamento_item_id' => ($this->item)($orc->id)->id])->assertCreated();
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'De novo', 'largura_m' => 4, 'altura_m' => 1, 'orcamento_item_id' => ($this->item)($orc->id)->id])->assertStatus(422);
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    // Conta à mão: 4,5 × 1,1 = 4,95 m² × 100 = 495.
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertOk()->assertJson(['antes' => '400.00', 'depois' => '495.00', 'situacao' => 'aberto']);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '495.00');
    expect($aberto())->toBe(0)->and((float) ($this->item)($orc->id)->preco_unitario_m2)->toBe(100.0);
});

it('UC-CVVIS-08 pedido já aceito vira outra versão: a OS só muda com novo aceite', function () {
    ($this->ligar)($this->biz->id, 'visitas', 'mudar_aceito');
    $orc = ($this->orcar)();
    $os = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc->id)[0];
    $id = ($this->marcar)(['orcamento_id' => $orc->id])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Fachada', 'largura_m' => 5, 'altura_m' => 1, 'orcamento_item_id' => ($this->item)($orc->id)->id])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['antes' => '400.00', 'depois' => '500.00', 'situacao' => 'aceito']);
    $novo = ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '500.00')->json('orcamento_id');
    expect($novo)->not->toBe((int) $orc->id)
        ->and((float) DB::table('comvis_orcamentos')->where('id', $orc->id)->value('total'))->toBe(400.0)
        ->and((float) DB::table('comvis_os')->where('id', $os->id)->value('valor_total'))->toBe(400.0)
        ->and((int) DB::table('comvis_orcamentos')->where('id', $novo)->value('os_alterada_id'))->toBe((int) $os->id);
});

it('UC-CVVIS-09 [V0] a taxa paga da visita é abatida uma vez só, e nunca passa do total', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)(['taxa' => 90])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 1, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['depois' => '80.00', 'taxa_abatida' => '0.00']); // sem pagar, não abate
    ($this->api)('POST', "visitas/{$id}/taxa-paga")->assertOk();
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['depois' => '0.00', 'taxa_abatida' => '80.00']); // 80 de peça: abate só 80
    $m = DB::table('comvis_visita_medidas')->where('visita_id', $id)->value('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['largura_m' => 2, 'altura_m' => 1, 'corrige' => $m])->assertCreated();
    $orc = ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '70.00')->json('orcamento_id'); // 160 − 90
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '70.00');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('desconto'))->toBe(90.0);
    $semTaxa = ($this->marcar)(['inicio' => '2026-10-22 09:00', 'fim' => '2026-10-22 10:00'])->json('id');
    ($this->api)('POST', "visitas/{$semTaxa}/taxa-paga")->assertStatus(422);
});

it('UC-CVVIS-18 [V0] medida nova refaz o abatimento da taxa: o total nunca fica negativo, e o desconto do vendedor não some', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)(['taxa' => 90])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 2, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('POST', "visitas/{$id}/taxa-paga")->assertOk();
    $orc = ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '70.00')->json('orcamento_id'); // 160 − 90
    $corrigir = function (float $largura) use ($id) {
        $m = DB::table('comvis_visita_medidas')->where('visita_id', $id)->whereNull('substituida_por')->value('id');
        ($this->api)('POST', "visitas/{$id}/medidas", ['largura_m' => $largura, 'altura_m' => 1, 'corrige' => $m])->assertCreated();
    };
    // Achado do avaliador: 0,5 m² × 80 = 40 de peça com 90 já abatidos dava −50. Agora abate só 40.
    $corrigir(0.5);
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['antes' => '70.00', 'depois' => '0.00', 'taxa_abatida' => '40.00']);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '0.00');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('desconto'))->toBe(40.0)
        ->and((float) DB::table('comvis_visitas')->where('id', $id)->value('taxa_abatida'))->toBe(40.0);
    $corrigir(3); // cresceu: a taxa inteira volta a caber. 240 − 90 = 150
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '150.00');
    DB::table('comvis_orcamentos')->where('id', $orc)->update(['desconto' => 110, 'total' => 130]); // o vendedor deu mais 20
    $corrigir(2);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '50.00'); // 160 − 90 − 20
    DB::table('comvis_orcamentos')->where('id', $orc)->update(['desconto' => 0, 'total' => 160]); // tirou a taxa à mão: não volta
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '160.00');
});

it('UC-CVVIS-19 [V0] desconto do vendedor maior que as medidas novas é recusado, e nada muda', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $orc = ($this->orcar)();
    DB::table('comvis_orcamentos')->where('id', $orc->id)->update(['desconto' => 100, 'total' => 300]);
    $id = ($this->marcar)(['orcamento_id' => $orc->id])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Fachada', 'largura_m' => 0.5, 'altura_m' => 1, 'orcamento_item_id' => ($this->item)($orc->id)->id])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'desconto ficou maior'));
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc->id)->value('total'))->toBe(300.0);
});

it('UC-CVACB-08 [V0] a medida da visita leva a bainha e o ilhós junto; o número digitado fica', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $acab = fn (string $nome, string $tipo, float $preco) => (int) DB::table('cv_acabamentos')->insertGetId(['business_id' => $this->biz->id, 'nome' => $nome.' '.uniqid(), 'tipo' => $tipo, 'preco' => $preco, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    [$bainha, $ilhos, $canto] = [$acab('Bainha', 'm_linear', 4), $acab('Ilhós', 'unitario', 1), $acab('Cantoneira', 'unitario', 10)];
    // 4 × 1 m: volta de 10 m, 20 ilhós (1 a cada 50 cm) e 3 cantoneiras digitadas. 400 + 40 + 20 + 30 = 490,00.
    $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'contato_id' => $this->cli, 'itens' => [['material_id' => $this->mat, 'descricao' => 'Fachada',
        'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 100, 'acabamentos' => [['acabamento_id' => $bainha], ['acabamento_id' => $ilhos, 'quantidade' => 20], ['acabamento_id' => $canto, 'quantidade' => 3]]]]], $this->biz->id), 'rascunho');
    expect((float) $orc->total)->toBe(490.0);
    $id = ($this->marcar)(['orcamento_id' => $orc->id])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Fachada', 'largura_m' => 5, 'altura_m' => 1, 'quantidade' => 2, 'orcamento_item_id' => ($this->item)($orc->id)->id])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    // Função "Ilhós a cada 50 cm" desligada: os 20 ficam como estão. 1000 + 96 + 20 + 30 = 1.146,00.
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'ilhos_automatico', false, null); // a escolha da empresa: abrir o orçamento não liga de volta (UC-CVMUD-22)
    $naTela = fn () => collect(($this->como)($this->user, 'GET', '')->assertOk()->viewData('page')['props']['acabamentos'])->whereIn('id', [$ilhos, $canto])->pluck('a_cada_50cm', 'id')->all();
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['depois' => '1146.00']);
    expect($naTela())->toEqual([$ilhos => false, $canto => false]);
    ($this->ligar)($this->biz->id, 'ilhos_automatico');
    expect($naTela())->toEqual([$ilhos => true, $canto => false]);
    // Conta à mão, 2 peças de 5 × 1 m: 1000 + volta 24 m × 4 = 96 + 48 ilhós = 48 + 3 cantoneiras = 30 → 1.174,00.
    ($this->api)('GET', "visitas/{$id}/orcamento")->assertJson(['antes' => '490.00', 'depois' => '1174.00']);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '1174.00');
    expect(array_column(json_decode((string) ($this->item)($orc->id)->acabamentos_json, true), 'base'))->toEqual([24, 48, 3]);
});

it('UC-CVFAC-15 [V0] mais uma opção nasce com a taxa da visita já paga; o outro desconto e o "repetir" não levam', function () {
    ($this->ligar)($this->biz->id, 'visitas', 'proposta_com_opcoes', 'repetir_orcamento');
    $id = ($this->marcar)(['taxa' => 80])->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 5, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('POST', "visitas/{$id}/taxa-paga")->assertOk();
    // 5 m² × 80 = 400 − 80 da visita paga = 320. O vendedor dá mais 20 nesta: 300.
    $orc = (int) ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '320.00')->json('orcamento_id');
    DB::table('comvis_orcamentos')->where('id', $orc)->update(['desconto' => 100, 'total' => 300]);
    $valores = fn (int $i) => array_map('floatval', (array) DB::table('comvis_orcamentos')->where('id', $i)->first(['desconto', 'total']));

    $b = (int) ($this->api)('POST', "orcamentos/{$orc}/opcoes", ['nome' => 'Com luz'])->assertCreated()->json('id');
    // Conta à mão: 400 − 80 = 320,00. Os 20 do vendedor eram da outra opção.
    expect($valores($b))->toBe(['desconto' => 80.0, 'total' => 320.0]);
    $c = (int) ($this->api)('POST', "orcamentos/{$b}/opcoes", ['nome' => 'Completa'])->assertCreated()->json('id'); // a terceira sai da segunda
    expect($valores($c))->toBe(['desconto' => 80.0, 'total' => 320.0])->and($valores($orc))->toBe(['desconto' => 100.0, 'total' => 300.0]);
    $r = (int) ($this->api)('POST', "orcamentos/{$orc}/repetir")->assertCreated()->json('id');
    expect($valores($r))->toBe(['desconto' => 0.0, 'total' => 400.0]); // pedido novo não leva a visita antiga

    DB::table('comvis_orcamentos')->whereIn('id', [$b, $c])->update(['status' => 'recusado', 'opcao_grupo' => null]);
    DB::table('comvis_orcamentos')->where('id', $orc)->update(['desconto' => 0, 'total' => 400]); // tirou a taxa à mão
    $d = (int) ($this->api)('POST', "orcamentos/{$orc}/opcoes", ['nome' => 'Outra'])->assertCreated()->json('id');
    expect($valores($d))->toBe(['desconto' => 0.0, 'total' => 400.0]);
});

it('UC-CVVIS-10 foto do local com cotas em cima, sem mudar a foto', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    ($this->api)('POST', 'fotos', ['dono' => 'visita', 'dono_id' => $id, 'arquivo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertStatus(422);
    $foto = ($this->como)($this->tecnico, 'POST', 'api/fotos', ['dono' => 'visita', 'dono_id' => $id, 'legenda' => 'Frente', 'arquivo' => UploadedFile::fake()->image('frente.jpg', 60, 40)])->assertCreated()->json('id');
    ($this->api)('PUT', "fotos/{$foto}", ['marcacoes' => [['x1' => 0.1, 'y1' => 0.5, 'x2' => 1.7, 'y2' => 0.5, 'texto' => '4,50 m']]])->assertOk()
        ->assertExactJson(['marcacoes' => [['x1' => 0.1, 'y1' => 0.5, 'x2' => 1, 'y2' => 0.5, 'texto' => '4,50 m']]]);
    ($this->api)('GET', "fotos/{$foto}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('UC-CVVIS-11 visita feita sem orçamento aparece para cobrar, e some quando vira orçamento', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 1, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    $paradas = function () {
        $r = $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion(),
            'X-Inertia-Partial-Component' => 'ComunicacaoVisual/Visitas', 'X-Inertia-Partial-Data' => 'paradas'])->get('/comunicacao-visual/visitas');

        return array_column($r->assertOk()->json('props.paradas'), 'id');
    };
    expect($paradas())->not->toContain($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    expect($paradas())->toContain($id);
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk();
    expect($paradas())->not->toContain($id);
});

it('UC-CVVIS-21 [V0] medida lançada a mais sai com o motivo, não vai ao orçamento e fica no histórico', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)()->json('id');
    $medir = fn (string $d, float $l) => ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => $d, 'largura_m' => $l, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated()->json('id');
    [$certa, $aMais] = [$medir('Testeira', 4), $medir('Testeira de novo', 4)];
    ($this->api)('POST', "visitas/{$id}/medidas/{$aMais}/retirar", ['motivo' => ' '])->assertStatus(422);
    ($this->como)($this->tecnico, 'POST', "api/visitas/{$id}/medidas/{$aMais}/retirar", ['motivo' => 'Lançada duas vezes'])->assertOk();
    ($this->api)('POST', "visitas/{$id}/medidas/{$aMais}/retirar", ['motivo' => 'x'])->assertStatus(422);
    ($this->api)('POST', "visitas/{$id}/medidas", ['corrige' => $aMais, 'largura_m' => 2, 'altura_m' => 1])->assertStatus(422); // retirada não se corrige
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    $r = ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->json();
    // Conta à mão: só a testeira de 4 × 1 = 4 m² × 80 = 320. Com a repetida seriam 640.
    expect([$r['total'], DB::table('comvis_orcamento_itens')->where('orcamento_id', $r['orcamento_id'])->count()])->toEqual(['320.00', 1]);
    ($this->api)('POST', "visitas/{$id}/medidas/{$certa}/retirar", ['motivo' => 'x'])->assertStatus(422)->assertJsonPath('message', fn ($x) => str_contains($x, 'já está no orçamento'));
    $m = collect(($this->como)($this->user, 'GET', "visitas/{$id}")->viewData('page')['props']['medidas'])->keyBy('id');
    expect($m[$aMais]['retirada'])->toMatchArray(['motivo' => 'Lançada duas vezes', 'quem' => trim($this->tecnico->first_name.' '.$this->tecnico->last_name)])->and($m[$certa]['retirada'])->toBeNull();
    // Visita só com medida retirada não conclui, e a de outra empresa não existe.
    $so = ($this->marcar)(['inicio' => '2026-10-22 09:00', 'fim' => '2026-10-22 10:00'])->json('id');
    ($this->responderTudo)($so);
    $unica = ($this->api)('POST', "visitas/{$so}/medidas", ['descricao' => 'Errada', 'largura_m' => 1, 'altura_m' => 1])->json('id');
    ($this->api)('POST', "visitas/{$so}/medidas/{$unica}/retirar", ['motivo' => 'Era de outra loja'])->assertOk();
    ($this->api)('POST', "visitas/{$so}/concluir")->assertStatus(422)->assertJsonPath('message', fn ($x) => str_contains($x, 'ao menos uma medida'));
    ($this->api)('POST', "visitas/{$so}/medidas/{$certa}/retirar", ['motivo' => 'x'])->assertNotFound();
    DB::table('comvis_visitas')->where('id', $so)->update(['business_id' => $this->outra->id]);
    ($this->api)('POST', "visitas/{$so}/medidas/{$unica}/retirar", ['motivo' => 'x'])->assertNotFound();
});

it('UC-CVVIS-22 a faixa da rua do CEP não vira complemento: nem na busca, nem na rota de quem já tem a faixa no cadastro', function () {
    $cep = fn (string $complemento) => tap(new \Modules\Crm\Services\BrLookupService, fn () => \Illuminate\Support\Facades\Cache::put('br_lookup:cep:88701000', ['logradouro' => 'Rua X', 'complemento' => $complemento, 'bairro' => 'Centro', 'cidade' => 'Cidade Y', 'uf' => 'SC', 'ibge' => ''], 60))->lookupCep('88701-000')['complemento'];
    foreach (['até 477/478', 'de 612 a 1510 - lado par', 'de 1047/1048 a 1865/1866', 'a partir de 1500/1501', '- lado ímpar', 'do km 12 ao km 18'] as $faixa) {
        expect($cep($faixa))->toBe('');
    }
    foreach (['Bloco B', 'lote 4', 'Galpão de 2 andares'] as $certo) {
        expect($cep($certo))->toBe($certo);
    }
    ($this->ligar)($this->biz->id, 'visitas');
    DB::table('contacts')->where('id', $this->cli)->update(['address_line_2' => 'até 477/478']);
    expect(DB::table('comvis_visitas')->where('id', ($this->marcar)()->json('id'))->value('endereco'))->toBe('Rua A, 10, Cidade B, SC');
    // Endereço gravado antes do conserto: sai limpo na tela, na instalação e no mapa.
    expect(\Modules\ComunicacaoVisual\Services\EnderecoDoCliente::semFaixa('Avenida X, 1500, até 477/478, Centro, Cidade Y, SC'))->toBe('Avenida X, 1500, Centro, Cidade Y, SC')
        ->and(\Modules\ComunicacaoVisual\Services\EnderecoDoCliente::semFaixa('Rua X, 10, Bloco B'))->toBe('Rua X, 10, Bloco B')->and(\Modules\ComunicacaoVisual\Services\EnderecoDoCliente::semFaixa(null))->toBe('');
});

it('UC-CVVIS-23 [V0] a taxa recebida guarda como veio e quem marcou, uma vez, e segue abatendo o mesmo valor', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)(['taxa' => 80])->json('id');
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'cheque sem fundo'])->assertStatus(422);
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'pix'])->assertOk();
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'dinheiro'])->assertOk(); // já marcada: não escreve de novo
    $h = ($this->como)($this->user, 'GET', "visitas/{$id}")->viewData('page')['props']['historico'];
    expect(array_map(fn ($x) => [$x['o_que'], $x['motivo'], $x['quem']], $h))->toBe([['taxa_recebida', 'Pix', trim($this->user->first_name.' '.$this->user->last_name)]]);
    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 2, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    // Conta à mão: 2 m² × 80 = 160, menos a taxa de 80 = 80.
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk()->assertJsonPath('total', '80.00');
});

it('UC-CVVIS-26 [V0] [T0] a taxa recebida aparece no Financeiro do dia, uma vez, e o engano se desfaz enquanto não foi abatida', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $id = ($this->marcar)(['taxa' => 80])->json('id');
    // Só o que nasce aqui: teste de outro módulo no mesmo banco pode deixar título gravado.
    [$titulos, $baixas] = [(int) DB::table('fin_titulos')->max('id'), (int) DB::table('fin_titulo_baixas')->max('id')];
    // Dinheiro que o Financeiro mostra: baixas sem estorno e sem ter sido estornadas.
    $vivas = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $this->biz->id)->where('b.id', '>', $baixas)->whereNull('b.estorno_de_id')
        ->whereNotExists(fn ($q) => $q->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))->get(['b.valor_baixa', 'b.meio_pagamento', 't.tipo'])->map(fn ($b) => [(float) $b->valor_baixa, $b->meio_pagamento, $b->tipo])->all();
    ($this->api)('POST', "visitas/{$id}/taxa-desfazer")->assertStatus(422);
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'dinheiro'])->assertOk();
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'pix'])->assertOk(); // de novo: nada muda
    expect($vivas())->toBe([[80.0, 'dinheiro', 'receber']])
        ->and(json_decode((string) DB::table('fin_titulos')->where('business_id', $this->biz->id)->where('origem_chave', "comvis_visita:{$id}")->value('metadata'), true)['descricao'])->toStartWith('Taxa da visita técnica de '); // é o que a lista do Financeiro mostra
    ($this->api)('POST', "visitas/{$id}/taxa-desfazer")->assertOk();
    expect($vivas())->toBe([])->and(DB::table('comvis_visitas')->where('id', $id)->value('taxa_paga_em'))->toBeNull();
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'pix'])->assertOk();
    expect($vivas())->toBe([[80.0, 'pix', 'receber']]);

    ($this->api)('POST', "visitas/{$id}/medidas", ['descricao' => 'Placa', 'largura_m' => 2, 'altura_m' => 1, 'material_id' => $this->mat])->assertCreated();
    ($this->responderTudo)($id);
    ($this->api)('POST', "visitas/{$id}/concluir")->assertOk();
    ($this->api)('POST', "visitas/{$id}/orcamento")->assertOk();
    ($this->api)('POST', "visitas/{$id}/taxa-desfazer")->assertStatus(422)->assertJsonPath('message', 'A taxa já foi abatida no orçamento.');
    expect($vivas())->toBe([[80.0, 'pix', 'receber']])->and(DB::table('fin_titulos')->where('business_id', $this->outra->id)->where('id', '>', $titulos)->count())->toBe(0);
});

it('UC-CVVIS-27 [V0] visita cancelada com a taxa recebida: a devolução sai do Financeiro e fica anotada', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    $baixas = (int) DB::table('fin_titulo_baixas')->max('id');
    $id = ($this->marcar)(['taxa' => 80])->json('id');
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'pix'])->assertOk();
    ($this->api)('POST', "visitas/{$id}/cancelar", ['motivo' => 'cliente', 'observacoes' => 'Desistiu'])->assertSuccessful();
    $liquido = fn () => (float) DB::table('fin_titulo_baixas')->where('business_id', $this->biz->id)->where('id', '>', $baixas)->selectRaw('COALESCE(SUM(CASE WHEN estorno_de_id IS NULL THEN valor_baixa ELSE -ABS(valor_baixa) END), 0) as v')->value('v');
    expect($liquido())->toBe(80.0); // cancelar não devolve sozinho
    ($this->api)('POST', "visitas/{$id}/taxa-desfazer")->assertOk();
    expect($liquido())->toBe(0.0)->and((string) DB::table('comvis_visitas')->where('id', $id)->value('historico_json'))->toContain('Devolvida ao cliente');
    ($this->api)('POST', "visitas/{$id}/taxa-paga", ['forma' => 'pix'])->assertStatus(422);
});

it('UC-CVVIS-12 Tier 0: nada de outra empresa, e quem é da rua só abre as visitas dele', function () {
    ($this->ligar)($this->biz->id, 'visitas');
    ($this->ligar)($this->outra->id, 'visitas');
    $alheio = ($this->cliente)($this->outra->id);
    ($this->marcar)(['contato_id' => $alheio])->assertNotFound();
    $deFora = $this->usuarioComPermissoes(['comvis.campo'], $this->outra);
    ($this->marcar)(['tecnico_id' => $deFora->id])->assertStatus(422);
    $id = (int) DB::table('comvis_visitas')->insertGetId(['business_id' => $this->outra->id, 'tipo' => 'interna', 'tecnico_id' => $deFora->id, 'inicio' => '2026-10-21 09:00:00', 'fim' => '2026-10-21 10:00:00', 'status' => 'agendada',
        'endereco' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([['POST', "visitas/{$id}/cancelar", ['motivo' => 'x']], ['PUT', "visitas/{$id}/respostas", ['respostas' => ['superficie' => 'vidro']]], ['POST', "visitas/{$id}/medidas", ['descricao' => 'x', 'largura_m' => 1, 'altura_m' => 1]],
        ['POST', "visitas/{$id}/concluir", []], ['GET', "visitas/{$id}/orcamento", []], ['POST', 'fotos', ['dono' => 'visita', 'dono_id' => $id, 'arquivo' => UploadedFile::fake()->image('a.jpg')]]] as [$m, $rota, $d]) {
        ($this->api)($m, $rota, $d)->assertNotFound();
    }
    ($this->como)($this->user, 'GET', "visitas/{$id}")->assertNotFound();

    $minha = ($this->marcar)()->json('id');
    $deOutro = ($this->marcar)(['tecnico_id' => $this->user->id])->json('id');
    ($this->como)($this->tecnico, 'PUT', "api/visitas/{$minha}/respostas", ['respostas' => ['superficie' => 'vidro']])->assertOk();
    ($this->como)($this->tecnico, 'PUT', "api/visitas/{$deOutro}/respostas", ['respostas' => ['superficie' => 'vidro']])->assertNotFound();
    ($this->como)($this->tecnico, 'POST', 'api/visitas', ['tipo' => 'interna'])->assertForbidden();
    ($this->como)($this->tecnico, 'POST', "api/visitas/{$minha}/orcamento")->assertForbidden();
});

it('UC-CVVIS-20 o endereço da visita e do dia leva número e bairro, sem repetir o número já escrito na rua', function () {
    ($this->ligar)($this->biz->id, 'visitas', 'equipe_de_rua');
    DB::table('contacts')->where('id', $this->cli)->update(['address_line_1' => 'Rua das Flores', 'numero' => '100', 'neighborhood' => 'Centro']);
    ($this->marcar)()->assertCreated();
    $gravado = fn () => DB::table('comvis_visitas')->where('business_id', $this->biz->id)->latest('id')->value('endereco');
    expect($gravado())->toBe('Rua das Flores, 100, Centro, Cidade B, SC');
    DB::table('contacts')->where('id', $this->cli)->update(['address_line_1' => 'Rua das Flores, 100', 'neighborhood' => null]);
    ($this->marcar)(['inicio' => '2026-10-21 14:00', 'fim' => '2026-10-21 15:00'])->assertCreated();
    expect($gravado())->toBe('Rua das Flores, 100, Cidade B, SC');

    $os = (int) DB::table('comvis_os')->insertGetId(['business_id' => $this->biz->id, 'numero' => 'OS-T-'.uniqid(), 'status_etapa' => 'entrega', 'orcamento_id' => ($this->orcar)()->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('cv_instalacoes')->insert(['business_id' => $this->biz->id, 'os_id' => $os, 'data_agendada' => '2026-10-21 16:00', 'data_fim' => '2026-10-21 17:00', 'status' => 'agendada', 'equipe_user_ids_json' => json_encode([$this->tecnico->id]), 'created_at' => now(), 'updated_at' => now()]);
    $dia = app(\Modules\ComunicacaoVisual\Services\EquipeDeRua::class)->dia($this->biz->id, $this->tecnico->id, Carbon::parse('2026-10-21'))['itens'];
    $instalacao = collect($dia)->last();
    expect($instalacao['endereco'])->toBe('Rua das Flores, 100, Cidade B, SC')
        ->and($instalacao['titulo'])->toBe(DB::table('comvis_os')->where('id', $os)->value('numero')); // o número da OS, não o da casa
});
