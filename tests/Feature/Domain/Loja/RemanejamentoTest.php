<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Sugestão de remanejamento e recolhimento da coleção (chave `remanejamento`). A venda entra por POST /pos e a
 * transferência por POST /stock-transfers, as rotas das telas. Nada muda de lugar sem alguém concluir.
 *
 * CONTA À MÃO, últimos 30 dias (saldo | vendeu):
 *              loja A    loja B    centro
 *   M/Preto    8 | 2     0 | 3     5 | 0    B precisa de 3; sobra em A 8−2 = 6 e no centro 5 → 3 saem de A
 *   P/Preto    2 | 2     0 | 4     3 | 0    B precisa de 4; em A não sobra (2−2 = 0); o centro manda os 3 que tem
 *   P/Azul     6 | 0     0 | 0     0 | 0    zerada, mas não vendeu: ninguém manda
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    foreach (['a' => 'A', 'b' => 'B', 'centro' => 'CENTRO'] as $k => $nome) {
        $this->{$k} = EstoqueFixture::locationId($this->biz, "-REM-{$nome}-".uniqid());
    }
    $this->colecao = 'Inverno REM '.uniqid();
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.update', 'sell.create', 'direct_sell.view', 'sell.payments'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->gerente->id, 'customer');
    $this->peca = Colecao::peca($this->biz, 'Moletom REM', $this->colecao, ['M/Preto', 'P/Preto', 'P/Azul']);

    $this->vender = function (int $indice, int $loja, float $qtd): void {
        Lojas::entrar($this, $this->gerente);
        $this->post('/pos', Lojas::venda($this->peca, $indice, $loja, $this->cliente, $qtd));
        expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    };
    // [recebe, vende] por loja e variação, para chegar aos saldos da conta.
    foreach ([[$this->a, 0, 10, 2], [$this->b, 0, 3, 3], [$this->centro, 0, 5, 0], [$this->a, 1, 4, 2], [$this->b, 1, 4, 4], [$this->centro, 1, 3, 0], [$this->a, 2, 6, 0]] as [$loja, $i, $recebe, $vende]) {
        Colecao::receber($this->peca, $i, $loja, $recebe, 90);
        $vende > 0 && ($this->vender)($i, $loja, $vende);
    }
    Colecao::ligar($this->biz, ['colecao', 'remanejamento']);
    $this->tela = fn (string $aba, string $mais = '') => Colecao::props($this, "/loja/colecao?aba={$aba}&colecao=".urlencode($this->colecao).$mais, 'Loja/Colecao/Index', 'dados')['dados']['transferencias'];
    $this->pares = fn (array $lista) => collect($lista)->mapWithKeys(fn ($t) => [$t['origem']['id'].'>'.$t['destino']['id'] => collect($t['linhas'])->pluck('quantidade', 'grade')->map(fn ($q) => (float) $q)->all()])->all();
    $this->saldos = fn () => array_map(fn ($loja) => array_map(fn ($i) => EstoqueFixture::currentStock($this->peca, $i, $loja), [0, 1, 2]), [$this->a, $this->b, $this->centro]);
    $this->gerar = function (array $t): int {
        $r = $this->postJson('/stock-transfers', Colecao::corpoDaTransferencia($t))->assertOk()->assertJson(['success' => 1]);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('ref_no', $r->json('ref_no'))->value('id');
    };
});

it('UC-VLOJ-166 · sugere mandar da loja com sobra para a que vende e está zerada, e gera a transferência pendente', function () {
    Lojas::entrar($this, $this->gerente);
    expect(($this->saldos)())->toBe([[8.0, 2.0, 6.0], [0.0, 0.0, 0.0], [5.0, 3.0, 0.0]]);
    $sugestao = ($this->tela)('remanejar');
    expect(($this->pares)($sugestao))->toEqual(["{$this->a}>{$this->b}" => ['M/Preto' => 3.0], "{$this->centro}>{$this->b}" => ['P/Preto' => 3.0]]);
    expect($sugestao[0]['linhas'][0])->toMatchArray(['saldo_origem' => 8, 'vendeu_origem' => 2, 'vendeu_destino' => 3, 'custo' => 10]);

    // Gerar: pendente, nada sai da loja, e a mesma sugestão não aparece de novo (já está a caminho).
    $id = ($this->gerar)(collect($sugestao)->firstWhere('origem.id', $this->a));
    $t = DB::table('transactions')->where('id', $id)->first(['status', 'location_id', 'final_total']);
    expect([$t->status, (int) $t->location_id, (float) $t->final_total])->toBe(['pending', $this->a, 30.0]);
    expect((int) DB::table('transactions')->where('transfer_parent_id', $id)->value('location_id'))->toBe($this->b);
    expect(($this->saldos)())->toBe([[8.0, 2.0, 6.0], [0.0, 0.0, 0.0], [5.0, 3.0, 0.0]]);
    expect(($this->pares)(($this->tela)('remanejar')))->toEqual(["{$this->centro}>{$this->b}" => ['P/Preto' => 3.0]]);

    // Alguém conclui na tela de transferências: aí sim muda de loja, e a soma da rede é a mesma.
    $this->postJson("/stock-transfers/update-status/{$id}", ['status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    expect(($this->saldos)())->toBe([[5.0, 2.0, 6.0], [3.0, 0.0, 0.0], [5.0, 3.0, 0.0]])->and(EstoqueFixture::totalStock($this->peca))->toBe(24.0);
});

it('UC-VLOJ-167 · a sugestão respeita período, reserva, loja do usuário e empresa', function () {
    // Venda de 40 dias atrás não conta em 30 dias, conta em 60.
    DB::table('transactions')->where('business_id', $this->biz)->where('location_id', $this->b)->where('type', 'sell')->update(['transaction_date' => now()->subDays(40)]);
    Lojas::entrar($this, $this->gerente);
    expect(($this->tela)('remanejar'))->toBe([]);
    expect(($this->pares)(($this->tela)('remanejar', '&periodo=60')))->toHaveCount(2);

    // Peça reservada não é sobra: com 4 das 8 M de A reservadas sobram 4 − 2 = 2, menos que as 5 do centro, que atende.
    DB::table('stock_reservations')->insert(['business_id' => $this->biz, 'transaction_id' => 1, 'product_id' => $this->peca->productId,
        'variation_id' => $this->peca->variations[0]['variation_id'], 'location_id' => $this->a, 'qty_reserved' => 4, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    expect(($this->pares)(($this->tela)('remanejar', '&periodo=60')))->toEqual(["{$this->centro}>{$this->b}" => ['M/Preto' => 3.0, 'P/Preto' => 3.0]]);

    // Quem só tem A e B não vê o centro.
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->seededTenant()), [$this->a, $this->b]));
    expect(($this->pares)(($this->tela)('remanejar', '&periodo=60')))->toEqual(["{$this->a}>{$this->b}" => ['M/Preto' => 2.0]]);

    // A vizinha, com a chave e a mesma coleção, não vê peça nem loja daqui.
    Colecao::ligar((int) $this->vizinha->id, ['colecao', 'remanejamento']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.create', 'access_all_locations'], $this->vizinha));
    expect(($this->tela)('remanejar', '&periodo=60'))->toBe([])->and(($this->tela)('recolher', "&destino={$this->centro}"))->toBe([]);
});

it('UC-VLOJ-168 · recolher a coleção gera uma transferência pendente por loja com todo o saldo livre, e nada fora da coleção', function () {
    $outra = Colecao::peca($this->biz, 'Básica de sempre', 'Linha fixa '.uniqid(), ['P/Preto', 'M/Preto']);
    Colecao::receber($outra, 0, $this->a, 9);
    Lojas::entrar($this, $this->gerente);
    expect(($this->tela)('recolher'))->toBe([], 'sem escolher o destino não sugere nada');

    Colecao::receber($this->peca, 0, $this->b, 1);
    $recolher = ($this->tela)('recolher', "&destino={$this->centro}");
    expect(($this->pares)($recolher))->toEqual(["{$this->a}>{$this->centro}" => ['M/Preto' => 8.0, 'P/Preto' => 2.0, 'P/Azul' => 6.0], "{$this->b}>{$this->centro}" => ['M/Preto' => 1.0]]);
    $ids = array_map($this->gerar, $recolher);
    expect(($this->tela)('recolher', "&destino={$this->centro}"))->toBe([], 'o que já está em transferência não é sugerido outra vez');
    expect(($this->saldos)()[2])->toBe([5.0, 3.0, 0.0]);

    foreach ($ids as $id) {
        $this->postJson("/stock-transfers/update-status/{$id}", ['status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    }
    // 8+1+5 M/Preto, 2+3 P/Preto, 6 P/Azul: tudo no centro, soma 25 (24 de antes + 1 recebida); a linha fixa não saiu do lugar.
    expect(($this->saldos)())->toBe([[0.0, 0.0, 0.0], [0.0, 0.0, 0.0], [14.0, 5.0, 6.0]])->and(EstoqueFixture::currentStock($outra, 0, $this->a))->toBe(9.0);
});

it('UC-VLOJ-169 · cada aba depende da sua chave e da permissão de transferir; a transferência recusada diz o motivo', function () {
    $abas = fn () => Colecao::props($this, '/loja/colecao', 'Loja/Colecao/Index')['abas'];
    Lojas::entrar($this, $this->gerente);
    expect($abas())->toBe(['remanejar', 'recolher']); // sem stock_report.view não há relatório
    Colecao::ligar($this->biz, ['colecao'], false);
    expect($abas())->toBe(['remanejar']);
    Colecao::ligar($this->biz, ['remanejamento'], false);
    $this->get('/loja/colecao')->assertNotFound();

    // Origem de loja que não é do usuário, com a conferência de loja ligada: recusa no campo e nada grava.
    Colecao::ligar($this->biz, ['conferir_loja_ao_gravar']);
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->seededTenant()), [$this->b]));
    $antes = DB::table('transactions')->where('business_id', $this->biz)->count();
    $this->postJson('/stock-transfers', Lojas::transferencia($this->peca, [0 => 1], $this->a, $this->b, 'pending'))->assertUnprocessable();
    // Concluída sem mercadoria na origem: a resposta para a tela é 422, com a mensagem.
    $this->postJson('/stock-transfers', Lojas::transferencia($this->peca, [2 => 1], $this->b, $this->a, 'completed'))->assertStatus(422)->assertJson(['success' => 0]);
    expect(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($antes);
});

it('UC-VLOJ-169 · o menu mostra cada tela só com a chave da empresa e a permissão', function () {
    $menu = function (): array {
        $sessao = session('business');
        $sessao->enabled_modules = ['stock_transfers', 'purchases'];
        session(['business' => $sessao]);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('menu');
        app()->forgetInstance('menu');
        app(App\Http\Middleware\AdminSidebarMenu::class)->handle(tap(request(), fn ($r) => $r->setLaravelSession(session()->driver())), fn () => response(''));
        $itens = json_encode((new App\Services\LegacyMenuAdapter)->build(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return array_values(array_filter(['/loja/colecao?aba=remanejar', '/loja/minimo-maximo', 'Desempenho da coleção'], fn ($x) => str_contains($itens, $x)));
    };
    Colecao::ligar($this->biz, ['minimo_maximo']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'stock_report.view'], $this->seededTenant()));
    expect($menu())->toBe(['/loja/colecao?aba=remanejar', '/loja/minimo-maximo', 'Desempenho da coleção']);
    Colecao::ligar($this->biz, ['colecao', 'minimo_maximo'], false);
    expect($menu())->toBe(['/loja/colecao?aba=remanejar']);
    Colecao::ligar($this->biz, ['remanejamento'], false);
    expect($menu())->toBe([]);
    Colecao::ligar($this->biz, ['colecao', 'remanejamento', 'minimo_maximo']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view', 'sell.view'], $this->seededTenant()));
    expect($menu())->toBe([]);
});

it('UC-EST-95 · quem não vê o custo recebe a sugestão sem ele, e a transferência nasce com o do servidor', function () {
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'custo_so_para_quem_ve', true);
    Lojas::entrar($this, $this->gerente);
    foreach (['remanejar' => '', 'recolher' => '&destino='.$this->centro] as $aba => $mais) {
        $sugestao = ($this->tela)($aba, $mais);
        expect($sugestao)->not->toBeEmpty()->and(collect($sugestao)->pluck('linhas')->flatten(1)->pluck('custo')->unique()->values()->all())->toBe([null]);
    }
    $id = ($this->gerar)(collect(($this->tela)('remanejar'))->firstWhere('origem.id', $this->a));
    expect((float) DB::table('transactions')->where('id', $id)->value('final_total'))->toBe(30.0);

    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'view_purchase_price'], $this->seededTenant()));
    expect(($this->tela)('remanejar')[0]['linhas'][0]['custo'])->toEqual(10);
});
