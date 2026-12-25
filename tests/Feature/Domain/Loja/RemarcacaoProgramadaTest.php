<?php

declare(strict_types=1);
// Cobre UC-VLOJ-470 a UC-VLOJ-473 (remarcação programada pelo giro).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

/**
 * Hoje é 24/12/2026. Faixas da loja: 30 dias e até 50% vendido, 10%; 60 dias e até 40%, 20%.
 *   parada: chegou há 70 dias, vendeu 2 de 10 (giro 20%): alcança as duas, vale 20%. 100,00 vira 80,00.
 *   morna:  chegou há 40 dias, vendeu 4 de 10 (giro 40%): 10%. 50,00 vira 45,00.
 *   boa:    chegou há 70 dias, vendeu 8 de 10 (giro 80%): fica fora. nova: chegou há 5 dias: fica fora.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 10:00:00');
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-REM'.uniqid());
    $this->dona = $this->usuarioComPermissoes([RemarcacaoController::PERMISSAO, 'access_all_locations'], $empresa);
    app(RegrasDaLoja::class)->definir($this->biz, 'remarcacao_programada', true);
    CaixaDaLoja::entrar($this, $this->dona);
    $cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = function (string $nome, float $preco, int $dias, float $vendeu, int $biz = 0) use ($cliente): object {
        $biz = $biz ?: $this->biz;
        $loja = $biz === $this->biz ? $this->loja : EstoqueFixture::locationId($biz, '-REM-V');
        $p = EstoqueFixture::variableProduct($biz, 1);
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome]);
        $v = (int) $p->variations[0]['variation_id'];
        DB::table('variations')->where('id', $v)->update(['sell_price_inc_tax' => $preco, 'default_sell_price' => $preco, 'default_purchase_price' => 20, 'profit_percent' => 0]);
        EstoqueFixture::setStock($p, 0, $loja, 10 - $vendeu);
        VendaDaLoja::entrada($biz, $loja, now()->subDays($dias)->toDateTimeString(), $v, 10);
        if ($vendeu > 0) {
            VendaDaLoja::criar($biz, $loja, now()->subDays(2)->toDateTimeString(), [[$v, $vendeu, $preco]], $cliente);
        }

        return (object) ['id' => $p->productId, 'v' => $v];
    };
    $this->parada = ($this->peca)('Vestido parado', 100, 70, 2);
    $this->morna = ($this->peca)('Blusa morna', 50, 40, 4);
    ($this->peca)('Saia boa', 80, 70, 8);
    ($this->peca)('Calça nova', 80, 5, 0);
    $this->faixas = [['dias' => 30, 'giro_ate' => 50, 'desconto' => 10], ['dias' => 60, 'giro_ate' => 40, 'desconto' => 20]];
    $this->tela = function (): array {
        $url = '/loja/remarcacao-programada';
        $p = $this->get($url)->assertOk()->viewData('page');

        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => 'sugestoes'])->assertOk()->json('props') + $p['props'];
    };
    // A empresa 98 pode ter outras peças do banco de teste: aqui só interessam as montadas.
    $this->minhas = fn (array $p) => array_values(array_filter($p['sugestoes'], fn ($s) => in_array($s['product_id'], [$this->parada->id, $this->morna->id], true) || str_contains($s['peca'], 'boa') || str_contains($s['peca'], 'nova')));
    $this->preco = fn (object $peca) => (float) DB::table('variations')->where('id', $peca->v)->value('sell_price_inc_tax');
    $this->aprovar = fn (string $dia, array $pecas) => $this->postJson('/loja/remarcacao-programada', ['nome' => 'Liquida', 'dia' => $dia, 'pecas' => array_map(fn ($p) => ['product_id' => $p[0]->id, 'desconto' => $p[1]], $pecas)]);
});

it('UC-VLOJ-470 · sem faixa não sugere nada; com elas, sugere só a peça parada, pela faixa de maior desconto que ela alcança', function () {
    expect(($this->tela)()['sugestoes'])->toBe([]);
    $this->postJson('/loja/remarcacao-programada/faixas', ['faixas' => $this->faixas])->assertOk();
    $s = ($this->minhas)(($this->tela)());
    expect(array_map(fn ($x) => [$x['peca'], $x['dias'], (float) $x['giro'], (float) $x['desconto'], (float) $x['preco_agora'], (float) $x['preco_novo']], $s))
        ->toBe([['Vestido parado', 70, 20.0, 20.0, 100.0, 80.0], ['Blusa morna', 40, 40.0, 10.0, 50.0, 45.0]]);
    $this->postJson('/loja/remarcacao-programada/faixas', ['faixas' => [['dias' => 0, 'giro_ate' => 50, 'desconto' => 95]]])->assertStatus(422);
    $this->postJson('/loja/remarcacao-programada/faixas', ['faixas' => [$this->faixas[0], $this->faixas[0]]])->assertStatus(422);
    expect(DB::table('loja_remarcacao_faixas')->where('business_id', $this->biz)->count())->toBe(2)->and(DB::table('loja_remarcacao_faixas')->where('business_id', $this->viz)->count())->toBe(0);
});

it('UC-VLOJ-471 · nada muda de preço antes do dia; no dia muda uma vez, guarda o preço de antes, e cancelar antes impede', function () {
    $id = ($this->aprovar)('2026-12-26', [[$this->parada, 20], [$this->morna, 10]])->assertOk()->json('id');
    ($this->aprovar)('2026-12-27', [[$this->parada, 30]])->assertStatus(422); // já agendada
    $this->artisan("loja:remarcacoes-do-dia --business={$this->biz}")->assertSuccessful();
    expect([($this->preco)($this->parada), ($this->preco)($this->morna)])->toBe([100.0, 50.0]);

    // Alguém mudou a morna à mão depois da aprovação: ela é pulada.
    DB::table('variations')->where('id', $this->morna->v)->update(['sell_price_inc_tax' => 55]);
    $this->travelTo('2026-12-26 05:40:00');
    $this->artisan("loja:remarcacoes-do-dia --business={$this->biz}")->assertSuccessful();
    $this->artisan("loja:remarcacoes-do-dia --business={$this->biz}")->assertSuccessful();
    expect([($this->preco)($this->parada), ($this->preco)($this->morna)])->toBe([80.0, 55.0]);
    $a = DB::table('loja_remarcacao_agenda')->where('id', $id)->first();
    expect([$a->status, (int) $a->puladas])->toBe(['aplicada', 1])
        ->and(DB::table('vestuario_remarcacao_itens')->where('remarcacao_id', $a->remarcacao_id)->get(['variation_id', 'preco_antes', 'preco_depois'])->map(fn ($i) => [(int) $i->variation_id, (float) $i->preco_antes, (float) $i->preco_depois])->all())->toBe([[$this->parada->v, 100.0, 80.0]]);
    $this->postJson("/loja/remarcacao-programada/{$id}/cancelar")->assertStatus(422);

    $outra = ($this->aprovar)('2026-12-30', [[$this->morna, 10]])->assertOk()->json('id');
    $this->postJson("/loja/remarcacao-programada/{$outra}/cancelar")->assertOk();
    $this->travelTo('2026-12-30 05:40:00');
    $this->artisan("loja:remarcacoes-do-dia --business={$this->biz}")->assertSuccessful();
    expect(($this->preco)($this->morna))->toBe(55.0);
});

it('UC-VLOJ-472 · o desconto é sempre sobre o preço cheio, não sobre o já remarcado; hoje muda na hora', function () {
    ($this->aprovar)('2026-12-24', [[$this->parada, 10]])->assertOk();
    expect(($this->preco)($this->parada))->toBe(90.0);
    // 20% do cheio (100) = 80, e não 90 × 0,8 = 72. E 10% de novo não baixa nada: recusado.
    ($this->aprovar)('2026-12-24', [[$this->parada, 10]])->assertStatus(422);
    $this->postJson('/loja/remarcacao-programada/faixas', ['faixas' => $this->faixas])->assertOk();
    $s = collect(($this->minhas)(($this->tela)()))->firstWhere('product_id', $this->parada->id);
    expect([(float) $s['preco_agora'], (float) $s['preco_novo']])->toBe([90.0, 80.0]);
    ($this->aprovar)('2026-12-24', [[$this->parada, 20]])->assertOk();
    expect(($this->preco)($this->parada))->toBe(80.0);
});

it('UC-VLOJ-473 · [T0] desligada, sem permissão ou da empresa vizinha: nada abre, nada muda', function () {
    $daViz = ($this->peca)('Da vizinha', 100, 70, 0, $this->viz);
    ($this->aprovar)('2026-12-24', [[$daViz, 20]])->assertStatus(422);
    expect(($this->preco)($daViz))->toBe(100.0);
    $id = ($this->aprovar)('2026-12-26', [[$this->parada, 20]])->assertOk()->json('id');
    app(RegrasDaLoja::class)->definir($this->viz, 'remarcacao_programada', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([RemarcacaoController::PERMISSAO], $this->seededSupportClientTenant()));
    $this->postJson("/loja/remarcacao-programada/{$id}/cancelar")->assertStatus(422);
    expect($this->get('/loja/remarcacao-programada')->assertOk()->viewData('page')['props']['agenda'])->toBe([]);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.update'], $this->seededTenant()));
    $this->get('/loja/remarcacao-programada')->assertForbidden();
    // Chave desligada com remarcação aprovada: a tela some e o dia não muda preço.
    app(RegrasDaLoja::class)->definir($this->biz, 'remarcacao_programada', false);
    CaixaDaLoja::entrar($this, $this->dona);
    $this->get('/loja/remarcacao-programada')->assertNotFound();
    $this->travelTo('2026-12-26 05:40:00');
    $this->artisan('loja:remarcacoes-do-dia')->assertSuccessful();
    expect(($this->preco)($this->parada))->toBe(100.0);
    // Religada uma semana depois, o preço não muda de surpresa: a aprovação venceu.
    app(RegrasDaLoja::class)->definir($this->biz, 'remarcacao_programada', true);
    $this->travelTo('2027-01-02 05:40:00');
    $this->artisan('loja:remarcacoes-do-dia')->assertSuccessful();
    expect(($this->preco)($this->parada))->toBe(100.0)->and(DB::table('loja_remarcacao_agenda')->where('id', $id)->value('status'))->toBe('recusada');
});
