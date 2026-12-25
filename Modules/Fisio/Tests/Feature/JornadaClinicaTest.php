<?php

declare(strict_types=1);
// @covers-us US-FISIO-015
// @covers-us US-FISIO-021
// @covers-us US-FISIO-022

use App\Business;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Tests\Support\EstoqueFixture;

/**
 * Clínica de fisioterapia: do primeiro contato ao dinheiro recebido, pelas rotas que as telas chamam, numa
 * clínica fictícia (tenant 98, vizinha 99). É o roteiro de demonstração do ramo de saúde: cada passo lê o que o
 * anterior gravou.
 *
 * CONTA À MÃO
 *   pacote    1 × 899,90 = 899,90, vendido a prazo: um título a receber de 899,90
 *   recebe    899,90 no Pix: fica 0,00 em aberto e a venda passa a paga
 *   sessões   10 contratadas − 1 usada = 9
 *   dia       recebido 899,90, em 1 baixa
 *
 * O que a jornada mostra que ainda falta está no fim do teste, com o arquivo de cada buraco.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Entra como a pessoa, com a sessão que o login monta para uma empresa brasileira. */
function jclComo(object $t, User $u): object
{
    $empresa = Business::findOrFail($u->business_id);
    $empresa->date_format = 'd/m/Y';
    $empresa->time_format = 24;
    $t->flushHeaders();
    $t->actingAs($u);
    session([
        'user' => ['id' => (int) $u->id, 'business_id' => (int) $u->business_id], 'business' => $empresa,
        'currency' => ['id' => (int) $empresa->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);

    return $t;
}

/** O celular da paciente: outro aparelho, sem ninguém da clínica logado. Entra com o PIN. */
function jclCelular(object $t, string $caminho, string $pin): void
{
    auth()->logout();
    session()->flush();
    $t->flushHeaders();
    $t->assertGuest();
    $t->postJson($caminho.'/pin', ['pin' => $pin])->assertOk();
}

/** Props de uma tela, como o navegador pede (as adiadas vão pelo nome). */
function jclTela(object $t, string $url, string $tela, string $props = ''): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]
        + ($props === '' ? [] : ['X-Inertia-Partial-Component' => $tela, 'X-Inertia-Partial-Data' => $props]))->get($url);
    $t->flushHeaders();
    $r->assertOk();
    expect($r->json('component'))->toBe($tela);

    return (array) $r->json('props');
}

function jclCent(mixed $v): string
{
    return number_format((float) $v, 2, '.', '');
}

beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_appointments', 'fisio_packages', 'fin_titulos', 'fin_titulo_baixas', 'clinica_consultas'])) {
        $this->markTestSkipped($motivo);
    }
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('empresa_funcoes')) {
        $this->markTestSkipped('Requer MySQL com o esquema de vendas e de funções.');
    }
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    Queue::fake();
    Mail::fake();
    $this->withoutVite();
    F::configurar();
    $this->travelTo(Carbon::parse('2027-03-08 08:00:00')); // segunda-feira comum

    $clinica = $this->seededTenant();
    $vizinha = $this->seededSupportClientTenant();
    $this->biz = (int) $clinica->id;
    expect($this->biz)->toBe(98)->and((int) $vizinha->id)->toBe(99);
    DB::table('business')->where('id', $this->biz)->update(['date_format' => 'd/m/Y', 'time_format' => 24,
        'currency_id' => DB::table('currencies')->where('code', 'BRL')->value('id')]);
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs(F::PACOTE)->andReturn(true);
    });

    $this->teo = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $clinica);
    $this->teo->forceFill(['first_name' => 'Dr. Téo', 'last_name' => 'Demonstração'])->save();
    $this->caixa = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR, 'sell.create', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'access_all_locations',
        'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_bancarias.manage'], $clinica);
    $this->vizinho = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR, 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $vizinha);

    // Preparo da clínica: CREFITO do profissional, o serviço vendido e a conta que recebe.
    jclComo($this, $this->teo)->put('/fisio/onboarding/perfil', ['nome_exibicao' => 'Dr. Téo Demonstração', 'crefito' => F::CREFITO])->assertSessionHasNoErrors();
    $this->loc = EstoqueFixture::locationId($this->biz, '-JCL');
    $this->servico = EstoqueFixture::singleProduct($this->biz, false);
    // O recibo da venda só traz a paciente com "mostrar cliente" ligado no layout da nota.
    DB::table('invoice_layouts')->where('id', DB::table('business_locations')->where('id', $this->loc)->value('invoice_layout_id'))->update(['show_customer' => 1, 'customer_label' => 'Paciente']);
    DB::table('products')->where('id', $this->servico->productId)->update(['name' => 'Pacote 10 sessões de fisioterapia']);
    DB::table('variations')->where('product_id', $this->servico->productId)->update(['default_sell_price' => 899.90, 'sell_price_inc_tax' => 899.90]);
    DB::table('product_locations')->insertOrIgnore(['product_id' => $this->servico->productId, 'location_id' => $this->loc]);
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->delete();
    jclComo($this, $this->caixa)->post('/financeiro/contas-bancarias', ['name' => 'Conta fictícia JCL'])->assertSessionHas('success');
});

it('UC-CLIJOR-01 · clínica de fisioterapia: do primeiro contato ao dinheiro recebido, cada passo lê o que o anterior gravou', function () {
    // 1. Primeiro contato: Fisioterapia › Pacientes › Novo paciente. O mesmo celular não entra duas vezes.
    jclComo($this, $this->teo);
    $ficha = ['novo_contato' => ['nome' => 'Paula Exemplo', 'telefone' => '48900001234'], 'main_complaint' => 'Dor no ombro direito há 3 meses',
        'goals' => ['Pentear o cabelo sem dor'], 'sessions_per_week' => 2, 'condition_flags' => []];
    $this->post('/fisio/pacientes', $ficha)->assertSessionHasNoErrors()->assertRedirect();
    $contato = (int) DB::table('contacts')->where('business_id', $this->biz)->where('name', 'Paula Exemplo')->value('id');
    $paula = (int) DB::table('fisio_patients')->where('business_id', $this->biz)->where('contact_id', $contato)->value('id');
    expect($contato)->toBeGreaterThan(0)->and($paula)->toBeGreaterThan(0);
    $this->post('/fisio/pacientes', $ficha)->assertSessionHasErrors('novo_contato.telefone');
    expect(DB::table('fisio_patients')->where('contact_id', $contato)->count())->toBe(1);

    // 2. Agenda: a ficha abre a nova sessão com a paciente. Horário livre marca; o mesmo horário para outra pessoa, não.
    $agenda = jclTela($this, "/fisio/agenda?paciente={$paula}", 'Fisio/Agenda/Index', 'tipos,pacientes');
    $tipo = (int) collect($agenda['tipos'])->firstWhere('nome', 'Sessão')['id'];
    expect(collect($agenda['pacientes'])->firstWhere('id', $paula)['nome'])->toBe('Paula Exemplo');
    $sessao = ['patient_id' => $paula, 'type_id' => $tipo, 'professional_id' => $this->teo->id, 'starts_at' => '2027-03-10T10:00'];
    $this->post('/fisio/agenda/atendimentos', $sessao)->assertSessionHasNoErrors();
    $consulta = (int) DB::table('fisio_appointments')->where('business_id', $this->biz)->where('patient_id', $paula)->value('id');
    $outro = F::paciente($this->biz, (int) $this->teo->id);
    $this->post('/fisio/agenda/atendimentos', ['patient_id' => $outro->id] + $sessao)->assertSessionHasErrors('starts_at');
    $status = fn () => (string) DB::table('fisio_appointments')->where('id', $consulta)->value('status');
    expect($status())->toBe('agendado')->and(DB::table('fisio_appointments')->where('patient_id', $outro->id)->count())->toBe(0);

    // 3. Ficha › Gerar link do portal. A paciente entra no celular com o PIN, autoriza e confirma a sessão.
    $link = $this->postJson("/fisio/pacientes/{$paula}/portal")->assertCreated()->json();
    $app = (string) parse_url($link['url'], PHP_URL_PATH);
    jclCelular($this, $app, $link['pin']);
    $this->getJson("{$app}/agenda")->assertForbidden(); // sem a autorização, nada aparece
    $this->postJson("{$app}/consentimentos", ['purpose' => 'teleatendimento', 'aceito' => true])->assertCreated();
    $proximas = $this->getJson("{$app}/agenda")->assertOk()->json('proximas');
    expect($proximas)->toHaveCount(1)->and($proximas[0])->toMatchArray(['id' => $consulta, 'tipo' => 'Sessão', 'status' => 'agendado']);
    $this->postJson("{$app}/agenda/{$consulta}/confirmar")->assertOk()->assertJsonPath('status', 'confirmado');
    expect($status())->toBe('confirmado');

    // 4. No dia: a agenda da clínica já mostra "Confirmado"; chegou, em atendimento, avaliação assinada com o CREFITO do perfil.
    $this->travelTo(Carbon::parse('2027-03-10 09:55:00'));
    jclComo($this, $this->teo);
    $doDia = collect(jclTela($this, '/fisio/agenda?semana=2027-03-10', 'Fisio/Agenda/Index', 'atendimentos')['atendimentos'])->firstWhere('id', $consulta);
    expect($doDia['paciente'])->toBe('Paula E.')->and($doDia['status'])->toBe('confirmado')->and($doDia['saldo'])->toBeNull();
    foreach (['chegou', 'em_atendimento'] as $s) {
        $this->post("/fisio/agenda/atendimentos/{$consulta}/status", ['status' => $s])->assertSessionHasNoErrors();
    }
    $this->post("/fisio/pacientes/{$paula}/registros", ['kind' => 'avaliacao', 'body' => [
        'queixa_principal' => 'Dor no ombro direito', 'historia_doenca' => 'Começou há 3 meses, depois de uma mudança de casa',
        'exame_fisico' => 'Elevação do braço até 120 graus', 'diagnostico_cinesiologico' => 'Limitação da elevação do ombro direito',
        'objetivos' => 'Pentear o cabelo sem dor', 'plano_tratamento' => '10 sessões, 2 vezes por semana, e exercícios em casa',
    ]])->assertSessionHasNoErrors();
    $avaliacao = DB::table('fisio_records')->where('patient_id', $paula)->first();
    expect($avaliacao->signed_crefito)->toBe(F::CREFITO)->and((int) $avaliacao->signed_by)->toBe((int) $this->teo->id)->and($avaliacao->signed_at)->not->toBeNull();
    $this->putJson("/fisio/pacientes/{$paula}/registros/{$avaliacao->id}", ['body' => ['queixa_principal' => 'outra']])->assertStatus(405);

    // 5. Exercícios para casa na ficha; à noite a paciente registra no mesmo link, com a dor. Mandar de novo corrige, não duplica.
    $exercicio = F::exercicio($this->biz, 'Pêndulo do ombro');
    $programa = $this->postJson("/fisio/pacientes/{$paula}/programas", ['phase' => 'fase_1', 'stop_instruction' => 'Se a dor aumentar, pare e avise a clínica.'])->assertCreated()->json('id');
    $item = $this->postJson("/fisio/programas/{$programa}/itens", ['exercise_id' => $exercicio->id])->assertCreated()->json('id');

    // 6. Pacote de 10 sessões na ficha. "Vender pacote" abre a venda já com a paciente, o serviço e o preço.
    $this->post("/fisio/pacientes/{$paula}/pacotes", ['title' => '10 sessões · 2× por semana', 'sessions_total' => 10, 'sessions_per_week' => 2,
        'valid_until' => '2027-06-10', 'product_id' => $this->servico->productId])->assertSessionHasNoErrors();
    $abaPacote = fn (string $p) => jclTela($this, "/fisio/pacientes/{$paula}/pacote", 'Fisio/Pacientes/Pacote', $p);
    $pacote = $abaPacote('pacote')['pacote'];
    expect($pacote['saldo'])->toBe(10)->and($pacote['tem_venda'])->toBeFalse();
    jclComo($this, $this->caixa);
    $preenchida = jclTela($this, $pacote['venda']['link'].'&location_id='.$this->loc, 'Sells/Create')['prefill'];
    expect((int) $preenchida['cliente']['id'])->toBe($contato)->and($preenchida['origem'])->toBe('fisio_pacote:'.$pacote['id']);

    // A venda sai a prazo: vira um título a receber de 899,90, e o pacote fica ligado a ela sozinho.
    $this->post('/pos', [
        'location_id' => $this->loc, 'contact_id' => $contato, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [[
            'product_id' => $this->servico->productId, 'variation_id' => (int) $this->servico->variations[0]['variation_id'], 'quantity' => 1,
            'unit_price' => 899.90, 'unit_price_inc_tax' => 899.90, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed',
            'line_discount_amount' => 0, 'enable_stock' => 0, 'product_type' => 'single', 'imei_number' => '',
        ]],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'is_direct_sale' => 1, 'is_recurring' => 0,
        'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0,
        'shipping_status' => '', 'delivered_to' => '', 'final_total' => 899.90, 'origem' => $preenchida['origem'],
    ])->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success', 0))->toBe(1, 'a venda não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    $venda = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->where('contact_id', $contato)->get();
    expect($venda)->toHaveCount(1)->and(jclCent($venda[0]->final_total))->toBe('899.90')->and($venda[0]->payment_status)->toBe('due')
        ->and((int) DB::table('fisio_packages')->where('id', $pacote['id'])->value('transaction_id'))->toBe((int) $venda[0]->id);
    $cobranca = $abaPacote('cobranca')['cobranca'];
    expect($cobranca)->toHaveCount(1)->and($cobranca[0]['status'])->toBe('aberto')->and(jclCent($cobranca[0]['valor']))->toBe('899.90');

    // 7. A sessão de hoje sai do pacote pelo botão "Registrar sessão". Dois cliques (a mesma chave) baixam uma sessão só.
    jclComo($this, $this->teo);
    foreach ([1, 2] as $_) {
        $this->post("/fisio/pacotes/{$pacote['id']}/consumir", ['chave' => 'clique-demo-1'])->assertSessionHasNoErrors();
    }
    $depois = $abaPacote('pacote')['pacote'];
    expect([$depois['usadas'], $depois['saldo'], $depois['tem_venda']])->toBe([1, 9, true]);

    // 8. Recebimento no Financeiro: 899,90 no Pix. A vizinha não acha o título.
    $titulo = (int) $cobranca[0]['id'];
    $baixar = fn (string $valor, string $meio, string $chave) => $this->post("/financeiro/unificado/{$titulo}/baixar", ['valor_baixa' => $valor, 'meio_pagamento' => $meio, 'idempotency_key' => $chave]);
    $baixas = fn () => DB::table('fin_titulo_baixas')->where('business_id', $this->biz)
        ->whereIn('titulo_id', DB::table('fin_titulos')->where('id', $titulo)->orWhere('titulo_pai_id', $titulo)->pluck('id'));
    $aberto = fn () => jclCent(DB::table('fin_titulos')->where('id', $titulo)->value('valor_aberto'));
    jclComo($this, $this->vizinho);
    $baixar('899.90', 'pix', '11111111-1111-4111-8111-111111111111')->assertNotFound();
    jclComo($this, $this->caixa);
    // Clique duplo (a mesma chave da tela) e nova tentativa depois (chave nova): entra uma vez só.
    foreach (['22222222-2222-4222-8222-222222222222', '22222222-2222-4222-8222-222222222222'] as $chave) {
        $baixar('899.90', 'pix', $chave)->assertSessionMissing('error');
    }
    $baixar('899.90', 'pix', '33333333-3333-4333-8333-333333333333')->assertSessionHas('error');
    expect($aberto())->toBe('0.00')->and($baixas()->get()->map(fn ($b) => [$b->meio_pagamento, jclCent($b->valor_baixa), substr((string) $b->data_baixa, 0, 10)])->all())->toBe([['pix', '899.90', '2027-03-10']])
        ->and(DB::table('transactions')->where('id', $venda[0]->id)->value('payment_status'))->toBe('paid');
    $paga = $abaPacote('cobranca')['cobranca'];
    expect($paga)->toHaveCount(1)->and($paga[0]['status'])->toBe('quitado')->and(jclCent($paga[0]['valor']))->toBe('899.90');

    // 9. Recibo: o da venda traz a paciente e o valor; o comprovante do pacote sai em PDF, com as sessões.
    $recibo = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/sells/{$venda[0]->id}/print")->assertOk()->json();
    $this->flushHeaders();
    expect($recibo['success'])->toBe(1)->and((string) $recibo['receipt']['html_content'])->toContain('Paula Exemplo')->toMatch('/899[.,]90/'); // o separador vem da moeda da empresa
    $pdf = $this->get("/fisio/pacotes/{$pacote['id']}/comprovante.pdf")->assertOk();
    expect(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue();

    // 10. Fechamento do dia: Financeiro › data "Pagamento", hoje. O que entrou é o que a paciente pagou.
    $dia = jclTela($this, '/financeiro/unificado?data_campo=pagamento&data_inicio=2027-03-10&data_fim=2027-03-10', 'Financeiro/Unificado/Index');
    expect(jclCent($dia['kpis']['recebido']['valor']))->toBe('899.90')->and($dia['kpis']['recebido']['qtd'])->toBe(1);

    // 11. À noite, em casa: a paciente registra o exercício e a dor; o painel da clínica mostra no dia seguinte.
    jclCelular($this, $app, $link['pin']);
    $registro = ['done_item_ids' => [$item], 'vezes' => [$item => 1], 'pain' => 4, 'effort' => 'adequado', 'red_flags' => []];
    $this->postJson("{$app}/checkin", $registro)->assertCreated();
    $this->postJson("{$app}/checkin", ['pain' => 3] + $registro)->assertOk();
    $feitos = DB::table('fisio_checkins')->where('patient_id', $paula)->get();
    expect($feitos)->toHaveCount(1)->and((int) $feitos[0]->pain)->toBe(3);

    // Fila fiscal: o que entrou pelo Financeiro também está nela.
    jclComo($this, $this->caixa);
    expect(collect(jclTela($this, '/fisio/fiscal', 'Fisio/Fiscal/Index', 'recibos')['recibos'])->map(fn ($r) => [$r['pagador'], jclCent($r['valor']), $r['status']])->all())
        ->toBe([['Paula Exemplo', '899.90', 'pendente']]);

    // 12. A vizinha não abre a ficha nem o pacote da paciente.
    jclComo($this, $this->vizinho);
    $this->get("/fisio/pacientes/{$paula}")->assertNotFound();
    $this->get("/fisio/pacientes/{$paula}/pacote")->assertNotFound();

    // A sessão ficou "Realizado" quando a evolução foi assinada.
    expect($status())->toBe('realizado');

    // O QUE AINDA FALTA, medido aqui para o roteiro não prometer. Quando mudar, o teste avisa.
    // A agenda da Clínica é outra: a sessão do Fisio não está nela.
    expect(DB::table('clinica_consultas')->where('business_id', $this->biz)->where('contact_id', $contato)->count())->toBe(0);
});
