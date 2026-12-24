<?php
// @covers-us US-COMVIS-047
// @covers-us US-COMVIS-048
// @covers-us US-COMVIS-049

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Services\ContratosDeManutencao;
use Modules\ComunicacaoVisual\Services\CustoDeCampo;
use Modules\ComunicacaoVisual\Services\GarantiaPorParte;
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
