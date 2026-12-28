<?php
// @covers-us US-COMVIS-072
// @covers-us US-COMVIS-073
// @covers-us US-COMVIS-074
// @covers-us US-COMVIS-077

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\CampanhaEmRede;
use Modules\ComunicacaoVisual\Services\PlanilhaDaRede;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * Campanha em rede: planilha, loja piloto, ondas, andamento por link e relatório.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Campanha.casos.md` UC-CVRED-01..15.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_campanhas', ['rede_de_lojas']);
    $this->lona = $this->material('Lona Rede', 50);
    $this->adesivo = $this->material('Adesivo Rede', 80);
    $this->rede = $this->cliente(null, 'Rede T');
    $this->campanha = (int) $this->api('POST', 'campanhas', ['contato_id' => $this->rede, 'nome' => 'Verão', 'prazo' => '2026-11-30', 'modelos' => ['Pequena' => [['descricao' => 'Banner', 'material_id' => $this->lona, 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 2]]]])->assertCreated()->json('id');
    // titulos: loja, codigo, cidade, regiao, modelo, item, material, largura, altura, quantidade
    $this->importar = fn (array $linhas, array $x = []) => $this->api('POST', "campanhas/{$this->campanha}/importar", $x + ['linhas' => $linhas, 'gravar' => true, 'mapa' => array_flip(['loja', 'codigo', 'cidade', 'regiao', 'modelo', 'item', 'material', 'largura', 'altura', 'quantidade'])]);
    $this->tresLojas = function () {
        ($this->importar)([['Loja A', 'A1', 'Cidade A', 'Sul', '', 'Faixa', 'Lona Rede', '3', '1', '1'], ['Loja A', 'A1', '', '', '', 'Vitrine', 'Adesivo Rede', '2', '0,5', '1'], ['Loja B', 'B1', 'Cidade B', 'Norte', 'Pequena', '', '', '', '', ''], ['Loja C', 'C1', 'Cidade C', 'Sul', 'Pequena', '', '', '', '', '']])->assertOk();

        return DB::table('comvis_campanha_lojas')->where('campanha_id', $this->campanha)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    };
    $this->acao = fn (string $a, array $d = []) => $this->api('POST', "campanhas/{$this->campanha}/{$a}", $d);
    $this->osDa = fn (int $loja) => (int) DB::table('comvis_campanha_lojas')->where('id', $loja)->value('os_id');
    $this->situacao = fn () => array_column(app(CampanhaEmRede::class)->andamento($this->biz->id, $this->campanha)['lojas'], 'etapa', 'id');
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVRED-01 a planilha é lida, as colunas são achadas pelo título e nada é gravado', function () {
    $csv = UploadedFile::fake()->createWithContent('lojas.csv', "Nome da Loja,Cód.,Município,Peça,Material,Larg.,Alt.,Qtd\nLoja A,A1,Cidade A,Faixa,Lona Rede,\"1,20\",2,3\n");
    $r = $this->api('POST', "campanhas/{$this->campanha}/planilha", ['arquivo' => $csv])->assertOk()->json();
    expect(array_filter($r['mapa'], fn ($v) => $v !== null))->toEqual(['codigo' => 1, 'loja' => 0, 'cidade' => 2, 'item' => 3, 'material' => 4, 'largura' => 5, 'altura' => 6, 'quantidade' => 7])
        ->and(DB::table('comvis_campanha_lojas')->where('campanha_id', $this->campanha)->count())->toBe(0);
    $this->api('POST', "campanhas/{$this->campanha}/planilha", ['arquivo' => UploadedFile::fake()->createWithContent('vazia.csv', "Loja\n")])->assertStatus(422);
    expect([PlanilhaDaRede::numero('1.234,5'), PlanilhaDaRede::numero('1.20'), PlanilhaDaRede::numero('x')])->toBe([1234.5, 1.2, null]);
});

it('UC-CVRED-02 cada linha com erro volta com o número dela e nada é gravado sem a pessoa decidir', function () {
    $linhas = [['Loja A', 'A1', '', '', '', 'Faixa', 'Lona Rede', '3', '1', '1'], ['', 'X', '', '', '', 'Faixa', 'Lona Rede', '1', '1', '1'], ['Loja B', 'B1', '', '', '', 'Faixa', 'Material que não tem', '1', '1', '1'],
        ['Loja C', 'C1', '', '', '', 'Faixa', 'Lona Rede', '300', '100', '1'], ['Loja D', 'D1', '', '', 'Gigante', '', '', '', '', '']];
    $erros = ($this->importar)($linhas, ['gravar' => false])->assertOk()->json('erros');
    expect(array_column($erros, 'linha'))->toBe([3, 4, 5, 0])->and($erros[1]['motivo'])->toContain('não está no cadastro')->and($erros[2]['motivo'])->toContain('centímetros')->and($erros[3]['motivo'])->toContain('Gigante');
    ($this->importar)($linhas)->assertStatus(422);
    expect(DB::table('comvis_campanha_lojas')->where('campanha_id', $this->campanha)->count())->toBe(0);
    ($this->importar)($linhas, ['pular_erros' => true])->assertOk()->assertJsonPath('novas', 4);
    ($this->importar)([$linhas[0]])->assertOk()->assertJson(['novas' => 0, 'mudadas' => 1]); // de novo: atualiza, não repete
});

it('UC-CVRED-03 [V0] cada loja vira a sua OS, com a medida dela e o preço da calculadora; o modelo preenche os itens', function () {
    [$a, $b] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a, $b]])->assertOk()->assertJsonPath('recusadas', []);
    $total = fn (int $l) => (float) DB::table('comvis_os')->where('id', ($this->osDa)($l))->value('valor_total');
    // A: 3 × 1 × 50 + 2 × 0,5 × 80 = 230. B, pelo modelo pequena: 2 banners de 1 m² a 50 = 100.
    expect([$total($a), $total($b)])->toBe([230.0, 100.0])
        ->and(DB::table('comvis_os_itens')->where('os_id', ($this->osDa)($a))->pluck('descricao')->all())->toBe(['Faixa', 'Vitrine'])
        ->and((float) DB::table('comvis_orcamento_itens as i')->join('comvis_os as o', 'o.orcamento_id', '=', 'i.orcamento_id')->whereIn('o.id', [($this->osDa)($a), ($this->osDa)($b)])->sum('i.subtotal'))->toBe(330.0);
    ($this->acao)('liberar', ['lojas' => [$a]])->assertOk()->assertJsonPath('recusadas.0.id', $a); // de novo não repete
});

it('UC-CVRED-04 problema numa loja não trava as outras', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    $this->api('PUT', "campanha-lojas/{$a}", ['problema' => 'Loja em reforma'])->assertOk();
    $r = ($this->acao)('liberar', ['lojas' => [$a, $b, $c]])->assertOk()->json();
    expect($r['feitas'])->toBe([$b, $c])->and($r['recusadas'][0]['motivo'])->toContain('Loja em reforma')->and(($this->situacao)())->toEqual([$a => 'problema', $b => 'liberada', $c => 'liberada']);
    $this->api('PUT', "campanha-lojas/{$a}", ['problema' => ''])->assertOk();
    ($this->acao)('liberar', ['lojas' => [$a]])->assertOk()->assertJsonPath('feitas', [$a]);
});

it('UC-CVRED-05 a loja piloto aprovada libera as demais', function () {
    [$a, $b] = ($this->tresLojas)();
    $this->api('POST', "campanhas/{$this->campanha}/piloto", ['loja_id' => $a])->assertOk();
    $this->api('POST', "campanhas/{$this->campanha}/piloto", ['aprovado_por' => 'Gerente'])->assertStatus(422); // ainda não saiu
    $r = ($this->acao)('liberar', ['lojas' => [$a, $b]])->json();
    expect($r['feitas'])->toBe([$a])->and($r['recusadas'][0]['motivo'])->toContain('piloto');
    $this->api('POST', "campanhas/{$this->campanha}/piloto", ['aprovado_por' => 'Gerente'])->assertOk();
    ($this->acao)('liberar', ['lojas' => [$b]])->assertJsonPath('feitas', [$b]);
});

it('UC-CVRED-06 trocar a arte ou cancelar atinge só as lojas não impressas', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a, $b]])->assertOk();
    DB::table('comvis_os')->where('id', ($this->osDa)($a))->update(['status_etapa' => 'producao']);
    $r = ($this->acao)('arte')->assertOk()->json();
    expect([$r['versao'], $r['feitas'], $r['recusadas'][0]['id']])->toBe([2, [$b], $a])
        ->and(DB::table('comvis_campanha_lojas')->whereIn('id', [$a, $b])->orderBy('id')->pluck('arte_versao')->all())->toBe([1, 2]);
    ($this->acao)('cancelar', ['lojas' => [$a, $b, $c]])->assertStatus(422); // sem motivo
    $r = ($this->acao)('cancelar', ['lojas' => [$a, $b, $c], 'motivo' => 'Rede desistiu'])->assertOk()->json();
    expect($r['feitas'])->toBe([$b, $c])->and($r['recusadas'][0]['motivo'])->toContain('impressão')
        ->and(DB::table('comvis_os')->where('id', ($this->osDa)($b))->value('status_etapa'))->toBe('cancelada')->and(DB::table('comvis_os')->where('id', ($this->osDa)($a))->value('status_etapa'))->toBe('producao');
});

it('UC-CVRED-07 a visita de medição sai para todas as lojas com o mesmo roteiro, e as medidas entram nos itens', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    $r = ($this->acao)('medir', ['lojas' => [$a, $b], 'tipo' => 'fachada', 'tecnico_id' => $this->user->id, 'inicio' => '2026-10-21 09:00', 'minutos' => 60])->assertOk()->json();
    expect($r['feitas'])->toBe([$a, $b]);
    $v = DB::table('comvis_visitas')->where('business_id', $this->biz->id)->orderBy('id')->get(['id', 'inicio', 'endereco', 'tipo']);
    expect($v->pluck('inicio')->all())->toBe(['2026-10-21 09:00:00', '2026-10-21 10:30:00'])->and($v->pluck('endereco')->all())->toBe(['Cidade A', 'Cidade B']);
    $this->api('POST', "campanha-lojas/{$a}/medidas")->assertStatus(422); // visita não concluída
    $this->por('comvis_visita_medidas', ['visita_id' => $v[0]->id, 'descricao' => 'faixa', 'largura_m' => 2.8, 'altura_m' => 0.9, 'quantidade' => 1]);
    DB::table('comvis_visitas')->where('id', $v[0]->id)->update(['status' => 'feita']);
    $itens = $this->api('POST', "campanha-lojas/{$a}/medidas")->assertOk()->json('itens');
    expect([$itens[0]['descricao'], $itens[0]['largura_m'], $itens[0]['altura_m'], $itens[1]['descricao']])->toBe(['Faixa', 2.8, 0.9, 'Vitrine']);
    expect(($this->situacao)())->toEqual([$a => 'medida', $b => 'a_medir', $c => 'a_liberar']);
});

it('UC-CVRED-08 ondas por região, com data e equipe, e o endereço de cada loja na instalação', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    // Quinta 22/10, uma por dia: Norte (B), Sul (A), pula o fim de semana, Sul (C).
    $p = $this->api('GET', "campanhas/{$this->campanha}/ondas?inicio=2026-10-22&por_dia=1")->assertOk()->json('data');
    expect(array_map(fn ($o) => [$o['onda'], $o['dia'], $o['regiao'], $o['lojas'][0]['id']], $p))->toBe([[1, '2026-10-22', 'Norte', $b], [2, '2026-10-23', 'Sul', $a], [3, '2026-10-26', 'Sul', $c]]);
    ($this->acao)('onda', ['lojas' => [$a, $c], 'onda' => 2, 'dia' => '2026-10-23'])->assertOk()->assertJsonPath('mudadas', 2);
    ($this->acao)('liberar', ['lojas' => [$a, $c]])->assertOk();
    $r = ($this->acao)('agendar', ['onda' => 2, 'inicio' => '2026-10-23 08:00', 'minutos' => 120, 'equipe' => [$this->user->id]])->assertOk()->json();
    expect($r['feitas'])->toBe([$a, $c]);
    $i = DB::table('cv_instalacoes')->where('os_id', ($this->osDa)($c))->first();
    expect($i->data_agendada)->toBe('2026-10-23 10:30:00')->and($this->como($this->user, 'GET', "instalacoes/{$i->id}")->assertOk()->viewData('page')['props']['instalacao']['endereco'])->toBe('Cidade C');
    ($this->acao)('agendar', ['onda' => 2, 'inicio' => '2026-10-23 08:00', 'equipe' => [$this->user->id]])->assertJsonPath('feitas', []); // já marcada
});

it('UC-CVRED-16 a sequência cabe na jornada: tempo de ir de uma loja à outra, nada de madrugada nem fim de semana', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    ($this->acao)('onda', ['lojas' => [$a, $b, $c], 'onda' => 1])->assertOk();
    ($this->acao)('liberar', ['lojas' => [$a, $b, $c]])->assertOk();
    $agendar = function (array $x) use ($a, $b, $c) {
        DB::table('cv_instalacoes')->where('business_id', $this->biz->id)->delete();
        ($this->acao)('agendar', $x + ['onda' => 1, 'equipe' => [$this->user->id]])->assertOk()->assertJsonPath('feitas', [$a, $b, $c]);

        return DB::table('cv_instalacoes')->where('business_id', $this->biz->id)->orderBy('id')->pluck('data_agendada')->map(fn ($d) => substr($d, 5, 11))->all();
    };
    // Sexta 23/10, 4 h por loja: a segunda não cabe até as 18h e pula para segunda-feira.
    expect($agendar(['inicio' => '2026-10-23 13:00', 'minutos' => 240]))->toBe(['10-23 13:00', '10-26 08:00', '10-26 12:30'])
        ->and($agendar(['inicio' => '2026-10-23 08:00', 'minutos' => 180, 'entre_lojas' => 60, 'das' => '08:00', 'ate' => '17:00']))->toBe(['10-23 08:00', '10-23 12:00', '10-26 08:00'])
        // Shopping recebe à noite: 22h às 6h, atravessando a meia-noite.
        ->and($agendar(['inicio' => '2026-10-21 22:00', 'minutos' => 210, 'das' => '22:00', 'ate' => '06:00']))->toBe(['10-21 22:00', '10-22 02:00', '10-22 22:00'])
        ->and($agendar(['inicio' => '2026-10-21 22:00', 'minutos' => 60]))->toBe(['10-21 22:00', '10-21 23:30', '10-22 01:00']);
    DB::table('cv_instalacoes')->where('business_id', $this->biz->id)->delete();
    ($this->acao)('agendar', ['onda' => 1, 'inicio' => '2026-10-23 08:00', 'minutos' => 700, 'equipe' => [$this->user->id]])->assertOk()->assertJsonPath('feitas', [])->assertJsonPath('recusadas.0.motivo', fn ($m) => str_contains($m, 'não cabe num dia'));
});

it('UC-CVRED-17 no fim da campanha a retirada sai para a onda inteira, só de quem foi instalada', function () {
    [$a, $b] = ($this->tresLojas)();
    ($this->acao)('onda', ['lojas' => [$a, $b], 'onda' => 1])->assertOk();
    ($this->acao)('liberar', ['lojas' => [$a, $b]])->assertOk();
    ($this->acao)('agendar', $d = ['onda' => 1, 'inicio' => '2026-10-21 09:00', 'equipe' => [$this->user->id]])->assertJsonPath('feitas', [$a, $b]);
    DB::table('cv_instalacoes')->where('os_id', ($this->osDa)($a))->update(['status' => 'concluida', 'data_realizada' => '2026-10-21 10:00:00']);
    $retirar = fn () => ($this->acao)('agendar', ['inicio' => '2026-11-30 08:00', 'retirar' => true] + $d)->assertOk();
    $r = $retirar()->json();
    expect($r['feitas'])->toBe([$a])->and($r['recusadas'][0]['motivo'])->toContain('não há o que retirar');
    expect($retirar()->json('recusadas.0.motivo'))->toContain('já está marcada');
    $loja = fn () => collect(app(CampanhaEmRede::class)->andamento($this->biz->id, $this->campanha)['lojas'])->firstWhere('id', $a);
    expect([$loja()['etapa'], substr((string) $loja()['retira_em'], 0, 16), $loja()['retirada_em']])->toBe(['instalada', '2026-11-30T08:00', null]); // marcar a retirada não desfaz a instalação
    DB::table('cv_instalacoes')->where('os_id', ($this->osDa)($a))->where('ida', 'retirada')->update(['status' => 'concluida', 'data_realizada' => '2026-11-30 09:00:00']);
    expect([$loja()['retira_em'], substr((string) $loja()['retirada_em'], 0, 10)])->toBe([null, '2026-11-30']);
});

it('UC-CVRED-09 o cliente da rede acompanha por um link, sem preço nem dado interno', function () {
    [$a, $b] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a]])->assertOk();
    $link = parse_url((string) $this->api('POST', "campanhas/{$this->campanha}/link")->assertOk()->json('link'), PHP_URL_PATH);
    $this->semLogin();
    $p = $this->get($link)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->viewData('page')['props'];
    expect($p['tipo'])->toBe('campanha')->and(array_column($p['dados']['lojas'], 'etapa'))->toBe(['liberada', 'a_liberar', 'a_liberar'])
        ->and(json_encode($p))->not->toContain('material_id')->not->toContain('preco')->not->toContain('ia_parecer')->not->toContain('valor');
    $this->get('/cv/'.str_repeat('a', 48))->assertNotFound();
    $novo = $this->api('POST', "campanhas/{$this->campanha}/link")->json('link');
    $this->semLogin();
    $this->get($link)->assertNotFound(); // o novo fecha o antigo
    Carbon::setTestNow('2027-03-01 08:00:00');
    $this->get(parse_url((string) $novo, PHP_URL_PATH))->assertNotFound(); // venceu
});

it('UC-CVRED-10 a loja instala sozinha e confirma com foto pelo link', function () {
    [$a, $b] = ($this->tresLojas)();
    $this->api('PUT', "campanha-lojas/{$a}", ['loja_instala' => true])->assertOk();
    $link = parse_url((string) $this->api('POST', "campanhas/{$this->campanha}/link", ['loja_id' => $a])->assertOk()->json('link'), PHP_URL_PATH);
    $this->semLogin();
    $this->post($link, ['nome' => 'Gerente A'])->assertSessionHasErrors('resposta'); // material não saiu
    ($this->acao)('liberar', ['lojas' => [$a, $b]])->assertOk();
    $this->semLogin();
    $this->post($link, ['nome' => 'Gerente A'])->assertSessionHasErrors('resposta'); // sem foto
    $this->post("{$link}/foto", ['arquivo' => UploadedFile::fake()->create('virus.exe', 1)])->assertSessionHasErrors('resposta');
    $this->post("{$link}/foto", ['arquivo' => $this->imagem()])->assertSessionHasNoErrors();
    $foto = (int) DB::table('comvis_fotos')->where('dono', 'loja')->where('dono_id', $a)->value('id');
    $this->get("{$link}/foto/loja/{$foto}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $deB = $this->por('comvis_fotos', ['dono' => 'loja', 'dono_id' => $b]);
    $this->get("{$link}/foto/loja/{$deB}")->assertNotFound(); // foto de outra loja
    $this->post($link, ['nome' => 'Gerente A'])->assertSessionHasNoErrors();
    $this->post("{$link}/foto", ['arquivo' => $this->imagem()])->assertNotFound(); // respondido
    expect(($this->situacao)()[$a])->toBe('instalada')->and(DB::table('comvis_campanha_lojas')->where('id', $a)->value('confirmada_por'))->toBe('Gerente A');
});

it('UC-CVRED-11 volumes com o destino e relatório final saem em PDF', function () {
    ($this->tresLojas)();
    foreach (['etiquetas?volumes=2', 'relatorio'] as $r) {
        $this->como($this->user, 'GET', "rede/{$this->campanha}/{$r}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
    $html = view('comunicacao-visual::pdf.etiquetas-loja', ['campanha' => 'Verão', 'cliente' => 'Rede', 'volumes' => 2, 'lojas' => app(CampanhaEmRede::class)->andamento($this->biz->id, $this->campanha)['lojas']])->render();
    expect(substr_count($html, 'class="volume"'))->toBe(6)->and($html)->toContain('A1 · Loja A')->toContain('2 de 2')->toContain('Cidade A');
});

it('UC-CVRED-12 faturar pega só as lojas concluídas e diz por que a outra não foi', function () {
    [$a] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a]])->assertOk();
    $this->ligar('faturar_por_loja');
    ($this->acao)('faturar', ['lojas' => [$a]])->assertOk()->assertJsonPath('feitas', [])->assertJsonPath('recusadas.0.motivo', 'A OS ainda não foi concluída.');
});

it('UC-CVRED-12 [V0] ligar a venda da OS não cobra por loja: nem pelo botão, nem ao concluir, nem ao cancelar', function () {
    [$a, $b] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a, $b]])->assertOk();
    $this->ligar('faturar_os', 'cancelar_os');
    $vendas = fn () => DB::table('transactions')->where('business_id', $this->biz->id)->where('type', 'sell')->count();
    $os = fn (int $loja) => \Modules\ComunicacaoVisual\Entities\Os::withoutGlobalScopes()->findOrFail(($this->osDa)($loja)); // SUPERADMIN: teste lê a OS pelo id
    \Tests\Support\EstoqueFixture::locationId($this->biz->id, '-CVRD'); // local que numera a venda
    $antes = $vendas();

    $os($a)->forceFill(['status_etapa' => 'concluida', 'data_conclusao' => '2026-10-20'])->save();
    ($this->acao)('faturar', ['lojas' => [$a]])->assertNotFound();
    app(\Modules\ComunicacaoVisual\Services\CancelarOs::class)->cancelar($this->biz->id, $os($b)->id, 'Loja fechou', 'cliente', 50, $this->user->id);
    expect([$vendas(), $os($a)->transaction_id, $os($b)->transaction_id, $os($b)->status_etapa])->toBe([$antes, null, null, 'cancelada'])
        ->and(fn () => app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)->faturar($this->biz->id, $os($a)->id))->toThrow(DomainException::class, 'por loja');

    // Com a chave própria, a mesma OS vira a venda dela, no valor dela: 230.
    $this->ligar('faturar_por_loja');
    session(['business' => App\Business::findOrFail($this->biz->id)]); // empresa inteira na sessão, como no login
    $id = app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)->faturar($this->biz->id, $os($a)->id, $this->user->id)[0];
    expect([$vendas(), (float) DB::table('transactions')->where('id', $id)->value('final_total')])->toBe([$antes + 1, 230.0]);
});

it('UC-CVRED-13 a previsão sai do ritmo real, em dias úteis, e avisa quando passa do prazo', function () {
    [$a, $b, $c] = ($this->tresLojas)();
    ($this->acao)('liberar', ['lojas' => [$a, $b, $c]])->assertOk();
    $previsao = fn () => app(CampanhaEmRede::class)->andamento($this->biz->id, $this->campanha)['previsao'];
    expect($previsao())->toBe(['termina' => null, 'por_dia' => 0.0, 'atrasa' => false]);
    DB::table('comvis_campanha_lojas')->where('id', $a)->update(['situacao' => 'instalada', 'confirmada_em' => '2026-10-19 10:00:00']);
    // Uma loja em 2 dias úteis (19 e 20): 0,5 por dia. Faltam 2: 4 dias úteis depois de terça 20 = segunda 26.
    expect($previsao())->toBe(['termina' => '2026-10-26', 'por_dia' => 0.5, 'atrasa' => false]);
    DB::table('comvis_campanhas')->where('id', $this->campanha)->update(['prazo' => '2026-10-23']);
    expect($previsao()['atrasa'])->toBeTrue();
});

it('UC-CVRED-18 [V0] loja cadastrada à mão, com o modelo, com itens próprios ou para medir depois', function () {
    $nova = fn (array $d) => $this->api('POST', "campanhas/{$this->campanha}/lojas", $d);
    $nova(['nome' => 'Loja Um', 'codigo' => '001', 'cidade' => 'Cidade A', 'uf' => 'SC', 'endereco' => 'Rua Um, 1', 'modelo' => 'Pequena'])->assertCreated()->assertJsonPath('novas', 1);
    $nova(['nome' => 'Loja Dois', 'itens' => [['descricao' => 'Faixa', 'material_id' => $this->lona, 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1]]])->assertCreated();
    $nova(['nome' => 'Loja Três'])->assertCreated();
    $nova(['nome' => 'Outra Um', 'codigo' => '001', 'modelo' => 'Pequena'])->assertStatus(422)->assertJsonPath('message', 'A loja Loja Um já está nesta campanha.'); // não troca os itens de ninguém
    $nova(['nome' => 'Loja Dois'])->assertStatus(422);
    $nova(['nome' => 'Loja X', 'modelo' => 'Gigante'])->assertStatus(422);
    $nova(['nome' => 'Loja X', 'itens' => [['descricao' => 'Faixa', 'material_id' => $this->lona, 'largura_m' => 0, 'altura_m' => 1, 'quantidade' => 1]]])->assertStatus(422);
    $nova(['cidade' => 'Sem nome'])->assertStatus(422);
    $lojas = DB::table('comvis_campanha_lojas')->where('campanha_id', $this->campanha)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    $r = ($this->acao)('liberar', ['lojas' => $lojas])->assertOk()->json();
    // Conta à mão: modelo Pequena = 2 banners de 1 × 1 × 50 = 100; faixa 3 × 1 × 50 = 150; a terceira está sem item.
    expect([$r['feitas'], $r['recusadas'][0]['motivo']])->toBe([[$lojas[0], $lojas[1]], 'Está sem item.'])
        ->and((float) DB::table('comvis_os')->where('id', ($this->osDa)($lojas[0]))->value('valor_total'))->toBe(100.0)->and((float) DB::table('comvis_os')->where('id', ($this->osDa)($lojas[1]))->value('valor_total'))->toBe(150.0);
    DB::table('comvis_campanhas')->where('id', $this->campanha)->update(['business_id' => $this->outra->id]);
    $nova(['nome' => 'Loja Quatro'])->assertNotFound();
});

it('UC-CVRED-19 o modelo de planilha baixado volta com todas as colunas reconhecidas, e o exemplo não entra', function () {
    $x = $this->como($this->user, 'GET', 'rede/planilha-modelo')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent();
    $r = fn (string $corpo) => $this->api('POST', "campanhas/{$this->campanha}/planilha", ['arquivo' => UploadedFile::fake()->createWithContent('lojas.xlsx', $corpo)]);
    $r($x)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não tem linhas')); // em branco, sem as lojas do exemplo
    // Preenchida e salva com a aba do exemplo aberta: entram as lojas da pessoa, não as do exemplo.
    file_put_contents($f = tempnam(sys_get_temp_dir(), 'cv'), $x);
    $livro = \PhpOffice\PhpSpreadsheet\IOFactory::load($f);
    $livro->getSheetByName('Lojas')->fromArray(['001', 'Loja Real', '', 'Cidade A', 'SC', '', '', '', '', 'Faixa', 'Lona Rede', '3,5', '1', '1'], null, 'A2');
    $livro->setActiveSheetIndexByName('Exemplo');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($livro))->save($f);
    $lida = $r((string) file_get_contents($f))->assertOk()->json();
    unlink($f);
    expect([count($lida['linhas']), $lida['linhas'][0][1]])->toBe([1, 'Loja Real'])
        ->and($this->api('POST', "campanhas/{$this->campanha}/importar", ['linhas' => $lida['linhas'], 'mapa' => $lida['mapa']])->assertOk()->json('lojas.0.itens.0.largura_m'))->toEqual(3.5);
    expect(array_values(PlanilhaDaRede::mapear(array_column(PlanilhaDaRede::CAMPOS, 0))))->toBe(range(0, count(PlanilhaDaRede::CAMPOS) - 1));
    $this->desligar('rede_de_lojas');
    $this->como($this->user, 'GET', 'rede/planilha-modelo')->assertNotFound();
});

it('UC-CVRED-20 a arte nova guarda o arquivo da versão, sem virar a foto padrão da campanha', function () {
    $this->api('POST', 'fotos', ['dono' => 'campanha', 'dono_id' => $this->campanha, 'arquivo' => $this->imagem('padrao.jpg')])->assertCreated();
    $pdf = UploadedFile::fake()->createWithContent('arte.pdf', "%PDF-1.4\n%%EOF");
    $this->api('POST', 'fotos', ['dono' => 'arte', 'dono_id' => $this->campanha, 'legenda' => 'Arte, versão 2', 'arquivo' => $pdf])->assertCreated();
    $p = $this->como($this->user, 'GET', "rede/{$this->campanha}")->assertOk()->viewData('page')['props'];
    expect([$p['arte']['nome'], count($p['padrao'])])->toBe(['Arte, versão 2', 1]);
    $this->get($p['arte']['url'])->assertOk();
    $this->api('POST', 'fotos', ['dono' => 'campanha', 'dono_id' => $this->campanha, 'arquivo' => UploadedFile::fake()->createWithContent('arte.pdf', "%PDF-1.4\n%%EOF")])->assertStatus(422); // foto continua sendo foto
    DB::table('comvis_campanhas')->where('id', $this->campanha)->update(['business_id' => $this->outra->id]);
    $this->api('POST', 'fotos', ['dono' => 'arte', 'dono_id' => $this->campanha, 'arquivo' => $this->imagem()])->assertNotFound();
});

it('UC-CVRED-14 Tier 0: campanha, loja e material de outra empresa não existem', function () {
    [$a] = ($this->tresLojas)();
    $b = $this->outra->id;
    $cB = $this->por('comvis_campanhas', ['business_id' => $b, 'contato_id' => $this->cliente($b), 'nome' => 'x']);
    $lB = $this->por('comvis_campanha_lojas', ['business_id' => $b, 'campanha_id' => $cB, 'local_id' => $this->por('comvis_locais', ['business_id' => $b, 'contato_id' => 1, 'nome' => 'x'])]);
    $this->como($this->user, 'GET', "rede/{$cB}")->assertNotFound();
    foreach ([['POST', "campanhas/{$cB}/liberar", ['lojas' => [$lB]]], ['PUT', "campanha-lojas/{$lB}", ['problema' => 'x']], ['POST', "campanhas/{$cB}/link", []], ['POST', 'campanhas', ['contato_id' => $this->cliente($b), 'nome' => 'x']], ['POST', "campanhas/{$this->campanha}/link", ['loja_id' => $lB]]] as [$v, $r, $d]) {
        $this->api($v, $r, $d)->assertNotFound();
    }
    ($this->acao)('liberar', ['lojas' => [$lB]])->assertJson(['feitas' => [], 'recusadas' => []]);
    $mB = $this->material('De outra', 10, $b);
    $this->api('PUT', "campanha-lojas/{$a}", ['itens' => [['descricao' => 'x', 'material_id' => $mB, 'largura_m' => 1, 'altura_m' => 1, 'quantidade' => 1]]])->assertStatus(422);
});

it('UC-CVRED-15 desligada responde 404, e quem só vê não muda', function () {
    [$a] = ($this->tresLojas)();
    $ve = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->como($ve, 'GET', "rede/{$this->campanha}")->assertOk();
    $this->como($ve, 'POST', "api/campanhas/{$this->campanha}/cancelar", ['lojas' => [$a], 'motivo' => 'x'])->assertForbidden();
    $semValor = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
    $this->como($semValor, 'POST', "api/campanhas/{$this->campanha}/liberar", ['lojas' => [$a]])->assertForbidden();
    $this->desligar('rede_de_lojas');
    $this->como($this->user, 'GET', 'rede')->assertNotFound();
    ($this->acao)('liberar', ['lojas' => [$a]])->assertNotFound();
});

it('UC-CVRED-22 loja com itens e medidas diz que falta liberar, não que falta medir; e a lista de OS diz de qual loja é cada uma', function () {
    $lojas = ($this->tresLojas)();
    [$a] = $lojas;
    $this->api('POST', "campanhas/{$this->campanha}/lojas", ['nome' => 'Loja D', 'itens' => []])->assertCreated();
    expect(array_count_values(($this->situacao)()))->toBe(['a_liberar' => 3, 'aberta' => 1]);
    ($this->acao)('liberar', ['lojas' => [$a]])->assertOk();
    $ver = function () use ($a) {
        $m = new ReflectionMethod(\Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class, 'lista');

        return collect($m->invoke(app(\Modules\ComunicacaoVisual\Http\Controllers\OrdemController::class), $this->biz->id, null, true))->firstWhere('id', ($this->osDa)($a))['cliente'];
    };
    expect($ver())->toStartWith('Rede T')->toEndWith(' · Loja A');
    // UC-CVFIC-19: outra loja com o mesmo nome e outro código, também com OS na lista: as duas levam o código.
    $loja = fn (int $campanhaLoja) => (int) DB::table('comvis_campanha_lojas')->where('id', $campanhaLoja)->value('local_id');
    $b = $lojas[1];
    ($this->acao)('liberar', ['lojas' => [$b]])->assertOk();
    DB::table('comvis_locais')->where('id', $loja($a))->update(['codigo' => 'T1']);
    DB::table('comvis_locais')->where('id', $loja($b))->update(['nome' => 'Loja A', 'codigo' => 'T2']);
    expect($ver())->toEndWith(' · Loja A (T1)');
    $this->desligar('rede_de_lojas');
    expect($ver())->toStartWith('Rede T')->not->toContain('Loja A');
});
