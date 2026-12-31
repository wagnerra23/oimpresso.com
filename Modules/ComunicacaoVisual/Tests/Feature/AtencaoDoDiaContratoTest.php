<?php
// @covers-us US-COMVIS-076
// @covers-us US-COMVIS-077
// @covers-us US-COMVIS-079

declare(strict_types=1);

use App\Contracts\Motor\RuaNaConversa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request as Pedido;
use Modules\ComunicacaoVisual\Notifications\AtencaoDoDiaNotification;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Modules\Jana\Ai\Tools\Rua\RuaNaConversaTool;

/**
 * O resumo da manhã, a instalação ameaçada, o que vence, o terceiro atrasado, o lembrete da véspera, a sugestão de dia e
 * equipe, a obra com várias equipes, a frota e as perguntas em português. Nada disso usa IA paga nem manda mensagem.
 * O terceiro e o serviço a mais só entram com a função deles ligada na empresa: desligada, o aviso some e o registro fica.
 * Contrato: `Atencao.casos.md` UC-CVATE-01..11 e 13..17. Hoje é terça, 20/10/2026. Tenant 98 contra 99 (ADR 0358).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_campanhas', ['atencao_do_dia', 'equipe_de_rua']);
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    $this->tela = fn () => $this->como($this->user, 'GET', 'atencao')->assertOk()->viewData('page')['props'];
    $this->titulos = fn (string $tipo) => array_values(array_map(fn ($a) => $a['titulo'], array_filter(($this->tela)()['avisos'], fn ($a) => $a['tipo'] === $tipo)));
    $this->terceiro = fn (int $os, array $x = []) => $this->por('comvis_terceiros', $x + ['os_id' => $os, 'tipo' => 'servico', 'descricao' => 'Letra caixa', 'custo' => 100, 'enviado_em' => '2026-10-10', 'prometido_para' => '2026-10-18', 'situacao' => 'enviado']);
    // A chave de uma função, na 98 e na vizinha: a da vizinha nunca pode contar.
    $this->chave = fn (string $recurso, bool $na98, bool $na99) => array_map(fn (int $biz, bool $ligada) => app(RecursosDaGrafica::class)->definir($biz, $recurso, $ligada, null), [$this->biz->id, $this->outra->id], [$na98, $na99]);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVATE-01 desligada não existe; ligada, a manhã traz as instalações, as pendências e os atrasos, só do que está gravado', function () {
    $vazia = ($this->tela)();
    expect([$vazia['dia'], $vazia['hoje'], $vazia['avisos'], $vazia['lembretes']])->toBe(['2026-10-20', [], [], []]);
    $os = $this->novaOs();
    $this->novaInstalacao($os, [$this->user->id]);
    $this->novaInstalacao($this->novaOs(), [$this->user->id], ['data_agendada' => '2026-10-16 09:00:00', 'data_fim' => '2026-10-16 12:00:00']);
    $semDia = $this->novaOs('instalacao', null, ['data_prazo' => '2026-10-21', 'numero' => 'T-SEMDIA']);
    $p = ($this->tela)();
    expect($p['hoje'])->toHaveCount(1)->and(array_column($p['avisos'], 'tipo'))->toBe(['instalacao_atrasada', 'sem_dia'])->and($p['avisos'][0]['titulo'])->toContain('em 16/10 às 09:00')
        ->and($p['avisos'][1]['titulo'])->toBe('A OS T-SEMDIA está pronta e sem dia de instalação, com prazo em 21/10.')->and($p['avisos'][1]['link'])->toBe("/comunicacao-visual/agenda?os={$semDia}");
    $this->desligar('atencao_do_dia');
    $this->como($this->user, 'GET', 'atencao')->assertNotFound();
    $this->ligar('atencao_do_dia');
    $this->como($this->usuarioComPermissoes(['comvis.campo'], $this->biz), 'GET', 'atencao')->assertForbidden();
});

it('UC-CVATE-02 a instalação que a produção ameaça aparece com a causa e o que fazer; com folga, não', function () {
    $this->ligar('terceiros');
    $amanha = ['data_agendada' => '2026-10-21 09:00:00', 'data_fim' => '2026-10-21 12:00:00'];
    $this->novaInstalacao($this->novaOs('producao', null, ['numero' => 'T-PROD']), [$this->user->id], $amanha);
    $this->novaInstalacao($this->novaOs('producao', null, ['numero' => 'T-FOLGA']), [$this->user->id], ['data_agendada' => '2026-10-26 09:00:00', 'data_fim' => '2026-10-26 12:00:00']);
    $this->novaInstalacao($pronta = $this->novaOs('instalacao', null, ['numero' => 'T-LASER']), [$this->user->id], ['data_agendada' => '2026-10-22 09:00:00', 'data_fim' => '2026-10-22 12:00:00']);
    $this->terceiro->__invoke($pronta, ['prometido_para' => '2026-10-23']);
    expect(($this->titulos)('instalacao_ameacada'))->toBe([
        'A instalação da OS T-PROD é amanhã às 09:00, mas a OS ainda está em produção.', 'A instalação da OS T-LASER é em 22/10 às 09:00, mas "Letra caixa" ainda está no terceiro, prometido para 23/10.']);
    DB::table('comvis_os')->where('numero', 'T-PROD')->update(['status_etapa' => 'instalacao']);
    expect(($this->titulos)('instalacao_ameacada'))->toHaveCount(1);
});

it('UC-CVATE-03 licença, treinamento, documento e contrato avisam antes de vencer, uma linha cada', function () {
    $this->ligar('pendencias', 'treinamentos', 'terceirizados', 'manutencao');
    $os = $this->novaOs('producao', null, ['numero' => 'T-LIC']);
    foreach (['Licença da prefeitura' => '2026-11-02', 'Autorização do shopping' => '2027-03-01'] as $nome => $vale) {
        $this->por('comvis_os_pendencias', ['os_id' => $os, 'tipo' => 'documento', 'descricao' => $nome, 'validade' => $vale, 'resolvida_em' => now()]);
    }
    $this->por('comvis_treinamentos', ['user_id' => $this->user->id, 'tipo' => 'altura', 'validade' => '2026-10-22']);
    app(\Modules\ComunicacaoVisual\Services\Terceirizados::class)->gravar($this->biz->id, null, ['nome' => 'Instala T', 'valor_servico' => 100, 'ativo' => true, 'documentos' => [['nome' => 'NR-35', 'validade' => '2026-10-19']]]);
    $this->por('comvis_contratos', ['contato_id' => $this->cliente(), 'nome' => 'Contrato T', 'inicio' => '2025-11-20', 'fim' => '2026-11-20', 'a_cada_meses' => 1, 'ativo' => 1]);
    $t = ($this->titulos)('vencendo');
    expect($t)->toHaveCount(4)->and($t[0])->toBe('O documento NR-35 de Instala T venceu em 19/10/2026.')->and($t[1])->toContain('trabalho em altura (NR-35)')->toContain('vence em 22/10/2026')
        ->and($t[2])->toBe('"Licença da prefeitura", da OS T-LIC, vence em 02/11/2026.')->and($t[3])->toBe('O contrato "Contrato T" vence em 20/11/2026.');
});

it('UC-CVATE-04 o terceiro que não devolveu no prazo avisa, com o texto de cobrança pronto', function () {
    $this->ligar('terceiros');
    $os = $this->novaOs('producao', null, ['numero' => 'T-TER']);
    $forn = $this->por('contacts', ['type' => 'supplier', 'name' => 'Laser T', 'mobile' => '48 91111-1111', 'created_by' => $this->user->id]);
    $this->terceiro->__invoke($os, ['fornecedor_id' => $forn]);
    $this->terceiro->__invoke($os, ['prometido_para' => '2026-10-25', 'descricao' => 'No prazo']);
    $a = array_values(array_filter(($this->tela)()['avisos'], fn ($a) => $a['tipo'] === 'terceiro_atrasado'));
    expect($a)->toHaveCount(1)->and($a[0]['titulo'])->toBe('Laser T não devolveu "Letra caixa" da OS T-TER: 2 dias de atraso.')
        ->and($a[0]['texto'])->toBe('Olá, Laser T. O serviço "Letra caixa" estava combinado para 18/10. Consegue me dizer que dia fica pronto?')->and($a[0]['telefone'])->toBe('48 91111-1111');
});

it('UC-CVATE-05 o lembrete da véspera sai com o texto pronto, e ninguém envia', function () {
    $this->ligar('visitas');
    $cli = $this->cliente();
    $os = $this->novaOs('instalacao', $cli);
    DB::table('comvis_orcamentos')->where('id', DB::table('comvis_os')->where('id', $os)->value('orcamento_id'))->update(['por_conta_cliente' => 'ponto de energia na fachada.']);
    $this->novaInstalacao($os, [$this->user->id], ['data_agendada' => '2026-10-21 09:00:00', 'data_fim' => '2026-10-21 12:00:00']);
    $this->novaInstalacao($this->novaOs('instalacao', $cli), [$this->user->id], ['data_agendada' => '2026-10-22 09:00:00', 'data_fim' => '2026-10-22 12:00:00']);
    $this->por('comvis_visitas', ['contato_id' => $cli, 'tipo' => 'fachada', 'tecnico_id' => $this->user->id, 'inicio' => '2026-10-21 14:00:00', 'fim' => '2026-10-21 15:00:00', 'endereco' => 'Rua V, 2', 'contato_local' => 'Ana', 'telefone_local' => '48 92222-2222', 'status' => 'agendada']);
    $l = ($this->tela)()['lembretes'];
    expect($l)->toHaveCount(2)->and($l[0]['texto'])->toContain("Aqui é da {$this->biz->name}. Amanhã, 21/10, entre 09:00 e 12:00, nossa equipe vai fazer a instalação em Rua T, 1")->toContain('Combinado do seu lado: ponto de energia na fachada. Se algo mudou')
        ->and($l[1]['texto'])->toStartWith('Olá, Ana.')->toContain('vamos fazer a visita para tirar as medidas em Rua V, 2. Por favor, deixe o acesso liberado.')->and($l[1]['telefone'])->toBe('48 92222-2222');
});

it('UC-CVATE-06 a sugestão de dia e equipe vem com o motivo, foge de choque e respeita terceiro, documento e treinamento', function () {
    $ze = $this->usuarioComPermissoes([], $this->biz);
    $os = $this->novaOs('instalacao');
    $this->api('POST', "os/{$os}/sugerir-agenda")->assertStatus(422)->assertJsonPath('message', 'Ainda não há instalação recente para aprender as equipes. Escolha as pessoas e o dia.');
    foreach (['2026-10-12', '2026-10-13', '2026-10-14'] as $d) {
        $this->novaInstalacao($this->novaOs('concluida'), [$ze->id], ['data_agendada' => "{$d} 09:00:00", 'data_fim' => "{$d} 11:00:00", 'status' => 'concluida']);
    }
    $this->novaInstalacao($this->novaOs(), [$ze->id], ['data_agendada' => '2026-10-21 08:00:00', 'data_fim' => '2026-10-21 10:00:00']);
    $r = $this->api('POST', "os/{$os}/sugerir-agenda")->assertOk()->json('data');
    expect($r)->toHaveCount(3)->and(substr($r[0]['inicio'], 0, 16))->toBe('2026-10-21T10:00')->and(substr($r[0]['fim'], 0, 16))->toBe('2026-10-21T12:00')->and($r[0]['equipe'][0]['id'])->toBe($ze->id)
        ->and($r[0]['motivos'][0])->toStartWith('A equipe já estará em ')->and($r[0]['motivos'])->toContain('Dentro do prazo, 30/10', 'A OS está pronta');
    $this->ligar('terceiros');
    $this->terceiro->__invoke($os, ['prometido_para' => '2026-10-23']);
    expect(substr($this->api('POST', "os/{$os}/sugerir-agenda")->json('data.0.inicio'), 0, 10))->toBe('2026-10-26');
    $this->ligar('treinamentos', 'pendencias');
    $this->api('POST', "os/{$os}/sugerir-agenda", ['exige' => ['altura']])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não tem treinamento'));
    $this->por('comvis_os_pendencias', ['os_id' => $os, 'tipo' => 'local', 'descricao' => 'Parede pintada']);
    $this->api('POST', "os/{$os}/sugerir-agenda")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Parede pintada'));
    expect(DB::table('cv_instalacoes')->where('os_id', $os)->exists())->toBeFalse();
});

it('UC-CVATE-07 o resumo entra no sino uma vez por dia, só de quem cuida das OS', function () {
    $this->novaInstalacao($this->novaOs(), [$this->user->id]);
    $campo = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    $avisos = fn () => DB::table('notifications')->where('type', AtencaoDoDiaNotification::class)->get();
    $this->artisan('comunicacao-visual:manha', ['--empresa' => $this->biz->id])->assertSuccessful();
    $this->artisan('comunicacao-visual:manha', ['--empresa' => $this->biz->id])->assertSuccessful();
    expect($avisos()->where('notifiable_id', $this->user->id))->toHaveCount(1)->and($avisos()->where('notifiable_id', $campo->id))->toHaveCount(0)
        ->and(json_decode($avisos()->firstWhere('notifiable_id', $this->user->id)->data, true)['texto'])->toBe('Comunicação visual: 1 ida da equipe hoje.');
    $this->desligar('atencao_do_dia');
    Carbon::setTestNow('2026-10-21 08:00:00');
    $this->artisan('comunicacao-visual:manha', ['--empresa' => $this->biz->id])->assertSuccessful();
    expect($avisos()->where('notifiable_id', $this->user->id))->toHaveCount(1);
});

it('UC-CVATE-08 várias equipes na mesma obra têm um responsável só, e cada uma a sua filial', function () {
    $os = $this->novaOs();
    [$a, $b] = [$this->novaInstalacao($os, [$this->user->id]), $this->novaInstalacao($os, [$this->user->id], ['data_agendada' => '2026-10-21 09:00:00', 'data_fim' => '2026-10-21 12:00:00'])];
    $filial = (int) (DB::table('business_locations')->where('business_id', $this->biz->id)->value('id') ?? $this->por('business_locations', ['name' => 'Filial T', 'country' => 'BR', 'state' => 'SC', 'city' => 'T', 'zip_code' => '1', 'invoice_scheme_id' => 1, 'invoice_layout_id' => 1]));
    $this->api('PUT', "os/{$os}/obra", ['pessoa_id' => $this->user->id])->assertOk()->assertJsonPath('idas', 2);
    $this->api('PUT', "instalacoes/{$b}/filial", ['filial_id' => $filial])->assertOk();
    $o = $this->api('GET', "os/{$os}/obra")->assertOk()->json('data');
    expect($o['responsavel']['id'])->toBe($this->user->id)->and(array_column($o['equipes'], 'filial_id'))->toBe([null, $filial]);
    $fora = $this->usuarioComPermissoes([], $this->outra);
    $this->api('PUT', "os/{$os}/obra", ['pessoa_id' => $fora->id])->assertStatus(422);
    $this->api('PUT', "instalacoes/{$a}/filial", ['filial_id' => 999999999])->assertStatus(422);
});

it('UC-CVATE-09 a frota do cliente mostra cada placa com data, situação e fotos', function () {
    $this->ligar('envelopamento');
    $cli = $this->cliente();
    $peca = fn (string $placa, array $x = []) => $this->por('comvis_pecas_do_cliente', $x + ['os_id' => $this->novaOs('producao', $cli), 'descricao' => 'Van', 'placa' => $placa]);
    $peca('AAA1A11', ['devolvida_em' => '2026-09-01 10:00:00']);
    $nova = $peca('AAA1A11', ['vistoria_em' => now(), 'devolver_em' => '2026-10-22 18:00:00']);
    $peca('BBB2B22', ['vaga_de' => '2026-10-25 08:00:00', 'vaga_ate' => '2026-10-26 18:00:00']);
    $peca('CCC3C33', ['vistoria_em' => now(), 'devolver_em' => '2026-10-19 18:00:00']);
    $this->api('POST', 'fotos', ['dono' => 'peca', 'dono_id' => $nova, 'arquivo' => $this->imagem()])->assertCreated();
    $p = $this->como($this->user, 'GET', "frota?cliente={$cli}")->assertOk()->viewData('page')['props'];
    expect($p['clientes'][0]['veiculos'])->toBe(3)->and(array_column($p['veiculos'], 'situacao'))->toBe(['na oficina', 'marcado', 'atrasado'])->and($p['veiculos'][0]['servicos'])->toBe(2)->and($p['veiculos'][0]['fotos'])->toHaveCount(1);
});

it('UC-CVATE-10 a Jana responde o que tem para instalar, o que atrasou e onde está o pedido, com a permissão da pessoa', function () {
    $cli = $this->cliente(null, 'Padaria T');
    $os = $this->novaOs('producao', $cli, ['numero' => 'T-PAD']);
    $this->novaInstalacao($os, [$this->user->id], ['data_agendada' => '2026-10-21 09:00:00', 'data_fim' => '2026-10-21 12:00:00']);
    $perguntar = fn (array $x, ?int $quem = null) => json_decode((string) (new RuaNaConversaTool($this->biz->id, $quem ?? $this->user->id))->handle(new Pedido($x)), true);
    expect($perguntar(['assunto' => 'dia', 'dia' => '2026-10-21']))->toMatchArray(['ok' => true, 'dia' => '21/10/2026', 'quantos' => 1])->and($perguntar(['assunto' => 'atencao'])['avisos'][0]['urgente'])->toBeTrue();
    $r = $perguntar(['assunto' => 'pedido', 'busca' => 'padaria']);
    expect($r['pedidos'][0]['os'])->toBe('T-PAD')->and($r['pedidos'][0]['texto_para_o_cliente'])->toEndWith('Seu pedido T-PAD está em produção. A instalação está marcada para 21/10 às 09:00.')
        ->and($perguntar(['assunto' => 'pedido', 'busca' => '%']))->toMatchArray(['ok' => false])->and($perguntar(['assunto' => 'pedido', 'busca' => 'inexistente zz'])['quantos'])->toBe(0);
    $semVer = $this->usuarioComPermissoes(['comvis.campo'], $this->biz);
    expect($perguntar(['assunto' => 'atencao'], $semVer->id)['ok'])->toBeFalse()->and(app(RuaNaConversa::class)->disponivelPara($this->biz->id, $semVer->id))->toBeFalse();
});

it('UC-CVATE-11 Tier 0: nada da vizinha aparece, nem na tela, nem na sugestão, nem na conversa', function () {
    $this->ligar('terceiros'); // ligada aqui, para o terceiro da vizinha ter por onde aparecer se o filtro falhasse
    $delas = $this->novaOs('producao', null, ['numero' => 'V-1'], $this->outra->id);
    $this->por('cv_instalacoes', ['business_id' => $this->outra->id, 'os_id' => $delas, 'equipe_user_ids_json' => '[]', 'data_agendada' => '2026-10-20 09:00:00', 'data_fim' => '2026-10-20 12:00:00', 'status' => 'agendada']);
    $this->terceiro->__invoke($delas, ['business_id' => $this->outra->id]);
    $p = ($this->tela)();
    expect([$p['hoje'], $p['avisos'], $p['lembretes']])->toBe([[], [], []]);
    $this->api('POST', "os/{$delas}/sugerir-agenda")->assertNotFound();
    expect(app(RuaNaConversa::class)->pedido($this->biz->id, $this->user->id, 'V-1')['quantos'])->toBe(0);
});

it('UC-CVATE-13 a instalação que ficou pela metade diz o que falta, não que não foi concluída', function () {
    $this->ligar('mudar_instalacao');
    $i = $this->novaInstalacao($this->novaOs('instalacao', null, ['numero' => 'T-MEIA']), [$this->user->id], ['data_agendada' => '2026-10-20 07:00:00', 'data_fim' => '2026-10-20 07:30:00']);
    $this->api('POST', "instalacoes/{$i}/nao-deu", ['instalou_parte' => true, 'motivo' => 'letras do lado direito.', 'responsavel' => 'grafica'])->assertOk();
    expect(($this->titulos)('instalacao_atrasada'))->toBe(['A instalação da OS T-MEIA foi feita em parte. Falta: letras do lado direito.']);
});

it('UC-CVATE-14 o terceiro atrasado só avisa com a função Serviço de terceiro ligada; desligada some, e ligada de novo o mesmo registro volta a avisar', function () {
    $os = $this->novaOs('producao', null, ['numero' => 'T-FORA']);
    // Ligada na 98 e desligada na vizinha: o aviso de sempre, na tela e no sino.
    ($this->chave)('terceiros', true, false);
    $t = $this->api('POST', "os/{$os}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'enviado_em' => '2026-10-10', 'prometido_para' => '2026-10-18'])->assertCreated()->json('id');
    $aviso = ['O terceiro não devolveu "Corte a laser" da OS T-FORA: 2 dias de atraso.'];
    expect(($this->titulos)('terceiro_atrasado'))->toBe($aviso)->and(app(AtencaoDoDia::class)->frase($this->biz->id))->toBe('Comunicação visual: 1 aviso urgente.');
    // Desligada na 98, some da tela e do sino, mesmo com a vizinha ligada. A baixa não existe mais, e o registro fica como estava.
    ($this->chave)('terceiros', false, true);
    expect(($this->titulos)('terceiro_atrasado'))->toBe([])->and(app(AtencaoDoDia::class)->frase($this->biz->id))->toBeNull();
    $this->api('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertNotFound();
    expect(DB::table('comvis_terceiros')->where('id', $t)->value('situacao'))->toBe('enviado');
    // Ligada de novo, o mesmo registro volta a avisar; a baixa pela rota tira o aviso.
    ($this->chave)('terceiros', true, true);
    expect(($this->titulos)('terceiro_atrasado'))->toBe($aviso);
    $this->api('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertOk()->assertJsonPath('situacao', 'recebido');
    expect(($this->titulos)('terceiro_atrasado'))->toBe([]);
});

it('UC-CVATE-15 a instalação só fica ameaçada pelo terceiro com a função Serviço de terceiro ligada; a ameaça da produção não muda', function () {
    $dia = fn (string $d) => ['data_agendada' => "{$d} 09:00:00", 'data_fim' => "{$d} 12:00:00"];
    $this->novaInstalacao($this->novaOs('producao', null, ['numero' => 'T-PROD']), [$this->user->id], $dia('2026-10-21'));
    $this->novaInstalacao($os = $this->novaOs('instalacao', null, ['numero' => 'T-LASER']), [$this->user->id], $dia('2026-10-22'));
    ($this->chave)('terceiros', true, false);
    $t = $this->api('POST', "os/{$os}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'prometido_para' => '2026-10-23'])->assertCreated()->json('id');
    $producao = 'A instalação da OS T-PROD é amanhã às 09:00, mas a OS ainda está em produção.';
    $terceiro = 'A instalação da OS T-LASER é em 22/10 às 09:00, mas "Corte a laser" ainda está no terceiro, prometido para 23/10.';
    expect(($this->titulos)('instalacao_ameacada'))->toBe([$producao, $terceiro]);
    // Desligada na 98, o terceiro deixa de ameaçar, mesmo com a vizinha ligada; a produção continua ameaçando.
    ($this->chave)('terceiros', false, true);
    expect(($this->titulos)('instalacao_ameacada'))->toBe([$producao])->and(DB::table('comvis_terceiros')->where('id', $t)->value('situacao'))->toBe('enviado');
    // Ligada de novo, o mesmo registro volta a ameaçar; recebido pela rota, deixa de ameaçar.
    ($this->chave)('terceiros', true, true);
    expect(($this->titulos)('instalacao_ameacada'))->toBe([$producao, $terceiro]);
    $this->api('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertOk();
    expect(($this->titulos)('instalacao_ameacada'))->toBe([$producao]);
});

it('UC-CVATE-16 o serviço a mais sem resposta só avisa com a função Serviço a mais no local ligada; desligada some, e ligada de novo o mesmo pedido volta a avisar', function () {
    $inst = $this->novaInstalacao($this->novaOs('instalacao', null, ['numero' => 'T-MAIS']), [$this->user->id]);
    $avisos = fn () => array_values(array_map(fn ($a) => [$a['titulo'], $a['acao'], $a['link']], array_filter(($this->tela)()['avisos'], fn ($a) => $a['tipo'] === 'extra_esperando')));
    // Ligada na 98 (com a Equipe de rua, que já estava) e desligada na vizinha: o aviso de sempre.
    ($this->chave)('extras_no_local', true, false);
    $e = $this->api('POST', "instalacoes/{$inst}/extras", ['descricao' => 'Trocar disjuntor', 'valor' => 120])->assertCreated()->json('id');
    $aviso = [['O cliente ainda não respondeu ao serviço a mais "Trocar disjuntor", da OS T-MAIS.', 'Lembre o cliente de abrir o link.', "/comunicacao-visual/instalacoes/{$inst}"]];
    expect($avisos())->toBe($aviso);
    // Desligada na 98, some, mesmo com a vizinha ligada. Pedir outro link e cancelar não existem mais, e o pedido fica esperando.
    ($this->chave)('extras_no_local', false, true);
    expect($avisos())->toBe([]);
    $this->api('POST', "extras/{$e}/link")->assertNotFound();
    $this->api('POST', "extras/{$e}/cancelar")->assertNotFound();
    expect(DB::table('comvis_extras')->where('id', $e)->value('situacao'))->toBe('esperando');
    // Ligada de novo, o mesmo pedido volta a avisar; cancelado pela rota, o aviso sai.
    ($this->chave)('extras_no_local', true, true);
    expect($avisos())->toBe($aviso);
    $this->api('POST', "extras/{$e}/cancelar")->assertOk()->assertJsonPath('situacao', 'cancelado');
    expect($avisos())->toBe([]);
});

it('UC-CVATE-17 a sugestão de dia só espera o terceiro com a função Serviço de terceiro ligada', function () {
    $ze = $this->usuarioComPermissoes([], $this->biz);
    foreach (['2026-10-12', '2026-10-13', '2026-10-14'] as $d) {
        $this->novaInstalacao($this->novaOs('concluida'), [$ze->id], ['data_agendada' => "{$d} 09:00:00", 'data_fim' => "{$d} 11:00:00", 'status' => 'concluida']);
    }
    $os = $this->novaOs('instalacao', null, ['numero' => 'T-SUG']);
    $primeira = fn () => $this->api('POST', "os/{$os}/sugerir-agenda")->assertOk()->json('data.0');
    $espera = 'Depois do dia em que o terceiro prometeu devolver, 23/10';
    ($this->chave)('terceiros', true, false);
    $t = $this->api('POST', "os/{$os}/terceiros", ['tipo' => 'servico', 'descricao' => 'Corte a laser', 'prometido_para' => '2026-10-23'])->assertCreated()->json('id');
    expect(substr($primeira()['inicio'], 0, 10))->toBe('2026-10-26')->and($primeira()['motivos'])->toContain($espera);
    // Desligada na 98, a sugestão volta a começar amanhã e não fala do terceiro, mesmo com a vizinha ligada.
    ($this->chave)('terceiros', false, true);
    expect(substr($primeira()['inicio'], 0, 10))->toBe('2026-10-21')->and($primeira()['motivos'])->not->toContain($espera);
    // Ligada de novo, o mesmo registro volta a segurar o dia; recebido pela rota, solta.
    ($this->chave)('terceiros', true, true);
    expect(substr($primeira()['inicio'], 0, 10))->toBe('2026-10-26');
    $this->api('POST', "terceiros/{$t}/volta", ['situacao' => 'recebido'])->assertOk();
    expect(substr($primeira()['inicio'], 0, 10))->toBe('2026-10-21');
});
