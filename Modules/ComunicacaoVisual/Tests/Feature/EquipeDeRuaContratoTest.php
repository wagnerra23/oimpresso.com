<?php
// @covers-us US-COMVIS-064
// @covers-us US-COMVIS-065

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Services\CustoDeCampo;
use Modules\ComunicacaoVisual\Services\EquipeDeRua;
use Modules\ComunicacaoVisual\Services\ExtrasNoLocal;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Modules\ComunicacaoVisual\Services\PendenciasDaOs;
use Modules\ComunicacaoVisual\Services\PosCalculoDaOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Equipe de rua: o dia, chegada e saída, ocorrência, material gasto, treinamento, custo e serviço a mais.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Dia.casos.md` UC-CVRUA-01..12.
 * O link público do serviço a mais com a função desligada: `ExtraPublico.casos.md` UC-CVRUA-35.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_extras')) {
        $this->markTestSkipped('Requer MySQL com a migration da equipe de rua.');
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
    $this->ana = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    $this->beto = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    $this->como = fn ($quem, string $m, string $rota, array $d = []) => $this->actingAs($quem)
        ->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $quem->id])->json($m, "/comunicacao-visual/{$rota}", $d);
    $this->api = fn (string $m, string $rota, array $d = []) => ($this->como)($this->user, $m, "api/{$rota}", $d);
    $this->ligar = fn (string ...$r) => array_map(fn ($x) => app(RecursosDaGrafica::class)->definir($this->biz->id, $x, true, null), $r);
    $this->novaOs = function (int $biz, string $etapa = 'instalacao', string $cidade = 'Cidade A', float $instalacao = 300) {
        $cli = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente R '.uniqid(), 'mobile' => '48 90000-0000', 'address_line_1' => 'Rua R', 'numero' => '1', 'city' => $cidade, 'created_by' => $this->user->id,
            'created_at' => now(), 'updated_at' => now()]);
        $orc = DB::table('comvis_orcamentos')->insertGetId(['business_id' => $biz, 'numero' => 'R'.substr(uniqid(), -9), 'contato_id' => $cli, 'data_emissao' => '2026-10-10', 'status' => 'aprovado', 'subtotal' => 700, 'custo_instalacao' => $instalacao,
            'total' => 700 + $instalacao, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('comvis_os')->insertGetId(['business_id' => $biz, 'numero' => 'R-'.substr(uniqid(), -9), 'orcamento_id' => $orc, 'status_etapa' => $etapa, 'valor_total' => 700 + $instalacao, 'data_prazo' => '2026-10-21',
            'created_at' => now(), 'updated_at' => now()]);
    };
    $this->instalacao = fn (int $biz, int $os, array $equipe, array $x = []) => (int) DB::table('cv_instalacoes')->insertGetId($x + ['business_id' => $biz, 'os_id' => $os, 'equipe_user_ids_json' => json_encode($equipe), 'veiculo' => 'Van',
        'data_agendada' => '2026-10-20 09:00:00', 'data_fim' => '2026-10-20 12:00:00', 'status' => 'agendada', 'created_at' => now(), 'updated_at' => now()]);
    $this->os = ($this->novaOs)($this->biz->id);
    $this->inst = ($this->instalacao)($this->biz->id, $this->os, [$this->ana->id, $this->beto->id]);
    $this->regra = fn (string $tipo, float $valor) => DB::table('comvis_regras_preco')->insert(['business_id' => $this->biz->id, 'tipo' => $tipo, 'nome' => $tipo, 'modo' => 'unidade', 'valor' => $valor, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVRUA-01 desligada, nada muda; ligada, pedido que não ficou pronto não é instalado', function () {
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertNotFound();
    DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => 'producao']);
    app(EquipeDeRua::class)->exigirPronta($this->biz->id, $this->os); // desligada: não recusa
    ($this->ligar)('equipe_de_rua');
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ainda não está pronta'));
    ($this->api)('POST', "instalacoes/{$this->inst}/concluir")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ainda não está pronta'));
    foreach (EquipeDeRua::ETAPAS_PRONTAS as $etapa) {
        DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => $etapa]);
        app(EquipeDeRua::class)->exigirPronta($this->biz->id, $this->os);
    }
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk()->assertJsonPath('status', 'em_execucao');
});

it('UC-CVRUA-02 chegada e saída somam os minutos de várias idas e viram custo da OS', function () {
    ($this->ligar)('equipe_de_rua');
    ($this->regra)('custo_hora_campo', 40);
    ($this->api)('POST', "instalacoes/{$this->inst}/sair")->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422);
    Carbon::setTestNow('2026-10-20 10:30:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/sair")->assertOk()->assertJsonPath('minutos_no_local', 150);
    Carbon::setTestNow('2026-10-21 08:00:00'); // segundo dia
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
    Carbon::setTestNow('2026-10-21 08:30:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/sair")->assertOk()->assertJsonPath('minutos_no_local', 180);
    // [V0] conta à mão: 3 h × 2 pessoas × 40 = 240, contra 300 previstos.
    expect(app(CustoDeCampo::class)->daOs($this->biz->id, $this->os))->toBe(['previsto' => '300.00', 'mao_de_obra' => '240.00', 'material' => '0.00', 'danos' => '0.00', 'terceiros' => '0.00', 'total' => '240.00', 'horas' => 6.0, 'sem_custo_da_hora' => false])
        ->and(app(PosCalculoDaOs::class)->daOs($this->biz->id, $this->os)['real']['campo'])->toBe('240.00');
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'equipe_de_rua', false, null);
    expect(app(PosCalculoDaOs::class)->daOs($this->biz->id, $this->os)['real'])->not->toHaveKey('campo');
});

it('UC-CVRUA-03 a lista de segurança e a de carga são conferidas antes de começar', function () {
    ($this->ligar)('equipe_de_rua', 'pendencias');
    $p = app(PendenciasDaOs::class)->criar($this->biz->id, $this->os, 'seguranca', 'Cinto e capacete', null, null);
    $c = app(PendenciasDaOs::class)->criar($this->biz->id, $this->os, 'carga', 'Furadeira', null, null);
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422);
    app(PendenciasDaOs::class)->resolver($this->biz->id, $p->id, true, null);
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Furadeira'));
    app(PendenciasDaOs::class)->resolver($this->biz->id, $c->id, true, null);
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
});

it('UC-CVRUA-04 análise de risco assinada no dia libera o começo, e a de ontem não vale', function () {
    ($this->ligar)('equipe_de_rua');
    DB::table('cv_instalacoes')->where('id', $this->inst)->update(['exige_json' => '["risco"]']);
    ($this->api)('POST', "instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'risco', 'descricao' => 'Análise', 'dados' => ['itens' => ['Rede elétrica perto']]])->assertStatus(422); // sem assinatura
    Carbon::setTestNow('2026-10-19 17:00:00');
    $assinar = fn () => ($this->api)('POST', "instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'risco', 'descricao' => 'Análise', 'dados' => ['itens' => ['Rede elétrica perto', 'Calçada isolada'], 'assinado_por' => 'Responsável T']])->assertCreated();
    $assinar();
    Carbon::setTestNow('2026-10-20 09:00:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'análise de risco'));
    $assinar();
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
});

it('UC-CVRUA-05 o dia mostra instalações e visitas na ordem da hora, com o caminho e o telefone, inclusive a que dura dias', function () {
    ($this->ligar)('equipe_de_rua', 'visitas');
    $longa = ($this->instalacao)($this->biz->id, ($this->novaOs)($this->biz->id, 'instalacao', 'Cidade B'), [$this->ana->id], ['data_agendada' => '2026-10-19 13:00:00', 'data_fim' => '2026-10-21 17:00:00', 'ida' => 'manutencao']);
    DB::table('comvis_visitas')->insert(['business_id' => $this->biz->id, 'tipo' => 'interna', 'tecnico_id' => $this->ana->id, 'inicio' => '2026-10-20 14:00:00', 'fim' => '2026-10-20 15:00:00', 'status' => 'agendada', 'endereco' => 'Rua C, 3', 'telefone_local' => '48 1', 'created_at' => now(), 'updated_at' => now()]);
    $d = app(EquipeDeRua::class)->dia($this->biz->id, $this->ana->id, Carbon::parse('2026-10-20'));
    expect(array_column($d['itens'], 'tipo'))->toBe(['manutencao', 'instalacao', 'visita'])->and($d['itens'][0]['id'])->toBe($longa)
        ->and($d['itens'][1]['telefone'])->toBe('48 90000-0000')
        ->and(urldecode((string) $d['rota']))->toContain('destination=Rua C, 3')->toContain('waypoints=Rua R, 1, Cidade B|Rua R, 1, Cidade A');
    expect(array_column(app(EquipeDeRua::class)->dia($this->biz->id, $this->beto->id, Carbon::parse('2026-10-20'))['itens'], 'id'))->toBe([$this->inst])
        ->and(app(EquipeDeRua::class)->dia($this->biz->id, null, Carbon::parse('2026-10-20'))['itens'])->toHaveCount(3)
        ->and(app(EquipeDeRua::class)->dia($this->outra->id, null, Carbon::parse('2026-10-20'))['itens'])->toBe([]);
    ($this->como)($this->ana, 'GET', 'dia')->assertOk();
});

it('UC-CVRUA-06 quem é da rua abre só as instalações da equipe dele, e nenhuma traz preço', function () {
    ($this->ligar)('equipe_de_rua', 'extras_no_local');
    $deOutros = ($this->instalacao)($this->biz->id, $this->os, [$this->user->id]);
    ($this->como)($this->ana, 'GET', "instalacoes/{$this->inst}")->assertOk();
    ($this->como)($this->ana, 'GET', "instalacoes/{$deOutros}")->assertNotFound();
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$deOutros}/chegar")->assertNotFound();
    ($this->como)($this->ana, 'GET', "api/instalacoes/{$deOutros}/comprovante")->assertNotFound();
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/chegar")->assertOk();
    ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => 'Mais um ponto', 'valor' => 80])->assertCreated();
    $r = $this->actingAs($this->ana)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->ana->id])
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion()])->get("/comunicacao-visual/instalacoes/{$this->inst}")->assertOk();
    expect($r->json('props.campo.extras.0.valor'))->toBeNull()->and($r->json('props.campo.extras.0.descricao'))->toBe('Mais um ponto');
    ($this->como)($this->ana, 'GET', 'ordens')->assertForbidden();
});

it('UC-CVRUA-07 dano no local guarda foto, responsável, custo e acerto; só o da gráfica pesa no custo', function () {
    ($this->ligar)('equipe_de_rua');
    ($this->api)('POST', "instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'dano', 'descricao' => 'Vidro trincou'])->assertStatus(422);
    $o = ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'dano', 'descricao' => 'Vidro trincou', 'responsavel' => 'grafica', 'custo' => 150])->assertCreated()->json('id');
    ($this->api)('POST', "instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'dano', 'descricao' => 'Piso já riscado', 'responsavel' => 'cliente', 'custo' => 500])->assertCreated();
    ($this->como)($this->ana, 'POST', 'api/fotos', ['dono' => 'ocorrencia', 'dono_id' => $o, 'momento' => 'avaria', 'arquivo' => UploadedFile::fake()->image('v.jpg')])->assertCreated();
    ($this->como)($this->ana, 'POST', "api/ocorrencias/{$o}/acerto", ['acerto' => 'x'])->assertForbidden();
    ($this->api)('POST', "ocorrencias/{$o}/acerto", ['acerto' => 'A gráfica paga o vidro', 'custo' => 180])->assertOk();
    $l = DB::table('comvis_ocorrencias')->where('id', $o)->first();
    expect([(float) $l->custo, $l->acerto, $l->resolvida_em !== null])->toBe([180.0, 'A gráfica paga o vidro', true])
        ->and(app(CustoDeCampo::class)->daOs($this->biz->id, $this->os)['danos'])->toBe('180.00');
});

it('UC-CVRUA-08 diário de obra guarda equipe, clima, avanço e foto', function () {
    ($this->ligar)('equipe_de_rua');
    $o = ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'diario', 'descricao' => 'Montamos a estrutura', 'dados' => ['clima' => 'Sol', 'avanco_pct' => 140]])->assertCreated()->json('id');
    ($this->como)($this->ana, 'POST', 'api/fotos', ['dono' => 'ocorrencia', 'dono_id' => $o, 'arquivo' => UploadedFile::fake()->image('d.jpg')])->assertCreated();
    expect(json_decode((string) DB::table('comvis_ocorrencias')->where('id', $o)->value('dados_json'), true))->toEqual(['clima' => 'Sol', 'avanco_pct' => 100, 'equipe' => [$this->ana->id, $this->beto->id]])
        ->and(DB::table('comvis_fotos')->where('dono', 'ocorrencia')->where('dono_id', $o)->count())->toBe(1);
});

it('UC-CVRUA-09 [V0] material gasto no local sai do estoque, ao custo do lote', function () {
    ($this->ligar)('equipe_de_rua');
    $p = ProdutoDeCampo::criar($this->biz->id, $this->user->id, 100, 2.5);
    $local = $p['location_id'];
    ($this->api)('POST', "instalacoes/{$this->inst}/material", ['variation_id' => $p['variation_id'], 'quantidade' => 101, 'location_id' => $local])->assertStatus(422);
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/material", ['variation_id' => $p['variation_id'], 'quantidade' => 12, 'location_id' => $local])->assertCreated();
    // Dois caminhos: 12 × 2,50 = 30 no custo, e 100 − 12 = 88 no saldo do local.
    expect(app(CustoDeCampo::class)->daOs($this->biz->id, $this->os)['material'])->toBe('30.00')
        ->and((float) DB::table('variation_location_details')->where('variation_id', $p['variation_id'])->where('location_id', $local)->value('qty_available'))->toBe(88.0)
        ->and((float) DB::table('purchase_lines')->where('variation_id', $p['variation_id'])->value('mfg_quantity_used'))->toBe(12.0);
    $alheio = ProdutoDeCampo::criar($this->outra->id, $this->user->id, 5, 1);
    ($this->api)('POST', "instalacoes/{$this->inst}/material", ['variation_id' => $alheio['variation_id'], 'quantidade' => 1, 'location_id' => $local])->assertNotFound();
    ($this->api)('POST', "instalacoes/{$this->inst}/material", ['variation_id' => $p['variation_id'], 'quantidade' => 1, 'location_id' => $alheio['location_id']])->assertStatus(422);
});

it('UC-CVRUA-19 [V0] baixa por engano: o material volta ao lote e ao saldo, e o custo sai da OS', function () {
    ($this->ligar)('equipe_de_rua');
    $p = ProdutoDeCampo::criar($this->biz->id, $this->user->id, 100, 2.5);
    $saldo = fn () => [(float) DB::table('variation_location_details')->where('variation_id', $p['variation_id'])->where('location_id', $p['location_id'])->value('qty_available'), (float) DB::table('purchase_lines')->where('variation_id', $p['variation_id'])->value('mfg_quantity_used'), app(CustoDeCampo::class)->daOs($this->biz->id, $this->os)['material']];
    $gastar = fn (float $q) => ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/material", ['variation_id' => $p['variation_id'], 'quantidade' => $q, 'location_id' => $p['location_id']])->assertCreated()->json('id');
    $engano = $gastar(12);
    $gastar(4);
    expect($saldo())->toBe([84.0, 16.0, '40.00']); // 16 × 2,50
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/material/{$engano}/desfazer")->assertOk();
    expect($saldo())->toBe([96.0, 4.0, '10.00']);
    ($this->api)('POST', "instalacoes/{$this->inst}/material/{$engano}/desfazer")->assertStatus(422); // uma vez só
    expect($saldo())->toBe([96.0, 4.0, '10.00'])
        ->and(json_decode((string) DB::table('comvis_ocorrencias')->where('id', $engano)->value('dados_json'), true)['custo_devolvido'])->toBe('30.00');
    $outra = ($this->instalacao)($this->biz->id, $this->os, [$this->beto->id]);
    ($this->api)('POST', "instalacoes/{$outra}/material/{$engano}/desfazer")->assertNotFound(); // é da outra ida
    DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => 'concluida']);
    ($this->api)('POST', "instalacoes/{$this->inst}/material/".DB::table('comvis_ocorrencias')->where('instalacao_id', $this->inst)->max('id').'/desfazer')->assertStatus(422);
});

it('UC-CVRUA-20 saída esquecida não vira três dias de trabalho: pede a hora, e concluir usa a do último comprovante', function () {
    ($this->ligar)('equipe_de_rua', 'mudar_instalacao');
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk(); // 20/10 às 8h
    Carbon::setTestNow('2026-10-23 08:00:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/sair")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Informe a hora em que a equipe saiu'));
    ($this->api)('POST', "instalacoes/{$this->inst}/sair", ['quando' => '2026-10-20 07:00'])->assertStatus(422); // antes de chegar
    ($this->api)('POST', "instalacoes/{$this->inst}/sair", ['quando' => 'ontem à tarde'])->assertStatus(422);
    ($this->api)('POST', "instalacoes/{$this->inst}/sair", ['quando' => '2026-10-20 11:30'])->assertOk()->assertJsonPath('minutos_no_local', 210);
    // Outra ida, à noite, atravessando a meia-noite: vale.
    Carbon::setTestNow('2026-10-23 22:00:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
    Carbon::setTestNow('2026-10-24 02:00:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/sair")->assertOk()->assertJsonPath('minutos_no_local', 450);
    // Fecha sozinha: hora do comprovante; sem ele, o fim marcado; sem nada, zero minuto.
    $nova = fn (array $x = []) => ($this->instalacao)($this->biz->id, $this->os, [$this->ana->id], $x + ['chegada_em' => '2026-10-20 09:00:00', 'status' => 'em_execucao']);
    $minutos = function (int $id) {
        $i = \Modules\ComunicacaoVisual\Entities\Instalacao::query()->findOrFail($id);
        app(EquipeDeRua::class)->encerrarIda($this->biz->id, $i);

        return $i->minutos_no_local;
    };
    $comFoto = $nova();
    DB::table('cv_instalacao_comprovantes')->insert(['business_id' => $this->biz->id, 'instalacao_id' => $comFoto, 'tipo' => 'foto_depois', 'created_at' => '2026-10-20 10:45:00', 'updated_at' => '2026-10-20 10:45:00']);
    expect([$minutos($comFoto), $minutos($nova()), $minutos($nova(['data_fim' => '2026-10-19 12:00:00']))])->toBe([105, 180, 0]);
});

it('UC-CVRUA-21 [V0] ida perdida também custa: fecha o tempo no local, ou o informado por quem não registrou a chegada', function () {
    ($this->ligar)('equipe_de_rua', 'mudar_instalacao');
    ($this->regra)('custo_hora_campo', 40);
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
    Carbon::setTestNow('2026-10-20 09:30:00');
    $naoDeu = ['instalou_parte' => false, 'motivo' => 'Loja fechada', 'responsavel' => 'cliente'];
    ($this->api)('POST', "instalacoes/{$this->inst}/nao-deu", $naoDeu)->assertOk();
    // 1h30 × 2 pessoas × 40 = 120
    expect(app(CustoDeCampo::class)->daOs($this->biz->id, $this->os)['mao_de_obra'])->toBe('120.00');
    $sem = ($this->instalacao)($this->biz->id, $this->os, [$this->ana->id], ['data_agendada' => '2026-10-20 09:00:00']);
    ($this->api)('POST', "instalacoes/{$sem}/nao-deu", $naoDeu + ['minutos' => 45])->assertOk();
    expect(app(CustoDeCampo::class)->daOs($this->biz->id, $this->os)['mao_de_obra'])->toBe('150.00'); // mais 0h45 × 40
});

it('UC-CVRUA-22 dois cliques ao mesmo tempo e dado que o banco recusa viram aviso, não erro 500', function () {
    $c = new class { use \Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso; public function rodar(\Closure $f) { return $this->tentar($f); } };
    $erro = fn (string $m) => fn () => throw new \Illuminate\Database\QueryException('mysql', 'x', [], new \PDOException($m));
    $aviso = fn (\Closure $f) => [($r = $c->rodar($f))->getStatusCode(), $r->getData(true)['message']];
    expect($aviso($erro('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock')))->toBe([409, 'Outra pessoa mexeu nisto agora mesmo. Tente de novo.'])
        ->and($aviso(fn () => throw new \Illuminate\Database\DeadlockException('SQLSTATE[HY000]: 1205 Lock wait timeout exceeded'))[0])->toBe(409)
        ->and($aviso($erro('SQLSTATE[23000]: 1062 Duplicate entry'))[0])->toBe(409)
        ->and($aviso($erro("SQLSTATE[22007]: 1292 Incorrect datetime value: 'abc'"))[0])->toBe(422)
        ->and($aviso(fn () => Carbon::parse('dia de São Nunca'))[0])->toBe(422);
    expect(fn () => $c->rodar($erro('SQLSTATE[42S02]: 1146 Table does not exist')))->toThrow(\Illuminate\Database\QueryException::class); // erro de verdade continua erro
});

it('UC-CVRUA-10 sem treinamento em dia a pessoa não é escalada, nem ao remarcar', function () {
    $agendar = fn (array $x = []) => ($this->api)('POST', "os/{$this->os}/instalacao", $x + ['inicio' => '2026-10-28 09:00', 'fim' => '2026-10-28 11:00', 'equipe' => [$this->ana->id], 'exige' => ['altura']]);
    $agendar(['inicio' => '2026-10-27 09:00', 'fim' => '2026-10-27 11:00'])->assertCreated(); // desligada: não trava
    ($this->ligar)('treinamentos', 'mudar_instalacao');
    $agendar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não tem treinamento'));
    ($this->api)('PUT', 'treinamentos', ['user_id' => $this->ana->id, 'tipo' => 'altura', 'validade' => '2026-10-27'])->assertOk();
    $agendar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'vence em 27/10/2026'));
    ($this->api)('PUT', 'treinamentos', ['user_id' => $this->ana->id, 'tipo' => 'altura', 'validade' => '2026-10-28'])->assertOk();
    $id = $agendar()->assertCreated()->json('id');
    $agendar(['inicio' => '2026-10-29 09:00', 'fim' => '2026-10-29 11:00', 'exige' => []])->assertCreated(); // não exige: passa
    ($this->api)('POST', "instalacoes/{$id}/remarcar", ['inicio' => '2026-10-30 09:00', 'fim' => '2026-10-30 11:00', 'motivo' => 'Chuva', 'responsavel' => 'clima'])->assertStatus(422);
    expect(DB::table('comvis_treinamentos')->where('user_id', $this->ana->id)->count())->toBe(1);
    ($this->api)('PUT', 'treinamentos', ['user_id' => $this->usuarioComPermissoes([], $this->outra)->id, 'tipo' => 'altura', 'validade' => '2027-01-01'])->assertStatus(422);
});

it('UC-CVRUA-11 [V0] serviço a mais só é cobrado com o sim do cliente pelo link, e entra na venda', function () {
    ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => 'Trocar disjuntor', 'valor' => 120])->assertNotFound();
    ($this->ligar)('extras_no_local');
    $pedir = fn (string $s, float $v) => basename((string) ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => $s, 'valor' => $v])->assertCreated()->json('link'));
    [$sim, $nao, $velho] = [$pedir('Trocar disjuntor', 120), $pedir('Pintar parede', 300), $pedir('Outro', 50)];
    expect(DB::table('comvis_extras')->where('os_id', $this->os)->pluck('token_hash')->all())->not->toContain($sim);
    $linhas = fn () => (new ReflectionMethod(OsViraVenda::class, 'visitasACobrar'))->invoke(app(OsViraVenda::class), $this->biz->id, $this->os);
    expect($linhas())->toBe([]);
    auth()->logout();
    $this->flushSession();
    $this->get("/extra-cv/{$sim}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->post("/extra-cv/{$sim}", ['aceita' => 1, 'nome' => ''])->assertSessionHasErrors('nome');
    $this->post("/extra-cv/{$sim}", ['aceita' => 1, 'nome' => 'Cliente T'])->assertRedirect("/extra-cv/{$sim}");
    $this->post("/extra-cv/{$sim}", ['aceita' => 1, 'nome' => 'Cliente T'])->assertSessionHasErrors('decisao'); // uma vez só
    $this->post("/extra-cv/{$nao}", ['aceita' => 0, 'nome' => 'Cliente T'])->assertRedirect();
    Carbon::setTestNow('2026-10-22 09:00:00');
    $this->post("/extra-cv/{$velho}", ['aceita' => 1, 'nome' => 'Cliente T'])->assertSessionHasErrors('decisao'); // venceu
    $this->get('/extra-cv/'.str_repeat('a', 48))->assertNotFound();
    // Conta à mão: 1000 do orçamento + 120 = 1120.
    expect($linhas())->toBe([['valor' => '120.00', 'nota' => 'Trocar disjuntor, aceito em 20/10/2026']]);
    $venda = OsViraVenda::montar([['descricao' => 'Placa', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'area_m2' => 1, 'subtotal' => '700.00', 'valor_acabamentos' => '0.00']],
        ['extras' => '0', 'custo_instalacao' => '300.00', 'custo_entrega' => '0', 'desconto' => '0', 'total' => '1000.00'], $linhas());
    expect($venda['final_total'])->toBe(1120.0);
    DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => 'concluida']);
    ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => 'Tarde', 'valor' => 1])->assertStatus(422);
});

it('UC-CVRUA-12 [V0] instalador ganha por instalação feita, a refação não conta, e o prazo e o remarcado aparecem', function () {
    ($this->ligar)('equipe_de_rua');
    ($this->regra)('pagamento_instalacao', 35);
    $feita = fn (array $equipe, string $quando, array $x = []) => ($this->instalacao)($this->biz->id, $this->os, $equipe, $x + ['status' => 'concluida', 'data_realizada' => $quando, 'minutos_no_local' => 60]);
    $a = $feita([$this->ana->id, $this->beto->id], '2026-10-21 10:00:00'); // no prazo (21/10)
    $feita([$this->ana->id], '2026-10-22 10:00:00'); // fora do prazo
    $feita([$this->ana->id], '2026-10-22 15:00:00', ['ida' => 'garantia']); // refação
    $feita([$this->ana->id], '2026-11-02 15:00:00'); // fora do período
    DB::table('comvis_os_mudancas')->insert(['business_id' => $this->biz->id, 'os_id' => $this->os, 'instalacao_id' => $a, 'tipo' => 'instalacao_remarcada', 'motivo' => 'Chuva', 'responsavel' => 'clima', 'created_at' => now(), 'updated_at' => now()]);
    $l = collect(($this->api)('GET', 'equipe-de-rua/desempenho?de=2026-10-01&ate=2026-10-31')->assertOk()->json('data'))->keyBy('user_id');
    expect(collect($l[$this->ana->id])->only(['instalacoes', 'refacoes', 'no_prazo', 'remarcadas', 'a_pagar'])->all())->toBe(['instalacoes' => 2, 'refacoes' => 1, 'no_prazo' => 1, 'remarcadas' => 1, 'a_pagar' => '70.00'])
        ->and((float) $l[$this->ana->id]['horas'])->toBe(3.0)->and($l[$this->beto->id]['a_pagar'])->toBe('35.00');
    ($this->como)($this->ana, 'GET', 'api/equipe-de-rua/desempenho?de=2026-10-01&ate=2026-10-31')->assertForbidden();
});

it('UC-CVRUA-18 licença, ART e autorização guardam número, responsável, arquivo e o horário permitido', function () {
    ($this->ligar)('pendencias');
    $agendar = fn (string $de, string $ate) => ($this->api)('POST', "os/{$this->os}/instalacao", ['inicio' => $de, 'fim' => $ate, 'equipe' => [$this->user->id]]);
    ($this->api)('POST', "os/{$this->os}/pendencias", ['tipo' => 'documento', 'descricao' => 'Autorização do shopping', 'hora_de' => '22:00'])->assertStatus(422); // falta o fim
    $doc = ($this->api)('POST', "os/{$this->os}/pendencias", ['tipo' => 'documento', 'descricao' => 'Autorização do shopping', 'numero' => 'A-12', 'responsavel' => 'Eng. Exemplo', 'hora_de' => '22:00', 'hora_ate' => '06:00'])->assertCreated()->json('id');
    ($this->api)('GET', "pendencias/{$doc}/arquivo")->assertNotFound();
    ($this->api)('POST', "pendencias/{$doc}/arquivo", ['arquivo' => UploadedFile::fake()->createWithContent('art.pdf', "%PDF-1.4\n%%EOF")])->assertCreated();
    ($this->api)('GET', "pendencias/{$doc}/arquivo")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    ($this->api)('PUT', "pendencias/{$doc}", ['resolvida' => true])->assertOk();
    expect($agendar('2026-11-09 09:00', '2026-11-09 11:00')->assertStatus(422)->json('message'))->toBe('"Autorização do shopping" só permite trabalhar das 22:00 às 06:00.')
        ->and($agendar('2026-11-09 23:00', '2026-11-10 07:00')->status())->toBe(422);
    $agendar('2026-11-09 23:00', '2026-11-10 02:00')->assertCreated();
    expect((array) DB::table('comvis_os_pendencias')->where('id', $doc)->first(['numero', 'responsavel']))->toBe(['numero' => 'A-12', 'responsavel' => 'Eng. Exemplo']);
    DB::table('comvis_os_pendencias')->where('id', $doc)->update(['business_id' => $this->outra->id]);
    ($this->api)('GET', "pendencias/{$doc}/arquivo")->assertNotFound();
});

it('UC-CVRUA-25 quem está no local confere segurança e carga na tela da instalação, e fica quem e quando', function () {
    ($this->ligar)('equipe_de_rua', 'pendencias');
    $criar = fn (string $tipo, string $o) => (int) app(PendenciasDaOs::class)->criar($this->biz->id, $this->os, $tipo, $o, null, null)->id;
    [$epi, $local] = [$criar('seguranca', 'Cinto e capacete'), $criar('local', 'Ponto de energia')];
    $tela = fn () => ($this->como)($this->ana, 'GET', "instalacoes/{$this->inst}")->assertOk()->viewData('page')['props']['campo']['pendencias'];
    expect(array_column($tela(), 'descricao'))->toBe(['Cinto e capacete']); // o do local é de quem cuida da OS
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/chegar")->assertStatus(422);
    ($this->como)($this->ana, 'PUT', "api/instalacoes/{$this->inst}/pendencias/{$local}", ['resolvida' => true])->assertNotFound();
    ($this->como)($this->ana, 'PUT', "api/instalacoes/{$this->inst}/pendencias/{$epi}", ['resolvida' => true])->assertOk()->assertJsonPath('resolvida', true);
    expect($tela()[0])->toMatchArray(['resolvida' => true, 'por' => trim($this->ana->first_name.' '.$this->ana->last_name)])->and(substr((string) $tela()[0]['em'], 0, 16))->toBe('2026-10-20T08:00');
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/chegar")->assertOk();
    // Só a função de pendências ligada: a lista continua lá, porque concluir também depende dela.
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'equipe_de_rua', false, null);
    expect(array_column($tela(), 'id'))->toBe([$epi]);
    // Outra instalação, outra equipe e outra empresa não chegam nesta linha.
    $deOutros = ($this->instalacao)($this->biz->id, ($this->novaOs)($this->biz->id), [$this->beto->id]);
    ($this->api)('PUT', "instalacoes/{$deOutros}/pendencias/{$epi}", ['resolvida' => false])->assertNotFound();
    ($this->como)($this->ana, 'PUT', "api/instalacoes/{$deOutros}/pendencias/{$epi}", ['resolvida' => false])->assertNotFound();
    DB::table('comvis_os_pendencias')->where('id', $epi)->update(['business_id' => $this->outra->id]);
    ($this->api)('PUT', "instalacoes/{$this->inst}/pendencias/{$epi}", ['resolvida' => false])->assertNotFound();
});

it('UC-CVRUA-26 licença vencida não trava para sempre: renova, tira com rastro, ou inclui a nova ao lado', function () {
    ($this->ligar)('pendencias');
    $agendar = fn () => ($this->api)('POST', "os/{$this->os}/instalacao", ['inicio' => '2026-10-28 09:00', 'fim' => '2026-10-28 11:00', 'equipe' => [$this->user->id]]);
    $doc = fn (string $nome, string $ate) => (int) ($this->api)('POST', "os/{$this->os}/pendencias", ['tipo' => 'documento', 'descricao' => $nome, 'validade' => $ate])->assertCreated()->json('id');
    $ok = fn (int $id, array $x = []) => ($this->api)('PUT', "pendencias/{$id}", $x + ['resolvida' => true])->assertOk();
    $ok($velha = $doc('Licença da prefeitura', '2026-10-26'));
    $quando = DB::table('comvis_os_pendencias')->where('id', $velha)->value('resolvida_em');
    $agendar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'vence em 26/10/2026') && str_contains($m, 'Antes de instalar'));
    // A renovada, com o mesmo nome, cobre o dia; aberta ela trava, conferida libera, e a vencida deixa de contar.
    $nova = $doc('licenca da Prefeitura', '2027-10-26');
    $agendar()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'falta resolver: licenca da Prefeitura') && ! str_contains($m, 'vence'));
    $ok($nova);
    $agendar()->assertCreated();
    // Documento de outro nome não cobre a licença.
    DB::table('comvis_os_pendencias')->where('id', $nova)->update(['descricao' => 'ART']);
    $outra = fn () => ($this->api)('POST', "os/{$this->os}/instalacao", ['inicio' => '2026-10-28 13:00', 'fim' => '2026-10-28 14:00', 'equipe' => [$this->user->id]]);
    $outra()->assertStatus(422);
    // Trocar a data da própria linha: continua conferida por quem conferiu, e o que mudou fica escrito.
    $ok($velha, ['validade' => '2027-01-31']);
    expect(DB::table('comvis_os_pendencias')->where('id', $velha)->value('resolvida_em'))->toBe($quando);
    $outra()->assertCreated();
    $id = $doc('Digitada errada', '2020-01-01');
    ($this->api)('DELETE', "pendencias/{$id}")->assertOk();
    expect(DB::table('comvis_os_pendencias')->where('id', $id)->exists())->toBeFalse()
        ->and(DB::table('comvis_os_mudancas')->where('os_id', $this->os)->where('tipo', '!=', 'instalacao_marcada')->orderBy('id')->get(['tipo', 'motivo', 'user_id'])->map(fn ($m) => (array) $m)->all())->toBe([
            ['tipo' => 'documento_alterado', 'motivo' => 'Licença da prefeitura: valia até 26/10/2026, agora vale até 31/01/2027', 'user_id' => $this->user->id],
            ['tipo' => 'pendencia_apagada', 'motivo' => 'Digitada errada (de documento), valia até 01/01/2020, em aberto', 'user_id' => $this->user->id]]);
    ($this->como)($this->ana, 'DELETE', "api/pendencias/{$velha}")->assertForbidden();
    DB::table('comvis_os_pendencias')->where('id', $velha)->update(['business_id' => $this->outra->id]);
    ($this->api)('DELETE', "pendencias/{$velha}")->assertNotFound();
});

it('UC-CVRUA-27 [V0] link do serviço a mais perdido se gera de novo, o antigo não abre, e o pedido cancelado não é cobrado', function () {
    ($this->ligar)('extras_no_local');
    $e = ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/extras", ['descricao' => 'Trocar disjuntor', 'valor' => 120.5])->assertCreated()->json();
    Carbon::setTestNow('2026-10-23 08:00:00'); // o primeiro venceu
    $novo = ($this->como)($this->ana, 'POST', "api/extras/{$e['id']}/link")->assertOk()->json('link');
    [$antes, $agora] = [parse_url((string) $e['link'], PHP_URL_PATH), parse_url((string) $novo, PHP_URL_PATH)];
    auth()->logout();
    $this->flushSession();
    $this->get($antes)->assertNotFound();
    $this->post($agora, ['aceita' => 1, 'nome' => 'Cliente T'])->assertSessionHasNoErrors();
    $linhas = fn () => (new ReflectionMethod(OsViraVenda::class, 'visitasACobrar'))->invoke(app(OsViraVenda::class), $this->biz->id, $this->os);
    expect(array_column($linhas(), 'valor'))->toBe(['120.50'])->and(DB::table('comvis_extras')->where('os_id', $this->os)->count())->toBe(1); // o mesmo pedido, cobrado uma vez
    ($this->api)('POST', "extras/{$e['id']}/link")->assertStatus(422); // já respondido
    ($this->api)('POST', "extras/{$e['id']}/cancelar")->assertStatus(422);
    $x = ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => 'Pintar parede', 'valor' => 300])->assertCreated()->json();
    ($this->api)('POST', "extras/{$x['id']}/cancelar")->assertOk()->assertJsonPath('situacao', 'cancelado');
    expect(DB::table('comvis_extras')->where('id', $x['id'])->value('decidido_por'))->toBe(trim($this->user->first_name.' '.$this->user->last_name));
    auth()->logout();
    $this->flushSession();
    $publico = parse_url((string) $x['link'], PHP_URL_PATH);
    expect($this->get($publico)->assertOk()->viewData('page')['props']['extra']['situacao'])->toBe('cancelado');
    $this->post($publico, ['aceita' => 1, 'nome' => 'Cliente T'])->assertSessionHasErrors('decisao');
    expect(array_column($linhas(), 'valor'))->toBe(['120.50']);
    // Quem é da rua só mexe no pedido da equipe dele; o de outra empresa não existe.
    $deOutros = ($this->instalacao)($this->biz->id, $this->os, [$this->beto->id]);
    $z = ($this->api)('POST', "instalacoes/{$deOutros}/extras", ['descricao' => 'Outro', 'valor' => 10])->assertCreated()->json('id');
    ($this->como)($this->ana, 'POST', "api/extras/{$z}/cancelar")->assertNotFound();
    DB::table('comvis_extras')->where('id', $z)->update(['business_id' => $this->outra->id]);
    ($this->api)('POST', "extras/{$z}/cancelar")->assertNotFound();
});

it('UC-CVRUA-29 a recusa por treinamento diz de quem, quando venceu e onde cadastrar', function () {
    ($this->ligar)('treinamentos');
    $agendar = fn () => ($this->api)('POST', "os/{$this->os}/instalacao", ['inicio' => '2026-10-28 09:00', 'fim' => '2026-10-28 11:00', 'equipe' => [$this->ana->id], 'exige' => ['altura']])->assertStatus(422)->json('message');
    $nome = trim($this->ana->first_name.' '.$this->ana->last_name);
    expect($agendar())->toBe("{$nome} não tem treinamento de trabalho em altura (NR-35). Cadastre em Dia da equipe, no cartão Treinamentos.");
    ($this->api)('PUT', 'treinamentos', ['user_id' => $this->ana->id, 'tipo' => 'altura', 'validade' => '2026-10-10'])->assertOk();
    expect($agendar())->toBe("O treinamento de trabalho em altura (NR-35) de {$nome} venceu em 10/10/2026. Cadastre em Dia da equipe, no cartão Treinamentos.");
});

it('UC-CVRUA-30 a ficha da OS diz quem vai em cada instalação e o que faltou na que espera nova data', function () {
    ($this->ligar)('mudar_instalacao');
    Carbon::setTestNow('2026-10-20 13:00:00');
    ($this->api)('POST', "instalacoes/{$this->inst}/nao-deu", ['instalou_parte' => true, 'motivo' => 'Letra M da lateral', 'responsavel' => 'grafica'])->assertOk();
    $p = DB::table('comvis_parceiros')->insertGetId(['business_id' => $this->biz->id, 'nome' => 'Instala T', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    ($this->instalacao)($this->biz->id, $this->os, [], ['parceiro_id' => $p, 'data_agendada' => '2026-10-22 09:00:00', 'data_fim' => '2026-10-22 12:00:00']);
    $i = ($this->como)($this->user, 'GET', "ordens/{$this->os}")->assertOk()->viewData('page')['props']['instalacoes'];
    expect($i[0]['quem'])->toContain(trim($this->ana->first_name.' '.$this->ana->last_name))->and($i[0]['faltou'])->toBe('Uma parte já foi instalada. Falta: Letra M da lateral')
        ->and([$i[1]['quem'], $i[1]['faltou']])->toBe(['Instala T (terceirizado)', null]);
});

it('UC-CVRUA-13 Tier 0: instalação, ocorrência e foto de outra empresa não existem', function () {
    ($this->ligar)('equipe_de_rua', 'extras_no_local');
    app(RecursosDaGrafica::class)->definir($this->outra->id, 'equipe_de_rua', true, null);
    $os = ($this->novaOs)($this->outra->id);
    $id = ($this->instalacao)($this->outra->id, $os, []);
    $o = (int) DB::table('comvis_ocorrencias')->insertGetId(['business_id' => $this->outra->id, 'os_id' => $os, 'instalacao_id' => $id, 'tipo' => 'dano', 'descricao' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    $f = (int) DB::table('comvis_fotos')->insertGetId(['business_id' => $this->outra->id, 'dono' => 'ocorrencia', 'dono_id' => $o, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([['POST', "instalacoes/{$id}/chegar", []], ['POST', "instalacoes/{$id}/sair", []], ['POST', "instalacoes/{$id}/ocorrencias", ['tipo' => 'diario', 'descricao' => 'x']], ['POST', "instalacoes/{$id}/extras", ['descricao' => 'x', 'valor' => 1]],
        ['POST', "ocorrencias/{$o}/acerto", ['acerto' => 'x']], ['GET', "fotos/{$f}", []], ['PUT', "fotos/{$f}", ['marcacoes' => []]]] as [$m, $rota, $d]) {
        ($this->api)($m, $rota, $d)->assertNotFound();
    }
});

/** Produto com estoque comprado, pelo mínimo que o núcleo lê. */
final class ProdutoDeCampo
{
    /** @return array{variation_id: int, location_id: int} */
    public static function criar(int $biz, int $user, float $qtd, float $custo): array
    {
        $agora = ['created_at' => now(), 'updated_at' => now()];
        $local = (int) (DB::table('business_locations')->where('business_id', $biz)->where('is_active', 1)->whereNull('deleted_at')->value('id') ?? 0);
        $unidade = DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Un', 'short_name' => 'un', 'allow_decimal' => 1, 'created_by' => $user] + $agora);
        $produto = DB::table('products')->insertGetId(['business_id' => $biz, 'name' => 'Parafuso '.uniqid(), 'type' => 'single', 'unit_id' => $unidade, 'tax_type' => 'exclusive', 'enable_stock' => 1, 'sku' => 'PC'.uniqid(), 'barcode_type' => 'C128', 'created_by' => $user] + $agora);
        $pv = DB::table('product_variations')->insertGetId(['product_id' => $produto, 'name' => 'DUMMY', 'is_dummy' => 1] + $agora);
        $var = (int) DB::table('variations')->insertGetId(['product_id' => $produto, 'product_variation_id' => $pv, 'name' => 'DUMMY', 'sub_sku' => 'PC'.uniqid(), 'default_purchase_price' => $custo, 'dpp_inc_tax' => $custo, 'sell_price_inc_tax' => $custo * 2] + $agora);
        if ($local === 0) { // a empresa vizinha do teste não tem local: basta o produto existir
            return ['variation_id' => $var, 'location_id' => 999999];
        }
        $compra = DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $local, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid', 'transaction_date' => now()->subDay(), 'final_total' => $qtd * $custo, 'total_before_tax' => $qtd * $custo, 'created_by' => $user, 'essentials_duration' => 0] + $agora);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $produto, 'variation_id' => $var, 'quantity' => $qtd, 'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0] + $agora);
        DB::table('variation_location_details')->insert(['product_id' => $produto, 'product_variation_id' => $pv, 'variation_id' => $var, 'location_id' => $local, 'qty_available' => $qtd] + $agora);

        return ['variation_id' => $var, 'location_id' => $local];
    }
}

it('UC-CVRUA-31 [T0] a tela diz de quais unidades o material pode sair, com o saldo, e já vem a da OS ou a que tem mais', function () {
    ($this->ligar)('equipe_de_rua');
    $produto = fn (array $x): array => $x + ['product_id' => (int) DB::table('variations')->where('id', $x['variation_id'])->value('product_id')];
    $p = $produto(ProdutoDeCampo::criar($this->biz->id, $this->user->id, 100, 2.5));
    DB::table('products')->where('id', $p['product_id'])->update(['name' => 'Silicone '.$s = uniqid()]);
    $outra = \Tests\Support\EstoqueFixture::locationId($this->biz->id, 'Unidade 2 T');
    $achar = fn () => collect(($this->como)($this->ana, 'GET', "api/equipe-de-rua/materiais?q={$s}&instalacao={$this->inst}")->assertOk()->json('data'))->sole();
    expect($achar()['local'])->toBe($p['location_id'])->and(collect($achar()['locais'])->pluck('saldo', 'id')->only([$p['location_id'], $outra])->map(fn ($v) => (float) $v)->all())->toBe([$p['location_id'] => 100.0, $outra => 0.0]);
    // A unidade onde a OS é feita vem escolhida, desde que tenha o material.
    DB::table('comvis_os')->where('id', $this->os)->update(['producao_location_id' => $outra]);
    expect($achar()['local'])->toBe($p['location_id']);
    DB::table('variation_location_details')->insert(['product_id' => $p['product_id'], 'product_variation_id' => DB::table('variations')->where('id', $p['variation_id'])->value('product_variation_id'), 'variation_id' => $p['variation_id'], 'location_id' => $outra, 'qty_available' => 3]);
    expect($achar()['local'])->toBe($outra);
    ($this->como)($this->ana, 'POST', "api/instalacoes/{$this->inst}/material", ['variation_id' => $p['variation_id'], 'quantidade' => 2, 'location_id' => $p['location_id']])->assertCreated();
    expect((float) DB::table('variation_location_details')->where('variation_id', $p['variation_id'])->where('location_id', $p['location_id'])->value('qty_available'))->toBe(98.0);
    // UC-CVRUA-34: a baixa guarda a unidade de medida e de onde saiu.
    $dados = json_decode((string) DB::table('comvis_ocorrencias')->where('instalacao_id', $this->inst)->where('tipo', 'material')->value('dados_json'), true);
    expect([$dados['local'], $dados['unidade']])->toBe([DB::table('business_locations')->where('id', $p['location_id'])->value('name'),
        DB::table('products as p')->leftJoin('units as u', fn ($j) => $j->on('u.id', '=', 'p.unit_id')->on('u.business_id', '=', 'p.business_id'))->where('p.id', $p['product_id'])->value('u.short_name')]);
    $alheio = $produto(ProdutoDeCampo::criar($this->outra->id, $this->user->id, 5, 1));
    DB::table('products')->where('id', $alheio['product_id'])->update(['name' => "Silicone {$s}"]);
    expect(collect($achar()['locais'])->pluck('id')->contains($alheio['location_id']))->toBeFalse(); // e o produto da outra não aparece: sole() acima
});

it('UC-CVRUA-32 cada ida confere a sua segurança: a de uma equipe não vale para a outra, e remarcar pede de novo', function () {
    ($this->ligar)('equipe_de_rua', 'pendencias', 'mudar_instalacao');
    $p = app(PendenciasDaOs::class);
    $cone = (int) $p->criar($this->biz->id, $this->os, 'seguranca', 'Cone na calçada', null, null)->id;
    $ida2 = ($this->instalacao)($this->biz->id, $this->os, [$this->beto->id], ['veiculo' => 'Moto', 'data_agendada' => '2026-10-20 14:00:00', 'data_fim' => '2026-10-20 16:00:00']);
    $conferir = fn (int $ida, bool $ok) => ($this->api)('PUT', "instalacoes/{$ida}/pendencias/{$cone}", ['resolvida' => $ok])->assertOk();
    $como = fn () => array_map(fn (int $i) => $p->daEquipe($this->biz->id, $i)[0]['resolvida'], [$this->inst, $ida2]);
    $naOs = fn () => DB::table('comvis_os_pendencias')->where('id', $cone)->value('resolvida_em') !== null;
    $conferir($this->inst, true);
    expect([$como(), $naOs()])->toBe([[true, false], true]);
    ($this->api)('POST', "instalacoes/{$ida2}/chegar")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Cone na calçada'));
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
    $conferir($ida2, true);
    ($this->api)('POST', "instalacoes/{$ida2}/chegar")->assertOk();
    $conferir($this->inst, false);
    expect([$como(), $naOs()])->toBe([[false, true], true]);
    $conferir($ida2, false);
    expect([$como(), $naOs()])->toBe([[false, false], false]);
    // Quem cuida da OS marca na ficha: vale para todas as idas; desmarca, deixa de valer em todas.
    ($this->api)('PUT', "pendencias/{$cone}", ['resolvida' => true])->assertOk();
    expect($como())->toBe([true, true]);
    ($this->api)('PUT', "pendencias/{$cone}", ['resolvida' => false])->assertOk();
    $conferir($this->inst, true);
    ($this->api)('PUT', "pendencias/{$cone}", ['resolvida' => false])->assertOk();
    expect($como())->toBe([false, false]);
    DB::table('cv_instalacoes')->where('id', $ida2)->update(['status' => 'agendada', 'chegada_em' => null]);
    $conferir($ida2, true);
    ($this->api)('POST', "instalacoes/{$ida2}/remarcar", ['inicio' => '2026-10-22 14:00', 'fim' => '2026-10-22 16:00', 'motivo' => 'Chuva', 'responsavel' => 'clima'])->assertOk();
    expect([$como(), $naOs()])->toBe([[false, false], false]);
});

it('UC-CVRUA-33 trabalho em altura pede a análise de risco do dia, mesmo sem ninguém ter marcado', function () {
    ($this->ligar)('equipe_de_rua');
    DB::table('cv_instalacoes')->where('id', $this->inst)->update(['exige_json' => '["altura"]']);
    expect(($this->como)($this->ana, 'GET', "instalacoes/{$this->inst}")->assertOk()->viewData('page')['props']['campo']['pede_risco'])->toBeTrue();
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'análise de risco'));
    ($this->api)('POST', "instalacoes/{$this->inst}/ocorrencias", ['tipo' => 'risco', 'descricao' => 'Análise', 'dados' => ['itens' => ['Área isolada'], 'assinado_por' => 'Responsável T']])->assertCreated();
    ($this->api)('POST', "instalacoes/{$this->inst}/chegar")->assertOk();
});

it('UC-CVRUA-35 [T0] função desligada: o link do serviço a mais responde 404 e não aceita o sim; ligada de novo, o mesmo link volta a valer', function () {
    ($this->ligar)('extras_no_local');
    $token = basename((string) ($this->api)('POST', "instalacoes/{$this->inst}/extras", ['descricao' => 'Trocar disjuntor', 'valor' => 120])->assertCreated()->json('link'));
    $linhas = fn () => (new ReflectionMethod(OsViraVenda::class, 'visitasACobrar'))->invoke(app(OsViraVenda::class), $this->biz->id, $this->os);
    $chave = fn (int $biz, bool $ligada) => app(RecursosDaGrafica::class)->definir($biz, 'extras_no_local', $ligada, null);
    auth()->logout();
    $this->flushSession();

    // Ligada, nada muda: o link abre. A chave da empresa vizinha não conta.
    $chave($this->outra->id, false);
    $this->get("/extra-cv/{$token}")->assertOk();

    // Desligada na empresa do pedido: o link não abre nem aceita resposta, mesmo com a vizinha ligada. Nada é gravado nem cobrado.
    $chave($this->biz->id, false);
    $chave($this->outra->id, true);
    $this->get("/extra-cv/{$token}")->assertNotFound();
    $this->post("/extra-cv/{$token}", ['aceita' => 1, 'nome' => 'Cliente T'])->assertNotFound();
    expect(fn () => app(ExtrasNoLocal::class)->decidir($token, true, 'Cliente T', null))->toThrow(\DomainException::class, 'Este link não existe.');
    expect(DB::table('comvis_extras')->where('os_id', $this->os)->value('situacao'))->toBe('esperando')->and($linhas())->toBe([]);

    // Ligada de novo, dentro das 48 horas: o mesmo link volta a valer e o sim entra na cobrança uma vez.
    $chave($this->biz->id, true);
    $this->post("/extra-cv/{$token}", ['aceita' => 1, 'nome' => 'Cliente T'])->assertRedirect("/extra-cv/{$token}");
    expect(array_column($linhas(), 'valor'))->toBe(['120.00']);

    // Desligar depois do sim tira só o link: o que o cliente aceitou continua na cobrança da OS.
    $chave($this->biz->id, false);
    $this->get("/extra-cv/{$token}")->assertNotFound();
    expect(array_column($linhas(), 'valor'))->toBe(['120.00']);
});
