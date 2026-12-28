<?php

declare(strict_types=1);
// Cobre UC-VLOJ-460 a UC-VLOJ-465 (mais vendidas e encalhadas, veste diferente, resumo do dia, tamanho acabando, aviso no sino).

use App\Notifications\AvisoDaLojaNotification;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\Util;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

/** Hoje é quinta, 24/12/2026. Empresa e lojas novas por teste: a conta só vê o que o teste montou. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 10:00:00');
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->lojaA = EstoqueFixture::locationId($this->biz, '-RES-A'.uniqid());
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-RES-B'.uniqid());
    $this->gerente = $this->usuarioComPermissoes(['stock_report.view', 'access_all_locations', 'view_purchase_price', 'purchase_requisition.create'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->ligar = function (string ...$c) {
        array_map(fn ($x) => app(RegrasDaLoja::class)->definir($this->biz, $x, true), $c);
        CaixaDaLoja::entrar($this, $this->gerente);
    };
    $this->peca = function (string $nome, array $saldos, ?string $entrou = '2026-06-01 09:00:00', int $biz = 0, int $loja = 0): array {
        $p = EstoqueFixture::variableProduct($biz ?: $this->biz, count($saldos));
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome, 'type' => 'variable']);
        $ids = [];
        foreach (array_keys($saldos) as $i => $grade) {
            $ids[$grade] = $id = (int) $p->variations[$i]['variation_id'];
            DB::table('variations')->where('id', $id)->update(['name' => $grade, 'dpp_inc_tax' => 20]);
            EstoqueFixture::setStock($p, $i, $loja ?: $this->lojaA, (float) $saldos[$grade]);
            if ($entrou !== null) {
                VendaDaLoja::entrada($biz ?: $this->biz, $loja ?: $this->lojaA, $entrou, $id, 10);
            }
        }

        return $ids;
    };
    $this->props = function (string $url): array {
        $p = $this->get($url)->assertOk()->viewData('page');
        $adiados = collect($p['deferredProps'] ?? [])->flatten()->implode(',');
        if ($adiados === '') {
            return $p['props'];
        }

        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => $adiados])
            ->assertOk()->json('props') + $p['props'];
    };
});

it('UC-VLOJ-460 · mais vendidas e encalhadas por tamanho e cor, sem o que voltou e sem chamar de encalhe o que chegou agora', function () {
    $url = "/loja/mais-vendidas?de=2026-12-01&ate=2026-12-24&loja={$this->lojaA}";
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get($url)->assertNotFound();
    ($this->ligar)('mais_vendidas_por_tamanho');
    $v = ($this->peca)('Vestido Aurora', ['P/Preto' => 1, 'M/Preto' => 2, 'M/Azul' => 5]);
    $nova = ($this->peca)('Saia Recém-chegada', ['P/Preto' => 4], '2026-12-20 09:00:00');
    // M/Preto: 5 vendidas, 1 voltou = 4 (400,00). P/Preto: 2 (200,00). M/Azul: nada, 5 paradas desde junho = 100,00 de custo.
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-10 12:00:00', [[$v['M/Preto'], 5, 100, 1], [$v['P/Preto'], 2, 100]], $this->cliente);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-11-30 23:59:00', [[$v['M/Azul'], 1, 100]], $this->cliente);                       // antes do período
    VendaDaLoja::criar($this->biz, $this->lojaB, '2026-12-10 12:00:00', [[$v['M/Azul'], 9, 100]], $this->cliente);                       // outra loja
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-10 12:00:00', [[$v['M/Azul'], 9, 100]], $this->cliente, ['status' => 'draft']); // rascunho
    $d = ($this->props)($url)['dados']['vendas'];
    expect(array_map(fn ($l) => [$l['tamanho'], $l['cor'], (float) $l['pecas'], (float) $l['valor']], $d['vendidas']))->toBe([['M', 'Preto', 4.0, 400.0], ['P', 'Preto', 2.0, 200.0]])
        ->and(array_map(fn ($l) => [$l['peca'], $l['tamanho'], $l['cor'], (float) $l['saldo'], (float) $l['custo'], $l['desde']], $d['encalhadas']))->toBe([['Vestido Aurora', 'M', 'Azul', 5.0, 100.0, '2026-06-01']]);
    // Segundo caminho: a soma por tamanho e por cor é o total. Tamanho M: 4 de 6 = 66,7%; giro 4 ÷ (4 + 7) = 36,4%.
    expect((float) $d['totais']['pecas'])->toBe(6.0)->and((float) array_sum(array_column($d['tamanhos'], 'pecas')))->toBe(6.0)->and((float) array_sum(array_column($d['cores'], 'pecas')))->toBe(6.0)
        ->and(array_column($d['tamanhos'], 'nome'))->toBe(['P', 'M'])->and($d['tamanhos'][1])->toMatchArray(['parte' => 66.7, 'giro' => 36.4]);
    expect(array_column($d['encalhadas'], 'variation_id'))->not->toContain($nova['P/Preto']);

    // Sem ver custo, a tela não recebe o valor parado; sem a permissão do relatório, 403.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['stock_report.view', 'access_all_locations'], $this->seededTenant()));
    $d = ($this->props)($url)['dados']['vendas'];
    expect($d['totais']['parado'])->toBeNull()->and($d['encalhadas'][0]['custo'])->toBeNull();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->seededTenant()));
    $this->get($url)->assertForbidden();
});

it('UC-VLOJ-461 · aponta a peça que as clientes trocam pelo tamanho de cima, e ignora troca de cor e cliente do balcão', function () {
    ($this->ligar)('veste_diferente');
    $v = ($this->peca)('Calça Justa', ['38/Preto' => 5, '40/Preto' => 5, '40/Azul' => 5]);
    $trocar = function (string $de, string $para, ?int $cliente = null) use ($v) {
        $c = $cliente ?? CaixaDaLoja::cliente($this->biz);
        VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-02 10:00:00', [[$v[$de], 1, 100, 1]], $c);
        VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-05 10:00:00', [[$v[$para], 1, 100]], $c);
    };
    $trocar('38/Preto', '40/Preto');
    $trocar('38/Preto', '40/Azul');
    $trocar('40/Preto', '40/Azul'); // só cor
    $balcao = CaixaDaLoja::cliente($this->biz);
    DB::table('contacts')->where('id', $balcao)->update(['is_default' => 1]);
    $trocar('38/Preto', '40/Preto', $balcao);
    $url = "/loja/mais-vendidas?de=2026-12-01&ate=2026-12-24&loja={$this->lojaA}";
    expect(($this->props)($url)['dados'])->toBe(['vendas' => null, 'veste' => []]); // duas trocas: ainda é acaso
    $trocar('38/Preto', '40/Preto');
    expect(($this->props)($url)['dados']['veste'])->toBe([['peca' => 'Calça Justa', 'maior' => 3, 'menor' => 0, 'trocas' => 3, 'diz' => 'Veste pequeno: ofereça um tamanho acima.']]);
});

it('UC-VLOJ-462 · o resumo do dia é o vendido menos o devolvido, contra o mesmo dia da semana passada', function () {
    ($this->ligar)('resumo_da_loja');
    $v = ($this->peca)('Blusa Lua', ['P' => 5, 'M' => 5]);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-23 11:00:00', [[$v['P'], 1, 100], [$v['M'], 2, 100]], $this->cliente); // 300
    $outra = VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-23 18:00:00', [[$v['M'], 1, 100]], $this->cliente);          // 100
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-23 19:00:00', [], $this->cliente, ['type' => 'sell_return', 'final_total' => 50, 'return_parent_id' => $outra]);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-16 11:00:00', [[$v['P'], 1, 500]], $this->cliente);
    $r = ($this->props)("/loja/resumo?dia=2026-12-23&loja={$this->lojaA}")['resumo'];
    // 400 − 50 = 350, contra 500: −30%. Ticket 400 ÷ 2 = 200.
    expect($r)->toMatchArray(['vendas' => 2, 'vendido' => 350, 'devolvido' => 50, 'ticket' => 200, 'antes' => 500, 'variacao' => -30])
        ->and($r['mais_vendidas'][0])->toEqual(['nome' => 'Blusa Lua M', 'pecas' => 3])
        ->and($r['frase'])->toBe('Em 23/12 (quarta), R$ 350,00 em 2 vendas, 30,0% abaixo do mesmo dia da semana passada (R$ 500,00).');
    $this->get('/loja/resumo?dia=2026-12-25')->assertRedirect(); // dia que ainda não chegou
});

it('UC-VLOJ-463 · avisa o tamanho que vende e acabou, com a reposição que desconta o que já foi pedido', function () {
    ($this->ligar)('aviso_de_tamanho');
    $v = ($this->peca)('Vestido Sol', ['P' => 0, 'M' => 1, 'G' => 20, 'GG' => 0]);
    // Em 30 dias: P 6, M 15, G 3. M dura 1 ÷ (15 ÷ 30) = 2 dias. G dura 200 dias. GG acabou, mas ninguém compra.
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-10 11:00:00', [[$v['P'], 6, 100], [$v['M'], 15, 100], [$v['G'], 3, 100]], $this->cliente);
    VendaDaLoja::entrada($this->biz, $this->lojaA, '2026-12-22 11:00:00', $v['M'], 4, 10, ['status' => 'ordered']);
    $p = ($this->props)("/loja/resumo?loja={$this->lojaA}");
    expect($p['resumo'])->toBeNull()->and($p['podeRequisitar'])->toBeTrue()->and($p['tamanhos'])->toMatchArray(['acabou' => 1, 'acabando' => 1]);
    // Pedir: P 6 − 0 = 6; M 15 − 1 − 4 = 10.
    expect(array_map(fn ($l) => [$l['grade'], $l['situacao'], $l['dura'], $l['a_caminho'], $l['quantidade']], $p['tamanhos']['lojas'][0]['linhas']))
        ->toBe([['P', 'acabou', 0, 0, 6], ['M', 'acabando', 2, 4, 10]])->and($p['tamanhos']['lojas'][0]['pecas'])->toBe(16);
});

it('UC-VLOJ-464 · o aviso da manhã vai uma vez por dia, só a quem pode ver, com as lojas de cada pessoa', function () {
    ($this->ligar)('resumo_da_loja', 'aviso_de_tamanho');
    $v = ($this->peca)('Vestido Sol', ['P' => 0]);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-23 11:00:00', [[$v['P'], 2, 100]], $this->cliente);
    $soB = $this->usuarioComPermissoes(['stock_report.view'], $this->seededTenant());
    \Spatie\Permission\Models\Permission::findOrCreate("location.{$this->lojaB}", 'web');
    $soB->givePermissionTo("location.{$this->lojaB}");
    $vendedora = $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $this->seededTenant());
    $daVizinha = $this->usuarioComPermissoes(['stock_report.view', 'access_all_locations'], $this->seededSupportClientTenant());
    auth()->logout();
    Illuminate\Support\Facades\Notification::swap(new Illuminate\Notifications\ChannelManager(app()));
    $this->artisan("loja:avisos --business={$this->biz}")->assertSuccessful();
    $this->artisan("loja:avisos --business={$this->biz}")->assertSuccessful();
    $this->artisan("loja:avisos --business={$this->viz}")->assertSuccessful();
    $dela = fn ($u) => $u->notifications()->where('type', AvisoDaLojaNotification::class)->get();
    expect($dela($this->gerente))->toHaveCount(1)->and($dela($vendedora))->toHaveCount(0)->and($dela($daVizinha))->toHaveCount(0);
    $aviso = app(Util::class)->parseNotifications($dela($this->gerente))[0];
    expect($aviso['msg'])->toContain('Tamanhos que vendem:')->and($aviso['link'])->toEndWith('/loja/resumo');
    expect($dela($soB)[0]->data['mensagem'])->toBe('Nenhuma venda em 23/12 (quarta).');
});

it('UC-VLOJ-465 · [T0] venda e peça da empresa vizinha não entram em nenhuma das contas', function () {
    ($this->ligar)('mais_vendidas_por_tamanho', 'resumo_da_loja', 'aviso_de_tamanho');
    $lojaViz = EstoqueFixture::locationId($this->viz, '-RES-V'.uniqid());
    $v = ($this->peca)('Peça da vizinha', ['P' => 0, 'M' => 9], '2026-06-01 09:00:00', $this->viz, $lojaViz);
    VendaDaLoja::criar($this->viz, $lojaViz, '2026-12-23 11:00:00', [[$v['P'], 3, 100]], CaixaDaLoja::cliente($this->viz));
    foreach (["/loja/mais-vendidas?de=2026-12-01&ate=2026-12-24&loja={$lojaViz}", "/loja/resumo?dia=2026-12-23&loja={$lojaViz}"] as $url) {
        expect(json_encode(($this->props)($url)))->not->toContain('Peça da vizinha')->not->toContain('Pe\u00e7a da vizinha');
    }
    expect(($this->props)("/loja/resumo?dia=2026-12-23&loja={$lojaViz}")['filtros']['loja'])->toBeNull();
});

it('UC-VLOJ-807 · a tabela de mais vendidas soma o total de cima: o que não tem linha própria vai em "Outras"', function () {
    // CONTA À MÃO (a do percurso, x40): 29 peças da loja por 2.048,33 e 1 orçamento da gráfica por 316,50 = 30 peças e 2.364,83.
    $url = "/loja/mais-vendidas?de=2026-12-01&ate=2026-12-24&loja={$this->lojaA}";
    ($this->ligar)('mais_vendidas_por_tamanho');
    $v = ($this->peca)('Vestido Aurora', ['P/Preto' => 1, 'M/Preto' => 2]);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-10 12:00:00', [[$v['M/Preto'], 28, 70], [$v['P/Preto'], 1, 88.33]], $this->cliente);
    $soma = fn (array $d, string $c): float => round(array_sum(array_column($d['vendidas'], $c)) + (float) ($d['outras'][$c] ?? 0), 2);
    $d = ($this->props)($url)['dados']['vendas'];
    expect($d['outras'])->toBeNull()->and([$soma($d, 'pecas'), $soma($d, 'valor')])->toBe([29.0, 2048.33]); // tudo tem linha: nada muda

    $servico = ($this->peca)('Orçamento da gráfica', ['DUMMY' => 0]);
    DB::table('products')->whereIn('id', DB::table('variations')->where('id', $servico['DUMMY'])->pluck('product_id'))->update(['enable_stock' => 0, 'type' => 'single']);
    VendaDaLoja::criar($this->biz, $this->lojaA, '2026-12-11 12:00:00', [[$servico['DUMMY'], 1, 316.5]], $this->cliente);
    // A venda da vizinha não entra em lugar nenhum, nem em "Outras".
    $lojaViz = EstoqueFixture::locationId($this->viz, '-RES-V'.uniqid());
    $la = ($this->peca)('Peça da vizinha', ['P/Preto' => 1], null, $this->viz, $lojaViz);
    VendaDaLoja::criar($this->viz, $lojaViz, '2026-12-11 12:00:00', [[$la['P/Preto'], 7, 10]], CaixaDaLoja::cliente($this->viz));

    $d = ($this->props)($url)['dados']['vendas'];
    expect(array_map('floatval', $d['outras']))->toBe(['pecas' => 1.0, 'valor' => 316.5])
        ->and([(float) $d['totais']['pecas'], (float) $d['totais']['valor']])->toBe([30.0, 2364.83])
        ->and([$soma($d, 'pecas'), $soma($d, 'valor')])->toBe([30.0, 2364.83]);
});
