<?php

declare(strict_types=1);

// @covers-us US-USER-004
// @covers-us US-USER-013

use App\Scopes\NotasDaLoja;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SeloDaAuditoria;
use App\Services\Acesso\TestemunhoDoSelo;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Services\AgendaInstalacao;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\EquipeDeRua;
use Modules\ComunicacaoVisual\Services\FilaDaProducao;
use Modules\ComunicacaoVisual\Services\LucroDaGrafica;
use Modules\ComunicacaoVisual\Services\NumerosDaProducao;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\Fiscal\Services\FiscalPacote;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\Producao\Services\AlocacaoDaEtapa;
use Modules\Producao\Services\QuadroDaProducao;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\TokenPassport;

/**
 * A loja da pessoa na gráfica, na nota recebida e na lista de notas da API (`conferir_loja`), a numeração que não depende de
 * quem está na tela e o selo que entra na lista na noite seguinte. Empresa 98.
 */
uses(DatabaseTransactions::class);

const LGN_AVISO = 'Este lançamento é de uma loja que você não acessa.';

beforeEach(function () {
    Cache::flush();
    $this->seededTenant();
    $this->withoutVite();
    DB::table('business')->where('id', 98)->update(['is_active' => 1]);
    $loja = function (): int {
        $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => 98, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
        $modelo = DB::table('invoice_layouts')->insertGetId(['business_id' => 98, 'name' => 'Lay '.uniqid()]);
        $id = (int) DB::table('business_locations')->insertGetId(['business_id' => 98, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Tubarão',
            'zip_code' => '88700000', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $modelo, 'is_active' => 1]);
        Permission::findOrCreate('location.'.$id, 'web');

        return $id;
    };
    [$this->minha, $this->outra] = [$loja(), $loja()];
    $permissoes = ['comvis.os.view', 'comvis.os.update_status', 'comvis.orcamento.create', 'comvis.apontamento.create', 'producao.view', 'producao.access', 'producao.etapa.mover', 'expense.add', 'fiscal.nfe.view', 'nfe.manifestacao.manage', 'nfe.manifestacao.view'];
    foreach ($permissoes as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'email' => 'lgn'.uniqid().'@exemplo.test', 'username' => 'lgn'.uniqid()]);
    $u->assignRole(Role::create(['name' => 'Lgn'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions($permissoes));
    $u->givePermissionTo('location.'.$this->minha);
    $this->quem = User::findOrFail($u->id);
    $this->ligar = fn () => app(RegrasDaEmpresa::class)->salvar(98, ['conferir_loja' => true]);
    $this->entrar = function () {
        app()->forgetScopedInstances();
        $this->actingAs($this->quem);
        session(['user.business_id' => 98, 'user.id' => $this->quem->id, 'user' => ['id' => $this->quem->id, 'business_id' => 98], 'business.id' => 98]);
    };
    // Uma ordem concluída no mês, com o orçamento dela e uma parte de cada tipo.
    $this->ordem = function (int $loja): array {
        $base = ['business_id' => 98, 'created_at' => now(), 'updated_at' => now()];
        $orc = DB::table('comvis_orcamentos')->insertGetId($base + ['numero' => 'Q'.uniqid(), 'data_emissao' => now(), 'status' => 'aprovado', 'total' => 100]);
        $os = DB::table('comvis_os')->insertGetId($base + ['numero' => 'O'.uniqid(), 'orcamento_id' => $orc, 'producao_location_id' => $loja, 'status_etapa' => 'concluida', 'valor_total' => 100,
            'data_prazo' => now()->toDateString(), 'data_conclusao' => now()->toDateString()]);

        $programa = DB::table('pcp_programacoes')->insertGetId($base + ['os_tipo' => 'comvis_os', 'os_id' => $os, 'inicio_previsto' => now(), 'fim_previsto' => now(), 'created_by' => $this->quem->id]);

        return ['os' => $os, 'orcamento' => $orc,
            'peca' => DB::table('comvis_os_itens')->insertGetId($base + ['os_id' => $os, 'descricao' => 'Banner', 'area_m2' => 5, 'ordem' => 1]),
            'entrega' => DB::table('comvis_entregas')->insertGetId($base + ['os_id' => $os]),
            'laudo' => DB::table('comvis_laudos')->insertGetId($base + ['os_id' => $os, 'aprovado' => 1, 'responsavel' => 'Pessoa', 'verificacoes_json' => '[]']),
            'instalacao' => DB::table('cv_instalacoes')->insertGetId($base + ['os_id' => $os, 'data_agendada' => now()->startOfDay()->addHours(9), 'data_fim' => now()->startOfDay()->addHours(10), 'status' => 'agendada']),
            'apontamento' => DB::table('comvis_apontamentos')->insertGetId($base + ['os_id' => $os, 'operador_id' => $this->quem->id, 'maquina' => 'Plotter '.$loja, 'iniciado_em' => now()->startOfMonth(),
                'finalizado_em' => now()->startOfMonth()->addHour(), 'duracao_segundos' => 3600, 'm2_produzido' => 2]),
            'romaneio' => DB::table('pcp_romaneios')->insertGetId($base + ['os_tipo' => 'comvis_os', 'os_id' => $os, 'versao' => 1, 'programacao_id' => $programa, 'numero' => 'R'.uniqid(), 'gerado_em' => now()])];
    };
    $this->nota = fn (int $loja, int $numero, array $x = []) => (int) DB::table('nfe_emissoes')->insertGetId($x + ['business_id' => 98, 'location_id' => $loja, 'modelo' => '55', 'serie' => '77', 'numero' => $numero,
        'valor_total' => 10, 'status' => 'autorizada', 'created_at' => now(), 'updated_at' => now()]);
});

it('UC-SEGU-34 na gráfica, o que é parte da ordem segue a loja dela pelo número', function () {
    [$aqui, $la] = [($this->ordem)($this->minha), ($this->ordem)($this->outra)];
    $avulso = DB::table('comvis_orcamentos')->insertGetId(['business_id' => 98, 'numero' => 'Q'.uniqid(), 'data_emissao' => now(), 'status' => 'enviado', 'total' => 5]);
    $rotas = fn (array $o) => [['GET', "/comunicacao-visual/api/orcamentos/{$o['orcamento']}"], ['GET', "/comunicacao-visual/orcamentos/{$o['orcamento']}/pdf"], ['PUT', "/comunicacao-visual/api/orcamentos/{$o['orcamento']}"],
        ['GET', "/comunicacao-visual/api/laudos/{$o['laudo']}/pdf"], ['POST', "/comunicacao-visual/api/entregas/{$o['entrega']}/faturar"], ['GET', "/comunicacao-visual/api/entregas/{$o['entrega']}/etiquetas"],
        ['GET', "/producao/romaneios/{$o['romaneio']}"], ['GET', "/comunicacao-visual/instalacoes/{$o['instalacao']}"], ['POST', "/comunicacao-visual/api/instalacoes/{$o['instalacao']}/cancelar"],
        ['PUT', "/comunicacao-visual/api/pecas/{$o['peca']}/prazo"], ['POST', "/comunicacao-visual/api/apontamentos/{$o['apontamento']}/cancelar"]];
    $barra = fn (array $r) => str_contains((string) $this->json($r[0], $r[1])->getContent(), json_encode(LGN_AVISO));

    ($this->entrar)();
    foreach ($rotas($la) as $r) {
        expect($barra($r))->toBeFalse('desligada: '.implode(' ', $r));
    }
    ($this->ligar)();
    ($this->entrar)();
    foreach ($rotas($la) as $r) {
        expect($barra($r))->toBeTrue('a outra: '.implode(' ', $r));
    }
    foreach ([...$rotas($aqui), ['GET', "/comunicacao-visual/api/orcamentos/{$avulso}"]] as $r) {
        expect($barra($r))->toBeFalse('a minha: '.implode(' ', $r));
    }
});

it('UC-SEGU-34 as listas e os números da gráfica contam só as ordens da loja', function () {
    DB::table('comvis_os')->where('business_id', 98)->update(['deleted_at' => now()]);
    DB::table('comvis_apontamentos')->where('business_id', 98)->delete();
    [$aqui, $la] = [($this->ordem)($this->minha), ($this->ordem)($this->outra)];
    foreach ([$this->minha, $this->outra] as $loja) {
        DB::table('comvis_os')->where('id', ($this->ordem)($loja)['os'])->update(['status_etapa' => 'producao', 'numero' => 'FILA'.$loja, 'data_conclusao' => null]);
    }
    ($this->entrar)();
    $ler = fn () => [
        'lucro' => array_sum(array_intersect_key(app(LucroDaGrafica::class)->doMes(98, now()), ['os' => 1, 'sem_custo' => 1])), 'no prazo' => app(NumerosDaProducao::class)->doMes(98, now(), false)['pontualidade']['no_prazo'],
        'maquinas' => array_column(app(NumerosDaProducao::class)->doMes(98, now(), false)['maquinas'], 'nome'),
        'fila' => count(app(FilaDaProducao::class)->montar(98, null)), 'agenda' => app(AgendaInstalacao::class)->listar(98, now()->startOfDay(), now()->endOfDay())->count(),
        'orcamentos' => array_values(array_intersect(array_column(OrcamentoController::recentes(98, 500), 'id'), [$aqui['orcamento'], $la['orcamento']])),
    ];

    $antes = $ler();
    expect($antes['lucro'])->toBe(2)->and($antes['no prazo'])->toBe(2)->and($antes['maquinas'])->toHaveCount(2)->and($antes['fila'])->toBe(2)->and($antes['agenda'])->toBe(4)->and($antes['orcamentos'])->toHaveCount(2);

    request()->attributes->set(NotasDaLoja::PEDIDO, [$this->minha]);
    expect($ler())->toBe(['lucro' => 1, 'no prazo' => 1, 'maquinas' => ['Plotter '.$this->minha], 'fila' => 1, 'agenda' => 2, 'orcamentos' => [$aqui['orcamento']]]);
});

it('UC-SEGU-34 a lista de ordens e a de apontamentos, pela tela', function () {
    [$aqui, $la] = [($this->ordem)($this->minha), ($this->ordem)($this->outra)];
    app(RecursosDaGrafica::class);
    $numero = fn (array $o) => (string) DB::table('comvis_os')->where('id', $o['os'])->value('numero');
    $ler = function () use ($aqui, $la, $numero): array {
        ($this->entrar)();
        $r = $this->get('/comunicacao-visual/ordens?todas=1', ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'ComunicacaoVisual/Ordens', 'X-Inertia-Partial-Data' => 'ordens,contagem',
            'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
        $a = $this->getJson('/comunicacao-visual/api/apontamentos?data_inicio='.now()->startOfMonth()->toDateString());

        return [$r->getStatusCode(), str_contains($r->getContent(), $numero($aqui)), str_contains($r->getContent(), $numero($la)), $a->getStatusCode(), collect($a->json('data'))->pluck('os_id')->contains($aqui['os']), collect($a->json('data'))->pluck('os_id')->contains($la['os'])];
    };
    $antes = $ler();
    if ($antes[0] !== 200 || $antes[3] !== 200) {
        $this->markTestSkipped('A gráfica não está no pacote da empresa de teste: '.json_encode($antes));
    }
    expect($antes)->toBe([200, true, true, 200, true, true]);
    ($this->ligar)();
    expect($ler())->toBe([200, true, false, 200, true, false]);
});

it('UC-SEGU-34 na gráfica e na produção, o que depende de uma ordem segue a loja dela, no endereço e no corpo', function () {
    $base = ['business_id' => 98, 'created_at' => now(), 'updated_at' => now()];
    $posto = DB::table('pcp_postos')->insertGetId($base + ['nome' => 'Posto '.uniqid()]);
    $montar = function (int $loja) use ($base, $posto): array {
        $o = ($this->ordem)($loja);
        $producao = DB::table('transactions')->insertGetId($base + ['location_id' => $loja, 'type' => 'production_purchase', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 1,
            'total_before_tax' => 1, 'essentials_duration' => 0, 'created_by' => $this->quem->id]);
        $fabrica = DB::table('pcp_ordens')->insertGetId($base + ['product_id' => 1, 'quantidade' => 1, 'transaction_id' => $producao]);
        $etapa = (int) DB::table('pcp_programacoes')->where('os_tipo', 'comvis_os')->where('os_id', $o['os'])->value('id');

        return $o + ['etapa' => $etapa,
            'fabrica' => DB::table('pcp_programacoes')->insertGetId($base + ['os_tipo' => 'pcp_ordem', 'os_id' => $fabrica, 'inicio_previsto' => now(), 'fim_previsto' => now(), 'created_by' => $this->quem->id]),
            'inicio' => DB::table('pcp_apontamentos')->insertGetId(['business_id' => 98, 'os_tipo' => 'comvis_os', 'os_id' => $o['os'], 'programacao_id' => $etapa, 'posto_id' => $posto, 'tipo' => 'inicio', 'momento' => now(), 'custo_hora' => 0,
                'tipo_custo' => 'pessoa', 'iniciado_por' => $this->quem->id, 'chave_idempotencia' => uniqid()]),
            'visita' => DB::table('comvis_visitas')->insertGetId($base + ['orcamento_id' => $o['orcamento'], 'tipo' => 'fachada', 'inicio' => now(), 'fim' => now()->addHour(), 'tecnico_id' => $this->quem->id]),
            'chamado' => DB::table('comvis_chamados')->insertGetId($base + ['os_id' => $o['os'], 'descricao' => 'Caiu', 'origem' => 'telefone']),
            'veiculo' => DB::table('comvis_pecas_do_cliente')->insertGetId($base + ['os_id' => $o['os'], 'descricao' => 'Van', 'estado' => 'bom', 'conferido_com' => 'Pessoa', 'placa' => 'AAA0A00'])];
    };
    [$aqui, $la] = [$montar($this->minha), $montar($this->outra)];
    $servico = '/comunicacao-visual/api/terceirizados/servicos/';
    $rotas = fn (array $o) => [['POST', $servico.$o['instalacao'].'/link'], ['POST', $servico.$o['instalacao'].'/desmarcar'], ['POST', $servico.$o['instalacao'].'/remarcar'], ['POST', $servico.$o['instalacao'].'/pago'], ['POST', $servico.$o['instalacao'].'/financeiro'],
        ['POST', '/comunicacao-visual/api/terceirizados/1/escalar', ['os_id' => $o['os']]], ['POST', '/comunicacao-visual/api/apontamentos/iniciar', ['os_id' => $o['os'], 'maquina' => 'Plotter']],
        ['POST', "/comunicacao-visual/api/visitas/{$o['visita']}/cancelar"], ['POST', "/comunicacao-visual/api/chamados/{$o['chamado']}/fechar"], ['POST', "/comunicacao-visual/api/veiculos/{$o['veiculo']}/devolver"],
        ['PUT', "/producao/etapas/{$o['etapa']}/alocacao"], ['PUT', "/producao/etapas/{$o['fabrica']}/alocacao"], ['POST', "/producao/apontamento/{$o['inicio']}/concluir"],
        ['POST', '/producao/apontamento/iniciar', ['programacao_id' => $o['etapa']]]];
    $barra = fn (array $r) => str_contains((string) $this->json($r[0], $r[1], $r[2] ?? [])->getContent(), json_encode(LGN_AVISO));

    ($this->ligar)();
    ($this->entrar)();
    foreach ($rotas($la) as $r) {
        expect($barra($r))->toBeTrue('a outra: '.implode(' ', array_slice($r, 0, 2)));
    }
    foreach ($rotas($aqui) as $r) {
        expect($barra($r))->toBeFalse('a minha: '.implode(' ', array_slice($r, 0, 2)));
    }

    // No aplicativo de quem produz, com token.
    $app = fn (string $m, string $rota, array $corpo = []) => TokenPassport::json($this, TokenPassport::emitir($this->quem), $m, '/api/app/producao/'.$rota, $corpo);
    foreach ([['apontamentos/iniciar', fn ($o) => ['programacao_id' => $o['etapa']]], ['apontamentos/material', fn ($o) => ['programacao_id' => $o['fabrica']]], [fn ($o) => "apontamentos/{$o['inicio']}/pausar", fn () => []]] as [$rota, $corpo]) {
        $chamar = fn (array $o) => str_contains((string) $app('POST', is_string($rota) ? $rota : $rota($o), $corpo($o))->getContent(), json_encode(LGN_AVISO));
        expect([$chamar($la), $chamar($aqui)])->toBe([true, false]);
    }
    expect($app('GET', 'etiqueta/'.$la['os'])->assertNotFound()->json('erro'))->toBe('nao_encontrado')->and($app('GET', 'etiqueta/'.$aqui['os'])->assertOk()->json('pedido.id'))->toBe($aqui['os']);

    // Quadro e fila do posto.
    DB::table('pcp_programacoes')->whereIn('id', [$aqui['etapa'], $la['etapa'], $aqui['fabrica'], $la['fabrica']])->update(['posto_id' => $posto]);
    $ler = fn () => [count(app(QuadroDaProducao::class)->cartoes(98, now())), count(app(AlocacaoDaEtapa::class)->fila(98, $posto))];
    ($this->entrar)();
    request()->attributes->remove(NotasDaLoja::PEDIDO); // ficou do último pedido do aplicativo
    [$todos, $naFila] = $ler();
    request()->attributes->set(NotasDaLoja::PEDIDO, [$this->minha]);
    expect($naFila)->toBe(4)->and($ler())->toBe([$todos - 2, 2]);
});

it('UC-SEGU-34 na gráfica, o item do orçamento, a placa, o envio refeito e a foto seguem a loja da ordem', function () {
    $base = ['business_id' => 98, 'created_at' => now(), 'updated_at' => now()];
    $montar = function (int $loja) use ($base): array {
        $o = ($this->ordem)($loja);
        $chamado = DB::table('comvis_chamados')->insertGetId($base + ['os_id' => $o['os'], 'descricao' => 'Caiu', 'origem' => 'telefone']);

        return $o + ['chamado' => $chamado, 'ponto' => DB::table('comvis_pontos')->insertGetId($base + ['os_id' => $o['os'], 'descricao' => 'Placa', 'codigo_qr' => uniqid('p')]),
            'item' => DB::table('comvis_orcamento_itens')->insertGetId($base + ['orcamento_id' => $o['orcamento'], 'descricao' => 'Banner']),
            'terceiro' => DB::table('comvis_terceiros')->insertGetId($base + ['os_id' => $o['os'], 'descricao' => 'Corte']),
            'foto' => DB::table('comvis_fotos')->insertGetId($base + ['dono' => 'chamado', 'dono_id' => $chamado])];
    };
    [$aqui, $la] = [$montar($this->minha), $montar($this->outra)];
    $rotas = fn (array $o) => [['POST', 'apontamentos/iniciar', ['os_id' => $o['os'], 'os_tipo' => 'pcp_ordem', 'maquina' => 'Plotter']], ['POST', 'apontamentos/iniciar', ['os_id' => $aqui['os'], 'orcamento_item_id' => $o['item'], 'maquina' => 'Plotter']],
        ['POST', 'chamados', ['ponto_id' => $o['ponto'], 'descricao' => '']], ['POST', "os/{$aqui['os']}/terceiros", ['refaz_id' => $o['terceiro']]], ['POST', 'fotos', ['dono' => 'chamado', 'dono_id' => $o['chamado']]],
        ['GET', 'fotos/'.$o['foto']], ['PUT', 'fotos/'.$o['foto']]];
    $barra = fn (array $r) => str_contains((string) $this->json($r[0], '/comunicacao-visual/api/'.$r[1], $r[2] ?? [])->getContent(), json_encode(LGN_AVISO));

    ($this->ligar)();
    ($this->entrar)();
    foreach ([[$la, true], [$aqui, false]] as [$de, $fecha]) {
        foreach ($rotas($de) as $i => $r) {
            expect($barra($r))->toBe($fecha, ($fecha ? 'a outra ' : 'a minha ').$i.' '.$r[1]);
        }
    }

    // Na linha de produção, o tipo só vale onde o pedido o usa; tipo que não se reconhece confere nos dois.
    $linha = fn (string $rota, array $corpo) => str_contains((string) $this->postJson('/producao/'.$rota, $corpo)->getContent(), json_encode(LGN_AVISO));
    expect($linha('aproveitamento/simular', ['os_ids' => [$la['os']], 'os_tipo' => 'pcp_ordem']))->toBeTrue()
        ->and($linha('apontamento/qr', ['os_id' => $la['os'], 'os_tipo' => 'COMVIS_OS']))->toBeTrue()
        ->and($linha('apontamento/qr', ['os_id' => $aqui['os'], 'os_tipo' => 'comvis_os']))->toBeFalse();
});

it('UC-SEGU-34 o dia da equipe, a atenção do dia e o saldo a cobrar falam só das ordens da loja', function () {
    $recursos = app(RecursosDaGrafica::class);
    foreach (['equipe_de_rua', 'atencao_do_dia', 'saldo_da_os', 'manutencao'] as $r) {
        $recursos->definir(98, $r, true, null);
    }
    $numeros = [];
    foreach ([$this->minha, $this->outra] as $loja) {
        $o = ($this->ordem)($loja);
        $numeros[] = $numero = 'DIA'.$loja;
        DB::table('comvis_os')->where('id', $o['os'])->update(['numero' => $numero, 'status_etapa' => 'instalacao', 'data_conclusao' => null]);
        DB::table('cv_instalacoes')->where('id', $o['instalacao'])->update(['data_agendada' => now()->subDays(2), 'data_fim' => now()->subDays(2)->addHour()]);
        DB::table('cv_instalacoes')->insert(['business_id' => 98, 'os_id' => $o['os'], 'ida' => 'instalacao', 'data_agendada' => now()->startOfDay()->addHours(9), 'data_fim' => now()->startOfDay()->addHours(10), 'status' => 'agendada', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('comvis_ocorrencias')->insert(['business_id' => 98, 'os_id' => $o['os'], 'instalacao_id' => $o['instalacao'], 'tipo' => 'dano', 'descricao' => 'Risco '.$numero, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('comvis_chamados')->insert(['business_id' => 98, 'os_id' => $o['os'], 'descricao' => 'Chamado '.$numero, 'origem' => 'telefone', 'prazo_em' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
    }
    ($this->entrar)();
    $ler = fn () => array_map(fn (string $t) => [substr_count($t, $numeros[0]) > 0, substr_count($t, $numeros[1]) > 0], ['dia' => json_encode(app(EquipeDeRua::class)->dia(98, null, now())), 'atenção' => json_encode(app(AtencaoDoDia::class)->montar(98)['avisos'])]);

    expect($ler())->toBe(['dia' => [true, true], 'atenção' => [true, true]]);
    request()->attributes->set(NotasDaLoja::PEDIDO, [$this->minha]);
    expect($ler())->toBe(['dia' => [true, false], 'atenção' => [true, false]]);
});

it('UC-SEGU-34 a nota recebida em lote e a lista de notas da API seguem a loja', function () {
    $compra = fn (int $loja) => (int) DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $loja, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due', 'transaction_date' => now(),
        'final_total' => 1, 'total_before_tax' => 1, 'created_by' => $this->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $recebida = fn (int $loja) => (int) DB::table('nfe_dfe_recebidos')->insertGetId(['business_id' => 98, 'chave_44' => str_pad((string) random_int(1, PHP_INT_MAX), 44, '0', STR_PAD_LEFT), 'cnpj_emitente' => '11222333000181',
        'data_emissao' => now(), 'transaction_id' => $compra($loja), 'created_at' => now(), 'updated_at' => now()]);
    [$aqui, $la] = [$recebida($this->minha), $recebida($this->outra)];
    [$minhaNota, $outraNota] = [($this->nota)($this->minha, 11), ($this->nota)($this->outra, 25)];
    ($this->ligar)();
    ($this->entrar)();
    foreach ([[$la], [$aqui, $la]] as $ids) {
        expect($this->postJson('/nfe-brasil/manifestacao/bulk/confirmar', ['ids' => $ids])->assertForbidden()->json('message'))->toBe(LGN_AVISO);
    }

    app()->instance(FiscalPacote::class, Mockery::mock(FiscalPacote::class, ['ativo' => true]));
    FuncoesDoFiscal::definir(98, ['api_notas']);
    $lista = TokenPassport::json($this, TokenPassport::emitir($this->quem), 'GET', '/api/fiscal/notas')->assertOk();
    expect(collect($lista->json('notas'))->pluck('id'))->toContain($minhaNota)->not->toContain($outraNota);
});

it('UC-SEGU-34 o próximo número da nota conta a empresa toda, seja quem for na tela', function () {
    ($this->nota)($this->minha, 11);
    ($this->nota)($this->outra, 25);
    ($this->entrar)();
    request()->attributes->set(NotasDaLoja::PEDIDO, [$this->minha]);
    expect(NfeEmissao::where('business_id', 98)->where('serie', '77')->max('numero'))->toEqual(11);
    expect(DB::transaction(fn () => app(NfeService::class)->proximoNumeroLocked(98, '55', '77')))->toBe(26);
});

it('UC-SEGU-28 o selo que não coube na lista entra na noite seguinte, mesmo sem linha nova', function () {
    $arquivo = sys_get_temp_dir().'/lista-'.uniqid().'.ndjson';
    config(['acesso.testemunho_da_auditoria' => $arquivo]);
    $selo = app(SeloDaAuditoria::class);
    DB::table('acesso_selos')->delete();
    DB::table('system')->where('key', 'auditoria_lista_desde')->delete();
    DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'teste', 'business_id' => 98, 'created_at' => now()->subDay(), 'updated_at' => now()]);
    $selo->selar();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 1, 'testemunhados' => 1]);

    file_put_contents($arquivo, ''); // a escrita daquela noite não coube
    expect($selo->conferir()['testemunhados'])->toBe(0);
    expect($selo->selar())->toBeNull();
    expect($selo->conferir())->toMatchArray(['ok' => true, 'trechos' => 1, 'testemunhados' => 1]);

    // Lista que sumiu inteira continua acusando: não é refeita em silêncio.
    unlink($arquivo);
    $selo->selar();
    expect(TestemunhoDoSelo::estado()['sumiu'])->toBeTrue()->and($selo->conferir()['ok'])->toBeFalse();
});
