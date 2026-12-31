<?php
// @covers-us US-CRM-103
// @covers-us US-CRM-113

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});

use Modules\Crm\Entities\FormularioCaptura;
use Modules\Crm\Services\Vendas\ImportacaoDeLista;
use Modules\Crm\Services\Vendas\PrazoDeRetorno;

function vdForm(): FormularioCaptura
{
    config(['crm.captura_lead_enabled' => true]);

    return FormularioCaptura::query()->create(['business_id' => 98, 'chave' => FormularioCaptura::novaChave(), 'nome' => 'Site', 'owner_user_id' => vdPessoa('dono')->id, 'ativo' => true]);
}

function vdLote(string $csv, string $tipo = 'contatos', string $origem = 'Feira'): int
{
    $s = app(ImportacaoDeLista::class);
    $id = $s->receber(98, $tipo, $origem, $csv, vdPessoa('dono')->id);
    while ($s->pedaco(98, $id)) {
    }

    return $id;
}

it('UC-CAP-08 · o mesmo formulário enviado duas vezes fica um negócio só, e a mensagem nova entra nele', function () {
    $f = vdForm();
    $n = DB::table('crm_deals')->count();
    $c = DB::table('contacts')->count();
    foreach (['Quero saber o preço', 'E também sobre nota'] as $m) {
        $this->postJson('/api/crm/captura/'.$f->chave, ['nome' => 'Ana Teste', 'telefone' => '(48) 99999-1111', 'mensagem' => $m])->assertOk();
    }
    expect(DB::table('crm_deals')->count())->toBe($n + 1)->and(DB::table('contacts')->count())->toBe($c + 1);
    expect(json_decode(DB::table('crm_deals')->orderByDesc('id')->value('metadata'), true)['mensagem'])->toContain('preço')->toContain('nota');
});

it('UC-CAP-09 · reconhece quem já está no cadastro com o telefone escrito de outro jeito, mesmo como lead, e nunca o da vizinha [T0]', function (string $gravado, string $enviado, string $tipo) {
    $c = vdContato(['mobile' => $gravado, 'type' => $tipo]);
    vdContato(['mobile' => $gravado], 99);
    $this->postJson('/api/crm/captura/'.vdForm()->chave, ['nome' => 'Ana', 'telefone' => $enviado])->assertOk();
    expect((int) DB::table('crm_deals')->orderByDesc('id')->value('contact_id'))->toBe($c);
})->with([['(48) 99999-2222', '48999992222', 'customer'], ['+55 48 99999-3333', '(48) 99999-3333', 'customer'], ['48999994444', '48 99999 4444', 'lead']]);

it('UC-CRMLD-19 · com "Não repetir contato" ligado, lead sem telefone e sem e-mail é recusado; o telefone fixo basta', function () {
    vdLigar('contato_sem_repetir');
    $n = DB::table('contacts')->count();
    $this->actingAs(vdPessoa('ana', ['crm.access_all_leads']))->post('/crm/leads', ['first_name' => 'Ana'])->assertSessionHasErrors('mobile');
    expect(DB::table('contacts')->count())->toBe($n);
    $this->actingAs(vdPessoa('bia', ['crm.access_all_leads']))->post('/crm/leads', ['first_name' => 'Fixo', 'landline' => '4833334444'])->assertSessionHasNoErrors();
    expect(DB::table('contacts')->count())->toBe($n + 1);
});

it('UC-CRMLD-22 · criar lead só pede a permissão de leads na empresa que ligou; nas outras, continua como antes', function () {
    $n = DB::table('contacts')->count();
    $zeca = vdPessoa('zeca', []);
    $this->actingAs($zeca)->get('/crm/leads/create')->assertOk();
    $this->actingAs($zeca)->post('/crm/leads', ['first_name' => 'Ana', 'mobile' => '48999990000'])->assertSessionHasNoErrors();
    expect(DB::table('contacts')->count())->toBe($n + 1);
    vdLigar('permissao_de_vendas');
    $this->actingAs($zeca)->get('/crm/leads/create')->assertForbidden();
    $this->actingAs($zeca)->post('/crm/leads', ['first_name' => 'Bia', 'mobile' => '48999990001'])->assertForbidden();
    expect(DB::table('contacts')->count())->toBe($n + 1);
    $this->actingAs(vdPessoa('ana', ['crm.access_own_leads']))->post('/crm/leads', ['first_name' => 'Bia', 'mobile' => '48999990001'])->assertSessionHasNoErrors();
    expect(DB::table('contacts')->count())->toBe($n + 2);
});

it('UC-CRMLD-20 · ligado, o mesmo telefone duas vezes no lead avisa e não grava o segundo', function () {
    vdLigar('contato_sem_repetir');
    $n = DB::table('contacts')->where('type', 'lead')->count();
    $u = vdPessoa('ana', ['crm.access_all_leads']);
    $this->actingAs($u)->post('/crm/leads', ['first_name' => 'Ana', 'mobile' => '48999990000']);
    $this->actingAs($u)->post('/crm/leads', ['first_name' => 'Outra', 'mobile' => '(48) 99999-0000'])->assertSessionHasErrors('mobile');
    expect(DB::table('contacts')->where('type', 'lead')->count())->toBe($n + 1);
});

it('UC-CRMLD-21 · desligado, o lead sem contato ou com telefone repetido é criado como antes, e quem criou lê o aviso', function () {
    $n = DB::table('contacts')->where('type', 'lead')->count();
    $u = vdPessoa('ana', ['crm.access_all_leads']);
    $cria = fn (array $x) => $this->actingAs($u)->withHeaders(['X-Inertia' => 'true'])->post('/crm/leads', $x)->assertSessionHasNoErrors()->getSession()->get('status.msg');
    expect($cria(['first_name' => 'Ana', 'landline' => '4833334444']))->not->toContain('Atenção')
        ->and($cria(['first_name' => 'Bia']))->not->toContain('Atenção')
        ->and($cria(['first_name' => 'Irmã', 'mobile' => '(48) 3333-4444']))->toContain('Atenção: Este contato já existe: Ana')
        ->and(session('status.aviso'))->toBeTrue(); // sai como atenção na lista, não some
    expect(DB::table('contacts')->where('type', 'lead')->count())->toBe($n + 3);
});

it('UC-VDCON-01 · rodízio: contatos novos do site vão um para cada, com tarefa de primeiro retorno', function () {
    vdLigar('distribuir_contatos');
    [$a, $b, $c] = [vdPessoa('ana'), vdPessoa('beto'), vdPessoa('caio')];
    vdAjuste('rodizio', ['quem' => array_map(fn ($u) => ['user_id' => $u->id], [$a, $b, $c])]);
    $f = vdForm();
    foreach (range(1, 4) as $i) {
        $this->postJson('/api/crm/captura/'.$f->chave, ['nome' => "Contato {$i}", 'telefone' => "4899999800{$i}"])->assertOk();
    }
    $l = DB::table('crm_deals')->where('origem', 'formulario')->orderByDesc('id')->limit(4)->get()->reverse()->values();
    expect($l->pluck('owner_user_id')->map(fn ($i) => (int) $i)->all())->toBe([$a->id, $b->id, $c->id, $a->id]);
    $t = DB::table('crm_negocio_tarefas')->where('deal_id', $l[1]->id)->first();
    expect($t->titulo)->toBe('Primeiro retorno')->and((int) $t->responsavel_id)->toBe($b->id)->and($t->vence_em)->not->toBeNull();
});

it('UC-VDCON-02 · distribui por ramo, região e porte; quem saiu da empresa não recebe', function () {
    vdLigar(['distribuir_contatos', 'importar_contatos']);
    [$a, $b, $c] = [vdPessoa('ana'), vdPessoa('beto'), vdPessoa('caio')];
    vdAjuste('rodizio', ['quem' => [['user_id' => $a->id, 'ramos' => ['grafica']], ['user_id' => $b->id, 'regioes' => ['SC']], ['user_id' => $c->id]]]);
    DB::table('users')->where('id', $c->id)->update(['status' => 'inactive']);
    $lote = vdLote("nome;telefone;estado;ramo\nUm;48999980001;RS;grafica\nDois;48999980002;SC;oficina\n");
    $ids = array_column(json_decode(DB::table('crm_lotes_importacao')->where('id', $lote)->value('ids'), true), 'negocio');
    expect((int) vdD($ids[0])->owner_user_id)->toBe($a->id)->and((int) vdD($ids[1])->owner_user_id)->toBe($b->id);
});

it('UC-VDCON-03 · pedido que chega à noite ou no fim de semana conta a partir da abertura', function (string $chega, string $vence) {
    $r = ['horas' => 2, 'abre' => '08:00', 'fecha' => '18:00', 'dias' => [1, 2, 3, 4, 5]];
    expect(PrazoDeRetorno::calcular(\Carbon\Carbon::parse($chega), $r)->format('Y-m-d H:i'))->toBe($vence);
})->with([['2026-12-22 22:30', '2026-12-23 10:00'], ['2026-12-26 11:00', '2026-12-28 10:00'], ['2026-12-23 17:00', '2026-12-24 09:00'], ['2026-12-23 09:00', '2026-12-23 11:00']]);

it('UC-VDCON-04 · conversa do WhatsApp vira negócio com o contato certo, e o segundo clique abre o mesmo; a da vizinha dá 404 [T0]', function () {
    vdLigar('negocio_completo');
    $u = vdPessoa('ana');
    $c = vdContato(['mobile' => '(48) 98888-7777', 'name' => 'Loja da Rua']);
    $fone = DB::table('whatsapp_business_phones')->value('id');
    if ($fone === null) {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $fone = 1;
    }
    $nova = fn (int $biz) => (int) DB::table('whatsapp_conversations')->insertGetId(['business_id' => $biz, 'whatsapp_business_phone_id' => $fone, 'customer_phone' => '5548988887777', 'status' => 'open', 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $w = $nova(98);
    $alheia = $nova(99);
    expect(array_column($this->actingAs($u)->getJson('/crm/negocios/conversas')->json('conversas'), 'id'))->toContain($w)->not->toContain($alheia);
    $this->actingAs($u)->post("/crm/negocios/da-conversa/{$w}")->assertRedirect();
    $this->actingAs($u)->post("/crm/negocios/da-conversa/{$w}")->assertRedirect();
    $this->actingAs($u)->post("/crm/negocios/da-conversa/{$alheia}")->assertNotFound();
    $d = DB::table('crm_deals')->where('conversa_id', $w)->get();
    expect($d)->toHaveCount(1)->and((int) $d[0]->contact_id)->toBe($c)->and($d[0]->origem)->toBe('whatsapp');
});

it('UC-VDCON-05 · importa lista com origem: diz o que ficou de fora e por quê, e importar de novo não repete', function () {
    vdContato(['email' => 'ja@teste.local']);
    $csv = "\xEF\xBB\xBFNome;Empresa;Telefone;E-mail;Ramo;Porte\nAna;Loja A;(48) 99999-7001;;Gráfica;pequena\nBeto;;;ja@teste.local;;\nCaio;;;;;\n;Loja D;48999997004;;;\n";
    $csv = str_replace('E-mail', 'Email', $csv);
    $id = vdLote($csv, origem: 'Feira de junho');
    $l = DB::table('crm_lotes_importacao')->where('id', $id)->first();
    expect((int) $l->entraram)->toBe(1)->and($l->situacao)->toBe('pronta')->and(array_column(json_decode($l->pulados, true), 'motivo', 'linha'))->toBe([3 => 'Já está no cadastro', 4 => 'Sem telefone e sem e-mail', 5 => 'Sem nome']);
    $d = DB::table('crm_deals')->orderByDesc('id')->first();
    expect($d->origem)->toBe('planilha')->and($d->utm_campaign)->toBe('Feira de junho')->and(json_decode($d->qualificacao, true))->toBe(['ramo' => 'grafica', 'porte' => 'pequena']);
    expect((int) DB::table('crm_lotes_importacao')->where('id', vdLote($csv))->value('entraram'))->toBe(0);
});

it('UC-VDCON-06 · desfaz a importação errada e guarda o que já foi usado; lote da vizinha dá 404 [T0]', function () {
    vdLigar('importar_contatos');
    $id = vdLote("nome;telefone\nAna;48999997001\nBeto;48999997002\n");
    [$a, $b] = json_decode(DB::table('crm_lotes_importacao')->where('id', $id)->value('ids'), true);
    DB::table('crm_deals')->where('id', $b['negocio'])->update(['stage' => 'proposta']);
    $this->actingAs(vdGerente())->delete("/crm/vendas/ajustes/importar/{$id}")->assertSessionHas('success', '1 saíram e 1 ficaram, porque já foram usados.');
    expect(DB::table('contacts')->where('id', $a['contato'])->value('deleted_at'))->not->toBeNull()->and(DB::table('contacts')->where('id', $b['contato'])->value('deleted_at'))->toBeNull();
    vdLigar('importar_contatos', 99);
    $this->flushSession();
    $this->actingAs(vdGerente(99))->delete("/crm/vendas/ajustes/importar/{$id}")->assertNotFound();
});

it('UC-VDCON-07 · contas em aberto entram uma vez, em aberto, com valor e data brasileiros; linha ruim é dita; desfazer cancela', function () {
    vdContato(['tax_number' => '11.222.333/0001-81', 'name' => 'Papelaria']); // pii-allowlist (número fictício de teste)
    $csv = "numero;tipo;cnpj;nome;emissao;vencimento;valor\n101;receber;11222333000181;;01/12/2026;10/01/2027;1.234,56\n102;pagar;;Fornecedor X;;05/01/2027;80\n103;receber;;Y;;31/02/2027;10\n104;receber;;Z;;01/01/2027;abc\n";
    $id = vdLote($csv, 'titulos');
    $l = DB::table('crm_lotes_importacao')->where('id', $id)->first();
    expect((int) $l->entraram)->toBe(2)->and(array_column(json_decode($l->pulados, true), 'motivo', 'linha'))->toBe([4 => 'Vencimento inválido', 5 => 'Valor inválido']);
    $t = DB::table('fin_titulos')->where('business_id', 98)->where('numero', '101')->first();
    expect((float) $t->valor_total)->toBe(1234.56)->and((float) $t->valor_aberto)->toBe(1234.56)->and($t->status)->toBe('aberto')->and($t->vencimento)->toBe('2027-01-10')->and($t->cliente_id)->not->toBeNull();
    expect((int) DB::table('crm_lotes_importacao')->where('id', vdLote($csv, 'titulos'))->value('entraram'))->toBe(0);
    expect(app(ImportacaoDeLista::class)->desfazer(98, $id, 1))->toBe(['tirados' => 2, 'ficaram' => 0])->and(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('cancelado');
});

it('UC-VDCON-08 · carga grande anda em pedaços na fila, com andamento, e coluna que falta é dita antes de gravar', function () {
    vdLigar('importar_contatos');
    \Illuminate\Support\Facades\Queue::fake();
    $linhas = implode("\n", array_map(fn ($i) => "Contato {$i};4899990{$i}", range(1000, 1449)));
    $this->actingAs(vdGerente())->post('/crm/vendas/ajustes/importar', ['tipo' => 'contatos', 'origem' => 'Antigo', 'arquivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('l.csv', "nome;telefone\n".$linhas)])->assertSessionHasNoErrors();
    \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Crm\Jobs\ImportarListaJob::class, 1);
    $s = app(ImportacaoDeLista::class);
    $id = (int) DB::table('crm_lotes_importacao')->where('business_id', 98)->max('id');
    expect($s->pedaco(98, $id))->toBeTrue();
    $l = DB::table('crm_lotes_importacao')->where('id', $id)->first();
    expect((int) $l->lidas)->toBe(200)->and((int) $l->linhas)->toBe(450)->and($l->situacao)->toBe('rodando');
    $this->actingAs(vdGerente())->post('/crm/vendas/ajustes/importar', ['tipo' => 'contatos', 'origem' => 'x', 'arquivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('l.csv', "fone\n1\n")])->assertSessionHasErrors('geral');
});

it('UC-VDCON-09 · indicação fica gravada e a soma por quem indicou aparece no relatório', function () {
    vdLigar(['negocio_completo', 'metas_e_relatorios']);
    $u = vdGerente();
    $quem = vdContato(['name' => 'Parceiro Zé']);
    $n = vdNegocio($u, ['valor_estimado' => 500]);
    $this->actingAs($u)->patch("/crm/negocios/{$n}", ['versao' => 0, 'indicado_por_id' => $quem])->assertSessionHasNoErrors();
    $this->actingAs($u)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho'])->assertSessionHasNoErrors();
    expect(collect(vdProp($u, '/crm/vendas', 'Crm/Vendas/Index', 'relatorio')['indicacoes'])->firstWhere('quem', 'Parceiro Zé'))->toEqual(['quem' => 'Parceiro Zé', 'quantos' => 1, 'ganhos' => 1, 'valor' => 500]);
});

it('UC-VDCON-10 · nota do contato pelo perfil e pelo interesse, com o porquê', function () {
    $u = vdPessoa('ana');
    $s = app(\Modules\Crm\Services\Vendas\AtencaoDeVendas::class);
    $frio = vdNegocio($u);
    $quente = vdNegocio($u, ['contact_id' => vdContato(['mobile' => '48999990000', 'email' => 'a@teste.local', 'tax_number' => '11222333000181']), 'qualificacao' => json_encode(['ramo' => 'grafica', 'porte' => 'pequena', 'urgencia' => 'agora'])]);
    expect($s->nota(98, vdD($frio))['nota'])->toBe(0)->and($s->nota(98, vdD($quente)))->toBe(['nota' => 60, 'motivos' => ['Tem telefone e e-mail', 'Empresa com CNPJ', 'Disse o ramo e o porte', 'Quer resolver logo']]);
});

it('UC-CRMCAM-12 · quem pediu para não receber fica fora da campanha', function () {
    $sim = vdContato(['email' => 's@teste.local', 'email_consent' => 1]);
    $nao = vdContato(['email' => 'n@teste.local', 'email_consent' => 0]);
    $semResposta = vdContato(['email' => 'q@teste.local']);
    expect(\Modules\Crm\Entities\CrmContact::whereIn('id', [$sim, $nao, $semResposta])->aceitaMensagem('email')->pluck('id')->all())->toBe([$sim, $semResposta]);
    foreach (['Modules/Crm/Http/Controllers/CampaignController.php', 'Modules/Crm/Services/CampaignService.php'] as $f) {
        expect(file_get_contents(base_path($f)))->toContain('->aceitaMensagem($campaign->campaign_type)');
    }
});

it('UC-VDCON-11 · dados de quem não virou cliente somem no prazo; cliente, título e negócio aberto ficam; sem --valendo nada muda', function () {
    $velho = ['type' => 'lead', 'name' => 'Pessoa Antiga', 'mobile' => '48999991234', 'email' => 'antiga@teste.local', 'updated_at' => now()->subDays(800)];
    $some = vdContato($velho);
    $novo = vdContato(['updated_at' => now()->subDays(100)] + $velho);
    $aberto = vdContato($velho);
    vdNegocio(vdPessoa('ana'), ['contact_id' => $aberto]);
    $cliente = vdContato($velho);
    DB::table('transactions')->insert(['business_id' => 98, 'type' => 'sell', 'status' => 'final', 'contact_id' => $cliente, 'transaction_date' => now(), 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $nomes = fn () => DB::table('contacts')->whereIn('id', [$some, $novo, $aberto, $cliente])->orderBy('id')->pluck('email')->all();
    $this->artisan('crm:esquecer-contatos', ['--business' => 98])->assertSuccessful();
    expect($nomes())->toBe(array_fill(0, 4, 'antiga@teste.local'));
    $this->artisan('crm:esquecer-contatos', ['--business' => 98, '--valendo' => true])->assertFailed();
    config(['crm.retention.enabled' => true]);
    $this->artisan('crm:esquecer-contatos', ['--business' => 98, '--valendo' => true])->assertSuccessful();
    expect($nomes())->toBe([null, 'antiga@teste.local', 'antiga@teste.local', 'antiga@teste.local'])->and(DB::table('contacts')->where('id', $some)->value('mobile'))->toBe('0');
});
