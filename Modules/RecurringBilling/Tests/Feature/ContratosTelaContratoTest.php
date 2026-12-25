<?php

declare(strict_types=1);

// @covers-us US-RB-072
// @covers-us US-RB-074

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-31..34 e UC-RBPOR-01..03 — pelas rotas reais: permissão, empresa, planilha, contrato assinado e a página do cliente. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->entrar = function (array $permissoes): void {
        $u = $this->usuarioComPermissoes(array_merge(['recurringbilling.access'], $permissoes), $this->seededTenant());
        $this->actingAs($u)->withSession(['user.business_id' => $this->biz, 'user.id' => $u->id, 'business.id' => $this->biz]);
    };
    $this->tudo = ['recurringbilling.subscriptions.manage', 'recurringbilling.subscriptions.cancel', 'recurringbilling.plans.manage', 'recurringbilling.invoices.view',
        'recurringbilling.invoices.charge', 'recurringbilling.invoices.cancel', 'recurringbilling.configuracoes.manage'];
    $this->csv = fn (string $texto) => UploadedFile::fake()->createWithContent('contratos.csv', $texto);
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-31 · quem só consulta vê a tela e o contrato, e não mexe em nada', function () {
    ($this->entrar)([]);
    $s = $this->contrato();
    $this->get('/recurring-billing/contratos')->assertOk()->assertInertia(fn ($p) => $p->component('RecurringBilling/Contratos/Index')->where('podeLigar', false)->where('podeMexer', false));
    $this->getJson("/recurring-billing/{$s->id}/contrato")->assertOk()->assertJsonPath('mensalidade', 10000)->assertJsonPath('link_do_cliente', null);
    foreach ([['contratos/funcoes', ['funcao' => 'itens', 'ligar' => true]], ["{$s->id}/contrato/dia", ['dia' => 5]], ["{$s->id}/contrato/cancelar_no_fim", ['churn_reason' => 'outro']],
        ['contratos/acordo', ['faturas' => [1], 'parcelas' => 1, 'primeira' => '2031-01-20']], ['contratos/faturas/1/vencimento', ['vencimento' => '2031-01-20']],
        ['contratos/cupons', ['codigo' => 'X', 'percentual' => 5]], ['contratos/confiar/1', []]] as [$rota, $d]) {
        expect([$rota, $this->postJson("/recurring-billing/{$rota}", $d)->getStatusCode()])->toBe([$rota, 403]);
    }
    expect(array_filter(app(FuncoesDaMensalidade::class)->todas($this->biz)))->toBe([]);
});

it('UC-RBCTR-31 · contrato, fatura e lançamento de outra empresa: não acha', function () {
    ($this->entrar)($this->tudo);
    foreach ([$this->biz, $this->vizinho] as $b) { $this->ligar(['itens', 'proporcional', 'adiar_fatura', 'vigencia'], [], $b); }
    $dela = $this->contrato([], $this->vizinho);
    $l = DB::table('rb_lancamentos')->insertGetId(['business_id' => $this->vizinho, 'subscription_id' => $dela->id, 'tipo' => 'item', 'descricao' => 'x', 'valor_centavos' => 100]);
    $f = $this->fatura($dela, '2031-01-20');
    $meu = $this->contrato();
    $this->getJson("/recurring-billing/{$dela->id}/contrato")->assertNotFound();
    $this->postJson("/recurring-billing/{$dela->id}/contrato/dia", ['dia' => 5])->assertNotFound();
    $this->postJson("/recurring-billing/{$meu->id}/contrato/encerrar_lancamento", ['lancamento' => $l])->assertStatus(422);
    $this->postJson("/recurring-billing/contratos/faturas/{$f}/vencimento", ['vencimento' => '2031-02-01'])->assertStatus(422);
    expect(DB::table('rb_lancamentos')->where('id', $l)->value('encerrado_em'))->toBeNull()->and($this->faturas($dela))->toBe([['2031-01-20', '100.00']]);
});

it('UC-RBCTR-88 · a empresa vê os cupons dela e encerra um: ninguém mais aplica, e quem já aplicou segue com o desconto', function () {
    ($this->entrar)($this->tudo);
    foreach ([$this->biz, $this->vizinho] as $b) { $this->ligar(['itens', 'cupom', 'segunda_aprovacao'], ['desconto_sem_aprovacao' => 10], $b); }
    $cupom = fn (int $b, string $codigo, float $p) => (int) DB::table('rb_cupons')->insertGetId(['business_id' => $b, 'codigo' => $codigo, 'percentual' => $p, 'vezes' => 2, 'usados' => 0, 'created_at' => now(), 'updated_at' => now()]);
    [$meu, $grande, $dela] = [$cupom($this->biz, 'FICTICIO5', 5), $cupom($this->biz, 'FICTICIO50', 50), $cupom($this->vizinho, 'VIZINHO', 5)];
    $lista = fn () => collect($this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'RecurringBilling/Contratos/Index', 'X-Inertia-Partial-Data' => 'cupons'])->get('/recurring-billing/contratos')->assertOk()->json('props.cupons'))->keyBy('id');
    [$s, $outro] = [$this->contrato(), $this->contrato()];
    expect($this->postJson("/recurring-billing/{$s->id}/contrato/cupom", ['codigo' => 'FICTICIO5'])->assertOk()->json('msg'))->toEndWith('aplicado: entra na próxima fatura.')
        ->and($this->postJson("/recurring-billing/{$outro->id}/contrato/cupom", ['codigo' => 'FICTICIO50'])->assertOk()->json('msg'))->toEndWith('lançado. Vale depois que outra pessoa aprovar.');
    $l = $lista();
    expect($l->keys()->all())->toBe([$grande, $meu])->and([$l[$meu]['usados'], $l[$meu]['vale']])->toBe([1, true]);
    $this->postJson("/recurring-billing/contratos/cupons/{$dela}/encerrar")->assertNotFound();
    $this->postJson("/recurring-billing/contratos/cupons/{$meu}/encerrar")->assertOk();
    expect($lista()[$meu]['vale'])->toBeFalse()->and(DB::table('rb_cupons')->where('id', $dela)->value('valido_ate'))->toBeNull();
    $this->postJson("/recurring-billing/{$outro->id}/contrato/cupom", ['codigo' => 'FICTICIO5'])->assertStatus(422);
    $this->gerar('2031-01-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '95.00']]);
    ($this->entrar)(['recurringbilling.subscriptions.manage']);
    $this->postJson("/recurring-billing/contratos/cupons/{$grande}/encerrar")->assertForbidden();
});

it('UC-RBCTR-31 · ligar pela tela, ver a prévia da troca e aplicar', function () {
    ($this->entrar)($this->tudo);
    $s = $this->contrato(['next_due_date' => '2031-01-31']);
    $this->fatura($s, '2030-12-31', ['status' => 'paid']);
    $p = $this->plano(['valor' => '193.00']);
    $this->postJson("/recurring-billing/{$s->id}/contrato/trocar", ['plan_id' => $p])->assertStatus(422)->assertJsonPath('ok', false);
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'proporcional', 'ligar' => true])->assertOk();
    $previa = $this->postJson("/recurring-billing/{$s->id}/contrato/trocar", ['plan_id' => $p, 'simular' => true])->assertOk()->json('previa');
    expect($previa)->toBe(['A mensalidade passa de R$ '.'100,00 para R$ '.'193,00, a partir da fatura de 31/01/2031.', 'Essa fatura cobra mais R$ '.'63,00 pelos 21 dias que faltam de 31.'])
        ->and((int) $s->fresh()->plan_id)->not->toBe($p);
    $this->postJson("/recurring-billing/{$s->id}/contrato/trocar", ['plan_id' => $p])->assertOk()->assertJsonPath('msg', implode(' ', $previa));
    expect((int) $s->fresh()->plan_id)->toBe($p);
    $this->postJson("/recurring-billing/{$s->id}/contrato/inventada", [])->assertNotFound();
    // Bloquear é só da empresa que cobra as licenças do sistema.
    config(['officeimpresso.mensalidade_business_id' => 1]);
    $this->postJson('/recurring-billing/contratos/funcoes', ['funcao' => 'bloqueio', 'ligar' => true])->assertStatus(422);
});

it('UC-RBCTR-31 · acordo pela tela: prévia, fecha uma vez e exige quem pode cancelar fatura', function () {
    $this->ligar(['acordo']);
    $s = $this->contrato();
    $f = $this->fatura($s, '2030-11-20');
    $d = ['faturas' => [$f], 'parcelas' => 2, 'primeira' => '2031-01-20'];
    ($this->entrar)(['recurringbilling.invoices.charge']);
    $this->postJson('/recurring-billing/contratos/acordo', $d + ['simular' => true])->assertOk()->assertJsonPath('acordo.total', 10000);
    $this->postJson('/recurring-billing/contratos/acordo', $d)->assertForbidden();
    ($this->entrar)($this->tudo);
    $this->postJson('/recurring-billing/contratos/acordo', $d)->assertOk();
    $this->postJson('/recurring-billing/contratos/acordo', $d)->assertStatus(422);
    expect($this->faturas($s))->toBe([['2031-01-20', '50.00'], ['2031-02-20', '50.00']]);
});

it('UC-RBCTR-36 · reajuste pela tela: prévia sem gravar, gravação com a soma vista, desfazer, e só para quem mexe em preço', function () {
    foreach (range(1, 12) as $m) { DB::table('rb_indices')->updateOrInsert(['indice' => 'ipca', 'mes' => sprintf('2030-%02d', $m)], ['percentual' => 0.5, 'fonte' => 'teste']); }
    $this->ligar(['reajuste', 'valor_do_contrato']);
    $s = $this->contrato(['reajuste_indice' => 'ipca', 'reajuste_em' => '2031-01-15']);
    ($this->entrar)(['recurringbilling.subscriptions.manage']);
    $this->postJson('/recurring-billing/contratos/reajuste', ['contratos' => [$s->id]])->assertForbidden();
    ($this->entrar)($this->tudo);
    $this->postJson('/recurring-billing/contratos/reajuste', ['contratos' => [$s->id]])->assertOk()->assertJsonPath('linhas.0.depois', 10617);
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(10000);
    $this->postJson('/recurring-billing/contratos/reajuste', ['contratos' => [$s->id], 'soma' => 10617])->assertOk();
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(10617);
    $lote = (string) DB::table('rb_reajustes')->where('subscription_id', $s->id)->value('lote');
    $this->postJson("/recurring-billing/contratos/reajuste/{$lote}/desfazer")->assertOk();
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(10000);
});

it('UC-RBCTR-32 · mensagem pronta com os números certos, e nada é enviado', function () {
    \Illuminate\Support\Facades\Queue::fake();
    \Illuminate\Support\Facades\Http::fake();
    ($this->entrar)([]);
    $s = $this->contrato(['contact_id' => $this->cliente(['name' => 'Ana Ficticia']), 'vigencia_fim' => '2031-02-10', 'renovacao' => 'encerra']);
    $this->getJson("/recurring-billing/{$s->id}/contrato/mensagem/cobranca")->assertStatus(422);
    $this->fatura($s, '2030-12-20');
    expect($this->getJson("/recurring-billing/{$s->id}/contrato/mensagem/cobranca")->json('texto'))->toStartWith('Oi, Ana!')->toContain('20/12/2030')->toContain('R$ '.'100,00')
        ->and($this->getJson("/recurring-billing/{$s->id}/contrato/mensagem/renovacao")->json('texto'))->toContain('10/02/2031');
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

it('UC-RBCTR-33 · planilha: confere linha a linha, só grava no aceite e não repete', function () {
    ($this->entrar)($this->tudo);
    $this->cliente(['name' => 'Ana Ficticia', 'tax_number' => '529.982.247-25']); // pii-allowlist — CPF fictício de documentação
    $this->cliente(['name' => 'Beto Ficticio']);
    $this->cliente(['name' => 'Do vizinho'], $this->vizinho);
    $csv = "cliente;plano;valor;ciclo;vencimento;forma;licencas\n52998224725;;1.234,56;mensal;20/01/2031;pix;3\nBeto Ficticio;;89.90;anual;2031-02-01;;\n"
        ."Do vizinho;;10;mensal;20/01/2031;;\nBeto Ficticio;;abc;mensal;20/01/2031;;\nBeto Ficticio;;10;mensal;31/02/2031;;\nBeto Ficticio;;89.90;anual;2031-02-01;;\n";
    $r = $this->post('/recurring-billing/contratos/importar', ['arquivo' => ($this->csv)($csv)], ['Accept' => 'application/json'])->assertOk()->json('planilha');
    expect(array_column($r['linhas'], 'situacao'))->toBe(['ok', 'ok', 'erro', 'erro', 'erro', 'repetida'])->and($r['criadas'])->toBe(0);
    $this->post('/recurring-billing/contratos/importar', ['arquivo' => ($this->csv)($csv), 'gravar' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('planilha.criadas', 2);
    $this->post('/recurring-billing/contratos/importar', ['arquivo' => ($this->csv)($csv), 'gravar' => 1], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('planilha.criadas', 0);
    $this->gerar('2031-02-01');
    $valores = DB::table('rb_invoices')->where('business_id', $this->biz)->whereIn('subscription_id', DB::table('rb_subscriptions')->where('metadata->created_via', 'planilha')->pluck('id'))
        ->orderBy('vencimento')->get()->map(fn ($f) => [substr($f->vencimento, 0, 10), $f->valor])->all();
    expect($valores)->toBe([['2031-01-20', '1234.56'], ['2031-02-01', '89.90']]);
    $this->post('/recurring-billing/contratos/importar', ['arquivo' => ($this->csv)("nome;preco\nx;1")], ['Accept' => 'application/json'])->assertStatus(422);
});

it('UC-RBCTR-33 · exportar traz só a própria empresa e não deixa célula virar fórmula', function () {
    ($this->entrar)($this->tudo);
    $s = $this->contrato(['contact_id' => $this->cliente(['name' => '=HYPERLINK("x")'])]);
    $this->fatura($s, '2031-01-20');
    $this->contrato(['contact_id' => $this->cliente(['name' => 'Segredo do vizinho'], $this->vizinho)], $this->vizinho);
    $c = $this->get('/recurring-billing/contratos/exportar/contratos')->assertOk()->streamedContent();
    expect($c)->toContain("'=HYPERLINK")->not->toContain('Segredo do vizinho')->toContain('100,00');
    expect($this->get('/recurring-billing/contratos/exportar/faturas')->assertOk()->streamedContent())->toContain('20/01/2031');
    ($this->entrar)([]);
    $this->get('/recurring-billing/contratos/exportar/faturas')->assertForbidden();
});

it('UC-RBCTR-34 · contrato assinado guardado em disco privado, baixado só por quem é da empresa', function () {
    Storage::fake('local');
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    $this->get("/recurring-billing/{$s->id}/contrato/arquivo")->assertNotFound();
    $this->post("/recurring-billing/{$s->id}/contrato/arquivo", ['arquivo' => UploadedFile::fake()->create('contrato.exe', 10)], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post("/recurring-billing/{$s->id}/contrato/arquivo", ['arquivo' => UploadedFile::fake()->create('contrato.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
    $this->get("/recurring-billing/{$s->id}/contrato/arquivo")->assertOk()->assertDownload('contrato.pdf');
    $dela = $this->contrato(['metadata' => json_encode(['contrato_assinado' => $s->fresh()->metadata['contrato_assinado']])], $this->vizinho);
    $this->get("/recurring-billing/{$dela->id}/contrato/arquivo")->assertNotFound();
});

it('UC-RBFAT-35 · mudar a data de uma fatura: só com a função, só a própria empresa, só aquela fatura', function () {
    ($this->entrar)($this->tudo);
    $s = $this->contrato();
    [$a, $b] = [$this->fatura($s, '2031-01-20'), $this->fatura($s, '2031-02-20')];
    $viz = $this->fatura($this->contrato([], $this->vizinho), '2031-01-20', ['business_id' => $this->vizinho]);
    $mudar = fn (int $f) => $this->postJson("/recurring-billing/contratos/faturas/{$f}/vencimento", ['vencimento' => '2031-01-28'])->getStatusCode();
    $datas = fn () => array_map(fn ($i) => substr((string) DB::table('rb_invoices')->where('id', $i)->value('vencimento'), 0, 10), [$a, $b, $viz]);
    $this->get('/recurring-billing/faturas')->assertInertia(fn ($p) => $p->where('podeAdiar', false));
    expect($mudar($a))->toBe(422)->and($datas())->toBe(['2031-01-20', '2031-02-20', '2031-01-20']);
    $this->ligar(['adiar_fatura']);
    $this->get('/recurring-billing/faturas')->assertInertia(fn ($p) => $p->where('podeAdiar', true));
    expect($mudar($a))->toBe(200)->and($mudar($viz))->toBe(422)->and($datas())->toBe(['2031-01-28', '2031-02-20', '2031-01-20']);
});

it('UC-RBPOR-01 · sem a função, sem assinatura, com número trocado ou vencido, o link não mostra nada', function () {
    $s = $this->contrato();
    $outro = $this->contrato();
    $link = fn () => URL::temporarySignedRoute('mensalidade.portal.show', now()->addDays(30), ['empresa' => $this->biz, 'cliente' => $s->contact_id]);
    $invalido = fn (string $url) => $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('RecurringBilling/Portal/Index')->where('valido', false)->missing('faturas'));
    $invalido($link());
    $this->ligar(['portal']);
    $invalido("/mensalidade/{$this->biz}/{$s->contact_id}");
    $invalido(str_replace("/{$s->contact_id}?", "/{$outro->contact_id}?", $link()));
    $l = $link();
    $this->get($l)->assertInertia(fn ($p) => $p->where('valido', true));
    Carbon::setTestNow('2031-02-20 09:00:00');
    $invalido($l);
    Carbon::setTestNow('2031-01-10 09:00:00');
    // Empresa que perdeu o pacote da Cobrança Recorrente: a página do cliente fecha junto com a tela.
    $this->partialMock(\App\Utils\ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    $invalido($l);
});

it('UC-RBPOR-02 · o cliente vê só o que é dele: contratos, faturas e o que compõe cada uma', function () {
    $this->ligar(['portal', 'itens']);
    $s = $this->contrato(['contact_id' => $this->cliente(['name' => 'Ana Ficticia'])]);
    $this->contratos()->lancar($this->biz, $s->id, ['tipo' => 'item', 'descricao' => 'Módulo extra', 'valor_centavos' => 2500]);
    $this->gerar('2031-01-20');
    $this->fatura($s, '2030-12-20');
    $this->fatura($s, '2030-11-20', ['status' => 'canceled']);
    $this->fatura($this->contrato(), '2030-12-20');
    $this->get(URL::temporarySignedRoute('mensalidade.portal.show', now()->addDay(), ['empresa' => $this->biz, 'cliente' => $s->contact_id]))->assertOk()
        ->assertInertia(fn ($p) => $p->where('valido', true)->where('cliente', 'Ana Ficticia')->has('contratos', 1)->has('faturas', 2)
            ->where('faturas.0.centavos', 12500)->where('faturas.0.situacao', 'aberta')->has('faturas.0.linhas', 2)->where('faturas.1.situacao', 'vencida')->missing('contratos.0.metadata'));
});

it('UC-RBPOR-02 · a nota emitida aparece na fatura dela; a de outra empresa e a que falhou, não', function () {
    $this->ligar(['portal']);
    $s = $this->contrato();
    $nota = fn (string $chave, int $biz, string $status, string $pdf) => DB::table('nfse_emissoes')->insert(['business_id' => $biz, 'numero' => '77', 'competencia' => '2031-01-01', 'tomador_nome' => 'x', 'lc116_codigo' => '1.05',
        'descricao' => 'x', 'valor_servicos' => 100, 'valor_base_calculo' => 100, 'aliquota_iss' => 0.02, 'valor_iss' => 2, 'status' => $status, 'pdf_url' => $pdf, 'idempotency_key' => $chave, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([['a', $this->biz, 'emitida', 'https://nota.exemplo/1'], ['b', $this->vizinho, 'emitida', 'https://nota.exemplo/2'], ['c', $this->biz, 'erro', ''], ['d', $this->biz, 'emitida', 'javascript:alert(1)']] as [$k, $b, $st, $pdf]) {
        $nota('chave-'.$k, $b, $st, $pdf);
        $this->fatura($s, '2030-12-1'.(['a' => 4, 'b' => 3, 'c' => 2, 'd' => 1][$k]), ['status' => 'paid', 'metadata' => json_encode(['nfse_idempotency' => 'chave-'.$k])]);
    }
    $this->get(URL::temporarySignedRoute('mensalidade.portal.show', now()->addDay(), ['empresa' => $this->biz, 'cliente' => $s->contact_id]))
        ->assertInertia(fn ($p) => $p->where('faturas.0.nota', ['numero' => '77', 'pdf' => 'https://nota.exemplo/1'])->where('faturas.1.nota', null)->where('faturas.2.nota', null)->where('faturas.3.nota', ['numero' => '77', 'pdf' => null]));
});

it('UC-RBCTR-41 · anotação, histórico e troca de valor guardam quem fez, com o antes e o depois', function () {
    ($this->entrar)([...$this->tudo, 'recurringbilling.notes.write']);
    $s = $this->contrato();
    $quem = auth()->user();
    $this->postJson("/recurring-billing/{$s->id}/notes", ['body' => 'Ligou pedindo a segunda via'])->assertSuccessful();
    $this->ligar(['vigencia', 'valor_do_contrato', 'proporcional']);
    $this->postJson("/recurring-billing/{$s->id}/contrato/trocar", ['valor_centavos' => 15000])->assertOk();
    $this->postJson("/recurring-billing/{$s->id}/contrato/combinar", ['pedido_do_cliente' => 'PC-1'])->assertOk();
    $nota = DB::table('rb_subscription_notes')->where('subscription_id', $s->id)->first();
    expect([$nota->body, (int) $nota->user_id])->toBe(['Ligou pedindo a segunda via', (int) $quem->id]);
    $eventos = $this->getJson("/recurring-billing/{$s->id}/events")->assertOk()->json();
    expect(json_encode($eventos, JSON_UNESCAPED_UNICODE))->toContain('100,00')->toContain('150,00')->toContain((string) $quem->first_name);
    $trilha = DB::table('activity_log')->where('subject_type', $s->getMorphClass())->where('subject_id', $s->id)->where('causer_id', $quem->id)->orderByDesc('id')->pluck('properties')->map(fn ($p) => json_decode((string) $p, true));
    expect($trilha->map(fn ($p) => [data_get($p, 'old.metadata.valor'), data_get($p, 'attributes.metadata.valor')])->all())->toContain([null, '150.00']);
    $viz = $this->contrato([], $this->vizinho);
    $this->postJson("/recurring-billing/{$viz->id}/notes", ['body' => 'x'])->assertNotFound();
});

it('UC-RBPOR-03 · o cliente troca a forma de pagamento do próprio contrato, e fica registrado', function () {
    $this->ligar(['portal']);
    $s = $this->contrato();
    $outro = $this->contrato();
    $acao = URL::temporarySignedRoute('mensalidade.portal.forma', now()->addHour(), ['empresa' => $this->biz, 'cliente' => $s->contact_id]);
    $this->post($acao, ['contrato' => $s->id, 'forma' => 'pix'])->assertRedirect()->assertSessionHasNoErrors();
    expect($s->fresh()->payment_method)->toBe('pix')->and(DB::table('rb_subscription_events')->where('subscription_id', $s->id)->where('by_actor', 'cliente')->count())->toBe(1);
    $this->post($acao, ['contrato' => $outro->id, 'forma' => 'pix'])->assertNotFound();
    $this->post($acao, ['contrato' => $s->id, 'forma' => 'cheque'])->assertSessionHasErrors('forma');
    $this->post("/mensalidade/{$this->biz}/{$s->contact_id}/forma", ['contrato' => $s->id, 'forma' => 'boleto'])->assertForbidden();
    expect($s->fresh()->payment_method)->toBe('pix')->and($outro->fresh()->payment_method)->toBe('boleto');
});
