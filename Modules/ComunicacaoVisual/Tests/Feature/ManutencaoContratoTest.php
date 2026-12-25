<?php
// @covers-us US-COMVIS-069
// @covers-us US-COMVIS-070
// @covers-us US-COMVIS-071

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\ContratosDeManutencao;
use Modules\ComunicacaoVisual\Services\CustoDeCampo;
use Modules\ComunicacaoVisual\Services\GarantiaPorParte;
use Modules\ComunicacaoVisual\Services\LiberacaoDaOs;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * Chamado, garantia por parte, contrato, serviços do mês e portfólio.
 * Contrato: `resources/js/Pages/ComunicacaoVisual/Manutencao.casos.md` UC-CVMAN-01..12.
 * Tudo pela rota de verdade. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_chamados', ['manutencao', 'regras_preco', 'equipe_de_rua']);
    $this->garantia = fn (string $parte, int $meses) => $this->api('POST', 'regras-de-preco', ['tipo' => 'garantia_parte', 'nome' => $parte, 'modo' => 'fixo', 'valor' => $meses])->assertCreated();
    $this->contrato = fn (int $cliente, array $x = []) => (int) $this->api('POST', 'contratos', $x + ['contato_id' => $cliente, 'nome' => 'Contrato T', 'inicio' => '2026-10-01', 'prazo_horas' => 24,
        'precos' => [['servico' => 'Troca de LED', 'valor' => 180.5], ['servico' => 'Limpeza', 'valor' => 90]]])->assertCreated()->json('id');
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVMAN-01 cada parte tem o seu prazo, fixado no dia da entrega', function () {
    ($this->garantia)('LED', 24);
    ($this->garantia)('Adesivo', 12);
    $os = $this->novaOs('entrega');
    expect($this->api('GET', "os/{$os}/garantias")->assertOk()->json('data'))->toBe([]); // ainda não entregue
    $this->api('POST', "os/{$os}/etapa", ['etapa' => 'concluida'])->assertOk();
    DB::table('comvis_regras_preco')->where('business_id', $this->biz->id)->where('nome', 'LED')->update(['valor' => 1]); // mudar a regra não muda o prometido
    expect($this->api('GET', "os/{$os}/garantias")->json('data'))->toBe([['parte' => 'LED', 'vale_ate' => '2028-10-20', 'vencida' => false], ['parte' => 'Adesivo', 'vale_ate' => '2027-10-20', 'vencida' => false]]);
    Carbon::setTestNow('2027-11-01 08:00:00');
    expect(array_column($this->api('GET', "os/{$os}/garantias")->json('data'), 'vencida'))->toBe([false, true]);
});

it('UC-CVMAN-02 [V0] defeito na garantia: a equipe volta sem cobrar e o custo fica no pedido original', function () {
    ($this->garantia)('LED', 24);
    $this->por('comvis_regras_preco', ['tipo' => 'custo_hora_campo', 'nome' => 'Hora', 'modo' => 'unidade', 'valor' => 40, 'ativo' => 1]);
    $os = $this->novaOs('concluida', null, ['data_conclusao' => '2026-10-10']);
    $k = $this->api('POST', 'chamados', ['os_id' => $os, 'descricao' => 'Metade apagada', 'parte' => 'LED'])->assertCreated()->assertJsonPath('em_garantia', true)->json('id');
    $this->api('POST', "chamados/{$k}/orcamento", ['valor' => 100])->assertStatus(422); // garantia não se cobra
    $i = $this->api('POST', "chamados/{$k}/agendar", ['inicio' => '2026-10-20 09:00', 'fim' => '2026-10-20 11:00', 'equipe' => [$this->user->id]])->assertOk()->json('instalacao_id');
    expect(DB::table('cv_instalacoes')->where('id', $i)->value('ida'))->toBe('garantia');
    $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Trocado'])->assertStatus(422); // a volta ainda está aberta
    $this->api('POST', "instalacoes/{$i}/chegar")->assertOk(); // OS já entregue não impede a volta
    Carbon::setTestNow('2026-10-20 09:30:00');
    $this->concluirInstalacao($i);
    $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Trocado um módulo'])->assertOk()->assertJsonPath('situacao', 'resolvido');
    // Conta à mão: 1h30 × 1 pessoa × 40 = 60, na OS original. Nada a cobrar.
    expect(app(CustoDeCampo::class)->daOs($this->biz->id, $os)['mao_de_obra'])->toBe('60.00')
        ->and(DB::table('comvis_os_mudancas')->where('os_id', $os)->sum('valor_cobrar'))->toEqual(0);
});

it('UC-CVMAN-03 [V0] fora da garantia vira orçamento, ao preço do contrato quando houver', function () {
    $cli = $this->cliente();
    $k = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'Placa solta'])->assertCreated()->assertJsonPath('em_garantia', false)->json('id');
    $this->api('POST', "chamados/{$k}/orcamento")->assertStatus(422); // sem valor
    $this->api('POST', "chamados/{$k}/agendar", ['inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 10:00', 'equipe' => [$this->user->id]])->assertStatus(422); // sem OS
    $orc = $this->api('POST', "chamados/{$k}/orcamento", ['valor' => 250])->assertOk()->json('orcamento_id');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('total'))->toBe(250.0)->and((int) DB::table('comvis_orcamentos')->where('id', $orc)->value('contato_id'))->toBe($cli)
        ->and($this->api('POST', "chamados/{$k}/orcamento", ['valor' => 999])->json('orcamento_id'))->toBe($orc); // uma vez só
    ($this->contrato)($cli);
    $c = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'LED queimado', 'servico' => 'Troca de LED'])->assertCreated()->json('id');
    $orc2 = $this->api('POST', "chamados/{$c}/orcamento", ['valor' => 999])->assertOk()->json('orcamento_id');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc2)->value('total'))->toBe(180.5); // manda a tabela do contrato
});

it('UC-CVMAN-04 o chamado nasce com prazo e o que estourou aparece', function () {
    $sem = $this->api('POST', 'chamados', ['contato_id' => $this->cliente(), 'descricao' => 'A'])->assertCreated()->assertJsonPath('prazo_em', null)->json('id');
    $this->por('comvis_regras_preco', ['tipo' => 'prazo_chamado', 'nome' => 'Prazo', 'modo' => 'fixo', 'valor' => 48, 'ativo' => 1]);
    $cli = $this->cliente();
    $pelaRegra = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'B'])->assertCreated()->json('id');
    ($this->contrato)($cli);
    $peloContrato = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'C'])->assertCreated()->json('id');
    Carbon::setTestNow('2026-10-21 09:00:00');
    $lista = collect($this->como($this->user, 'GET', 'manutencao')->assertOk()->viewData('page')['props']['abertos'] ?? [])->keyBy('id');
    expect($lista->keys()->all())->toBe([$peloContrato, $pelaRegra, $sem])->and($lista->pluck('estourou')->all())->toBe([true, false, false]);
});

it('UC-CVMAN-05 o contrato gera a visita de cada período, sem repetir', function () {
    $cli = $this->cliente();
    $os = $this->novaOs('concluida', $cli, ['data_conclusao' => '2026-09-01']);
    $c = ($this->contrato)($cli, ['a_cada_meses' => 1, 'inicio' => '2026-10-25']);
    $gerar = fn () => app(ContratosDeManutencao::class)->gerarVisitas($this->biz->id);
    expect([$gerar(), $gerar()])->toBe([1, 0])->and(DB::table('comvis_contratos')->where('id', $c)->value('proxima_visita'))->toBe('2026-11-25');
    $k = DB::table('comvis_chamados')->where('contrato_id', $c)->first();
    expect([$k->origem, (int) $k->os_id, $k->prazo_em])->toBe(['contrato', $os, '2026-10-25 23:59:59']);
    Carbon::setTestNow('2026-11-20 08:00:00');
    expect($gerar())->toBe(1);
    DB::table('comvis_contratos')->where('id', $c)->update(['fim' => '2026-12-01']);
    Carbon::setTestNow('2026-12-24 08:00:00');
    expect($gerar())->toBe(0); // terminou
    $velho = ($this->contrato)($this->cliente(), ['a_cada_meses' => 1, 'inicio' => '2024-01-10']);
    $gerar();
    expect(DB::table('comvis_chamados')->where('contrato_id', $velho)->count())->toBe(1); // não cria os meses que passaram
});

it('UC-CVMAN-06 [V0] os serviços do mês só viram fatura depois que o cliente confere', function () {
    $cli = $this->cliente();
    $c = ($this->contrato)($cli);
    $fazer = function (string $servico, string $dia) use ($cli) {
        $k = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => $servico, 'servico' => $servico])->assertCreated()->json('id');
        Carbon::setTestNow($dia);
        $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Feito'])->assertOk();

        return $k;
    };
    $fazer('Troca de LED', '2026-10-21 10:00:00');
    $fazer('Limpeza', '2026-10-30 10:00:00');
    $fazer('Limpeza', '2026-11-02 10:00:00'); // outro mês
    $m = $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertCreated()->assertJsonPath('total', '270.50')->json('id'); // 180,50 + 90
    $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertStatus(422); // já medido
    $this->api('POST', "medicoes/{$m}/faturar")->assertStatus(422); // cliente não conferiu
    $link = parse_url((string) $this->api('POST', "medicoes/{$m}/link")->assertOk()->json('link'), PHP_URL_PATH);
    $this->semLogin();
    $this->get($link)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->post($link, ['nome' => 'Cliente T', 'aceita' => 0])->assertSessionHasErrors('resposta'); // contestar pede o motivo
    $this->post($link, ['nome' => 'Cliente T', 'aceita' => 1])->assertSessionHasNoErrors();
    $this->post($link, ['nome' => 'Cliente T', 'aceita' => 1])->assertSessionHasErrors('resposta'); // uma vez só
    $orc = $this->api('POST', "medicoes/{$m}/faturar")->assertOk()->json('orcamento_id');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('total'))->toBe(270.5)
        ->and((float) DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc)->sum('subtotal'))->toBe(270.5)
        ->and($this->api('POST', "medicoes/{$m}/faturar")->json('orcamento_id'))->toBe($orc);
});

it('UC-CVMAN-07 lista contestada volta para corrigir e medir de novo', function () {
    $cli = $this->cliente();
    $c = ($this->contrato)($cli);
    $k = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'x', 'servico' => 'Limpeza'])->json('id');
    $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Feito'])->assertOk();
    $m = $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertCreated()->json('id');
    $link = parse_url((string) $this->api('POST', "medicoes/{$m}/link")->json('link'), PHP_URL_PATH);
    $this->semLogin();
    $this->post($link, ['nome' => 'Cliente T', 'aceita' => 0, 'observacao' => 'Faltou limpar a lateral'])->assertSessionHasNoErrors();
    expect(DB::table('comvis_medicoes')->where('id', $m)->value('situacao'))->toBe('contestada')->and(DB::table('comvis_chamados')->where('id', $k)->value('medicao_id'))->toBeNull();
    $this->api('POST', "medicoes/{$m}/faturar")->assertStatus(422);
    $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertCreated();
});

it('UC-CVMAN-13 [V0] a visita que o contrato gera entra inclusa e não trava o mês; serviço de valor zero também', function () {
    $cli = $this->cliente();
    $c = ($this->contrato)($cli, ['a_cada_meses' => 1, 'precos' => [['servico' => 'Troca de LED', 'valor' => 180.5], ['servico' => 'Limpeza', 'valor' => 0]]]);
    app(ContratosDeManutencao::class)->gerarVisitas($this->biz->id);
    $visita = DB::table('comvis_chamados')->where('contrato_id', $c)->value('id');
    $fechar = fn (int $k) => $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'Feito'])->assertOk();
    $fechar($visita);
    foreach (['Troca de LED', 'Limpeza'] as $s) {
        $fechar($this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => $s, 'servico' => $s])->assertCreated()->json('id'));
    }
    $m = $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertCreated()->assertJsonPath('total', '180.50')->json('id');
    expect(array_column(json_decode((string) DB::table('comvis_medicoes')->where('id', $m)->value('itens_json'), true), 'valor', 'servico'))->toBe(['Visita preventiva' => '0.00', 'Troca de LED' => '180.50', 'Limpeza' => '0.00']);
    DB::table('comvis_medicoes')->where('id', $m)->update(['situacao' => 'conferida', 'conferido_por' => 'Cliente T']);
    $orc = $this->api('POST', "medicoes/{$m}/faturar")->assertOk()->json('orcamento_id');
    expect((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('total'))->toBe(180.5)->and(DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc)->count())->toBe(1);
    // Serviço pedido por alguém, fora da tabela, continua pedindo preço.
    $fechar($this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'x', 'servico' => 'Pintura'])->json('id'));
    $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertStatus(422)->assertJsonPath('message', fn ($t) => str_contains($t, 'não tem preço'));
});

it('UC-CVMAN-14 [V0] mensalidade entra uma vez por mês, com o reajuste valendo pela data', function () {
    $c = ($this->contrato)($this->cliente(), ['precos' => [['servico' => 'Mensalidade', 'valor' => 300, 'mensal' => true, 'vale_ate' => '2026-10-31'], ['servico' => 'Mensalidade', 'valor' => 315.75, 'mensal' => true, 'vale_de' => '2026-11-01']]]);
    $medir = fn (string $mes) => $this->api('POST', "contratos/{$c}/medicoes", ['mes' => $mes]);
    $m = $medir('2026-10')->assertCreated()->assertJsonPath('total', '300.00')->json('id'); // sem chamado nenhum
    $medir('2026-10')->assertStatus(422); // já cobrada
    $medir('2026-11')->assertStatus(422); // ainda não começou
    $medir('2026-09')->assertStatus(422); // antes do contrato
    DB::table('comvis_medicoes')->where('id', $m)->update(['situacao' => 'contestada']);
    $medir('2026-10')->assertCreated()->assertJsonPath('total', '300.00'); // contestada volta
    Carbon::setTestNow('2026-11-15 08:00:00');
    $medir('2026-11')->assertCreated()->assertJsonPath('total', '315.75');
    $this->api('PUT', "contratos/{$c}", ['contato_id' => DB::table('comvis_contratos')->where('id', $c)->value('contato_id'), 'nome' => 'C', 'inicio' => '2026-10-01', 'precos' => [['servico' => 'Mensalidade', 'valor' => 0, 'mensal' => true]]])->assertStatus(422);
});

it('UC-CVMAN-08 [V0] o preço do contrato vale pela data em que o serviço foi feito', function () {
    $c = ($this->contrato)($cli = $this->cliente(), ['precos' => [['servico' => 'Limpeza', 'valor' => 90, 'vale_ate' => '2026-10-31'], ['servico' => 'limpeza', 'valor' => 110, 'vale_de' => '2026-11-01']]]);
    $s = app(ContratosDeManutencao::class);
    expect([$s->preco($this->biz->id, $c, 'Limpeza', Carbon::parse('2026-10-31')), $s->preco($this->biz->id, $c, 'LIMPEZA', Carbon::parse('2026-11-01')), $s->preco($this->biz->id, $c, 'Pintura', Carbon::parse('2026-11-01'))])->toBe(['90.00', '110.00', null]);
    $k = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'x', 'servico' => 'Pintura'])->json('id');
    $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'ok'])->assertOk();
    $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Pintura'));
});

it('UC-CVMAN-09 a foto só entra no portfólio com o sim do cliente', function () {
    $this->ligar('portfolio');
    $os = $this->novaOs('instalacao');
    $this->api('POST', "os/{$os}/portfolio", ['titulo' => 'Fachada'])->assertStatus(422); // sem foto
    $this->concluirInstalacao($this->novaInstalacao($os, [$this->user->id]));
    $pedir = fn () => parse_url((string) $this->api('POST', "os/{$os}/portfolio", ['titulo' => 'Fachada em ACM'])->assertCreated()->json('link'), PHP_URL_PATH);
    $link = $pedir();
    expect($this->api('GET', 'portfolio')->json('data'))->toBe([]);
    $this->semLogin();
    $this->get($link)->assertOk();
    $foto = DB::table('cv_instalacao_comprovantes')->where('business_id', $this->biz->id)->where('tipo', 'foto_depois')->value('id');
    $assinatura = DB::table('cv_instalacao_comprovantes')->where('business_id', $this->biz->id)->where('tipo', 'assinatura')->value('id');
    $this->get("{$link}/foto/equipe/{$foto}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get("{$link}/foto/equipe/{$assinatura}")->assertNotFound(); // só o que o link mostra
    $this->post($link, ['nome' => 'Cliente T', 'aceita' => 1])->assertSessionHasNoErrors();
    expect($this->api('GET', 'portfolio')->json('data.0.titulo'))->toBe('Fachada em ACM')->and($this->api('GET', 'portfolio')->json('data.0.fotos'))->toHaveCount(2);
    $novo = $pedir(); // pedir de novo tira do portfólio até responder
    expect($this->api('GET', 'portfolio')->json('data'))->toBe([]);
    $this->semLogin();
    $this->post($novo, ['nome' => 'Cliente T', 'aceita' => 0])->assertSessionHasNoErrors();
    expect($this->api('GET', 'portfolio')->json('data'))->toBe([]);
});

it('UC-CVMAN-10 desligada responde 404, e o link também', function () {
    $cli = $this->cliente();
    $c = ($this->contrato)($cli);
    $k = $this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => 'x', 'servico' => 'Limpeza'])->json('id');
    $this->api('POST', "chamados/{$k}/fechar", ['solucao' => 'ok'])->assertOk();
    $m = $this->api('POST', "contratos/{$c}/medicoes", ['mes' => '2026-10'])->json('id');
    $link = parse_url((string) $this->api('POST', "medicoes/{$m}/link")->json('link'), PHP_URL_PATH);
    $this->desligar('manutencao');
    foreach ([['GET', 'os/1/garantias'], ['POST', 'chamados'], ['POST', 'contratos'], ['POST', "medicoes/{$m}/faturar"], ['GET', 'portfolio']] as [$v, $r]) {
        $this->api($v, $r)->assertNotFound();
    }
    $this->como($this->user, 'GET', 'manutencao')->assertNotFound();
    $this->semLogin();
    $this->get($link)->assertNotFound();
    $os = $this->novaOs('concluida', null, ['data_conclusao' => '2026-10-10']);
    app(GarantiaPorParte::class)->fixar($this->biz->id, $os);
    expect(DB::table('comvis_garantias')->where('os_id', $os)->count())->toBe(0);
});

it('UC-CVMAN-11 Tier 0: chamado, contrato, medição e OS de outra empresa não existem', function () {
    $b = $this->outra->id;
    $osB = $this->novaOs('concluida', null, [], $b);
    $kB = $this->por('comvis_chamados', ['business_id' => $b, 'origem' => 'equipe', 'descricao' => 'x']);
    $cB = $this->por('comvis_contratos', ['business_id' => $b, 'contato_id' => $this->cliente($b), 'nome' => 'x', 'inicio' => '2026-01-01']);
    $mB = $this->por('comvis_medicoes', ['business_id' => $b, 'contrato_id' => $cB, 'mes' => '2026-10']);
    foreach ([['POST', 'chamados', ['os_id' => $osB, 'descricao' => 'x']], ['POST', 'chamados', ['contato_id' => $this->cliente($b), 'descricao' => 'x']], ['POST', "chamados/{$kB}/fechar", ['solucao' => 'x']], ['POST', "chamados/{$kB}/orcamento", ['valor' => 1]],
        ['GET', "os/{$osB}/garantias", []], ['POST', "contratos/{$cB}/medicoes", ['mes' => '2026-10']], ['POST', "medicoes/{$mB}/link", []], ['POST', "medicoes/{$mB}/faturar", []]] as [$v, $r, $d]) {
        $this->api($v, $r, $d)->assertNotFound();
    }
});

it('UC-CVMAN-12 quem só vê a OS não abre chamado nem vê contrato', function () {
    ($this->contrato)($this->cliente());
    $ve = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->como($ve, 'POST', 'api/chamados', ['contato_id' => 1, 'descricao' => 'x'])->assertForbidden();
    $this->como($ve, 'POST', 'api/contratos', [])->assertForbidden();
    expect($this->como($ve, 'GET', 'manutencao')->assertOk()->viewData('page')['props']['contratos'])->toBe([]);
});

it('UC-CVRUA-24 lista no lugar da data ou da busca vira aviso em toda tela, não erro 500', function () {
    $this->ligar(...array_keys(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::CATALOGO));
    $os = $this->novaOs();
    $lista = ['inicio' => ['x'], 'fim' => '2026-10-22', 'de' => ['x'], 'ate' => '2026-10-22', 'vale_de' => ['x'], 'vale_ate' => '2026-10-22', 'data_emissao' => ['x'], 'data_validade' => '2026-10-22'];
    foreach (["os/{$os}/instalacao", 'contratos', 'chamados/1/agendar', 'terceirizados/1/escalar', 'regras-de-preco', 'orcamentos', 'calcular'] as $rota) {
        expect([$rota, $this->api('POST', $rota, $lista)->status()])->toBe([$rota, 422]);
    }
    $this->api('POST', 'contratos', ['precos' => [['vale_de' => ['x'], 'vale_ate' => '2026-10-22']]])->assertStatus(422);
    $this->api('GET', 'equipe-de-rua/materiais?q[]=x')->assertStatus(422);
    $this->como($this->user, 'GET', 'dia?dia[]=x')->assertStatus(422);
    $this->api('POST', 'tipos-instalacao', ['nome' => 'Fachada T', 'itens' => ['Escada', ['x' => 'y']]])->assertStatus(422);
});

it('UC-CVFIC-03 a OS que nasce de um chamado não para esperando arte, nem sinal quando há prazo; a comum continua parando', function () {
    $this->ligar('liberar_producao', 'saldo_da_os');
    app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'liberar_producao', ['sinal_pct' => 50]);
    $osDe = function (int $orc) {
        $os = app(OrcamentoViraOs::class)->aprovar($this->biz->id, $orc, $this->user->id)[0];

        return [app(LiberacaoDaOs::class)->daOs($this->biz->id, (int) $os->id)['falta'], $os->parada_desde === null, $this->api('POST', "os/{$os->id}/etapa", ['etapa' => 'producao'])->status()];
    };
    $doChamado = fn (int $cli, string $o) => (int) $this->api('POST', 'chamados/'.$this->api('POST', 'chamados', ['contato_id' => $cli, 'descricao' => $o])->json('id').'/orcamento', ['valor' => 250])->json('orcamento_id');
    ($this->contrato)($comPrazo = $this->cliente());
    expect($osDe($doChamado($comPrazo, 'Fonte queimada')))->toBe([[], true, 200])
        ->and($osDe($doChamado($this->cliente(), 'Placa solta')))->toBe([['sinal'], false, 422]);
    $comum = app(OrcamentoGravador::class)->gravar($this->biz->id, app(OrcamentoCalculator::class)->calcular(['data_emissao' => '2026-10-20', 'contato_id' => $comPrazo, 'itens' => [['descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]], $this->biz->id), 'enviado');
    expect($osDe((int) $comum->id))->toBe([['arte', 'sinal'], false, 422]);
});

it('UC-CVFIC-11 a garantia por parte só entra no que o pedido tem', function () {
    foreach ([['Fonte (12 V)', 12], ['LED', 24], ['Lona', 6], ['Mão de obra', 3], ['Instalação', 3]] as [$parte, $meses]) {
        ($this->garantia)($parte, $meses);
    }
    $partes = function (string $peca, float $instala) {
        $os = $this->novaOs('concluida', null, ['data_conclusao' => '2026-10-20']);
        DB::table('comvis_orcamentos')->where('id', DB::table('comvis_os')->where('id', $os)->value('orcamento_id'))->update(['custo_instalacao' => $instala]);
        $this->por('comvis_os_itens', ['os_id' => $os, 'descricao' => $peca, 'quantidade' => 1, 'ordem' => 1]);

        return array_column($this->api('GET', "os/{$os}/garantias")->assertOk()->json('data'), 'parte');
    };
    expect($partes('Faixa promoção', 0))->toBe(['Lona', 'Mão de obra'])
        ->and($partes('Luminoso da fachada', 300))->toBe(['Fonte (12 V)', 'LED', 'Mão de obra', 'Instalação']);
});
