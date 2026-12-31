<?php

declare(strict_types=1);
// @covers-us US-CLIN-010
// Gestão da clínica (UC-CLIGES-01..30): agenda com regra, dinheiro, repasse, convênio, espera, pesquisa,
// vídeo, material, privacidade e números. Cada função nasce desligada. Tudo fictício ("Fixture").

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Plataforma\IaSemResposta;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Exceptions\RateLimitedException;
use Modules\Clinica\Ai\Agents\RascunhoDaEvolucaoAgent;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Http\Controllers\GestaoAcoesController;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\EsperaDaClinica;
use Modules\Clinica\Services\MateriaisDaClinica;
use Modules\Clinica\Services\PainelDaClinica;
use Modules\Clinica\Services\RascunhoPorIa;
use Modules\Clinica\Services\RepassesDaClinica;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('empresa_funcoes') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations da clínica (ADR 0358).');
    }
    Http::fake();
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    // Segunda-feira comum, para não depender do dia em que o teste roda.
    $this->travelTo(Carbon::parse('2027-03-08 08:00:00'));
    $this->seededTenant();
    F::ambiente();
    F::conselhoFalso();
    $c = F::cadastrar($this);
    $this->biz = $c['biz'];
    $this->rt = $c['user'];
    F::sair($this);
    F::como($this, $this->rt, $this->biz);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta Fixture', 'account_number' => '1', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1', 'beneficiario_documento' => '1', 'beneficiario_razao_social' => 'Fixture', 'ativo_para_boleto' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->ligar = fn (string $f, array $a = []) => app(FuncoesDaEmpresa::class)->definir($this->biz, 'clinica', $f, true, $a, (int) $this->rt->id);
    $this->paciente = fn (string $nome = 'Paciente Fixture', array $o = []) => (int) DB::table('contacts')->insertGetId($o + ['business_id' => $this->biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48990001122',
        'contact_status' => 'active', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->servico = fn (float $valor = 100, string $nome = 'Sessão') => (int) DB::table('clinica_servicos')->insertGetId(['business_id' => $this->biz, 'nome' => $nome, 'duracao_min' => 50, 'valor' => $valor, 'created_at' => now(), 'updated_at' => now()]);
    $this->marcar = fn (int $p, string $dia, string $hora, array $o = []) => app(AgendaDaClinica::class)->marcar($this->rt, $this->biz, $o + ['paciente_id' => $p, 'dia' => $dia, 'hora' => $hora, 'profissional_user_id' => (int) $this->rt->id]);
    $this->acao = fn (string $url, array $d = []) => $this->from('/clinica/gestao/dia')->post('/clinica/gestao/'.$url, $d);
    $this->props = function (string $url) {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $v])->assertOk()->json('props.tela');
    };
    $this->titulo = fn (int $consulta) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'clinica_consulta:'.$consulta)->first();
});

it('UC-CLIGES-01 · tudo nasce desligado: atender não cobra, não baixa material e as telas de cada função dão 404', function () {
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)()]);
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
    expect($c->fresh()->situacao)->toBe('atendida')->and(($this->titulo)((int) $c->id))->toBeNull();
    foreach (['convenios', 'materiais'] as $t) {
        $this->get('/clinica/gestao/'.$t)->assertNotFound();
    }
    $l = collect(app(FuncoesDaEmpresa::class)->lista($this->biz, 'clinica'));
    expect($l)->not->toBeEmpty()->and($l->where('ligada', true))->toBeEmpty();
});

it('UC-CLIGES-02 · a agenda respeita expediente, férias, feriado nacional e feriado móvel', function () {
    ($this->ligar)('horarios');
    $p = ($this->paciente)();
    ($this->acao)('horarios', ['user_id' => $this->rt->id, 'dias' => ['1', '2', '3', '4', '5'], 'manha_de' => '08:00', 'manha_ate' => '12:00', 'tarde_de' => '14:00', 'tarde_ate' => '18:00'])->assertSessionHasNoErrors();
    ($this->acao)('bloqueios', ['user_id' => $this->rt->id, 'tipo' => 'ferias', 'inicio' => '2027-04-05T00:00', 'fim' => '2027-04-10T00:00'])->assertSessionHasNoErrors();
    foreach ([['2027-03-09', '12:30'], ['2027-03-09', '11:30'], ['2027-03-13', '09:00'], ['2027-04-06', '09:00'], ['2027-04-21', '09:00'], ['2027-03-26', '09:00']] as [$d, $h]) {
        ($this->acao)('consultas', ['paciente_id' => $p, 'dia' => $d, 'hora' => $h, 'profissional_user_id' => $this->rt->id])->assertSessionHasErrors('hora');
    }
    // A recusa diz quando a pessoa atende, para quem marca não ter de adivinhar.
    $recusa = fn (string $d, string $h) => ($this->acao)('consultas', ['paciente_id' => $p, 'dia' => $d, 'hora' => $h, 'profissional_user_id' => $this->rt->id]);
    $recusa('2027-03-09', '12:30')->assertSessionHasErrors(['hora' => 'Este horário está fora do expediente dessa pessoa. Neste dia ela atende das 08:00 às 12:00 e das 14:00 às 18:00.']);
    $recusa('2027-03-13', '09:00')->assertSessionHasErrors(['hora' => 'Este horário está fora do expediente dessa pessoa. Ela não atende neste dia da semana.']);
    ($this->acao)('consultas', ['paciente_id' => $p, 'dia' => '2027-03-09', 'hora' => '11:10', 'profissional_user_id' => $this->rt->id])->assertSessionHasNoErrors();
    expect(Consulta::query()->where('business_id', $this->biz)->count())->toBe(1);
});

it('UC-CLIGES-03 · série de sessões pula o que não cabe, completa a quantidade e cancela o resto', function () {
    ($this->ligar)('horarios');
    ($this->ligar)('series');
    $p = ($this->paciente)();
    ($this->marcar)(($this->paciente)('Outra Fixture'), '2027-03-23', '09:00');
    $r = ($this->acao)('consultas', ['paciente_id' => $p, 'dia' => '2027-03-09', 'hora' => '09:00', 'profissional_user_id' => $this->rt->id, 'sessoes' => 10, 'semanas' => 1]);
    $r->assertSessionHasNoErrors();
    $s = Consulta::query()->where('business_id', $this->biz)->where('contact_id', $p)->orderBy('inicio')->get();
    expect($s)->toHaveCount(10)->and($s->pluck('serie')->unique())->toHaveCount(1)
        ->and($s->map(fn ($c) => $c->inicio->toDateString())->all())->not->toContain('2027-03-23')
        ->and(session('clinica_textos.0.texto'))->toContain('23/03/2027');
    ($this->acao)("consultas/{$s[4]->id}/cancelar-serie", ['motivo' => 'mudou de cidade'])->assertSessionHasNoErrors();
    expect(Consulta::query()->where('contact_id', $p)->where('situacao', 'marcada')->count())->toBe(4);
});

it('UC-CLIGES-04 · a mesma sala não recebe duas consultas juntas, mesmo com profissionais diferentes', function () {
    ($this->ligar)('salas');
    ($this->acao)('salas', ['nome' => 'Sala 1'])->assertSessionHasNoErrors();
    $sala = (int) DB::table('clinica_salas')->where('business_id', $this->biz)->value('id');
    $outro = F::membro($this->biz, 'profissional');
    ($this->marcar)(($this->paciente)(), '2027-03-09', '09:00', ['sala_id' => $sala]);
    $dados = ['paciente_id' => ($this->paciente)('Outra Fixture'), 'dia' => '2027-03-09', 'hora' => '09:20', 'profissional_user_id' => $outro->id, 'sala_id' => $sala];
    ($this->acao)('consultas', $dados)->assertSessionHasErrors();
    ($this->acao)('consultas', ['hora' => '10:00'] + $dados)->assertSessionHasNoErrors();
});

it('UC-CLIGES-05 · menor de idade só é marcado com responsável', function () {
    ($this->ligar)('responsavel');
    $p = ($this->paciente)('Criança Fixture', ['dob' => '2018-05-01']);
    $d = ['paciente_id' => $p, 'dia' => '2027-03-09', 'hora' => '09:00'];
    ($this->acao)('consultas', $d)->assertSessionHasErrors();
    ($this->acao)('responsaveis', ['paciente_id' => $p, 'nome' => 'Mãe Fixture', 'parentesco' => 'mãe'])->assertSessionHasNoErrors();
    ($this->acao)('consultas', $d)->assertSessionHasNoErrors();
});

it('UC-CLIGES-06 · consulta atendida cobra uma vez, recebe em partes e o clique repetido não recebe de novo', function () {
    ($this->ligar)('financeiro');
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)(180)]);
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasErrors();
    expect((float) ($this->titulo)((int) $c->id)->valor_aberto)->toBe(180.0);
    foreach ([1, 2] as $_) {
        ($this->acao)("consultas/{$c->id}/receber", ['valor' => 80, 'meio' => 'pix', '_chave' => 'clique-a'])->assertSessionHasNoErrors();
    }
    expect((float) ($this->titulo)((int) $c->id)->valor_aberto)->toBe(100.0);
    ($this->acao)("consultas/{$c->id}/desfazer")->assertSessionHasErrors();
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 100, 'meio' => 'dinheiro', '_chave' => 'clique-b'])->assertSessionHasNoErrors();
    expect(($this->titulo)((int) $c->id)->status)->toBe('quitado');
    $f = app(RepassesDaClinica::class)->fechamentoDoDia($this->biz, now());
    expect((float) $f['total'])->toBe(180.0)->and(collect($f['linhas'])->pluck('valor', 'meio')->all())->toEqual(['dinheiro' => 100.0, 'pix' => 80.0]);
});

it('UC-CLIGES-07 · marcou errado: desfazer cancela a cobrança e atender de novo não cria a segunda', function () {
    ($this->ligar)('financeiro');
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)(180)]);
    ($this->acao)("consultas/{$c->id}/atender");
    ($this->acao)("consultas/{$c->id}/desfazer")->assertSessionHasNoErrors();
    expect(($this->titulo)((int) $c->id)->status)->toBe('cancelado')->and($c->fresh()->situacao)->toBe('marcada');
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'clinica_consulta:'.$c->id)->count())->toBe(1)
        ->and((float) ($this->titulo)((int) $c->id)->valor_aberto)->toBe(180.0);
});

it('UC-CLIGES-08 · falta sem aviso cobra pela regra; com aviso, não cobra; a agenda avisa quem falta muito', function () {
    ($this->ligar)('financeiro');
    ($this->ligar)('faltas', ['cobrar' => 'metade', 'alerta' => 1]);
    $p = ($this->paciente)();
    $s = ($this->servico)(150.01);
    $a = ($this->marcar)($p, '2027-03-08', '09:00', ['servico_id' => $s]);
    $b = ($this->marcar)($p, '2027-03-08', '11:00', ['servico_id' => $s]);
    ($this->acao)("consultas/{$a->id}/faltar", ['avisou' => false])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$b->id}/faltar", ['avisou' => true, 'horas_antes' => 24])->assertSessionHasNoErrors();
    expect((float) ($this->titulo)((int) $a->id)->valor_total)->toBe(75.01)->and(($this->titulo)((int) $b->id))->toBeNull()
        ->and(app(PainelDaClinica::class)->alertas($this->biz, [$p])[$p]['faltas'])->toBe(1);
});

it('UC-CLIGES-09 · repasse sai do que foi recebido, consulta por consulta, e só paga depois de conferido', function () {
    ($this->ligar)('financeiro');
    ($this->ligar)('repasse');
    $s = ($this->servico)(200);
    ($this->acao)('repasses/regras', ['user_id' => $this->rt->id, 'servico_id' => '', 'tipo' => 'percentual', 'valor' => 40])->assertSessionHasNoErrors();
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => $s]);
    ($this->acao)("consultas/{$c->id}/atender");
    expect(DB::table('clinica_repasses')->where('business_id', $this->biz)->count())->toBe(0);
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 50, 'meio' => 'pix', '_chave' => 'x1']);
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 150, 'meio' => 'pix', '_chave' => 'x2']);
    $l = app(RepassesDaClinica::class)->doPeriodo($this->biz, now()->startOfMonth(), now());
    expect($l)->toHaveCount(1)->and($l[0]['base'])->toBe(200.0)->and($l[0]['valor'])->toBe(80.0)->and($l[0]['regra'])->toBe('40% do recebido');
    $pagar = ['user_id' => $this->rt->id, 'de' => '2027-03-01', 'ate' => '2027-03-31'];
    ($this->acao)('repasses/pagar', $pagar)->assertSessionHasErrors();
    ($this->acao)("repasses/{$l[0]['id']}/conferir")->assertSessionHasNoErrors();
    ($this->acao)('repasses/pagar', $pagar)->assertSessionHasNoErrors();
    ($this->acao)('repasses/pagar', $pagar)->assertSessionHasErrors();
    $csv = $this->get('/clinica/gestao/repasses.csv?de=2027-03-01&ate=2027-03-31')->assertOk()->streamedContent();
    expect($csv)->toContain('80,00')->toContain('pago');
});

it('UC-CLIGES-09 · repasse sem a conta a receber avisa que a consulta particular não entra', function () {
    ($this->ligar)('repasse');
    $ajuda = fn () => collect(($this->props)('/clinica/gestao/dinheiro')['blocos'])->firstWhere('id', 'repasses')['ajuda'] ?? null;
    expect($ajuda())->toContain('Consulta atendida vira conta a receber');
    ($this->ligar)('financeiro');
    expect($ajuda())->toBeNull();
});

it('UC-CLIGES-10 · convênio: autorização, guia, lote TISS, glosa, recurso e conciliação até o caixa', function () {
    foreach (['convenios', 'financeiro', 'repasse'] as $f) {
        ($this->ligar)($f);
    }
    app(RepassesDaClinica::class)->definirRegra($this->biz, (int) $this->rt->id, (int) $this->rt->id, null, 'percentual', 50);
    DB::table('lc_registros_conselho')->updateOrInsert(['business_id' => $this->biz, 'user_id' => $this->rt->id, 'conselho' => 'CRM'], ['numero' => '12345', 'uf' => 'SC', 'situacao' => 'ativo', 'created_at' => now(), 'updated_at' => now()]);
    $s = ($this->servico)(300);
    ($this->acao)('convenios', ['nome' => 'Convênio Fixture', 'registro_ans' => '123456', 'codigo_prestador' => 'P77', 'prazo_pagamento_dias' => 30, 'exige_autorizacao' => true])->assertSessionHasNoErrors();
    $v = (int) DB::table('clinica_convenios')->where('business_id', $this->biz)->value('id');
    ($this->acao)("convenios/{$v}/precos", ['servico_id' => $s, 'codigo_tuss' => '10101012', 'valor' => 120])->assertSessionHasNoErrors();
    $cs = [];
    foreach (['09:00', '10:00'] as $h) {
        $c = ($this->marcar)(($this->paciente)('Conveniado Fixture '.$h), '2027-03-08', $h, ['servico_id' => $s, 'convenio_id' => $v]);
        ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasErrors();
        ($this->acao)("consultas/{$c->id}/guia", ['carteira' => '0012345678'])->assertSessionHasNoErrors();
        ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasErrors();
        ($this->acao)("consultas/{$c->id}/autorizar", ['autorizacao' => 'A1'])->assertSessionHasNoErrors();
        ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
        expect(($this->titulo)((int) $c->id))->toBeNull();
        $cs[] = $c;
    }
    ($this->acao)('convenios/lotes', ['convenio_id' => $v])->assertSessionHasNoErrors();
    ($this->acao)('convenios/lotes', ['convenio_id' => $v])->assertSessionHasErrors();
    $lote = DB::table('clinica_lotes')->where('business_id', $this->biz)->first();
    $xml = $this->get("/clinica/gestao/convenios/lotes/{$lote->id}/arquivo")->assertOk()->streamedContent();
    $x = simplexml_load_string($xml);
    $x->registerXPathNamespace('a', 'http://www.ans.gov.br/padroes/tiss/schemas');
    expect($x->xpath('//a:guiaConsulta'))->toHaveCount(2)->and((string) $x->xpath('//a:registroANS')[0])->toBe('123456')
        ->and((string) $x->xpath('//a:valorProcedimento')[0])->toBe('120.00');
    // O MD5 do epílogo é o do conteúdo dos campos, sem ele mesmo.
    $hash = (string) $x->xpath('//a:hash')[0];
    $dom = dom_import_simplexml($x);
    expect(md5(mb_convert_encoding(substr($dom->textContent, 0, -32), 'ISO-8859-1', 'UTF-8')))->toBe($hash);

    ($this->acao)("convenios/lotes/{$lote->id}/retorno", ['linhas' => '1; 120,00'])->assertSessionHasErrors();
    ($this->acao)("convenios/lotes/{$lote->id}/retorno", ['linhas' => "1; 120,00\n2; 80,00"])->assertSessionHasErrors();
    expect(DB::table('clinica_lotes')->where('id', $lote->id)->value('retorno_em'))->toBeNull();
    ($this->acao)("convenios/lotes/{$lote->id}/retorno", ['linhas' => "1; 120,00\n2; 80,00; 1801; código inválido"])->assertSessionHasNoErrors();
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'clinica_lote:'.$lote->id)->first();
    expect((float) $t->valor_total)->toBe(200.0)->and($t->vencimento)->toStartWith('2027-04-07');
    ($this->acao)("convenios/lotes/{$lote->id}/receber")->assertSessionHasNoErrors();
    expect((float) DB::table('clinica_repasses')->where('business_id', $this->biz)->sum('valor'))->toBe(100.0);
    $g = DB::table('clinica_guias')->where('business_id', $this->biz)->where('numero', 2)->first();
    ($this->acao)("convenios/guias/{$g->id}/recurso", ['texto' => 'O código enviado consta na tabela vigente.'])->assertSessionHasNoErrors();
    ($this->acao)("convenios/guias/{$g->id}/resposta", ['aceito' => 41])->assertSessionHasErrors();
    ($this->acao)("convenios/guias/{$g->id}/resposta", ['aceito' => 40])->assertSessionHasNoErrors();
    expect((float) DB::table('fin_titulos')->where('origem_chave', 'clinica_recurso:'.$g->id)->value('valor_total'))->toBe(40.0);
    $linha = collect(($this->props)('/clinica/gestao/convenios')['blocos'])->firstWhere('id', 'lotes')['linhas'][0];
    expect([(float) $linha['enviado'], (float) $linha['liberado'], (float) $linha['glosado'], (float) $linha['recuperado'], (float) $linha['no_caixa'], $linha['situacao']])->toBe([240.0, 200.0, 40.0, 40.0, 200.0, 'conciliado']);
});

it('UC-CLIGES-11 · vaga cancelada vai para o primeiro que aceitar; o segundo é avisado e segue na lista', function () {
    ($this->ligar)('espera');
    $dono = ($this->paciente)('Quem Desmarcou Fixture');
    $c = ($this->marcar)($dono, '2027-03-09', '09:00');
    foreach (['Ana Fixture', 'Bia Fixture'] as $n) {
        ($this->acao)('espera', ['paciente_id' => ($this->paciente)($n), 'turno' => 'manha'])->assertSessionHasNoErrors();
    }
    ($this->acao)('espera', ['paciente_id' => ($this->paciente)('Só à Tarde Fixture'), 'turno' => 'tarde']);
    ($this->acao)("consultas/{$c->id}/cancelar");
    $acoes = fn () => collect(collect(($this->props)('/clinica/gestao/dia?dia=2027-03-09')['blocos'])->firstWhere('id', 'dia')['linhas'])->firstWhere('id', (int) $c->id)['_acoes'];
    expect($acoes())->toContain('oferecer');
    $o = app(EsperaDaClinica::class)->oferecer($this->biz, (int) $c->id, 5);
    expect(array_column($o, 'paciente'))->toBe(['Ana Fixture', 'Bia Fixture']);
    F::sair($this);
    $this->get($o[0]['link'])->assertOk()->assertSee('Abriu uma vaga')->assertDontSee('Desmarcou')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->post($o[1]['link'])->assertOk()->assertSee('A vaga é sua');
    $this->post($o[0]['link'])->assertStatus(409)->assertDontSee('A vaga é sua');
    expect(Consulta::withoutGlobalScopes()->where('business_id', $this->biz)->where('situacao', 'marcada')->count())->toBe(1)
        ->and(DB::table('clinica_espera')->where('business_id', $this->biz)->where('situacao', 'ativa')->count())->toBe(2);
    $this->get('/c/vaga/'.str_repeat('x', 40))->assertOk()->assertSee('não vale mais');
    F::como($this, $this->rt, $this->biz);
    expect($acoes())->not->toContain('oferecer');
});

it('UC-CLIGES-11 · sem ninguém na equipe, a lista vazia de quem atende diz onde pôr a pessoa', function () {
    ($this->ligar)('horarios');
    $campo = function (string $aba, string $bloco, string $nome): array {
        $novo = collect(($this->props)($aba)['blocos'])->firstWhere('id', $bloco)['novo'];

        return collect($novo['campos'])->firstWhere('nome', $nome);
    };
    expect($campo('/clinica/gestao/cadastros', 'horarios', 'user_id'))->not->toHaveKey('ajuda');
    DB::table('clinica_membros')->where('business_id', $this->biz)->delete();
    expect($campo('/clinica/gestao/cadastros', 'horarios', 'user_id')['ajuda'])->toContain('Clínica › Equipe')
        ->and($campo('/clinica/gestao/dia', 'dia', 'profissional_user_id')['ajuda'])->toContain('Clínica › Equipe');
});

it('UC-CLIGES-12 · pesquisa: uma resposta por consulta, comentário cifrado e NPS certo', function () {
    ($this->ligar)('satisfacao');
    foreach ([10, 9, 8, 3] as $i => $nota) {
        $c = ($this->marcar)(($this->paciente)("P{$i} Fixture"), '2027-03-08', sprintf('%02d:00', 9 + $i));
        ($this->acao)("consultas/{$c->id}/pesquisa")->assertSessionHasErrors();
        ($this->acao)("consultas/{$c->id}/atender");
        ($this->acao)("consultas/{$c->id}/pesquisa")->assertSessionHasNoErrors();
        preg_match('#https?://\S+$#', session('clinica_textos.0.texto'), $m);
        $this->post($m[0], ['nota' => $nota, 'comentario' => 'Recado fixture'])->assertOk()->assertSee('Obrigado');
        $this->post($m[0], ['nota' => 0])->assertOk()->assertSee('não vale mais');
    }
    $tela = ($this->props)('/clinica/gestao');
    $n = collect(collect($tela['blocos'])->firstWhere('titulo', 'Satisfação')['itens'])->pluck('valor', 'rotulo');
    expect($n['Respostas'])->toBe(4)->and($n['NPS'])->toBe(25)->and(DB::table('clinica_satisfacao')->where('business_id', $this->biz)->value('comentario'))->not->toContain('Recado');
});

it('UC-CLIGES-13 · vídeo: sem aceitar o termo a sala não abre; aceite e entrada ficam gravados', function () {
    ($this->ligar)('teleconsulta');
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '10:00');
    ($this->acao)("consultas/{$c->id}/video", ['sala_url' => 'http://sala.exemplo.test/x'])->assertSessionHasErrors();
    ($this->acao)("consultas/{$c->id}/video", ['sala_url' => 'https://sala.exemplo.test/abc'])->assertSessionHasNoErrors();
    preg_match('#https?://\S+$#', session('clinica_textos.0.texto'), $m);
    $this->get($m[0])->assertOk()->assertSee('30 minutos antes')->assertDontSee('sala.exemplo');
    $this->travelTo(Carbon::parse('2027-03-08 09:45'));
    $this->get($m[0])->assertOk()->assertSee('Aceito e quero entrar')->assertDontSee('sala.exemplo');
    $this->post($m[0])->assertStatus(409)->assertDontSee('sala.exemplo');
    $this->post($m[0], ['aceito' => 1])->assertRedirect('https://sala.exemplo.test/abc');
    $t = DB::table('clinica_teleconsultas')->where('consulta_id', $c->id)->first();
    expect($t->termo_aceito_em)->not->toBeNull()->and($t->termo_versao)->toBe(config('clinica.teleconsulta_termo.versao'));
});

it('UC-CLIGES-14 · material: usa o lote que vence primeiro, nunca o vencido, e avisa o que faltou', function () {
    ($this->ligar)('materiais');
    ($this->acao)('materiais', ['nome' => 'Agulha', 'medida' => 'un', 'minimo' => 10])->assertSessionHasNoErrors();
    $m = (int) DB::table('clinica_materiais')->where('business_id', $this->biz)->value('id');
    foreach ([['VENC', '2027-01-01', 50], ['LONGE', '2028-01-01', 5], ['PERTO', '2027-04-01', 3]] as [$l, $v, $q]) {
        ($this->acao)('materiais/entrada', ['material_id' => $m, 'lote' => $l, 'validade' => $v, 'quantidade' => $q])->assertSessionHasNoErrors();
    }
    $s = ($this->servico)();
    ($this->acao)('materiais/receita', ['servico_id' => $s, 'material_id' => $m, 'quantidade' => 4])->assertSessionHasNoErrors();
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => $s]);
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
    $saldo = fn () => collect(app(MateriaisDaClinica::class)->lotes($this->biz))->pluck('saldo', 'lote')->all();
    expect($saldo())->toEqual(['VENC' => 50.0, 'LONGE' => 4.0])->and(app(MateriaisDaClinica::class)->abaixoDoMinimo($this->biz)[0]['saldo'])->toBe(4.0);
    ($this->acao)("consultas/{$c->id}/desfazer")->assertSessionHasNoErrors();
    expect($saldo())->toEqual(['VENC' => 50.0, 'PERTO' => 3.0, 'LONGE' => 5.0]);
    DB::table('clinica_servico_materiais')->update(['quantidade' => 9]);
    ($this->acao)("consultas/{$c->id}/atender")->assertSessionHasNoErrors();
    expect(session('status.msg'))->toContain('Faltou Agulha: 1 un');
});

it('UC-CLIGES-15 · central: dois atendentes pegam pessoas diferentes e o tempo de resposta aparece', function () {
    ($this->ligar)('marcacoes');
    foreach (['Primeira Fixture', 'Segunda Fixture'] as $n) {
        ($this->acao)('marcacoes', ['nome' => $n, 'celular' => '48999990000', 'canal' => 'telefone'])->assertSessionHasNoErrors();
    }
    $this->travel(10)->minutes();
    ($this->acao)('marcacoes/proximo');
    expect(session('status.msg'))->toContain('Primeira');
    $rec = F::membro($this->biz, 'recepcao');
    F::como($this, $rec, $this->biz);
    ($this->acao)('marcacoes/proximo');
    expect(session('status.msg'))->toContain('Segunda');
    $id = (int) DB::table('clinica_marcacoes')->where('assumido_por', $rec->id)->value('id');
    ($this->acao)("marcacoes/{$id}/marcar", ['dia' => '2027-03-09', 'hora' => '09:00'])->assertSessionHasNoErrors();
    $m = DB::table('clinica_marcacoes')->where('id', $id)->first();
    expect($m->resultado)->toBe('marcada')->and($m->consulta_id)->not->toBeNull();
    $t = app(\Modules\Clinica\Services\CentralDeMarcacao::class)->tempos($this->biz, now()->subDay(), now());
    expect($t['fila'])->toBe(0)->and($t['resposta_media_min'])->toBe(10)->and($t['conversao'])->toBe(100);
});

it('UC-CLIGES-16 · números: ocupação, faltas, ativos e quem parou de vir, por unidade, sem prontuário para o gestor', function () {
    ($this->ligar)('unidades');
    ($this->ligar)('faltas');
    ($this->ligar)('sumidos', ['dias' => 30]);
    ($this->acao)('unidades', ['nome' => 'Centro']);
    $u = (int) DB::table('clinica_unidades')->where('business_id', $this->biz)->value('id');
    ($this->acao)('horarios', ['user_id' => $this->rt->id, 'dias' => ['1'], 'manha_de' => '08:00', 'manha_ate' => '12:00'])->assertSessionHasNoErrors();
    $p = ($this->paciente)('Sumida Fixture');
    foreach (['2027-01-11', '2027-01-18'] as $d) {
        DB::table('clinica_consultas')->insert(['business_id' => $this->biz, 'contact_id' => $p, 'profissional_user_id' => $this->rt->id, 'inicio' => $d.' 09:00', 'duracao_min' => 60, 'situacao' => 'atendida', 'marcada_por' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $a = ($this->marcar)(($this->paciente)('A Fixture'), '2027-03-08', '09:00', ['unidade_id' => $u, 'duracao_min' => 60]);
    $b = ($this->marcar)(($this->paciente)('B Fixture'), '2027-03-08', '10:00', ['unidade_id' => $u, 'duracao_min' => 60]);
    ($this->acao)("consultas/{$a->id}/atender");
    ($this->acao)("consultas/{$b->id}/faltar");
    $gestor = F::membro($this->biz, 'gestor');
    DB::table('clinica_membros')->where('user_id', $gestor->id)->update(['profissao' => null]);
    F::como($this, $gestor, $this->biz);
    $n = collect(($this->props)('/clinica/gestao?de=2027-03-08&ate=2027-03-08')['blocos']);
    $v = collect($n->firstWhere('tipo', 'numeros')['itens'])->pluck('valor', 'rotulo');
    expect((float) $v['Faltas'])->toBe(50.0)->and((float) $v['Ocupação da agenda'])->toBe(50.0)->and($v['Pararam de vir'])->toBe(1)->and($v['Atendimentos'])->toBe(1)
        ->and($n->firstWhere('id', 'unidades')['linhas'][0]['ativos'])->toBe(1);
    $this->get("/clinica/pacientes/{$p}")->assertForbidden();
    expect(collect(($this->props)('/clinica/gestao/fila')['blocos'])->firstWhere('id', 'sumidos')['linhas'][0]['mensagem'])->toContain('Olá, Sumida')->toContain('não receber mensagens');
});

it('UC-CLIGES-17 · toda abertura de prontuário fica registrada e o banco não deixa apagar', function () {
    $p = ($this->paciente)('Aberta Fixture');
    $this->get("/clinica/pacientes/{$p}")->assertOk();
    $l = collect(($this->props)('/clinica/gestao/privacidade')['blocos'])->firstWhere('id', 'acessos')['linhas'];
    expect($l)->toHaveCount(1)->and($l[0]['paciente'])->toBe('Aberta Fixture')->and($l[0]['acao'])->toBe('abriu o prontuário');
    expect(fn () => DB::table('clinica_acessos')->where('contact_id', $p)->delete())->toThrow(\Illuminate\Database\QueryException::class);
});

it('UC-CLIGES-18 · pedido do titular tem prazo de 15 dias, aparece atrasado e guarda a resposta', function () {
    $p = ($this->paciente)();
    ($this->acao)('privacidade/pedidos', ['paciente_id' => $p, 'tipo' => 'acesso', 'pedido_em' => '2027-02-15', 'texto' => 'Quero meus dados'])->assertSessionHasNoErrors();
    $l = collect(($this->props)('/clinica/gestao/privacidade')['blocos'])->firstWhere('id', 'pedidos')['linhas'][0];
    expect($l['prazo_em'])->toBe('2027-03-02')->and($l['situacao']['texto'])->toBe('atrasado');
    ($this->acao)("privacidade/pedidos/{$l['id']}", ['resposta' => 'Entreguei a cópia.'])->assertSessionHasNoErrors();
    ($this->acao)("privacidade/pedidos/{$l['id']}", ['resposta' => 'De novo'])->assertSessionHasErrors();
    expect(DB::table('clinica_pedidos_titular')->where('id', $l['id'])->value('pedido'))->not->toContain('Quero');
});

it('UC-CLIGES-19 · modelo entra na ficha; mudar o modelo não muda o que já foi escrito', function () {
    ($this->ligar)('modelos');
    ($this->acao)('modelos', ['titulo' => 'Retorno', 'tipo' => 'evolucao', 'corpo' => 'Queixa:'])->assertSessionHasNoErrors();
    $p = ($this->paciente)();
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    expect($this->get("/clinica/pacientes/{$p}", ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v])->json('props.modelos.0.corpo'))->toBe('Queixa:');
    $this->postJson("/clinica/pacientes/{$p}/atendimentos", ['evolucao' => 'Queixa: nenhuma'])->assertCreated();
    $id = (int) DB::table('clinica_modelos')->where('business_id', $this->biz)->value('id');
    ($this->acao)("modelos/{$id}", ['titulo' => 'Retorno', 'corpo' => 'Outro texto'])->assertSessionHasNoErrors();
    expect(DB::table('clinica_modelos')->where('id', $id)->value('versao'))->toBe(2)->and(\Modules\Clinica\Entities\Atendimento::query()->where('contact_id', $p)->value('evolucao'))->toBe('Queixa: nenhuma');
});

it('UC-CLIGES-20 · rascunho por IA: nome, CPF e telefone não saem, passa pelo limite e não grava no prontuário', function () {
    config(['clinica.ia.provider' => 'anthropic']);
    RascunhoDaEvolucaoAgent::fake([['texto' => 'Rascunho pronto.']]);
    $p = ($this->paciente)('Mariana Souza Fixture', ['cpf_cnpj' => '52998224725']);
    $corpo = ['anotacoes' => 'Mariana veio hoje, CPF 529.982.247-25, fone (48) 99000-1122, dor lombar melhorou de 7 para 4. Souza relata dormir bem.']; // número fictício de teste # pii-allowlist
    $this->postJson("/clinica/pacientes/{$p}/rascunho-ia", $corpo)->assertStatus(422);
    ($this->ligar)('ia_evolucao');
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->withArgs(fn ($b, $f) => $b === $this->biz && $f === 'clinica.ia_evolucao')->andReturnUsing(fn ($b, $f, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    $this->postJson("/clinica/pacientes/{$p}/rascunho-ia", $corpo)->assertOk()->assertJson(['texto' => 'Rascunho pronto.']);
    RascunhoDaEvolucaoAgent::assertPrompted(fn ($x) => ! preg_match('/mariana|souza|529|99000/i', $x->prompt) && str_contains($x->prompt, 'de 7 para 4'));
    expect(DB::table('clinica_atendimentos')->where('contact_id', $p)->count())->toBe(0);
});

it('UC-CLIGES-20 · quando a IA não responde, a pessoa lê uma frase e as anotações continuam com ela', function () {
    config(['clinica.ia.provider' => 'anthropic']);
    ($this->ligar)('ia_evolucao');
    $limite = Mockery::mock(LimiteDeIa::class);
    $limite->shouldReceive('usar')->once()->andReturnUsing(fn ($b, $f, $fn) => $fn());
    app()->instance(LimiteDeIa::class, $limite);
    RascunhoDaEvolucaoAgent::fake(fn () => throw RateLimitedException::forProvider('anthropic', 429));
    $p = ($this->paciente)('Paciente Fixture');
    $this->postJson("/clinica/pacientes/{$p}/rascunho-ia", ['anotacoes' => 'Dor lombar melhorou de 7 para 4.'])->assertStatus(422)->assertJsonPath('errors.anotacoes.0', IaSemResposta::AVISO);
});

it('UC-CLIGES-21 · importar: a prévia não grava, repetir o arquivo não duplica e linha ruim é apontada', function () {
    $csv = "Nome;Celular;Nascimento;CPF\nAna Import Fixture;(48) 99111-2222;01/02/1980;529.982.247-25\nBia Import Fixture;48 99111-3333;;\nCaio Import Fixture;;31/02/1990;\n"; // número fictício de teste # pii-allowlist
    $enviar = fn (bool $ok) => ($this->acao)('pacientes/importar', ['arquivo' => UploadedFile::fake()->createWithContent('p.csv', $csv), 'confirmar' => $ok]);
    $n = fn () => DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', '%Import Fixture')->count();
    $enviar(false)->assertSessionHasNoErrors();
    expect($n())->toBe(0)->and(session('status.msg'))->toContain('2 pacientes novos');
    $enviar(true);
    $enviar(true);
    expect($n())->toBe(2)->and(session('status.msg'))->toContain('2 já existiam')->and(DB::table('contacts')->where('name', 'Ana Import Fixture')->value('dob'))->toStartWith('1980-02-01')
        ->and(DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', '%Import Fixture')->pluck('contact_type')->unique()->all())->toBe(['person']);
});

it('UC-CLIGES-22 · recepção não vê números nem repasse, e outra clínica não mexe em nada desta', function () {
    foreach (['financeiro', 'espera', 'convenios'] as $f) {
        ($this->ligar)($f);
    }
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)()]);
    $rec = F::membro($this->biz, 'recepcao');
    F::como($this, $rec, $this->biz);
    foreach (['', '/cadastros', '/privacidade', '/funcoes'] as $t) {
        $this->get('/clinica/gestao'.$t)->assertForbidden();
    }
    $this->get('/clinica/gestao/repasses.csv?de=2027-03-01&ate=2027-03-31')->assertForbidden();
    ($this->acao)('funcoes/repasse', ['ligada' => true])->assertForbidden();
    F::sair($this);
    $outra = F::cadastrar($this);
    F::sair($this);
    F::como($this, $outra['user'], $outra['biz']);
    foreach (['financeiro', 'espera', 'faltas', 'convenios'] as $f) {
        app(FuncoesDaEmpresa::class)->definir($outra['biz'], 'clinica', $f, true);
    }
    foreach (['atender', 'faltar', 'desfazer', 'receber', 'cancelar', 'oferecer'] as $a) {
        expect(($this->acao)("consultas/{$c->id}/{$a}", ['valor' => 1, 'meio' => 'pix'])->status())->toBe(404);
    }
    ($this->acao)('servicos/'.DB::table('clinica_servicos')->where('business_id', $this->biz)->value('id'), ['nome' => 'X', 'duracao_min' => 50])->assertNotFound();
    expect(collect(($this->props)('/clinica/gestao/dia?dia=2027-03-08')['blocos'])->firstWhere('id', 'dia')['linhas'])->toBe([])->and($c->fresh() ?? Consulta::withoutGlobalScopes()->find($c->id))->situacao->toBe('marcada');
});

it('UC-CLIGES-23 · leitura do retorno do convênio recusa linha torta e guia repetida', function (string $texto, bool $vale) {
    $ler = fn () => GestaoAcoesController::lerRetorno($texto);
    $vale ? expect($ler()[7]['pago'])->toBe(1234.5) : expect($ler)->toThrow(DomainException::class);
})->with([['7; 1.234,50; 1801; motivo', true], ['x; 10', false], ['7', false], ["7; 1\n7; 2", false]]);

it('UC-CLIGES-24 · o mesmo paciente em duas janelas: a segunda não apaga o rascunho da primeira, nem depois de registrado', function () {
    $p = ($this->paciente)();
    $u = "/clinica/pacientes/{$p}/rascunho";
    $a = $this->putJson($u, ['evolucao' => 'Texto da janela A', 'base' => ''])->assertOk()->json('versao');
    $this->putJson($u, ['evolucao' => 'Texto da janela B', 'base' => ''])->assertStatus(409)->assertJsonPath('outro.evolucao', 'Texto da janela A');
    $a2 = $this->putJson($u, ['evolucao' => 'Texto da janela A, mais um pouco', 'base' => $a])->assertOk()->json('versao');
    $this->postJson("/clinica/pacientes/{$p}/atendimentos", ['evolucao' => 'Texto da janela A, mais um pouco'])->assertCreated();
    $this->putJson($u, ['evolucao' => 'Sobra da janela B', 'base' => $a2])->assertStatus(409)->assertJsonPath('outro', null);
    // Tela aberta antes desta versão, que não manda a marca, continua salvando.
    $this->putJson($u, ['evolucao' => 'Tela antiga'])->assertOk();
});

it('UC-CLIGES-25 · a lista de pacientes tem página: ninguém some depois do limite, e a agenda abre com quem está fora da lista', function () {
    $l = [];
    foreach (range(1, 230) as $i) {
        $l[] = ['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Lista '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'mobile' => '', 'contact_status' => 'active', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('contacts')->insert($l);
    $z = ($this->paciente)('Zulmira Fixture');
    $h = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    $r = $this->get('/clinica/pacientes', $h)->assertOk()->json('props');
    expect($r['pacientes'])->toHaveCount(100)->and($r['paginacao']['total'])->toBeGreaterThanOrEqual(231)->and($r['paginacao']['paginas'])->toBe(3);
    expect(array_column($this->get('/clinica/pacientes?pagina=3', $h)->json('props.pacientes'), 'nome'))->toContain('Zulmira Fixture');
    expect($this->get('/clinica/consultas?paciente='.$z, $h)->json('props.paciente_aberto.nome'))->toBe('Zulmira Fixture');
});

it('UC-CLIGES-26 · remarcar e cancelar guardam quem fez, quando, o motivo e o horário de antes', function () {
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00');
    $this->postJson("/clinica/consultas/{$c->id}/remarcar", ['dia' => '2027-03-09', 'hora' => '10:00', 'motivo' => 'viagem'])->assertOk();
    $this->postJson("/clinica/consultas/{$c->id}/cancelar", ['motivo' => 'mudou de cidade'])->assertOk();
    $h = collect(app(AgendaDaClinica::class)->historico($this->biz, (int) $c->id));
    $r = $h->firstWhere('tipo', 'remarcada');
    $x = $h->firstWhere('tipo', 'cancelada');
    expect($r['motivo'])->toBe('viagem')->and(json_encode($r['antes']))->toContain('09:00')->and($r['quando'])->toBe('2027-03-08 08:00')->and($x['motivo'])->toBe('mudou de cidade')->and($x['quem'])->toBe(trim($this->rt->first_name.' '.$this->rt->last_name));
});

it('UC-CLIGES-27 · com cem vezes mais pacientes e consultas, a lista, a agenda e o dia fazem as mesmas consultas ao banco', function () {
    $contar = function (string $u): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($u)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $telas = ['/clinica/pacientes', '/clinica/consultas?dia=2027-03-08', '/clinica/gestao/dia?dia=2027-03-08'];
    ($this->marcar)(($this->paciente)('Primeiro Fixture'), '2027-03-08', '09:00');
    array_map($contar, $telas);
    $antes = array_map($contar, $telas);
    foreach (range(1, 4) as $n) {
        DB::table('contacts')->insert(array_map(fn ($i) => ['business_id' => $this->biz, 'type' => 'customer', 'name' => "Volume {$n} {$i}", 'mobile' => '', 'contact_status' => 'active', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()], range(1, 500)));
    }
    $ids = DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', 'Volume%')->limit(60)->pluck('id');
    $m = (array) DB::table('clinica_consultas')->where('business_id', $this->biz)->first();
    unset($m['id']);
    DB::table('clinica_consultas')->insert($ids->values()->map(fn ($id, $i) => ['contact_id' => $id, 'inicio' => Carbon::parse('2027-03-08 10:00')->addMinutes($i * 5)->toDateTimeString()] + $m)->all());
    foreach (array_map($contar, $telas) as $i => $n) {
        expect($n)->toBeLessThanOrEqual($antes[$i] + 2, $telas[$i]);
    }
});

it('UC-CLIGES-28 · cadastrar ao marcar não repete quem já existe, e nome diferente no mesmo celular é outra pessoa', function () {
    $p = app(\Modules\Clinica\Services\PacientesDaClinica::class);
    $novo = fn (string $nome, ?string $cel) => $p->cadastrar($this->biz, (int) DB::table('users')->where('business_id', $this->biz)->value('id'), $nome, $cel);
    $id = $novo('José Fictício Prado', '(48) 99000-1234');
    expect($novo(' jose  ficticio prado', '48990001234'))->toBe($id)
        ->and($novo('Ana Fictícia Prado', '48990001234'))->not->toBe($id)
        ->and($novo('José Fictício Prado', '48990009999'))->not->toBe($id)
        ->and($novo('Sem Celular Fictício', null))->not->toBe($novo('Sem Celular Fictício', null));
});

it('UC-CLIGES-29 · repasse segue o que ficou recebido: estorno desconta, receber de novo não dobra, baixa direta no Financeiro conta', function () {
    foreach (['financeiro', 'repasse'] as $f) {
        ($this->ligar)($f);
    }
    $rep = app(RepassesDaClinica::class);
    $lista = fn () => $rep->doPeriodo($this->biz, now()->startOfMonth(), now()->endOfMonth());
    ($this->acao)('repasses/regras', ['user_id' => $this->rt->id, 'servico_id' => '', 'tipo' => 'percentual', 'valor' => 40]);
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)(200)]);
    ($this->acao)("consultas/{$c->id}/atender");
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 200, 'meio' => 'pix', '_chave' => 'a']);
    expect($lista()[0]['valor'])->toBe(80.0);
    $estornar = function () use ($c) {
        $t = ($this->titulo)((int) $c->id);
        $b = (array) DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->whereNull('estorno_de_id')->orderByDesc('id')->first();
        DB::table('fin_titulo_baixas')->insert(['estorno_de_id' => $b['id'], 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()] + array_diff_key($b, ['id' => 1]));
        DB::table('fin_titulos')->where('id', $t->id)->update(['valor_aberto' => $t->valor_total, 'status' => 'aberto']);
    };
    $estornar();
    expect($lista())->toBe([]);
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 200, 'meio' => 'pix', '_chave' => 'b'])->assertSessionHasNoErrors();
    $l = $lista();
    expect($l)->toHaveCount(1)->and($l[0]['base'])->toBe(200.0)->and($l[0]['valor'])->toBe(80.0);
    // Pago e depois estornado: aparece o desconto, que entra no próximo pagamento.
    $rep->conferir($this->biz, (int) $this->rt->id, [$l[0]['id']]);
    expect($rep->pagar($this->biz, (int) $this->rt->id, (int) $this->rt->id, now()->startOfMonth(), now()->endOfMonth())['valor'])->toBe(80.0);
    $estornar();
    expect($lista()[0]['diferenca'])->toBe(-80.0)->and($lista()[0]['situacao'])->toBe('a conferir');
    $d = ($this->marcar)(($this->paciente)('Outra Fixture'), '2027-03-08', '11:00', ['servico_id' => ($this->servico)(300)]);
    ($this->acao)("consultas/{$d->id}/atender");
    ($this->acao)("consultas/{$d->id}/receber", ['valor' => 300, 'meio' => 'pix', '_chave' => 'c']);
    $rep->conferir($this->biz, (int) $this->rt->id, array_column($lista(), 'id'));
    expect($rep->pagar($this->biz, (int) $this->rt->id, (int) $this->rt->id, now()->startOfMonth(), now()->endOfMonth())['valor'])->toBe(40.0)
        ->and(array_unique(array_column($lista(), 'situacao')))->toBe(['pago']);
});

it('UC-CLIGES-30 · aviso em cima da hora conta como falta sem aviso; com a antecedência da clínica, não', function () {
    ($this->ligar)('financeiro');
    ($this->ligar)('faltas', ['cobrar' => 'inteira', 'horas_aviso' => 48]);
    $s = ($this->servico)(100);
    $c = fn (string $dia, string $hora) => ($this->marcar)(($this->paciente)(), $dia, $hora, ['servico_id' => $s]);
    [$a, $b, $tarde, $cedo, $clinica] = [$c('2027-03-08', '09:30'), $c('2027-03-08', '11:00'), $c('2027-03-09', '09:00'), $c('2027-03-12', '09:00'), $c('2027-03-09', '11:00')];
    ($this->acao)("consultas/{$a->id}/faltar", ['avisou' => true])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$b->id}/faltar", ['avisou' => true, 'horas_antes' => 72])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$tarde->id}/cancelar", ['pediu' => 'paciente'])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$cedo->id}/cancelar", ['pediu' => 'paciente'])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$clinica->id}/cancelar", ['pediu' => 'clinica'])->assertSessionHasNoErrors();
    $valor = fn ($x) => ($t = ($this->titulo)((int) $x->id)) ? (float) $t->valor_total : null;
    expect(array_map($valor, [$a, $b, $tarde, $cedo, $clinica]))->toBe([100.0, null, 100.0, null, null])
        ->and($tarde->fresh()->situacao)->toBe('faltou')->and($cedo->fresh()->situacao)->toBe('cancelada')->and($clinica->fresh()->situacao)->toBe('cancelada');
});

it('UC-CLIGES-31 · só com a série ligada o feriado nacional também é pulado', function () {
    ($this->ligar)('series');
    $r = app(\Modules\Clinica\Services\SeriesDaClinica::class)->marcar($this->rt, $this->biz, ['paciente_id' => ($this->paciente)(), 'dia' => '2027-04-07', 'hora' => '09:00', 'profissional_user_id' => (int) $this->rt->id], 4);
    expect(array_column($r['puladas'], 'dia'))->toBe(['2027-04-21'])->and(array_map(fn ($c) => $c->inicio->toDateString(), $r['marcadas']))->toBe(['2027-04-07', '2027-04-14', '2027-04-28', '2027-05-05']);
});

it('UC-CLIGES-36 · o mesmo pedido de série enviado de novo não marca outra leva; cancelada, a série pode ser marcada de novo', function () {
    ($this->ligar)('series');
    $s = app(\Modules\Clinica\Services\SeriesDaClinica::class);
    $n = fn () => Consulta::query()->where('business_id', $this->biz)->whereNotNull('serie')->where('situacao', Consulta::MARCADA)->count();
    $com = ['paciente_id' => ($this->paciente)(), 'dia' => '2027-04-21', 'hora' => '09:00', 'profissional_user_id' => (int) $this->rt->id]; // começa num feriado
    $r = $s->marcar($this->rt, $this->biz, $com, 5);
    expect(fn () => $s->marcar($this->rt, $this->biz, $com, 5))->toThrow(DomainException::class, 'já está marcada: 5 sessões')->and($n())->toBe(5);
    // A primeira foi cancelada: a série continua de pé, e o mesmo pedido não marca mais cinco.
    app(\Modules\Clinica\Services\AgendaDaClinica::class)->cancelar($this->biz, (int) $r['marcadas'][0]->id, $this->rt, 'não pôde vir');
    expect(fn () => $s->marcar($this->rt, $this->biz, $com, 5))->toThrow(DomainException::class, 'já está marcada: 4 sessões')->and($n())->toBe(4);
    app(\Modules\Clinica\Services\AgendaDaClinica::class)->desfazer($this->biz, (int) $r['marcadas'][0]->id, $this->rt);
    // Paciente novo, só com o nome, e sem dizer quem atende.
    $sem = ['paciente_nome' => 'Série Fixture', 'dia' => '2027-04-07', 'hora' => '14:00'];
    $s->marcar($this->rt, $this->biz, $sem, 3);
    expect(fn () => $s->marcar($this->rt, $this->biz, ['paciente_nome' => 'série fixture'] + $sem, 3))->toThrow(DomainException::class)->and($n())->toBe(8);
    // Outro horário é outra série; cancelar libera.
    $s->marcar($this->rt, $this->biz, ['hora' => '10:00'] + $com, 2);
    $s->cancelarRestante($this->rt, $this->biz, (int) $r['marcadas'][0]->id, null);
    expect($n())->toBe(5)->and($s->marcar($this->rt, $this->biz, $com, 5)['marcadas'])->toHaveCount(5);
});

it('UC-CLIGES-32 · a IA não recebe sobrenome curto, telefone com espaço, RG, responsável nem acompanhante', function () {
    $p = ($this->paciente)('Joana de Sá Fixture', ['mobile' => '(48) 99000-1122']);
    DB::table('clinica_responsaveis')->insert(['business_id' => $this->biz, 'contact_id' => $p, 'nome' => 'Otília Fixture Brum', 'parentesco' => 'mãe', 'created_by' => $this->rt->id, 'created_at' => now(), 'updated_at' => now()]);
    $limpo = app(RascunhoPorIa::class)->semIdentificacao($this->biz, $p, 'Sra. Sá veio com a filha Clotilde Brandão e com Otília. Fone 9 9000 1122, recado 48 9 9111 2233 ou 3622 1100. RG 4.555.666 e CPF 529 982 247 25. '
        .'Maria Aparecida, vizinha, ajuda. Dor lombar caiu de 7 para 4, fez 3 séries de 12, PA 120 por 80. Está sã e salva. Síndrome de Down no irmão. Mora na Rua das Acácias, 12, com Zenilda Moura, nascida em 03/05/1980.'); // número fictício de teste # pii-allowlist
    expect($limpo)->not->toMatch('/Sá\b|Clotilde|Brandão|Otília|Brum|9000|1122|9111|2233|4\.555|982|Maria|Aparecida|Acácias|Zenilda|Moura|1980/u')
        ->and($limpo)->toContain('caiu de 7 para 4')->toContain('3 séries de 12')->toContain('PA 120 por 80')->toContain('sã e salva')->toContain('Síndrome de Down');
});

it('UC-CLIGES-33 · o termo aceito e a entrada no vídeo aparecem no prontuário', function () {
    ($this->ligar)('teleconsulta');
    $p = ($this->paciente)();
    $c = ($this->marcar)($p, '2027-03-08', '08:20');
    $v = app(\Modules\Clinica\Services\TeleconsultaDaClinica::class);
    $link = $v->preparar($this->biz, (int) $this->rt->id, (int) $c->id, 'https://sala.exemplo.test/abc')['link'];
    $h = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    $ver = fn () => $this->get("/clinica/pacientes/{$p}", $h)->assertOk()->json('props.videos');
    expect($ver())->toBe([]);
    $v->entrar(basename($link), true);
    $x = $ver();
    expect($x)->toHaveCount(1)->and($x[0]['termo_versao'])->toBe(config('clinica.teleconsulta_termo.versao'))->and($x[0]['termo_aceito_em'])->toStartWith('2027-03-08 08:00')->and($x[0]['entrou_em'])->toStartWith('2027-03-08')
        ->and($x[0]['profissional'])->toBe(trim($this->rt->first_name.' '.$this->rt->last_name));
    // Gerar o link de novo troca a sala e derruba o link velho, e não apaga o termo aceito nem a entrada.
    $novo = $v->preparar($this->biz, (int) $this->rt->id, (int) $c->id, 'https://sala.exemplo.test/outra')['link'];
    expect($ver())->toBe($x)->and(fn () => $v->entrar(basename($link), true))->toThrow(DomainException::class)
        ->and($v->entrar(basename($novo), false))->toBe('https://sala.exemplo.test/outra')->and($ver())->toBe($x);
});

it('UC-CLIGES-34 · importar traz também o histórico, cifrado, só leitura e sem repetir', function () {
    $csv = "nome;celular;data do atendimento;evolução;profissional;conselho\nHist Fixture;48991112222;05/01/2025;\"Primeira linha antiga\nsegunda linha\";Dra. Antiga;CREFITO 1\nHist Fixture;48991112222;12/01/2025;Retorno antigo;Dra. Antiga;CREFITO 1\nHist Fixture;48991112222;;Sem data;;\n"; // números fictícios de teste # pii-allowlist
    $enviar = fn (bool $ok) => ($this->acao)('pacientes/importar', ['arquivo' => UploadedFile::fake()->createWithContent('h.csv', $csv), 'confirmar' => $ok]);
    $enviar(false);
    expect(DB::table('clinica_historicos')->where('business_id', $this->biz)->count())->toBe(0)->and(session('status.msg'))->toContain('1 pacientes novos')->toContain('2 atendimentos antigos');
    $enviar(true);
    $enviar(true);
    $p = (int) DB::table('contacts')->where('business_id', $this->biz)->where('name', 'Hist Fixture')->value('id');
    expect(DB::table('clinica_historicos')->where('contact_id', $p)->count())->toBe(2)->and((string) DB::table('clinica_historicos')->where('contact_id', $p)->value('texto'))->not->toContain('antig');
    $h = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    $lido = $this->get("/clinica/pacientes/{$p}", $h)->assertOk()->json('props.historico');
    expect(array_column($lido, 'data'))->toBe(['2025-01-12', '2025-01-05'])->and($lido[1]['texto'])->toBe("Primeira linha antiga\nsegunda linha")->and($lido[1]['conselho'])->toBe('CREFITO 1');
});

it('UC-CLIGES-35 · marcar sem profissional não repete a mesma consulta, e a busca acha por celular e CPF', function () {
    $p = ($this->paciente)('Busca Fixture', ['mobile' => '(48) 99123-4567', 'cpf_cnpj' => '529.982.247-25']); // número fictício de teste # pii-allowlist
    $marcar = fn () => $this->from('/clinica/gestao/dia')->post('/clinica/gestao/consultas', ['paciente_id' => $p, 'dia' => '2027-03-08', 'hora' => '15:00']);
    $marcar()->assertSessionHasNoErrors();
    $marcar()->assertSessionHasErrors();
    expect(Consulta::query()->where('business_id', $this->biz)->where('contact_id', $p)->count())->toBe(1);
    foreach (['99123-4567', '529982', 'busca f'] as $q) {
        expect(array_column($this->getJson('/clinica/gestao/pacientes.json?q='.urlencode($q))->json(), 'valor'))->toContain((string) $p);
    }
    ($this->acao)('repasses/pagar', ['user_id' => $this->rt->id, 'de' => ['x'], 'ate' => ['y']])->assertSessionHasErrors();
});

it('US-FIN-102 · conserto do filtro por loja', function (string $tipo) {
    ($this->ligar)('financeiro');
    ($this->ligar)('repasse');
    [$dela, $outro] = [($this->paciente)('Dela Fixture'), ($this->paciente)('Outro Fixture')];
    $c = ($this->marcar)($dela, '2027-03-08', '09:00', ['servico_id' => ($this->servico)(100)]);
    $k = ($this->marcar)($outro, '2027-03-08', '11:00', ['servico_id' => ($this->servico)(777)]);
    foreach ([$c, $k] as $x) {
        ($this->acao)("consultas/{$x->id}/atender")->assertSessionHasNoErrors();
    }
    DB::table('fin_titulos')->whereIn('id', [($this->titulo)((int) $c->id)->id, ($this->titulo)((int) $k->id)->id])->update(['vencimento' => '2027-03-01']);
    $dia = fn () => collect(collect(($this->props)('/clinica/gestao/dia?dia=2027-03-08')['blocos'])->firstWhere('id', 'dia')['linhas'])->mapWithKeys(fn ($l) => [$l['id'] => [$l['valor'], $l['pagamento'], $l['aviso']['texto'] ?? null, in_array('receber', $l['_acoes'], true)]])->all();
    $aberto = fn ($v) => [$v, 'a receber', 'tem conta vencida', true];
    $tudo = $dia();
    expect($tudo[$c->id])->toEqual($aberto(100))->and($tudo[$k->id])->toEqual($aberto(777));
    $abas = fn () => json_encode(($this->props)('/clinica/gestao/dia')['abas']);
    expect($abas())->toContain('Dinheiro');
    $this->get('/clinica/gestao/dinheiro')->assertOk();
    $this->get('/clinica/gestao/repasses.csv?de=2027-03-01&ate=2027-03-08')->assertOk();

    $u = F::membro($this->biz, 'responsavel_tecnico');
    $u = Tests\Support\PessoaLimitada::limitar($u, $tipo);
    DB::table('fin_titulos')->where('id', ($this->titulo)((int) $c->id)->id)->update(['created_by' => $u->id]);
    F::sair($this);
    F::como($this, $u, $this->biz);
    // A agenda é a tela de trabalho: a cobrança de cada consulta aparece e é recebida. O que o paciente deve ao todo só soma o que ela vê.
    expect($dia())->toEqual([$c->id => $aberto(100), $k->id => [777, 'a receber', null, true]])->and($abas())->not->toContain('Dinheiro');
    $this->get('/clinica/gestao/dinheiro')->assertForbidden();
    $this->get('/clinica/gestao/repasses.csv')->assertForbidden();
    ($this->acao)("consultas/{$k->id}/receber", ['valor' => 777, 'meio' => 'pix'])->assertSessionHasNoErrors();
    ($this->acao)("consultas/{$c->id}/receber", ['valor' => 100, 'meio' => 'pix'])->assertSessionHasNoErrors();
    expect((float) ($this->titulo)((int) $c->id)->valor_aberto)->toBe(0.0)->and((float) ($this->titulo)((int) $k->id)->valor_aberto)->toBe(0.0);
})->with(Tests\Support\PessoaLimitada::TIPOS);

it('US-FIN-102 · conserto do filtro por loja · convênio', function (string $tipo) {
    ($this->ligar)('convenios');
    $v = (int) DB::table('clinica_convenios')->insertGetId(['business_id' => $this->biz, 'nome' => 'Convênio Fixture', 'registro_ans' => '123456', 'codigo_prestador' => '1', 'prazo_pagamento_dias' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $c = ($this->marcar)(($this->paciente)(), '2027-03-08', '09:00', ['servico_id' => ($this->servico)(80), 'convenio_id' => $v]);
    $lote = (int) DB::table('clinica_lotes')->insertGetId(['business_id' => $this->biz, 'convenio_id' => $v, 'numero' => 1, 'valor' => 80, 'valor_pago' => 80, 'retorno_em' => now(), 'xml' => '', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('clinica_guias')->insert(['business_id' => $this->biz, 'consulta_id' => $c->id, 'convenio_id' => $v, 'numero' => 1, 'carteira' => 'x', 'valor' => 80, 'valor_pago' => 80, 'lote_id' => $lote, 'situacao' => 'paga', 'created_at' => now(), 'updated_at' => now()]);
    app(Modules\Financeiro\Contracts\CriaTituloAReceber::class)->criarAReceber(new Modules\Financeiro\Dto\NovoTituloAReceber(businessId: $this->biz, contatoId: null, valor: 80, vencimento: now(), descricao: 'Lote', origemTipo: 'clinica_lote', origemId: $lote, criadoPor: (int) $this->rt->id, metadata: []));
    $ve = fn () => Illuminate\Support\Arr::only(app(Modules\Clinica\Services\ConveniosDaClinica::class)->conciliacao($this->biz)[0], ['no_caixa', 'situacao']);
    expect($ve())->toBe(['no_caixa' => 0.0, 'situacao' => 'liberado, falta cair']);
    $u = Tests\Support\PessoaLimitada::limitar(F::membro($this->biz, 'responsavel_tecnico'), $tipo);
    F::sair($this);
    F::como($this, $u, $this->biz);
    expect($ve())->toBe(['no_caixa' => null, 'situacao' => 'liberado, falta cair']);
    ($this->acao)("convenios/lotes/{$lote}/receber")->assertSessionHasNoErrors();
    expect($ve())->toBe(['no_caixa' => null, 'situacao' => 'conciliado'])->and((float) DB::table('fin_titulos')->where('origem_chave', 'like', "clinica_lote:{$lote}%")->value('valor_aberto'))->toBe(0.0);
})->with(Tests\Support\PessoaLimitada::TIPOS);
