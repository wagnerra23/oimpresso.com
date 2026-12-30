<?php
// @covers-us US-COMVIS-087
// @covers-us US-COMVIS-024
// @covers-us US-COMVIS-025
// @covers-us US-COMVIS-026
// @covers-us US-COMVIS-027
// @covers-us US-COMVIS-028
// @covers-us US-COMVIS-029
// @covers-us US-COMVIS-031
// @covers-us US-COMVIS-037
// @covers-us US-COMVIS-088

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Events\InstalacaoAgendada;
use Modules\ComunicacaoVisual\Events\OsPronta;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Services\PosCalculoDaOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Quando o combinado muda na OS da gráfica: remarcar, cancelar, visita perdida, terceiro, entrega em partes,
 * pendências e aviso de pronto. Contrato: `resources/js/Pages/ComunicacaoVisual/Ordem.casos.md` UC-CVMUD-01..15 e 28 e, para a
 * função desligada com algo em aberto, UC-CVMUD-24..26.
 *
 * Âncora: casos da lista de referência da gráfica (2026-12-24, pedido do [W]) — não o código. Tudo pela rota de
 * verdade, com sessão, permissão e chave da empresa. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 *
 * Conta à mão da OS: 2 faixas de 5,00 × 1,00 m a 50,00 = 500,00 (10 m²) + instalação 100,00 = 600,00.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_recursos')) {
        $this->markTestSkipped('Requer MySQL com a migration das mudanças do combinado.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    Carbon::setTestNow('2026-10-20 08:00:00');
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'comvis.material.manage'], $this->biz);
    $this->instalador = \App\User::factory()->create(['business_id' => $this->biz->id, 'first_name' => 'Instalador', 'last_name' => 'Alfa']);

    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->api = fn (string $metodo, string $rota, array $dados = []) => $this->actingAs($this->user)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])
        ->json($metodo, "/comunicacao-visual/api/{$rota}", $dados);

    $this->nova = function (int $biz) {
        $orc = app(OrcamentoGravador::class)->gravar($biz, app(OrcamentoCalculator::class)->calcular([
            'data_emissao' => '2026-10-20', 'custo_instalacao' => 100,
            'itens' => [['descricao' => 'Faixa lona', 'largura_m' => 5, 'altura_m' => 1, 'quantidade' => 2, 'preco_unitario_m2' => 50]],
        ], $biz), 'enviado');

        return app(OrcamentoViraOs::class)->aprovar($biz, $orc->id)[0];
    };
    $this->os = ($this->nova)($this->biz->id);
    $this->ficha = fn () => app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz->id, $this->os->id, true, true);
    $this->instalar = fn (int $biz, int $os, string $inicio, string $fim, string $status = 'agendada') => (int) DB::table('cv_instalacoes')->insertGetId([
        'business_id' => $biz, 'os_id' => $os, 'equipe_user_ids_json' => json_encode([$this->instalador->id]), 'veiculo' => 'Fiorino',
        'data_agendada' => $inicio, 'data_fim' => $fim, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->etapa = fn (string $e) => DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => $e]);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVMUD-01 função desligada: a rota responde 404 e nada muda; só quem cuida do cadastro liga', function () {
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');
    expect(array_filter(app(RecursosDaGrafica::class)->daEmpresa($this->biz->id)))->toBe([]);

    foreach ([["instalacoes/{$i}/cancelar", ['motivo' => 'chuva', 'responsavel' => 'clima']], ["os/{$this->os->id}/cancelar", ['motivo' => 'x', 'responsavel' => 'cliente', 'valor_cobrar' => 0]],
        ["os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Laser']], ["os/{$this->os->id}/entregas", ['tipo' => 'entrega', 'itens' => [['id' => 1, 'quantidade' => 1]]]],
        ["os/{$this->os->id}/pendencias", ['tipo' => 'local', 'descricao' => 'Parede']], ["os/{$this->os->id}/mudar-pedido", []],
        ["orcamentos/{$this->os->orcamento_id}/repetir", []], ["orcamentos/{$this->os->orcamento_id}/perder", ['motivo' => 'preco']]] as [$rota, $dados]) {
        ($this->api)('POST', $rota, $dados)->assertNotFound();
    }
    expect(DB::table('cv_instalacoes')->where('id', $i)->value('status'))->toBe('agendada')
        ->and(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('arte');

    ($this->api)('PUT', 'recursos/cancelar_os', ['ligado' => true])->assertOk();
    expect(app(RecursosDaGrafica::class)->ligado($this->biz->id, 'cancelar_os'))->toBeTrue()
        ->and(app(RecursosDaGrafica::class)->ligado($this->outra->id, 'cancelar_os'))->toBeFalse();
    ($this->api)('PUT', 'recursos/inventado', ['ligado' => true])->assertStatus(422);

    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
    ($this->api)('PUT', 'recursos/cancelar_os', ['ligado' => false])->assertForbidden();
});

it('UC-CVMUD-02 remarcar guarda o motivo, só avisa o cliente quando a pessoa pede e recusa data passada ou equipe ocupada', function () {
    ($this->ligar)('mudar_instalacao');
    Event::fake([InstalacaoAgendada::class]);
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');
    ($this->instalar)($this->biz->id, $this->os->id, '2026-10-22 09:00:00', '2026-10-22 11:00:00');
    $base = ['motivo' => 'Chuva', 'responsavel' => 'clima'];

    ($this->api)('POST', "instalacoes/{$i}/remarcar", $base + ['inicio' => '2026-10-19 09:00', 'fim' => '2026-10-19 11:00'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$i}/remarcar", $base + ['inicio' => '2026-10-22 10:00', 'fim' => '2026-10-22 12:00'])->assertStatus(422);
    expect((string) DB::table('cv_instalacoes')->where('id', $i)->value('data_agendada'))->toBe('2026-10-21 09:00:00');

    // Mesmo dia, uma hora depois: a própria janela antiga não conta como conflito.
    ($this->api)('POST', "instalacoes/{$i}/remarcar", $base + ['inicio' => '2026-10-21 10:00', 'fim' => '2026-10-21 12:00'])->assertOk();
    $m = DB::table('comvis_os_mudancas')->where('instalacao_id', $i)->first();
    expect((string) DB::table('cv_instalacoes')->where('id', $i)->value('data_agendada'))->toBe('2026-10-21 10:00:00')
        ->and([$m->tipo, $m->motivo, $m->responsavel, (int) $m->business_id])->toBe(['instalacao_remarcada', 'Chuva', 'clima', $this->biz->id])
        ->and(json_decode($m->dados_json, true)['de']['inicio'])->toContain('2026-10-21T09:00');
    Event::assertNotDispatched(InstalacaoAgendada::class); // nada sai para o cliente sem alguém pedir
    expect(($this->ficha)()['historico'][0]['detalhe'])->toBe('de 21/10/2026 09:00 para 21/10/2026 10:00');

    ($this->api)('POST', "instalacoes/{$i}/remarcar", $base + ['inicio' => '2026-10-21 11:00', 'fim' => '2026-10-21 12:00', 'avisar_cliente' => true])->assertOk();
    Event::assertDispatchedTimes(InstalacaoAgendada::class, 1);
});

it('UC-CVMUD-03 cancelar a instalação libera a equipe e o horário', function () {
    ($this->ligar)('mudar_instalacao');
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');
    ($this->api)('POST', "instalacoes/{$i}/cancelar", ['motivo' => '', 'responsavel' => 'cliente'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$i}/cancelar", ['motivo' => 'Cliente desistiu da fachada', 'responsavel' => 'cliente'])->assertOk()->assertJson(['status' => 'cancelada']);
    ($this->api)('POST', "os/{$this->os->id}/instalacao", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 11:00', 'equipe' => [$this->instalador->id], 'veiculo' => 'Fiorino'])->assertCreated();
    ($this->api)('POST', "instalacoes/{$i}/remarcar", ['inicio' => '2026-10-25 09:00', 'fim' => '2026-10-25 11:00', 'motivo' => 'x', 'responsavel' => 'cliente'])->assertStatus(422);
});

it('UC-CVMUD-04 equipe foi e não instalou: só cobra quando a causa foi do cliente, e segura a entrega da OS', function () {
    ($this->ligar)('mudar_instalacao');
    ($this->etapa)('instalacao');
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-20 07:00:00', '2026-10-20 09:00:00');
    $futura = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-23 07:00:00', '2026-10-23 09:00:00');
    $dados = ['instalou_parte' => false, 'motivo' => 'Loja fechada', 'valor_cobrar' => 80];

    ($this->api)('POST', "instalacoes/{$i}/nao-deu", $dados + ['responsavel' => 'clima'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$futura}/nao-deu", $dados + ['responsavel' => 'cliente'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$i}/nao-deu", $dados + ['responsavel' => 'cliente'])->assertOk()->assertJson(['status' => 'aguardando_reagendamento']);
    $m = DB::table('comvis_os_mudancas')->where('instalacao_id', $i)->first();
    expect([$m->tipo, (float) $m->valor_cobrar])->toBe(['visita_improdutiva', 80.0]);

    DB::table('cv_instalacoes')->where('id', $futura)->update(['status' => 'cancelada']);
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$i}/remarcar", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 11:00', 'motivo' => 'Nova data', 'responsavel' => 'cliente'])->assertOk()->assertJson(['status' => 'agendada']);
});

it('UC-CVMUD-05 instalação incompleta guarda o que faltou', function () {
    ($this->ligar)('mudar_instalacao');
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-20 07:00:00', '2026-10-20 09:00:00');
    ($this->api)('POST', "instalacoes/{$i}/nao-deu", ['instalou_parte' => true, 'motivo' => 'Faltou a letra M', 'responsavel' => 'grafica'])->assertOk();
    expect(DB::table('comvis_os_mudancas')->where('instalacao_id', $i)->first(['tipo', 'motivo', 'valor_cobrar']))->toMatchArray(['tipo' => 'instalacao_incompleta', 'motivo' => 'Faltou a letra M', 'valor_cobrar' => '0.00']);
});

it('UC-CVMUD-06 [V0] a visita cobrada entra na venda como serviço; sem visita, a venda é a mesma de antes (dupla prova)', function () {
    $itens = [['descricao' => 'Faixa lona', 'largura_m' => '5.000', 'altura_m' => '1.000', 'quantidade' => 2, 'area_m2' => '10.000', 'subtotal' => '500.00', 'valor_acabamentos' => '0.00']];
    $cab = ['extras' => '0', 'custo_instalacao' => '100.00', 'custo_entrega' => '0', 'desconto' => '0', 'total' => '600.00'];
    $antes = OsViraVenda::montar($itens, $cab);
    $depois = OsViraVenda::montar($itens, $cab, [['valor' => '80.00', 'nota' => 'Visita']]);

    expect(OsViraVenda::montar($itens, $cab, []))->toBe($antes)
        ->and($antes['final_total'])->toBe(600.0)
        // caminho 1: conta à mão; caminho 2: soma das linhas
        ->and($depois['final_total'])->toBe(500.0 + 100.0 + 80.0)
        ->and(array_sum(array_column($depois['linhas'], 'valor')))->toBe(680.0)
        ->and(collect($depois['linhas'])->firstWhere('natureza', 'servico')['valor'])->toBe(180.0);
});

it('UC-CVMUD-07 [V0] cancelar com a produção começada mostra o gasto, sugere a parte feita e encerra tudo o que estava aberto', function () {
    ($this->ligar)('cancelar_os');
    ($this->etapa)('producao');
    $i = ($this->instalar)($this->biz->id, $this->os->id, '2026-10-23 07:00:00', '2026-10-23 09:00:00');
    $posto = (int) DB::table('pcp_postos')->insertGetId(['business_id' => $this->biz->id, 'codigo' => 'MUD-'.uniqid(), 'nome' => 'Plotter', 'tipo_custo' => 'maquina', 'custo_hora' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $prog = (int) DB::table('pcp_programacoes')->insertGetId(['business_id' => $this->biz->id, 'os_tipo' => 'comvis_os', 'os_id' => $this->os->id, 'posto_id' => $posto, 'bloco' => 1, 'trilha' => 1, 'ordem' => 1,
        'nome' => 'Impressão', 'status' => 'concluida', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $aberta = (int) DB::table('pcp_programacoes')->insertGetId(['business_id' => $this->biz->id, 'os_tipo' => 'comvis_os', 'os_id' => $this->os->id, 'posto_id' => $posto, 'bloco' => 2, 'trilha' => 1, 'ordem' => 1,
        'nome' => 'Acabamento', 'status' => 'pendente', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('pcp_apontamentos')->insert(['business_id' => $this->biz->id, 'os_tipo' => 'comvis_os', 'os_id' => $this->os->id, 'programacao_id' => $prog, 'user_id' => $this->user->id,
        'tipo' => 'fim', 'posto_id' => $posto, 'tipo_custo' => 'maquina', 'custo_hora' => 0, 'iniciado_por' => $this->user->id, 'momento' => now(), 'm2_impresso' => 4, 'origem' => 'manual', 'chave_idempotencia' => uniqid('t'), 'created_at' => now()]);

    // 4 de 10 m² impressos → 40% de 600,00 = 240,00.
    ($this->api)('GET', "os/{$this->os->id}/cancelamento")->assertOk()
        ->assertJson(['valor_os' => '600.00', 'm2_vendido' => '10.000', 'm2_impresso' => '4.000', 'feito' => '240.00', 'sugestao' => '240.00', 'gasto_completo' => false, 'instalacoes' => 1]);
    ($this->api)('POST', "os/{$this->os->id}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 600.01])->assertStatus(422);
    ($this->api)('POST', "os/{$this->os->id}/cancelar", ['motivo' => 'Desistiu', 'responsavel' => 'cliente', 'valor_cobrar' => 240])->assertOk()->assertJson(['etapa' => 'cancelada']);

    $os = DB::table('comvis_os')->where('id', $this->os->id)->first();
    $m = DB::table('comvis_os_mudancas')->where('os_id', $this->os->id)->where('tipo', 'os_cancelada')->first();
    expect($os->status_etapa)->toBe('cancelada')->and((float) $os->valor_total)->toBe(600.0)->and($os->transaction_id)->toBeNull()
        ->and((float) $m->valor_cobrar)->toBe(240.0)
        ->and(DB::table('cv_instalacoes')->where('id', $i)->value('status'))->toBe('cancelada')
        ->and(DB::table('pcp_programacoes')->where('id', $aberta)->value('status'))->toBe('cancelada')
        ->and(DB::table('pcp_programacoes')->where('id', $prog)->value('status'))->toBe('concluida');
    ($this->api)('POST', "os/{$this->os->id}/cancelar", ['motivo' => 'De novo', 'responsavel' => 'cliente', 'valor_cobrar' => 0])->assertStatus(422);
});

it('UC-CVMUD-08 com impressão em andamento, OS entregue ou já faturada, não cancela', function () {
    ($this->ligar)('cancelar_os');
    $corpo = ['motivo' => 'x', 'responsavel' => 'grafica', 'valor_cobrar' => 0];
    $a = DB::table('comvis_apontamentos')->insertGetId(['business_id' => $this->biz->id, 'os_id' => $this->os->id, 'operador_id' => $this->user->id, 'maquina' => 'Plotter', 'iniciado_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    ($this->api)('POST', "os/{$this->os->id}/cancelar", $corpo)->assertStatus(422);
    DB::table('comvis_apontamentos')->where('id', $a)->update(['finalizado_em' => now()]);
    ($this->etapa)('concluida');
    ($this->api)('POST', "os/{$this->os->id}/cancelar", $corpo)->assertStatus(422);
    expect(DB::table('comvis_os_mudancas')->where('os_id', $this->os->id)->exists())->toBeFalse();
});

it('UC-CVMUD-09 [V0] serviço de terceiro entra no custo real, segura a saída e, com defeito, tem de ser refeito', function () {
    ($this->ligar)('terceiros');
    ($this->etapa)('finalizando');
    $fornecedor = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'supplier', 'name' => 'Laser Sul', 'mobile' => '', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $alheio = (int) DB::table('contacts')->insertGetId(['business_id' => $this->outra->id, 'type' => 'supplier', 'name' => 'De fora', 'mobile' => '', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $corpo = ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'custo' => 120.5, 'prometido_para' => '2026-10-19'];

    ($this->api)('POST', "os/{$this->os->id}/terceiros", $corpo + ['fornecedor_id' => $alheio])->assertStatus(422);
    $t = ($this->api)('POST', "os/{$this->os->id}/terceiros", $corpo + ['fornecedor_id' => $fornecedor])->assertCreated()->json('id');
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertStatus(422);
    ($this->api)('POST', "terceiros/{$t}/volta", ['situacao' => 'com_defeito'])->assertStatus(422); // sem dizer o defeito
    ($this->api)('POST', "terceiros/{$t}/volta", ['situacao' => 'com_defeito', 'motivo' => 'Queimou a borda'])->assertOk();
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertStatus(422);
    $r = ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'custo' => 0, 'refaz_id' => $t])->assertCreated()->json('id');
    ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'refaz_id' => $t])->assertStatus(422);
    ($this->api)('POST', "terceiros/{$r}/volta", ['situacao' => 'recebido'])->assertOk();
    // Equipamento alugado custa, mas não segura a saída.
    ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'equipamento', 'descricao' => 'Munck', 'custo' => 300, 'prometido_para' => '2026-10-23'])->assertCreated();

    expect(app(PosCalculoDaOs::class)->daOs($this->biz->id, $this->os->id)['real']['terceiros'])->toBe('420.50') // 120,50 + 0 + 300,00
        ->and((float) DB::table('comvis_os')->where('id', $this->os->id)->value('valor_total'))->toBe(600.0);
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertOk();
});

it('UC-CVMUD-10 entrega em partes: nunca mais do que falta, a avaria volta a faltar, e só conclui com tudo entregue', function () {
    ($this->ligar)('entregas');
    ($this->etapa)('entrega');
    $item = (int) DB::table('comvis_os_itens')->where('os_id', $this->os->id)->value('id');
    $mov = fn (string $tipo, int $q, array $mais = []) => ($this->api)('POST', "os/{$this->os->id}/entregas", $mais + ['tipo' => $tipo, 'itens' => [['id' => $item, 'quantidade' => $q]], 'recebido_por' => 'Portaria', 'volumes' => 3]);

    $mov('entrega', 3)->assertStatus(422);
    $e = $mov('entrega', 1)->assertCreated()->assertJsonPath('saldo.0.falta', 1)->json('id');
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida'])->assertStatus(422);
    $mov('entrega', 1)->assertCreated()->assertJsonPath('saldo.0.falta', 0);
    $mov('avaria', 1, ['observacoes' => 'Amassou no caminho'])->assertCreated()->assertJsonPath('saldo.0.falta', 1);
    $mov('avaria', 2, ['observacoes' => 'x'])->assertStatus(422);
    $mov('entrega', 1)->assertCreated();
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida'])->assertOk();

    $pdf = ($this->api)('GET', "entregas/{$e}/etiquetas")->assertOk();
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
    $html = view('comunicacao-visual::pdf.etiquetas-volume', ['e' => (object) ['volumes' => 3, 'numero' => 'OS-1', 'cliente' => 'Loja', 'created_at' => now(), 'prateleira' => 'B2'], 'pecas' => '2 × Faixa lona', 'empresa' => 'Gráfica'])->render();
    expect($html)->toContain('1 de 3')->toContain('2 de 3')->toContain('3 de 3')->toContain('Prateleira B2')->toContain('2 × Faixa lona')->not->toContain('4 de 3');
});

it('UC-CVMUD-19 [V0] a mesma entrega enviada de novo não conta duas vezes, nem a última; outra entrega igual conta', function () {
    ($this->ligar)('entregas');
    ($this->etapa)('entrega');
    $item = (int) DB::table('comvis_os_itens')->where('os_id', $this->os->id)->value('id'); // 2 peças
    $gravar = fn (string $chave, int $q = 1) => ($this->api)('POST', "os/{$this->os->id}/entregas", ['tipo' => 'entrega', 'itens' => [['id' => $item, 'quantidade' => $q]], 'recebido_por' => 'Portaria', 'chave' => $chave]);
    [$um, $dois] = [(string) \Illuminate\Support\Str::uuid(), (string) \Illuminate\Support\Str::uuid()];

    $id = $gravar($um)->assertCreated()->assertJsonPath('saldo.0.falta', 1)->json('id');
    $gravar($um)->assertCreated()->assertJsonPath('id', $id)->assertJsonPath('saldo.0.falta', 1);
    $gravar($um, 2)->assertStatus(422); // a mesma chave com outra quantidade
    $ultima = $gravar($dois)->assertCreated()->assertJsonPath('saldo.0.falta', 0)->json('id');
    $gravar($dois)->assertCreated()->assertJsonPath('id', $ultima)->assertJsonPath('saldo.0.falta', 0);
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida'])->assertOk();
    $gravar($dois)->assertCreated()->assertJsonPath('id', $ultima); // a resposta que se perdeu, com a OS já concluída
    $gravar('nao-e-chave')->assertStatus(422);

    expect(DB::table('comvis_entregas')->where('os_id', $this->os->id)->count())->toBe(2)
        ->and((int) DB::table('comvis_entrega_itens')->where('os_item_id', $item)->sum('quantidade'))->toBe(2);
});

it('UC-CVMUD-11 pendência do local ou documento vencido trava o agendamento; segurança e carga travam a conclusão', function () {
    ($this->ligar)('pendencias');
    $agendar = fn () => ($this->api)('POST', "os/{$this->os->id}/instalacao", ['inicio' => '2026-10-23 09:00', 'fim' => '2026-10-23 11:00', 'equipe' => [$this->instalador->id]]);
    $criar = fn (string $t, string $d, ?string $v = null) => ($this->api)('POST', "os/{$this->os->id}/pendencias", ['tipo' => $t, 'descricao' => $d, 'validade' => $v])->assertCreated()->json('id');

    $local = $criar('local', 'Parede pintada');
    expect($agendar()->assertStatus(422)->json('message'))->toContain('Parede pintada');
    ($this->api)('PUT', "pendencias/{$local}", ['resolvida' => true])->assertOk();
    $doc = $criar('documento', 'Licença da prefeitura', '2026-10-22');
    ($this->api)('PUT', "pendencias/{$doc}", ['resolvida' => true])->assertOk();
    expect($agendar()->assertStatus(422)->json('message'))->toContain('22/10/2026');
    ($this->api)('PUT', "pendencias/{$doc}", ['resolvida' => true, 'validade' => '2027-01-31'])->assertOk();
    $criar('seguranca', 'Cinto e capacete conferidos');
    $i = $agendar()->assertCreated()->json('id'); // segurança não impede agendar

    expect(($this->api)('POST', "instalacoes/{$i}/concluir")->assertStatus(422)->json('message'))->toContain('Cinto e capacete');
    // Função desligada: a pendência não trava mais nada.
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'pendencias', false, null);
    expect(($this->api)('POST', "instalacoes/{$i}/concluir")->json('message'))->not->toContain('Cinto e capacete');
});

it('UC-CVMUD-12 chegou à etapa Entrega: grava desde quando está pronta e só avisa o cliente com a função ligada', function () {
    Event::fake([OsPronta::class]);
    ($this->etapa)('finalizando');
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertOk();
    expect((string) DB::table('comvis_os')->where('id', $this->os->id)->value('pronta_em'))->toBe('2026-10-20 08:00:00');
    Event::assertNotDispatched(OsPronta::class);

    ($this->ligar)('aviso_pronto');
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'finalizando', 'pronta_em' => null]);
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertOk();
    Event::assertDispatchedTimes(OsPronta::class, 1);
});

it('UC-CVMUD-28 o aviso de pronto que falha não derruba a etapa que já gravou', function () {
    ($this->ligar)('aviso_pronto');
    $tentou = 0;
    Event::forget(OsPronta::class); // só o ouvinte deste teste: o que manda o WhatsApp é de outro módulo
    Event::listen(OsPronta::class, function () use (&$tentou) {
        $tentou++;
        throw new RuntimeException('canal de saída fora do ar');
    });
    ($this->etapa)('finalizando');
    ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'entrega'])->assertOk();
    expect([$tentou, DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'), (string) DB::table('comvis_os')->where('id', $this->os->id)->value('pronta_em')])
        ->toBe([1, 'entrega', '2026-10-20 08:00:00']);
});

it('UC-CVMUD-13 [T0] OS, instalação, terceiro e pendência de outra empresa são 404 e ficam como estavam', function () {
    ($this->ligar)(...array_keys(RecursosDaGrafica::CATALOGO));
    $os = ($this->nova)($this->outra->id);
    $i = ($this->instalar)($this->outra->id, $os->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');
    $t = DB::table('comvis_terceiros')->insertGetId(['business_id' => $this->outra->id, 'os_id' => $os->id, 'descricao' => 'Laser', 'created_at' => now(), 'updated_at' => now()]);
    $p = DB::table('comvis_os_pendencias')->insertGetId(['business_id' => $this->outra->id, 'os_id' => $os->id, 'tipo' => 'local', 'descricao' => 'Parede', 'created_at' => now(), 'updated_at' => now()]);
    $item = (int) DB::table('comvis_os_itens')->where('os_id', $os->id)->value('id');
    foreach ([['POST', "instalacoes/{$i}/cancelar", ['motivo' => 'x', 'responsavel' => 'clima']], ['GET', "os/{$os->id}/cancelamento", []],
        ['POST', "os/{$os->id}/cancelar", ['motivo' => 'x', 'responsavel' => 'cliente', 'valor_cobrar' => 0]], ['POST', "os/{$os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'y']],
        ['POST', "terceiros/{$t}/volta", ['situacao' => 'recebido']], ['POST', "os/{$os->id}/entregas", ['tipo' => 'entrega', 'recebido_por' => 'z', 'itens' => [['id' => $item, 'quantidade' => 1]]]],
        ['POST', "os/{$os->id}/pendencias", ['tipo' => 'local', 'descricao' => 'y']], ['PUT', "pendencias/{$p}", ['resolvida' => true]],
        ['PUT', "os/{$os->id}/prateleira", ['prateleira' => 'A1']], ['POST', "os/{$os->id}/mudar-pedido", []], ['POST', "orcamentos/{$os->orcamento_id}/repetir", []],
        ['POST', "orcamentos/{$os->orcamento_id}/perder", ['motivo' => 'preco']]] as [$m, $rota, $dados]) {
        ($this->api)($m, $rota, $dados)->assertNotFound();
    }
    expect(DB::table('comvis_os')->where('id', $os->id)->value('status_etapa'))->toBe('arte')
        ->and(DB::table('cv_instalacoes')->where('id', $i)->value('status'))->toBe('agendada')
        ->and(DB::table('comvis_os_pendencias')->where('id', $p)->value('resolvida_em'))->toBeNull()
        ->and(DB::table('comvis_terceiros')->where('id', $t)->value('situacao'))->toBe('enviado');
});

it('UC-CVMUD-14 a peça pronta que ninguém busca aparece com os dias de espera, a mais antiga primeiro', function () {
    $nova = ($this->nova)($this->biz->id);
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'entrega', 'pronta_em' => '2026-10-10 15:00:00', 'prateleira' => 'B2']);
    DB::table('comvis_os')->where('id', $nova->id)->update(['status_etapa' => 'entrega', 'pronta_em' => '2026-10-19 15:00:00']);
    $lista = fn () => collect((new ReflectionMethod(\Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class, 'lista'))
        ->invoke(app(\Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class), $this->biz->id, 'entrega', false))->whereIn('id', [$this->os->id, $nova->id])->values();

    expect($lista()->pluck('pronta_ha_dias')->all())->toBe([null, null]); // desligada: como antes
    ($this->ligar)('entregas');
    expect($lista()->map(fn ($o) => [$o['id'], $o['pronta_ha_dias'], $o['prateleira']])->all())->toBe([[$this->os->id, 10, 'B2'], [$nova->id, 1, null]]);
});

it('UC-CVMUD-15 a ficha traz só o que está ligado, com o valor e o custo só para quem pode ver', function () {
    ($this->ligar)('terceiros', 'mudar_instalacao');
    DB::table('comvis_terceiros')->insert(['business_id' => $this->biz->id, 'os_id' => $this->os->id, 'descricao' => 'Laser', 'custo' => 120, 'prometido_para' => '2026-10-19', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('comvis_os_mudancas')->insert(['business_id' => $this->biz->id, 'os_id' => $this->os->id, 'tipo' => 'visita_improdutiva', 'motivo' => 'Fechado', 'responsavel' => 'cliente', 'valor_cobrar' => 80, 'created_at' => now(), 'updated_at' => now()]);
    $f = fn (bool $valor, bool $custo) => app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->biz->id, $this->os->id, $valor, $custo);

    $todos = $f(true, true);
    expect([$todos['terceiros'][0]['custo'], $todos['terceiros'][0]['atrasado'], $todos['historico'][0]['valor_cobrar'], $todos['entregas'], $todos['saldo']])->toBe([120.0, true, 80.0, [], []]);
    $sem = $f(false, false);
    expect([$sem['terceiros'][0]['custo'], $sem['historico'][0]['valor_cobrar']])->toBe([null, null]);
    expect(app(\Modules\ComunicacaoVisual\Services\MudancasDaFicha::class)->montar($this->outra->id, $this->os->id, true, true)['historico'])->toBe([]);
});

it('UC-CVMUD-17 a entrega registrada diz o que saiu', function () {
    ($this->ligar)('entregas');
    ($this->etapa)('entrega');
    $item = (int) DB::table('comvis_os_itens')->where('os_id', $this->os->id)->value('id');
    ($this->api)('POST', "os/{$this->os->id}/entregas", ['tipo' => 'entrega', 'recebido_por' => 'Ana', 'itens' => [['id' => $item, 'quantidade' => 1]]])->assertCreated();
    expect(($this->ficha)()['entregas'][0]['pecas'])->toBe([['descricao' => 'Faixa lona', 'quantidade' => 1]])
        ->and(($this->ficha)()['saldo'][0]['falta'])->toBe(1);
    // Entregue de uma vez, sem registrar entrega: a ficha não diz que falta.
    DB::table('comvis_entrega_itens')->delete();
    DB::table('comvis_entregas')->where('os_id', $this->os->id)->delete();
    ($this->etapa)('concluida');
    expect([($this->ficha)()['saldo'][0]['entregue'], ($this->ficha)()['saldo'][0]['falta']])->toBe([2, 0]);
});

it('UC-CVMUD-18 OS cancelada ainda fecha o que ficou fora: serviço do terceiro e peça do cliente', function () {
    ($this->ligar)('terceiros', 'pecas_do_cliente');
    $t = ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Laser'])->assertCreated()->json('id');
    $p = ($this->api)('POST', "os/{$this->os->id}/pecas-do-cliente", ['descricao' => 'Placa', 'estado' => 'Sem marcas', 'conferido_com' => 'Ana'])->assertCreated()->json('id');
    ($this->etapa)('cancelada');

    ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Outro'])->assertStatus(422);
    ($this->api)('POST', "terceiros/{$t}/volta", ['situacao' => 'cancelado', 'motivo' => 'OS cancelada'])->assertOk();
    ($this->api)('POST', "pecas-do-cliente/{$p}/devolver", ['devolvida_a' => 'Ana'])->assertOk();
    expect(DB::table('comvis_terceiros')->where('id', $t)->value('situacao'))->toBe('cancelado')
        ->and(DB::table('comvis_pecas_do_cliente')->where('id', $p)->value('devolvida_a'))->toBe('Ana');
});

/*
 * Função desligada não prende a OS (UC-CVMUD-24..26). A gráfica liga, usa e desliga com algo em aberto: a rota que daria
 * baixa responde 404 (ExigeRecurso), então a pendência que ficou no banco não pode segurar a etapa. O registro fica.
 */
it('UC-CVMUD-24 [T0] serviço no terceiro com a função desligada não prende a OS; ligada de novo, o mesmo registro volta a segurar', function () {
    config(['inertia.ssr.enabled' => false]);
    ($this->ligar)('terceiros');
    ($this->etapa)('finalizando');
    $t = ($this->api)('POST', "os/{$this->os->id}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser'])->assertCreated()->json('id');
    $ir = fn (string $etapa) => ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => $etapa]);
    $travas = fn () => $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])
        ->json('GET', "/comunicacao-visual/ordens/{$this->os->id}")->assertOk()->viewData('page')['props']['travas'];
    $chave = fn (int $biz, bool $ligada) => app(RecursosDaGrafica::class)->definir($biz, 'terceiros', $ligada, null);

    // Ligada, nada muda: a saída é recusada e a ficha diz por quê. A chave da empresa vizinha não conta.
    $chave($this->outra->id, false);
    expect($ir('entrega')->assertStatus(422)->json('message'))->toContain('Corte a laser')
        ->and($travas()['entrega'])->toContain('Corte a laser');

    // Desligada com o serviço ainda fora: registrar a volta responde 404 e a OS segue, mesmo com a vizinha ligada.
    $chave($this->biz->id, false);
    $chave($this->outra->id, true);
    ($this->api)('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertNotFound();
    expect($travas())->toBe([]);
    $ir('entrega')->assertOk();
    expect(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('entrega')
        ->and(DB::table('comvis_terceiros')->where('id', $t)->value('situacao'))->toBe('enviado'); // o registro fica

    // Ligada de novo, o mesmo registro volta a segurar, e a baixa volta a existir.
    $chave($this->biz->id, true);
    expect($ir('concluida')->assertStatus(422)->json('message'))->toContain('Corte a laser');
    ($this->api)('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertOk();
    $ir('concluida')->assertOk();
});

it('UC-CVMUD-25 [T0] entrega em partes com a função desligada não prende a OS, e o que saiu continua registrado', function () {
    ($this->ligar)('entregas');
    ($this->etapa)('entrega');
    $item = (int) DB::table('comvis_os_itens')->where('os_id', $this->os->id)->value('id'); // 2 faixas
    $entregar = fn () => ($this->api)('POST', "os/{$this->os->id}/entregas", ['tipo' => 'entrega', 'itens' => [['id' => $item, 'quantidade' => 1]], 'recebido_por' => 'Portaria']);
    $concluir = fn () => ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida']);

    // Ligada, nada muda: saiu 1 de 2 e a OS não conclui.
    $entregar()->assertCreated()->assertJsonPath('saldo.0.falta', 1);
    expect($concluir()->assertStatus(422)->json('message'))->toContain('Falta entregar')->toContain('Faixa lona');

    // Desligada com 1 faixa por entregar: registrar o resto responde 404, e a OS conclui.
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'entregas', false, null);
    $entregar()->assertNotFound();
    $concluir()->assertOk();
    expect(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('concluida')
        ->and(DB::table('comvis_entregas')->where('os_id', $this->os->id)->count())->toBe(1) // o registro fica
        ->and((float) DB::table('comvis_os')->where('id', $this->os->id)->value('valor_total'))->toBe(600.0); // o valor da OS não muda
});

it('UC-CVMUD-26 [T0] peça do cliente guardada com a função desligada não prende a OS, e a devolução ainda se registra ao ligar', function () {
    ($this->ligar)('pecas_do_cliente');
    $p = ($this->api)('POST', "os/{$this->os->id}/pecas-do-cliente", ['descricao' => 'Placa antiga', 'estado' => 'Sem marcas', 'conferido_com' => 'Ana'])->assertCreated()->json('id');
    ($this->etapa)('entrega');
    $concluir = fn () => ($this->api)('POST', "os/{$this->os->id}/etapa", ['etapa' => 'concluida']);
    $devolver = fn () => ($this->api)('POST', "pecas-do-cliente/{$p}/devolver", ['devolvida_a' => 'Ana']);

    // Ligada, nada muda: a OS não conclui antes da devolução.
    expect($concluir()->assertStatus(422)->json('message'))->toContain('Placa antiga');

    // Desligada com a peça ainda na gráfica: devolver responde 404, e a OS conclui.
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'pecas_do_cliente', false, null);
    $devolver()->assertNotFound();
    $concluir()->assertOk();
    expect(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('concluida')
        ->and(DB::table('comvis_pecas_do_cliente')->where('id', $p)->value('devolvida_em'))->toBeNull(); // o registro fica

    // Ligada de novo, a peça continua lá para a devolução ser registrada.
    ($this->ligar)('pecas_do_cliente');
    $devolver()->assertOk();
    expect(DB::table('comvis_pecas_do_cliente')->where('id', $p)->value('devolvida_a'))->toBe('Ana');
});
