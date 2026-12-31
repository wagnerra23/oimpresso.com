<?php
// @covers-us US-COMVIS-030

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\ComunicacaoVisual\Services\AceiteDoOrcamento;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * O orçamento que nasce de outro: repetir com o preço de hoje, mudar depois do aceite, aceitar só parte e perder com
 * motivo. Contrato: `Index.casos.md` UC-CVVER-01..05 e `AceitePublico.casos.md` UC-CVACEP-09..11.
 *
 * REGRA MESTRE (valor), dupla prova em cada caso: a conta à mão escrita no teste e a soma das linhas lida do banco.
 *   A: lona 3,00 × 1,00 × 2 = 6 m² × 40,00 = 240,00 + ilhós 4 un × 2,50 = 10,00
 *   B: adesivo 1,00 × 1,00 × 1 = 1 m² × 90,00 = 90,00
 *   desconto 17,00 · instalação 60,00 → 240 + 90 + 10 − 17 + 60 = 383,00
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_orcamentos', 'os_alterada_id')) {
        $this->markTestSkipped('Requer MySQL com a migration das versões do orçamento.');
    }
    try {
        $this->biz = $this->seededTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['comvis.orcamento.create', 'comvis.orcamento.view', 'comvis.os.update_status'], $this->biz);
    $sessao = ['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id];
    session($sessao);
    $this->api = fn (string $m, string $rota, array $d = []) => $this->actingAs($this->user)->withSession($sessao)->json($m, "/comunicacao-visual/api/{$rota}", $d);
    foreach (['repetir_orcamento', 'mudar_aceito', 'perder_orcamento'] as $r) {
        app(RecursosDaGrafica::class)->definir($this->biz->id, $r, true, null);
    }
    $this->lona = (int) DB::table('comvis_materiais')->insertGetId(['business_id' => $this->biz->id, 'nome' => 'Lona V '.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_venda_m2' => 40, 'preco_custo_m2' => 12, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->ilhos = (int) DB::table('cv_acabamentos')->insertGetId(['business_id' => $this->biz->id, 'nome' => 'Ilhós V '.uniqid(), 'tipo' => 'unitario', 'preco' => 2.5, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->payload = [
        'data_emissao' => now()->toDateString(), 'data_validade' => now()->addDays(10)->toDateString(), 'data_prazo' => now()->addDays(5)->toDateString(),
        'desconto' => 17, 'custo_instalacao' => 60,
        'itens' => [
            ['material_id' => $this->lona, 'descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 2, 'acabamentos' => [['acabamento_id' => $this->ilhos, 'quantidade' => 4]]],
            ['descricao' => 'Adesivo', 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 90],
        ],
    ];
    $this->orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular($this->payload, $this->biz->id));
    $this->total = fn (int $id) => (float) DB::table('comvis_orcamentos')->where('id', $id)->value('total');
    // Segundo caminho: linhas do banco + cabeçalho, em centavos.
    $this->soma = function (int $id): float {
        $o = DB::table('comvis_orcamentos')->where('id', $id)->first();
        $l = DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->selectRaw('COALESCE(SUM(subtotal + valor_acabamentos), 0) s')->value('s');

        return round((float) $l - (float) $o->desconto + (float) $o->extras + (float) $o->custo_instalacao + (float) $o->custo_entrega, 2);
    };
    expect(($this->total)($this->orc->id))->toBe(383.0);
});

it('UC-CVVER-01 [V0] repetir traz medidas, acabamentos e cliente com o preço de hoje e mostra o antes e o depois', function () {
    DB::table('comvis_materiais')->where('id', $this->lona)->update(['preco_venda_m2' => 45]);
    DB::table('cv_acabamentos')->where('id', $this->ilhos)->update(['preco' => 3]);

    $r = ($this->api)('POST', "orcamentos/{$this->orc->id}/repetir")->assertCreated();
    // À mão, sem o desconto antigo: 6 × 45 + 4 × 3 + 90 + 60 = 432,00.
    $r->assertJson(['antes' => '383.00', 'depois' => '432.00']);
    $novo = (int) $r->json('id');
    expect(($this->total)($novo))->toBe(432.0)->and(($this->soma)($novo))->toBe(432.0);
    $o = DB::table('comvis_orcamentos')->where('id', $novo)->first();
    expect([$o->status, (int) $o->origem_id, $o->origem_tipo, $o->data_prazo])->toBe(['rascunho', (int) $this->orc->id, 'repeticao', null])
        ->and(DB::table('comvis_orcamento_itens')->where('orcamento_id', $novo)->orderBy('ordem')->get(['largura_m', 'altura_m', 'quantidade'])->map(fn ($i) => [(float) $i->largura_m, (float) $i->altura_m, (int) $i->quantidade])->all())
        ->toBe([[3.0, 1.0, 2], [1.0, 1.0, 1]])
        ->and(($this->total)($this->orc->id))->toBe(383.0); // o antigo não muda
});

it('UC-CVVER-02 [V0] mudar um pedido aceito cria a versão 2 igual, e a OS só muda quando o cliente aceita', function () {
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->orc->id);
    $r = ($this->api)('POST', "os/{$os->id}/mudar-pedido")->assertCreated()->assertJson(['versao' => 2]);
    $v2 = (int) $r->json('id');
    expect(($this->total)($v2))->toBe(383.0)->and(($this->soma)($v2))->toBe(383.0)
        ->and(($this->api)('POST', "os/{$os->id}/mudar-pedido")->json('id'))->toBe($v2); // não abre duas

    // O vendedor edita pela calculadora de sempre: a faixa vira 4 m e entra uma placa.
    $novo = $this->payload;
    $novo['itens'][0]['largura_m'] = 4;
    $novo['itens'][] = ['descricao' => 'Placa', 'largura_m' => 1, 'altura_m' => 0.5, 'quantidade' => 2, 'preco_unitario_m2' => 100];
    ($this->api)('PUT', "orcamentos/{$v2}", $novo)->assertOk();
    // 8 × 40 + 10 + 90 + 100 − 17 + 60 = 563,00
    expect(($this->total)($v2))->toBe(563.0)->and(($this->soma)($v2))->toBe(563.0)
        ->and((float) DB::table('comvis_os')->where('id', $os->id)->value('valor_total'))->toBe(383.0);

    $c = collect(($this->api)('GET', "orcamentos/{$this->orc->id}/comparar/{$v2}")->assertOk()->json('linhas'))->pluck('situacao', 'descricao')->all();
    expect($c)->toBe(['Faixa' => 'mudou', 'Adesivo' => 'igual', 'Placa' => 'nova']);

    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => 'finalizando']);
    $token = app(AceiteDoOrcamento::class)->gerar($this->biz->id, $v2)['token'];
    $this->post("/orcamento-cv/{$token}/aceitar", ['versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertSessionHas('aceite_feito');

    $depois = DB::table('comvis_os')->where('id', $os->id)->first();
    expect(DB::table('comvis_os')->where('business_id', $this->biz->id)->whereIn('orcamento_id', [$this->orc->id, $v2])->count())->toBe(1)
        ->and([(int) $depois->orcamento_id, (float) $depois->valor_total, $depois->status_etapa, $depois->numero])->toBe([$v2, 563.0, 'producao', $os->numero])
        ->and(DB::table('comvis_os_itens')->where('os_id', $os->id)->orderBy('ordem')->pluck('descricao')->all())->toBe(['Faixa', 'Adesivo', 'Placa'])
        ->and(DB::table('comvis_orcamentos')->where('id', $this->orc->id)->value('status'))->toBe('substituido')
        ->and(DB::table('comvis_os_mudancas')->where('os_id', $os->id)->value('tipo'))->toBe('pedido_alterado');
});

it('UC-CVVER-06 a versão nova já nasce com os arquivos da OS, e aprovar não repete nem apaga o arquivo que a OS usa', function () {
    $media = fn (string $tipo, int $id) => DB::table('media')->where('business_id', $this->biz->id)->where('model_type', $tipo)->where('model_id', $id)->orderBy('id')->pluck('file_name', 'id')->all();
    $anexar = fn (string $tipo, int $id, string $nome) => \App\Media::create(['business_id' => $this->biz->id, 'file_name' => $nome, 'model_type' => $tipo, 'model_id' => $id])->id;
    [$orc, $osT] = [\Modules\ComunicacaoVisual\Entities\Orcamento::class, \Modules\ComunicacaoVisual\Entities\Os::class];
    $arte = '1_1_arte-'.uniqid().'.pdf';
    $anexar($orc, $this->orc->id, $arte);
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->orc->id);
    $anexar($osT, $os->id, '2_2_foto.jpg'); // chegou depois, na OS

    $v2 = (int) ($this->api)('POST', "os/{$os->id}/mudar-pedido")->assertCreated()->json('id');
    expect(array_values($media($orc, $v2)))->toBe([$arte, '2_2_foto.jpg']);
    $disco = public_path('uploads/media/'.$arte);
    is_dir(dirname($disco)) || mkdir(dirname($disco), 0775, true);
    file_put_contents($disco, 'arte');
    try {
        ($this->api)('DELETE', "orcamentos/{$v2}/arquivos/".array_key_first($media($orc, $v2)))->assertOk();
        expect(is_file($disco))->toBeTrue()->and(array_values($media($orc, $v2)))->toBe(['2_2_foto.jpg']);
    } finally {
        @unlink($disco);
    }
    $anexar($orc, $v2, '3_3_arte-nova.pdf');
    ($this->api)('POST', "orcamentos/{$v2}/aprovar")->assertOk();
    expect(array_values($media($osT, $os->id)))->toBe([$arte, '2_2_foto.jpg', '3_3_arte-nova.pdf']);
});

it('UC-CVVER-03 a versão nova não pode ter menos do que já foi impresso ou entregue', function () {
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->orc->id);
    $v2 = (int) ($this->api)('POST', "os/{$os->id}/mudar-pedido")->json('id');
    $novo = $this->payload;
    unset($novo['itens'][0]); // tira a faixa: sobra 1 m²
    $novo['itens'] = array_values($novo['itens']);
    ($this->api)('PUT', "orcamentos/{$v2}", $novo)->assertOk();
    DB::table('comvis_apontamentos')->insert(['business_id' => $this->biz->id, 'os_id' => $os->id, 'operador_id' => $this->user->id, 'maquina' => 'P', 'iniciado_em' => now(), 'finalizado_em' => now(), 'm2_produzido' => 6, 'created_at' => now(), 'updated_at' => now()]);

    expect(($this->api)('POST', "orcamentos/{$v2}/aprovar")->assertStatus(422)->json('message'))->toContain('6,00 m²');
    expect((float) DB::table('comvis_os')->where('id', $os->id)->value('valor_total'))->toBe(383.0)
        ->and(DB::table('comvis_orcamentos')->where('id', $v2)->value('status'))->toBe('rascunho')
        ->and(DB::table('comvis_os_itens')->where('os_id', $os->id)->count())->toBe(2);
});

it('UC-CVVER-04 OS entregue ou cancelada não abre versão nova', function (string $etapa) {
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $this->orc->id);
    DB::table('comvis_os')->where('id', $os->id)->update(['status_etapa' => $etapa]);
    ($this->api)('POST', "os/{$os->id}/mudar-pedido")->assertStatus(422);
})->with(['concluida', 'cancelada']);

it('UC-CVVER-05 orçamento perdido guarda o motivo e fecha o link; o aceito não se perde', function () {
    $token = app(AceiteDoOrcamento::class)->gerar($this->biz->id, $this->orc->id)['token'];
    ($this->api)('POST', "orcamentos/{$this->orc->id}/perder", ['motivo' => 'porque sim'])->assertStatus(422);
    ($this->api)('POST', "orcamentos/{$this->orc->id}/perder", ['motivo' => 'preco'])->assertOk();
    expect((array) DB::table('comvis_orcamentos')->where('id', $this->orc->id)->first(['status', 'motivo_perda']))->toBe(['status' => 'recusado', 'motivo_perda' => 'preco']);
    expect(collect(\Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController::recentes($this->biz->id))->firstWhere('id', $this->orc->id)['motivo_perda'])->toBe('Preço');
    expect(\Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::motivoDaPerda('outra_opcao'))->toBe('O cliente ficou com outra opção')
        ->and(\Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::MOTIVOS_DE_PERDA)->not->toHaveKey('outra_opcao'); // quem põe é o sistema
    $this->post("/orcamento-cv/{$token}/aceitar")->assertSessionHasErrors('decisao');
    ($this->api)('POST', "orcamentos/{$this->orc->id}/perder", ['motivo' => 'preco'])->assertStatus(422);
});

it('UC-CVACEP-09 [V0] cliente aceita só a faixa: o resto vira outro orçamento e as duas partes somam o total de antes', function () {
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'aceite_parcial', true, null);
    $token = app(AceiteDoOrcamento::class)->gerar($this->biz->id, $this->orc->id)['token'];
    $ids = DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc->id)->orderBy('ordem')->pluck('id')->all();
    $this->get("/orcamento-cv/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->where('orcamento.aceita_parte', true)->where('orcamento.itens.0.id', (int) $ids[0]));

    // Desconto da parte: 17 × 250 ÷ 340 = 12,50. Aceito: 250 − 12,50 + 60 = 297,50. Resto: 90 − 4,50 = 85,50.
    $this->post("/orcamento-cv/{$token}/aceitar", ['itens' => [$ids[0]], 'total_visto' => 300, 'versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertSessionHasErrors('decisao');
    expect(($this->total)($this->orc->id))->toBe(383.0)->and(DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc->id)->count())->toBe(2);

    $this->post("/orcamento-cv/{$token}/aceitar", ['itens' => [$ids[0]], 'total_visto' => 297.5, 'versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertSessionHas('aceite_feito');
    $resto = DB::table('comvis_orcamentos')->where('origem_id', $this->orc->id)->where('origem_tipo', 'parte')->first();
    expect(($this->total)($this->orc->id))->toBe(297.5)->and(($this->soma)($this->orc->id))->toBe(297.5)
        ->and([(float) $resto->total, $resto->status])->toBe([85.5, 'rascunho'])->and(($this->soma)((int) $resto->id))->toBe(85.5)
        ->and(297.5 + 85.5)->toBe(383.0)
        ->and((float) DB::table('comvis_os')->where('orcamento_id', $this->orc->id)->value('valor_total'))->toBe(297.5)
        ->and(json_decode((string) DB::table('comvis_orcamento_aceites')->where('orcamento_id', $this->orc->id)->value('retrato_json'), true)['total'])->toBe('383.00');
});

it('UC-CVACEP-10 com a função desligada, ou com peça de outro orçamento, a parte é recusada e nada muda', function () {
    $token = app(AceiteDoOrcamento::class)->gerar($this->biz->id, $this->orc->id)['token'];
    $id = (int) DB::table('comvis_orcamento_itens')->where('orcamento_id', $this->orc->id)->value('id');
    $this->get("/orcamento-cv/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->where('orcamento.aceita_parte', false));
    $this->post("/orcamento-cv/{$token}/aceitar", ['itens' => [$id], 'total_visto' => 297.5, 'versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertSessionHasErrors('decisao');
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'aceite_parcial', true, null);
    $this->post("/orcamento-cv/{$token}/aceitar", ['itens' => [$id, 999999999], 'total_visto' => 297.5, 'versao' => app(AceiteDoOrcamento::class)->paraCliente($token)['versao']])->assertSessionHasErrors('decisao');
    expect(($this->total)($this->orc->id))->toBe(383.0)->and(DB::table('comvis_os')->where('orcamento_id', $this->orc->id)->exists())->toBeFalse();
});

it('UC-CVACEP-11 [V0] a soma das partes fecha em qualquer divisão, com desconto que não divide redondo', function () {
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'aceite_parcial', true, null);
    foreach ([[0.01, 10.0], [33.33, 0.0], [99.99, 7.77]] as [$desconto, $extras]) {
        $orc = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(array_merge($this->payload, [
            'desconto' => $desconto, 'extras' => $extras, 'itens' => array_map(fn ($n) => ['descricao' => "P{$n}", 'largura_m' => 1.13 * $n, 'altura_m' => 0.77, 'quantidade' => $n, 'preco_unitario_m2' => 37.9], [1, 2, 3]),
        ]), $this->biz->id));
        $antes = ($this->total)($orc->id);
        $ids = DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc->id)->orderBy('ordem')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $resto = app(\Modules\ComunicacaoVisual\Services\VersoesDoOrcamento::class)->separar($this->biz->id, $orc->id, [$ids[1]]);
        expect(round(($this->total)($orc->id) + (float) $resto->total, 2))->toBe($antes)
            ->and(($this->soma)($orc->id))->toBe(($this->total)($orc->id))->and(($this->soma)((int) $resto->id))->toBe((float) $resto->total);
    }
});
