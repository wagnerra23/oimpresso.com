<?php

declare(strict_types=1);
// Cobre UC-VLOJ-809 (x27: a recusa por falta de saldo vinha meio em inglês e não dizia que a peça estava numa condicional).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->viz])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    app(RegrasDaLoja::class)->definir($this->biz, 'condicional', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->nomeDaLoja = (string) DB::table('business_locations')->where('id', $this->loja)->value('name');
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa));
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 50.0, [$this->loja => 2.0], ['name' => 'Blusa Fictícia']);
    $this->v = fn (int $i): int => (int) $this->peca->variations[$i]['variation_id'];
    $this->nome = fn (int $i): string => 'Blusa Fictícia, '.['P', 'M'][$i].' ('.DB::table('variations')->where('id', ($this->v)($i))->value('sub_sku').')';
    $this->condicional = fn (int $i, float $q): object => DB::table('consignacao_remessas')->where('id', (int) $this->postJson('/vendas/condicionais', ['contact_id' => $this->cliente, 'location_id' => $this->loja,
        'devolver_ate' => now()->addDays(3)->toDateString(), 'itens' => [['variation_id' => ($this->v)($i), 'quantidade' => $q, 'preco_unitario' => 50]]])->assertSuccessful()->json('remessa.id'))->first(['id', 'numero']);
    $this->recusa = function (int $i, float $q): string {
        $antes = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->count();
        expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, $i, $q, 50)], $q * 50, ['cash' => $q * 50]))->toBe(0)
            ->and(DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->count())->toBe($antes);

        return CaixaDaLoja::recusa();
    };
});

it('UC-VLOJ-809 · a recusa diz a peça, a loja e quanto falta, em português; com a peça em condicional, diz o número dela', function () {
    // Sem condicional: 2 em saldo, venda de 5, faltam 3.
    expect(($this->recusa)(0, 5))->toBe('Sem saldo de '.($this->nome)(0)." em {$this->nomeDaLoja}: faltam 3.");

    // As 2 peças P saem em duas condicionais (1 e 1): vender 1 é recusado e diz as duas. A M fica como estava.
    $a = ($this->condicional)(0, 1);
    $b = ($this->condicional)(0, 1);
    expect(($this->recusa)(0, 1))->toBe('Sem saldo de '.($this->nome)(0)." em {$this->nomeDaLoja}: falta 1. Está com cliente em condicional: {$a->numero} (1), {$b->numero} (1).")
        ->and(($this->recusa)(1, 3))->toBe('Sem saldo de '.($this->nome)(1)." em {$this->nomeDaLoja}: falta 1.");

    // A primeira foi encerrada sem a peça voltar ao saldo desta conta (simulado no cadastro): só a aberta aparece.
    DB::table('consignacao_remessas')->where('id', $a->id)->update(['estado' => 'encerrada']);
    expect(($this->recusa)(0, 1))->toContain("condicional: {$b->numero} (1).")->not->toContain($a->numero);

    // [T0] a mesma remessa em outra empresa não é mostrada aqui.
    DB::table('consignacao_remessas')->where('id', $b->id)->update(['business_id' => $this->viz]);
    expect(($this->recusa)(0, 1))->toBe('Sem saldo de '.($this->nome)(0)." em {$this->nomeDaLoja}: falta 1.");
});
