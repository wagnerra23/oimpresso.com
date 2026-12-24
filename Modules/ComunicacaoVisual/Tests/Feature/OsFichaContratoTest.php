<?php
// @covers-us US-COMVIS-004

declare(strict_types=1);

use App\Media;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Http\Controllers\AgendaController;
use Modules\ComunicacaoVisual\Http\Controllers\ApontamentoController;
use Modules\ComunicacaoVisual\Http\Controllers\DataController;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\ComunicacaoVisual\Services\ComprovanteInstalacao;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Ficha da OS da gráfica (onda E, 2026-12-14): o que a produção abre todo dia.
 *
 * Âncora: a lista das OS (Ordens.tsx) mostrava número, cliente e etapa, mas nenhuma tela mostrava O QUE produzir
 * (peças com medida, material e acabamento, a arte anexada) nem onde registrar o início e o fim da impressão: a API
 * de apontamentos (US-COMVIS-004) existia desde o Sprint 1 e o hub dizia "Apontamentos — em breve".
 * Contratos: Ordem.casos.md UC-CVOSF-01..07 · Ordens.casos.md UC-CVMENU-02.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Cada OS da 98 tem uma "gêmea" na 99 com o mesmo tipo de dado
 * (peça, arquivo, instalação, apontamento), e a ficha da 98 não pode trazer nada da 99.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $agora = now();
    $sufixo = substr(uniqid(), -8);

    $this->operador = $this->usuarioComPermissoes(['comvis.os.update_status', 'comvis.apontamento.create'], $this->biz);
    $this->contato = DB::table('contacts')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'customer', 'name' => 'Padaria Ficha Teste', 'mobile' => '',
        'contact_status' => 'active', 'created_by' => $this->operador->id, 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    $montar = function (int $biz, string $rotulo, ?int $contato) use ($agora, $sufixo) {
        $material = DB::table('comvis_materiais')->insertGetId([
            'business_id' => $biz, 'nome' => "Lona {$rotulo} {$sufixo}", 'categoria' => 'lona', 'unidade' => 'm2',
            'preco_custo_m2' => 10, 'preco_venda_m2' => 30, 'ativo' => 1, 'created_at' => $agora, 'updated_at' => $agora,
        ]);
        $orc = DB::table('comvis_orcamentos')->insertGetId([
            'business_id' => $biz, 'numero' => "ORF{$rotulo}-{$sufixo}", 'status' => 'aprovado', 'contato_id' => $contato,
            'data_emissao' => $agora->toDateString(), 'created_at' => $agora, 'updated_at' => $agora,
        ]);
        $orcItem = DB::table('comvis_orcamento_itens')->insertGetId([
            'orcamento_id' => $orc, 'business_id' => $biz, 'material_id' => $material, 'descricao' => "Faixa {$rotulo}",
            'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 2, 'area_m2' => 6, 'preco_unitario_m2' => 30, 'subtotal' => 180,
            'acabamentos_json' => json_encode([
                ['nome' => 'Ilhós', 'tipo' => 'unitario', 'base' => 32, 'preco' => 1, 'valor' => 32],
                ['nome' => 'Bainha', 'tipo' => 'm_linear', 'base' => 16.5, 'preco' => 3, 'valor' => 49.5],
                ['nome' => 'Arte', 'tipo' => 'fixo', 'base' => 1, 'preco' => 20, 'valor' => 20],
                ['nome' => 'Verniz', 'valor' => 8],
            ]),
            'created_at' => $agora, 'updated_at' => $agora,
        ]);
        $os = DB::table('comvis_os')->insertGetId([
            'business_id' => $biz, 'orcamento_id' => $orc, 'numero' => "OSF{$rotulo}-{$sufixo}", 'status_etapa' => 'producao',
            'data_prazo' => $agora->copy()->addDays(3)->toDateString(), 'valor_total' => 180,
            'created_at' => $agora, 'updated_at' => $agora,
        ]);
        DB::table('comvis_os_itens')->insert([
            'business_id' => $biz, 'os_id' => $os, 'orcamento_item_id' => $orcItem, 'material_id' => $material,
            'descricao' => "Faixa {$rotulo}", 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 2, 'area_m2' => 6,
            'ordem' => 1, 'created_at' => $agora, 'updated_at' => $agora,
        ]);
        Media::create(['business_id' => $biz, 'file_name' => "1_1_arte-{$rotulo}.pdf", 'model_type' => Os::class, 'model_id' => $os]);
        $inst = DB::table('cv_instalacoes')->insertGetId([
            'business_id' => $biz, 'os_id' => $os, 'status' => 'agendada', 'veiculo' => "Fiorino {$rotulo}",
            'equipe_user_ids_json' => json_encode([]), 'data_agendada' => '2026-12-16 09:00:00',
            'data_fim' => '2026-12-16 11:00:00', 'created_at' => $agora, 'updated_at' => $agora,
        ]);

        return ['os' => $os, 'orc' => $orc, 'orcItem' => $orcItem, 'inst' => $inst, 'material' => $material];
    };

    $this->aqui = $montar($this->biz->id, 'A', $this->contato);
    $this->la = $montar($this->outra->id, 'B', null);
    // Apontamento da 99 apontando para a OS da 99 (a ficha da 98 não pode ver).
    DB::table('comvis_apontamentos')->insert([
        'business_id' => $this->outra->id, 'os_id' => $this->la['os'], 'operador_id' => $this->operador->id,
        'iniciado_em' => $agora->copy()->subHour(), 'finalizado_em' => $agora, 'duracao_segundos' => 3600,
        'm2_produzido' => 6, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
});

function cvFichaSessao($t, \App\User $user, ?int $biz = null): void
{
    $biz ??= (int) $user->business_id;
    $t->actingAs($user);
    session(['user.business_id' => $biz, 'business.id' => $biz, 'user.id' => $user->id]);
}

/** Abre a ficha como o Inertia abriria; devolve status e props. */
function cvFicha($t, \App\User $user, int $osId): array
{
    cvFichaSessao($t, $user);
    $request = Request::create("/comunicacao-visual/ordens/{$osId}", 'GET');
    $request->headers->set('X-Inertia', 'true');
    app()->instance('request', $request);
    try {
        $resposta = app()->call([app(OrdemController::class), 'show'], ['id' => $osId]);
    } catch (HttpException $e) {
        return ['status' => $e->getStatusCode()];
    }

    return ['status' => 200] + json_decode($resposta->toResponse($request)->getContent(), true);
}

function cvFichaApontar($t, \App\User $user, string $acao, array $dados, array $extra = [])
{
    cvFichaSessao($t, $user);
    $request = Request::create('/comunicacao-visual/api/apontamentos', 'POST', $dados);
    app()->instance('request', $request);

    return app()->call([app(ApontamentoController::class), $acao], ['request' => $request] + $extra);
}

it('UC-CVOSF-01 · a ficha abre a OS desta empresa com peças, arquivo e instalação; a OS da 99 é 404', function () {
    $ficha = cvFicha($this, $this->operador, $this->aqui['os']);

    expect($ficha['status'])->toBe(200)
        ->and($ficha['component'])->toBe('ComunicacaoVisual/Ordem');
    $p = $ficha['props'];
    expect($p['os']['id'])->toBe($this->aqui['os'])
        ->and($p['os']['etapa'])->toBe('producao')
        ->and($p['os']['proximas'])->toBe(['finalizando'])
        ->and($p['os']['cliente'])->toBe('Padaria Ficha Teste')
        ->and($p['orcamento']['id'])->toBe($this->aqui['orc'])
        ->and($p['venda'])->toBeNull()
        ->and(collect($p['arquivos'])->pluck('nome')->all())->toHaveCount(1)
        ->and(collect($p['instalacoes'])->pluck('id')->all())->toBe([$this->aqui['inst']])
        ->and($p['instalacoes'][0]['veiculo'])->toBe('Fiorino A');
    // Nada da 99 vaza: nem o arquivo, nem a instalação, nem o apontamento da gêmea.
    expect(json_encode($p))->not->toContain('Fiorino B')
        ->and(json_encode($p))->not->toContain('arte-B')
        ->and($p['apontamentos'])->toBe([]);

    expect(cvFicha($this, $this->operador, $this->la['os'])['status'])->toBe(404);
});

it('UC-CVOSF-02 · as peças trazem medida, material e o nome e a quantidade dos acabamentos, sem preço', function () {
    $peca = cvFicha($this, $this->operador, $this->aqui['os'])['props']['itens'][0];

    expect($peca['descricao'])->toBe('Faixa A')
        ->and($peca['material'])->toStartWith('Lona A')
        ->and($peca['largura_m'])->toBe(3)->and($peca['altura_m'])->toBe(1)
        ->and($peca['quantidade'])->toBe(2)->and($peca['area_m2'])->toBe(6)
        ->and($peca['acabamentos'])->toBe(['Ilhós: 32 un.', 'Bainha: 16,5 m', 'Arte', 'Verniz'])
        ->and($peca['orcamento_item_id'])->toBe($this->aqui['orcItem']);
    // A ficha vai para a produção: nenhum preço, subtotal ou valor de acabamento.
    expect(array_keys($peca))->not->toContain('subtotal')
        ->and(array_keys($peca))->not->toContain('preco_unitario_m2')
        ->and(json_encode($peca))->not->toContain('valor');
});

it('UC-CVOSF-03 · quem só vê abre a ficha sem ações nem link do orçamento; sem permissão 403', function () {
    $soVe = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $ficha = cvFicha($this, $soVe, $this->aqui['os']);

    expect($ficha['status'])->toBe(200)
        ->and($ficha['props']['podeAvancar'])->toBeFalse()
        ->and($ficha['props']['podeAgendar'])->toBeFalse()
        ->and($ficha['props']['podeApontar'])->toBeFalse()
        ->and($ficha['props']['podeVerOrcamento'])->toBeFalse();

    $operador = cvFicha($this, $this->operador, $this->aqui['os'])['props'];
    expect($operador['podeAvancar'])->toBeTrue()->and($operador['podeApontar'])->toBeTrue();

    expect(cvFicha($this, $this->usuarioComPermissoes([], $this->biz), $this->aqui['os'])['status'])->toBe(403);
});

it('UC-CVOSF-04 · iniciar e finalizar a produção pela ficha aparece nela, com os m² produzidos', function () {
    $inicio = cvFichaApontar($this, $this->operador, 'iniciar', [
        'os_id' => $this->aqui['os'], 'orcamento_item_id' => $this->aqui['orcItem'], 'maquina' => 'Plotter 1',
    ]);
    expect($inicio->getStatusCode())->toBe(201);

    $aberta = cvFicha($this, $this->operador, $this->aqui['os'])['props'];
    expect($aberta['meuApontamento']['os_id'])->toBe($this->aqui['os'])
        ->and($aberta['meuApontamento']['maquina'])->toBe('Plotter 1')
        ->and($aberta['apontamentos'][0]['situacao'])->toBe('em_andamento');

    $id = (int) $aberta['meuApontamento']['id'];
    $fim = cvFichaApontar($this, $this->operador, 'finalizar', ['m2_produzido' => 6.5], ['apontamento' => $id]);
    expect($fim->getStatusCode())->toBe(200);

    $depois = cvFicha($this, $this->operador, $this->aqui['os'])['props'];
    expect($depois['meuApontamento'])->toBeNull()
        ->and($depois['apontamentos'])->toHaveCount(1)
        ->and($depois['apontamentos'][0]['situacao'])->toBe('finalizado')
        ->and($depois['apontamentos'][0]['m2_produzido'])->toBe(6.5)
        ->and($depois['apontamentos'][0]['m2_orcado'])->toBe(6)
        ->and($depois['apontamentos'][0]['operador'])->not->toBeNull();
    // O apontamento não mexe na etapa nem no valor da OS.
    $os = DB::table('comvis_os')->where('id', $this->aqui['os'])->first();
    expect($os->status_etapa)->toBe('producao')->and((float) $os->valor_total)->toBe(180.0);
});

it('UC-CVOSF-05 · a Agenda aberta pela ficha (?os=) já vem com a OS escolhida; OS da 99 é ignorada', function () {
    $abrir = function (array $query) {
        cvFichaSessao($this, $this->operador);
        $request = Request::create('/comunicacao-visual/agenda', 'GET', $query);
        $request->headers->set('X-Inertia', 'true');
        app()->instance('request', $request);
        $resposta = app()->call([app(AgendaController::class), 'index'], ['request' => $request]);

        return json_decode($resposta->toResponse($request)->getContent(), true)['props'];
    };

    expect($abrir(['os' => $this->aqui['os']])['osInicial'])->toBe((string) $this->aqui['os'])
        ->and($abrir(['os' => $this->la['os']])['osInicial'])->toBe('')
        ->and($abrir([])['osInicial'])->toBe('');
});

it('UC-CVOSF-06 · a tela do instalador sabe a OS da instalação, para abrir a ficha', function () {
    $cab = app(ComprovanteInstalacao::class)->cabecalho($this->biz->id, $this->aqui['inst']);

    expect($cab['os_id'])->toBe($this->aqui['os']);
    expect(fn () => app(ComprovanteInstalacao::class)->cabecalho($this->biz->id, $this->la['inst']))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('UC-CVOSF-07 · OS faturada mostra a venda gerada, só se a venda for desta empresa', function () {
    $venda = DB::table('transactions')->insertGetId([
        'business_id' => $this->biz->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'CVF-'.substr(uniqid(), -6), 'transaction_date' => now(), 'final_total' => 180,
        'total_before_tax' => 180, 'created_by' => $this->operador->id, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('comvis_os')->where('id', $this->aqui['os'])->update(['transaction_id' => $venda]);
    expect(cvFicha($this, $this->operador, $this->aqui['os'])['props']['venda']['id'])->toBe($venda);

    // Linha corrompida apontando venda de outra empresa: a ficha não mostra.
    $alheia = DB::table('transactions')->insertGetId([
        'business_id' => $this->outra->id, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'CVX-'.substr(uniqid(), -6), 'transaction_date' => now(), 'final_total' => 180,
        'total_before_tax' => 180, 'created_by' => $this->operador->id, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('comvis_os')->where('id', $this->aqui['os'])->update(['transaction_id' => $alheia]);
    expect(cvFicha($this, $this->operador, $this->aqui['os'])['props']['venda'])->toBeNull();
});

it('UC-CVMENU-02 · quem só cuida do catálogo ou só muda a etapa tem aba (e item no menu) para a tela que pode abrir', function () {
    cvFichaSessao($this, $this->usuarioComPermissoes(['comvis.material.manage'], $this->biz));
    expect(collect(DataController::abas())->pluck('href')->all())->toBe(['/comunicacao-visual/materiais']);

    cvFichaSessao($this, $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz));
    expect(collect(DataController::abas())->pluck('key')->all())->toBe(['ordens', 'agenda']);

    cvFichaSessao($this, $this->usuarioComPermissoes([], $this->biz));
    expect(DataController::abas())->toBe([]);
});

it('UC-CVOSF-10 · a ficha só oferece a NFS-e para quem emite nota', function () {
    $emissor = $this->usuarioComPermissoes(['comvis.os.view', 'nfse.emit'], $this->biz);

    expect(cvFicha($this, $emissor, $this->aqui['os'])['props']['podeEmitirNfse'])->toBeTrue()
        ->and(cvFicha($this, $this->operador, $this->aqui['os'])['props']['podeEmitirNfse'])->toBeFalse()
        ->and(cvFicha($this, $emissor, $this->la['os'])['status'])->toBe(404);
});
