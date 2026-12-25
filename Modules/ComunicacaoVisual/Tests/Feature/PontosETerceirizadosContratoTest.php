<?php
// @covers-us US-COMVIS-072
// @covers-us US-COMVIS-075
// @covers-us US-COMVIS-076

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\Terceirizados;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * Pontos instalados com etiqueta, instalador terceirizado e quem mudou o quê.
 * Contrato: `Pontos.casos.md` UC-CVPTO-01..07 e `Terceirizados.casos.md` UC-CVTER-01..07.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_pontos', ['pontos_instalados', 'manutencao', 'terceirizados']);
    $this->local = (int) $this->api('POST', 'locais', ['contato_id' => $this->cli = $this->cliente(), 'nome' => 'Prédio T'])->assertCreated()->json('id');
    $this->ponto = fn (array $x = []) => $this->api('POST', "locais/{$this->local}/pontos", $x + ['tipo' => 'direcional', 'descricao' => 'Placa do hall', 'texto' => 'Elevadores'])->assertCreated()->json();
    $this->verLocal = fn () => $this->como($this->user, 'GET', "pontos?local={$this->local}")->assertOk()->viewData('page')['props'];
    $this->parceiro = fn (array $x = []) => (int) $this->api('POST', 'terceirizados', $x + ['nome' => 'Instala T', 'cidade' => 'Cidade B', 'valor_servico' => 220.4, 'documentos' => [['nome' => 'NR-35', 'validade' => '2026-12-31']]])->assertCreated()->json('id');
    $this->escalar = fn (int $p, int $os, array $x = []) => $this->api('POST', "terceirizados/{$p}/escalar", $x + ['os_id' => $os, 'inicio' => '2026-10-22 09:00', 'fim' => '2026-10-22 12:00']);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVPTO-01 cada placa ganha o número seguinte e o lugar na planta', function () {
    expect([($this->ponto)()['numero'], ($this->ponto)()['numero']])->toBe([1, 2]);
    $id = ($this->verLocal)()['aberto']['pontos'][0]['id'];
    $this->api('PUT', "pontos/{$id}", ['planta_x' => 0.25, 'planta_y' => 1.2])->assertStatus(422);
    $this->api('PUT', "pontos/{$id}", ['planta_x' => 0.25, 'planta_y' => 0.5])->assertOk();
    $this->api('POST', 'fotos', ['dono' => 'local', 'dono_id' => $this->local, 'momento' => 'planta', 'arquivo' => $this->imagem('planta.png')])->assertCreated();
    $a = ($this->verLocal)()['aberto'];
    expect([$a['pontos'][0]['x'], $a['pontos'][0]['y']])->toBe([0.25, 0.5])->and($a['planta']['url'])->toContain('/api/fotos/');
});

it('UC-CVPTO-02 a lista só é aprovada com acessibilidade e segurança conferidas, e mudar o texto desfaz', function () {
    $porta = ($this->ponto)(['tipo' => 'sanitario', 'descricao' => 'Porta', 'texto' => 'Feminino'])['id'];
    $fuga = ($this->ponto)(['tipo' => 'rota_de_fuga', 'descricao' => 'Saída', 'texto' => 'Saída', 'conferencia' => ['altura_cm' => 150]])['id'];
    $this->api('POST', "locais/{$this->local}/aprovar", ['quem' => 'Arquiteto'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'braile') && str_contains($m, '120 e 160'));
    $this->api('PUT', "pontos/{$porta}", ['conferencia' => ['braile' => true, 'altura_cm' => 140]])->assertOk()->assertJsonPath('falhas', []);
    $this->api('PUT', "pontos/{$fuga}", ['conferencia' => ['altura_cm' => 190]])->assertJsonPath('falhas', ['A placa de rota de fuga precisa ser fotoluminescente.']);
    $this->api('PUT', "pontos/{$fuga}", ['conferencia' => ['altura_cm' => 190, 'fotoluminescente' => true]])->assertJsonPath('falhas', []);
    $this->api('POST', "locais/{$this->local}/aprovar", ['quem' => 'Arquiteto'])->assertOk()->assertJsonPath('aprovados', 2);
    $this->api('PUT', "pontos/{$porta}", ['texto' => 'Masculino'])->assertOk()->assertJsonPath('situacao', 'previsto');
});

it('UC-CVPTO-03 o QR abre a ficha sem login e o pedido vira chamado do ponto', function () {
    $id = ($this->ponto)(['instalado_em' => '2026-01-10', 'os_id' => $os = $this->novaOs('concluida', $this->cli)])['id'];
    $qr = '/ponto-cv/'.DB::table('comvis_pontos')->where('id', $id)->value('codigo_qr');
    $this->semLogin();
    $p = $this->get($qr)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->viewData('page')['props'];
    expect($p['dados'])->toBe(['empresa' => $this->biz->name, 'numero' => 1, 'descricao' => 'Placa do hall', 'local' => 'Prédio T', 'instalado_em' => '2026-01-10']);
    $this->post($qr, ['nome' => 'Porteiro', 'descricao' => 'Caiu'])->assertSessionHasErrors('telefone');
    $this->post($qr, ['nome' => 'Porteiro', 'telefone' => '48 1', 'descricao' => 'Caiu'])->assertRedirect($qr);
    $k = DB::table('comvis_chamados')->where('ponto_id', $id)->first();
    expect([$k->origem, $k->quem, (int) $k->contato_id, (int) $k->os_id])->toBe(['cliente', 'Porteiro', $this->cli, $os]);
    $this->get('/ponto-cv/'.str_repeat('a', 16))->assertNotFound();
    $this->desligar('manutencao');
    $this->post($qr, ['nome' => 'P', 'telefone' => '1', 'descricao' => 'x'])->assertNotFound();
    $this->desligar('pontos_instalados');
    $this->get($qr)->assertNotFound();
});

it('UC-CVPTO-04 a ficha guarda o histórico, avisa a troca e mostra o que quebra sempre', function () {
    $id = ($this->ponto)(['instalado_em' => '2025-11-10', 'vida_util_meses' => 12, 'material' => 'Adesivo'])['id'];
    $novo = ($this->ponto)(['instalado_em' => '2026-09-01', 'vida_util_meses' => 36])['id'];
    for ($n = 0; $n < 3; $n++) {
        $k = $this->api('POST', 'chamados', ['ponto_id' => $id, 'descricao' => "Descolou {$n}"])->assertCreated()->json('id');
        $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Colado'])->assertOk();
    }
    $p = collect(($this->verLocal)()['aberto']['pontos'])->keyBy('id');
    expect([$p[$id]['trocar_em'], $p[$id]['trocar'], $p[$id]['quebras'], count($p[$id]['historico']), $p[$id]['historico'][0]['solucao'], $p[$novo]['trocar']])->toBe(['2026-11-10', true, 3, 3, 'Colado', false]);
    $l = collect(($this->verLocal)()['locais'])->firstWhere('id', $this->local);
    expect([$l['pontos'], $l['trocar'], $l['quebram_sempre']])->toBe([2, 1, 1]);
});

it('UC-CVPTO-05 as etiquetas saem em PDF, uma por ponto', function () {
    ($this->ponto)();
    $this->como($this->user, 'GET', "pontos/{$this->local}/etiquetas")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('UC-CVPTO-08 o histórico da placa diz qual é o chamado e em que situação está', function () {
    $p = ($this->ponto)()['id'];
    $k = $this->api('POST', 'chamados', ['ponto_id' => $p, 'descricao' => 'Placa 1, Placa do hall: descolou'])->assertCreated()->json('id');
    $h = fn () => ($this->verLocal)()['aberto']['pontos'][0]['historico'][0];
    expect($h())->toMatchArray(['chamado_id' => $k, 'situacao' => 'aberto', 'o_que' => 'Placa 1, Placa do hall: descolou']);
    // A placa sem OS também tem ida, no endereço do local.
    DB::table('comvis_locais')->where('id', $this->local)->update(['endereco' => 'Rua do Prédio, 9', 'cidade' => 'Cidade P']);
    $v = $this->api('POST', "chamados/{$k}/agendar", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 10:00', 'equipe' => [$this->user->id]])->assertOk()->json('visita_id');
    expect([$h()['situacao'], DB::table('comvis_visitas')->where('id', $v)->value('endereco')])->toBe(['agendado', 'Rua do Prédio, 9, Cidade P']);
});

it('UC-CVPTO-06 Tier 0: local, ponto e OS de outra empresa não existem', function () {
    $b = $this->outra->id;
    $lB = $this->por('comvis_locais', ['business_id' => $b, 'contato_id' => $this->cliente($b), 'nome' => 'x']);
    $pB = $this->por('comvis_pontos', ['business_id' => $b, 'local_id' => $lB, 'numero' => 1, 'descricao' => 'x', 'codigo_qr' => str_repeat('b', 16)]);
    $this->como($this->user, 'GET', "pontos?local={$lB}")->assertNotFound();
    foreach ([['POST', "locais/{$lB}/pontos", ['tipo' => 'outro', 'descricao' => 'x']], ['PUT', "pontos/{$pB}", ['texto' => 'x']], ['POST', "locais/{$lB}/aprovar", ['quem' => 'x']], ['POST', "locais/{$this->local}/pontos", ['tipo' => 'outro', 'descricao' => 'x', 'os_id' => $this->novaOs('arte', null, [], $b)]],
        ['POST', 'chamados', ['ponto_id' => $pB, 'descricao' => 'x']], ['POST', 'fotos', ['dono' => 'ponto', 'dono_id' => $pB, 'arquivo' => $this->imagem()]]] as [$v, $r, $d]) {
        $this->api($v, $r, $d)->assertNotFound();
    }
});

it('UC-CVPTO-07 quem é só da rua não abre os pontos', function () {
    $rua = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    $this->como($rua, 'GET', 'pontos')->assertForbidden();
    $this->como($rua, 'POST', 'api/fotos', ['dono' => 'local', 'dono_id' => $this->local, 'arquivo' => $this->imagem()])->assertNotFound();
});

it('UC-CVTER-01 documento vencido no dia do serviço, ou nenhum, impede de escalar', function () {
    $os = $this->novaOs('instalacao', $this->cli);
    ($this->escalar)(($this->parceiro)(['documentos' => [['nome' => 'NR-35', 'validade' => '2026-10-21']]]), $os)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'NR-35') && str_contains($m, '21/10/2026'));
    ($this->escalar)(($this->parceiro)(['documentos' => []]), $os)->assertStatus(422);
    ($this->escalar)(($this->parceiro)(['ativo' => false]), $os)->assertStatus(422);
    ($this->escalar)(($this->parceiro)(), $os)->assertCreated();
});

it('UC-CVTER-02 o terceirizado não fica em dois serviços na mesma hora', function () {
    $p = ($this->parceiro)();
    ($this->escalar)($p, $this->novaOs())->assertCreated();
    ($this->escalar)($p, $this->novaOs(), ['inicio' => '2026-10-22 11:00', 'fim' => '2026-10-22 13:00'])->assertStatus(422);
    ($this->escalar)($p, $this->novaOs(), ['inicio' => '2026-10-22 12:00', 'fim' => '2026-10-22 13:00'])->assertCreated();
    ($this->escalar)($p, $this->novaOs(), ['inicio' => '2026-10-19 12:00', 'fim' => '2026-10-19 13:00'])->assertStatus(422); // passou
});

it('UC-CVTER-03 ele abre só o serviço dele pelo link, sem preço, e conclui com fotos e assinatura', function () {
    $os = $this->novaOs('instalacao', $this->cli);
    $this->por('comvis_os_itens', ['os_id' => $os, 'descricao' => 'Letreiro', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1]);
    $r = ($this->escalar)(($this->parceiro)(), $os)->json();
    $link = parse_url((string) $r['link'], PHP_URL_PATH);
    Carbon::setTestNow('2026-10-22 09:30:00'); // o dia do serviço
    $this->semLogin();
    $p = $this->get($link)->assertOk()->viewData('page')['props'];
    expect($p['dados']['itens'][0]['descricao'])->toBe('Letreiro')->and($p['dados']['cabecalho']['endereco'])->toBe('Rua T, 1 — Cidade A')->and(json_encode($p))->not->toContain('220')->not->toContain('1000')->not->toContain('valor');
    $this->post($link, ['nome' => 'Instala T'])->assertSessionHasErrors('resposta'); // faltam as fotos
    foreach (['foto_antes', 'foto_depois'] as $m) {
        $this->post("{$link}/foto", ['momento' => $m, 'arquivo' => $this->imagem()])->assertSessionHasNoErrors();
    }
    $this->post($link, ['nome' => 'Cliente T', 'png' => self::png(), 'aceite' => 1])->assertSessionHasNoErrors();
    $this->post($link, ['nome' => 'Instala T'])->assertSessionHasNoErrors();
    expect(DB::table('cv_instalacoes')->where('id', $r['id'])->value('status'))->toBe('concluida');
});

it('UC-CVTER-04 [V0] recebe por serviço feito, uma vez', function () {
    $p = ($this->parceiro)();
    $i = ($this->escalar)($p, $this->novaOs())->json('id');
    ($this->escalar)($p, $this->novaOs(), ['inicio' => '2026-10-23 09:00', 'fim' => '2026-10-23 10:00', 'valor' => 100])->assertCreated();
    $aPagar = fn () => collect(app(Terceirizados::class)->listar($this->biz->id))->firstWhere('id', $p)['a_pagar'];
    expect($aPagar())->toBe('0.00'); // nada feito ainda
    $this->api('POST', "terceirizados/servicos/{$i}/pago")->assertStatus(422);
    DB::table('cv_instalacoes')->where('parceiro_id', $p)->update(['status' => 'concluida']);
    expect($aPagar())->toBe('320.40')->and((float) DB::table('cv_instalacoes')->where('parceiro_id', $p)->sum('parceiro_valor'))->toBe(320.4); // 220,40 + 100
    $this->api('POST', "terceirizados/servicos/{$i}/pago")->assertOk();
    $this->api('POST', "terceirizados/servicos/{$i}/pago")->assertStatus(422);
    expect($aPagar())->toBe('100.00');
});

it('UC-CVTER-07 não conclui antes do dia, nem com a OS em produção, nem assina no lugar do cliente', function () {
    $os = $this->novaOs('producao', $this->cli);
    $r = ($this->escalar)(($this->parceiro)(), $os)->json();
    $link = parse_url((string) $r['link'], PHP_URL_PATH);
    $this->semLogin();
    foreach (['foto_antes', 'foto_depois'] as $m) {
        $this->post("{$link}/foto", ['momento' => $m, 'arquivo' => $this->imagem()])->assertSessionHasNoErrors();
    }
    $motivo = fn (array $d) => (string) $this->post($link, $d)->getSession()->get('errors')?->first('resposta');
    expect($motivo(['nome' => ' INSTALA  t. ', 'png' => self::png(), 'aceite' => 1]))->toContain('não quem instalou');
    expect($motivo(['nome' => 'Cliente T', 'png' => self::png(), 'aceite' => 1]))->toBe('');
    expect($motivo(['nome' => 'Instala T']))->toContain('marcado para 22/10');
    Carbon::setTestNow('2026-10-22 09:30:00');
    expect($motivo(['nome' => 'Instala T']))->toContain('ainda não está pronta'); // com "equipe de rua" desligada também
    DB::table('comvis_os')->where('id', $os)->update(['status_etapa' => 'instalacao']);
    expect($motivo(['nome' => 'Instala T']))->toBe('')->and(DB::table('cv_instalacoes')->where('id', $r['id'])->value('status'))->toBe('concluida');
});

it('UC-CVTER-08 [V0] o que o terceirizado cobrou entra no custo da obra, só depois de feito', function () {
    $os = $this->novaOs('instalacao', $this->cli);
    $i = ($this->escalar)(($this->parceiro)(), $os)->json('id');
    $custo = fn () => app(\Modules\ComunicacaoVisual\Services\CustoDeCampo::class)->daOs($this->biz->id, $os);
    $campo = fn () => app(\Modules\ComunicacaoVisual\Services\PosCalculoDaOs::class)->daOs($this->biz->id, $os)['real']['campo'] ?? null;
    expect($custo()['terceiros'])->toBe('0.00');
    DB::table('cv_instalacoes')->where('id', $i)->update(['status' => 'concluida']);
    expect([$custo()['terceiros'], $custo()['total'], $campo()])->toBe(['220.40', '220.40', '220.40']);
    $this->desligar('terceirizados');
    expect($campo())->toBeNull(); // sem função de rua nenhuma, o custo da OS é o de antes
});

it('UC-CVTER-09 [V0] o serviço feito vira uma conta a pagar só, e a baixa é no Financeiro', function () {
    $this->user = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.os.view', 'comvis.orcamento.create', 'expense.add'], $this->biz);
    $local = (int) DB::table('business_locations')->where('business_id', $this->biz->id)->where('is_active', 1)->whereNull('deleted_at')->value('id');
    $p = ($this->parceiro)(['contato_id' => $this->cli]);
    $i = ($this->escalar)($p, $this->novaOs())->json('id');
    $mandar = fn (array $x = []) => $this->api('POST', "terceirizados/servicos/{$i}/financeiro", $x + ['location_id' => $local]);
    $mandar()->assertStatus(422); // ainda não foi feito
    DB::table('cv_instalacoes')->where('id', $i)->update(['status' => 'concluida']);
    $outroLocal = (int) DB::table('business_locations')->where('business_id', $this->outra->id)->value('id');
    $mandar(['location_id' => $outroLocal ?: 999999999])->assertStatus(422);
    $t = $mandar()->assertCreated()->json('transacao_id');
    $d = DB::table('transactions')->where('id', $t)->first();
    expect([$d->type, (float) $d->final_total, $d->payment_status, (int) $d->contact_id, (int) $d->business_id])->toBe(['expense', 220.4, 'due', $this->cli, $this->biz->id]);
    $mandar()->assertStatus(422); // uma vez só
    $this->api('POST', "terceirizados/servicos/{$i}/pago")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'baixa por lá'));
    $lista = fn () => collect(app(Terceirizados::class)->listar($this->biz->id))->firstWhere('id', $p);
    expect([$lista()['a_pagar'], $lista()['servicos'][0]['no_financeiro']])->toBe(['220.40', true]);
    DB::table('transactions')->where('id', $t)->update(['payment_status' => 'paid']);
    expect([$lista()['a_pagar'], $lista()['servicos']])->toBe(['0.00', []]);
    $semDespesa = $this->usuarioComPermissoes(['comvis.orcamento.create'], $this->biz);
    $this->como($semDespesa, 'POST', "api/terceirizados/servicos/{$i}/financeiro")->assertForbidden();
});

it('UC-CVTER-10 mudar o dia confere documento e horário de novo e mantém o link; desmarcar fecha o link e fica na OS', function () {
    $os = $this->novaOs('instalacao', $this->cli);
    $p = ($this->parceiro)();
    $r = ($this->escalar)($p, $os)->assertCreated()->json();
    $rota = "terceirizados/servicos/{$r['id']}";
    $dia = fn (string $d, array $x = []) => $this->api('POST', "{$rota}/remarcar", $x + ['inicio' => "{$d} 09:00", 'fim' => "{$d} 12:00", 'motivo' => 'Cliente pediu']);
    $dia('2026-11-30', ['motivo' => ''])->assertStatus(422);
    $dia('2027-01-10')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'NR-35') && str_contains($m, 'vence em 31/12/2026'));
    ($this->escalar)($p, $this->novaOs(), ['inicio' => '2026-10-23 09:00', 'fim' => '2026-10-23 12:00'])->assertCreated();
    $dia('2026-10-23')->assertStatus(422); // já tem outro serviço
    $dia('2026-10-22', ['inicio' => '2026-10-22 10:00'])->assertOk(); // o próprio serviço não conta como conflito
    $dia('2026-11-30')->assertOk();
    $link = parse_url((string) $r['link'], PHP_URL_PATH);
    Carbon::setTestNow('2026-11-30 08:00:00'); // o link nasceu para outubro e continua abrindo no dia novo
    $this->semLogin();
    expect($this->get($link)->assertOk()->viewData('page')['props']['dados']['cabecalho']['inicio'])->toContain('2026-11-30');
    $this->api('POST', "{$rota}/desmarcar", ['motivo' => 'Vai a nossa equipe'])->assertOk()->assertJsonPath('status', 'cancelada');
    $this->api('POST', "{$rota}/desmarcar", ['motivo' => 'x'])->assertStatus(422);
    $this->semLogin();
    $this->get($link)->assertNotFound();
    expect(DB::table('comvis_os_mudancas')->where('os_id', $os)->orderBy('id')->pluck('tipo')->all())->toBe(['instalacao_marcada', 'instalacao_remarcada', 'instalacao_remarcada', 'instalacao_cancelada']);
    $daEquipe = $this->novaInstalacao($os, [$this->user->id]);
    $this->api('POST', "terceirizados/servicos/{$daEquipe}/desmarcar", ['motivo' => 'x'])->assertNotFound(); // só serviço de terceirizado
});

it('UC-CVTER-11 o certificado do terceirizado fica anexado a cada documento, e a lista diz de quem é a OS', function () {
    $p = ($this->parceiro)();
    $os = $this->novaOs('instalacao', $this->cli);
    ($this->escalar)($p, $os)->assertCreated();
    $this->api('POST', 'fotos', ['dono' => 'parceiro', 'dono_id' => $p, 'legenda' => 'NR-35', 'arquivo' => UploadedFile::fake()->createWithContent('nr35.pdf', "%PDF-1.4\n%%EOF")])->assertCreated();
    $props = $this->como($this->user, 'GET', 'terceirizados')->assertOk()->viewData('page')['props'];
    $nome = DB::table('contacts')->where('id', $this->cli)->value('name');
    expect([$props['terceirizados'][0]['servicos'][0]['cliente'], collect($props['os'])->firstWhere('id', $os)['cliente']])->toBe([$nome, $nome]);
    $url = str_replace('/comunicacao-visual/', '', $props['terceirizados'][0]['documentos'][0]['arquivo']);
    $this->como($this->user, 'GET', $url)->assertOk();
    $soVe = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->como($soVe, 'GET', $url)->assertForbidden(); // documento de pessoa: só quem cuida da OS
});

it('UC-CVTER-05 mostra quem mudou data, medida e situação, e quando', function () {
    $this->ligar('mudar_instalacao');
    $os = $this->novaOs('entrega', $this->cli);
    $i = $this->api('POST', "os/{$os}/instalacao", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 10:00', 'equipe' => [$this->user->id]])->assertCreated()->json('id');
    Carbon::setTestNow('2026-10-20 09:00:00');
    $this->api('POST', "instalacoes/{$i}/remarcar", ['inicio' => '2026-10-22 14:00', 'fim' => '2026-10-22 15:00', 'motivo' => 'Chuva', 'responsavel' => 'clima'])->assertOk();
    $h = collect($this->api('GET', "os/{$os}/historico")->assertOk()->json('data'));
    $dia = $h->firstWhere('o_que', 'Dia da instalação');
    expect([$dia['antes'], $dia['depois'], $dia['quem']])->toBe(['21/10/2026 09:00', '22/10/2026 14:00', trim($this->user->first_name.' '.$this->user->last_name)])->and($h->pluck('depois'))->toContain('Chuva');
    $this->api('GET', 'os/'.$this->novaOs('arte', null, [], $this->outra->id).'/historico')->assertNotFound();
});

it('UC-CVTER-06 Tier 0 e função desligada', function () {
    $pB = $this->por('comvis_parceiros', ['business_id' => $this->outra->id, 'nome' => 'x']);
    $this->api('PUT', "terceirizados/{$pB}", ['nome' => 'y'])->assertNotFound();
    ($this->escalar)($pB, $this->novaOs())->assertNotFound();
    $p = ($this->parceiro)();
    ($this->escalar)($p, $this->novaOs('instalacao', null, [], $this->outra->id))->assertNotFound();
    $link = parse_url((string) ($this->escalar)($p, $this->novaOs())->json('link'), PHP_URL_PATH);
    $this->desligar('terceirizados');
    $this->como($this->user, 'GET', 'terceirizados')->assertNotFound();
    $this->semLogin();
    $this->get($link)->assertNotFound();
});

it('UC-CVFIC-13 marcar a instalação entra no que mudou, da equipe ou do terceirizado', function () {
    $this->ligar('equipe_de_rua');
    $os = $this->novaOs();
    $this->api('POST', "os/{$os}/instalacao", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 11:00', 'equipe' => [$this->user->id]])->assertSuccessful();
    ($this->escalar)(($this->parceiro)(), $os)->assertSuccessful();
    expect(DB::table('comvis_os_mudancas')->where('os_id', $os)->where('tipo', 'instalacao_marcada')->orderBy('id')->get(['motivo', 'user_id'])->map(fn ($m) => [$m->motivo, (int) $m->user_id])->all())
        ->toBe([['Para 21/10/2026, das 09:00 às 11:00', $this->user->id], ['Para 22/10/2026, das 09:00 às 12:00, com Instala T', $this->user->id]]);
});
